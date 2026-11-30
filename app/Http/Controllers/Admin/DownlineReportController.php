<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\MemberTreeService;
use App\Support\Export\TableExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Downline report — one member's whole team, level by level, as a download.
 *
 * The sponsor tree opens one level per click, which is the right way to browse
 * but no way to hand somebody a list. This page picks a member, shows how many
 * people sit on each level below them (level 1 = their direct referrals), and
 * downloads every level or a single one as PDF, Excel or CSV.
 *
 * The preview table and the download are built from the same service call
 * with the same filters, so a file always matches what was on screen.
 */
class DownlineReportController extends Controller
{
    /**
     * A hard ceiling on one download. An export is assembled in memory, and a
     * branch of tens of thousands would take the process down with it.
     */
    private const EXPORT_LIMIT = 5000;

    public function __construct(
        private readonly MemberTreeService $tree,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $member = $filters['member'] !== null ? Member::findOrFail($filters['member']) : null;
        $levelCounts = [];
        $downline = null;
        $path = collect();
        $members = null;
        $memberTotals = [];

        if ($member === null) {
            // No member chosen yet: offer a list to pick from instead of making
            // the operator know an ID. Without a search it lists the members
            // who actually have a team, biggest direct team first; with one it
            // lists every match.
            $members = Member::query()
                ->withCount('directReferrals')
                ->when(
                    $filters['q'] !== null,
                    fn ($query) => $query->search($filters['q']),
                    fn ($query) => $query->has('directReferrals'),
                )
                ->orderByDesc('direct_referrals_count')
                ->orderBy('sequence_number')
                ->paginate((int) config('members.per_page'))
                ->withQueryString();

            $memberTotals = $this->tree->branchTotals($members->pluck('id')->all());
        } else {
            // Root first, down to the chosen member's sponsor.
            $path = $member->ancestors()->reverse()->values();

            $levelCounts = $this->tree->downlineLevelCounts($member);

            $downline = $this->tree->downline(
                $member,
                perPage: (int) config('members.per_page'),
                page: (int) ($filters['page'] ?? 1),
                level: $filters['level'],
            )->withPath(route('admin.downline-report.index'))
                ->appends(array_filter(['member' => $member->id, 'level' => $filters['level']]));
        }

        $teamTotal = array_sum($levelCounts);

        // "All levels" first, then one row per level that has anybody on it.
        $levelRows = [['level' => null, 'count' => $teamTotal]];
        foreach ($levelCounts as $lvl => $count) {
            $levelRows[] = ['level' => $lvl, 'count' => $count];
        }

        return view('admin.downline-report.index', [
            'member' => $member,
            'level' => $filters['level'],
            'levelCounts' => $levelCounts,
            'levelRows' => $levelRows,
            'teamTotal' => $teamTotal,
            'downline' => $downline,
            'path' => $path,
            'members' => $members,
            'memberTotals' => $memberTotals,
            'search' => $filters['q'],
            'exportLimit' => self::EXPORT_LIMIT,
        ]);
    }

    public function export(Request $request, string $format): StreamedResponse|Response
    {
        if (! TableExport::supports($format)) {
            throw new NotFoundHttpException('Unknown export format.');
        }

        $request->validate(['member' => ['required']]);
        $filters = $this->filters($request);

        $member = Member::findOrFail($filters['member']);
        $level = $filters['level'];

        $levelCounts = $this->tree->downlineLevelCounts($member);
        $available = $level === null ? array_sum($levelCounts) : ($levelCounts[$level] ?? 0);

        $people = $this->tree->downlineMembers($member, $level, self::EXPORT_LIMIT);

        $rows = $people->map(fn (Member $person) => [
            'L'.$person->level,
            $person->member_code,
            $person->name,
            $person->mobile ?? '',
            $person->sponsor ? $person->sponsor->member_code.' - '.$person->sponsor->name : '-',
            $person->joining_date?->format('d M Y') ?? '-',
            (int) $person->direct_referrals_count,
            $person->status->label(),
        ])->all();

        $levelLabel = self::levelLabel($level);

        $subtitle = [
            'Member: '.$member->member_code.' - '.$member->name,
            'Levels: '.$levelLabel,
            'Members: '.number_format($available),
            'Generated '.now()->format('d M Y'),
        ];

        if (count($rows) < $available) {
            $subtitle[] = 'First '.number_format(count($rows)).' shown';
        }

        return TableExport::make(
            title: 'Downline Report',
            subtitle: implode('   |   ', $subtitle),
            headings: ['Level', 'Member ID', 'Name', 'Mobile', 'Sponsor', 'Joined', 'Direct', 'Status'],
            rows: $rows,
            weights: [0.6, 1.1, 2.2, 1.2, 2.4, 1.1, 0.7, 0.9],
        )->download(
            $format,
            // "downline-dprs101-level-2" / "downline-dprs101-all-levels"
            TableExport::filename('downline-'.$member->member_code, $level === null ? 'all-levels' : 'level-'.$level),
        );
    }

    /**
     * "Direct (Level 1)", "Level 3" or "All levels" — the same words on the
     * page, in the PDF subtitle and nowhere else.
     */
    public static function levelLabel(?int $level): string
    {
        return match ($level) {
            null => 'All levels',
            1 => 'Direct (Level 1)',
            default => 'Level '.$level,
        };
    }

    /**
     * @return array{member: ?int, level: ?int, page: ?int, q: ?string}
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'member' => ['nullable', 'integer', 'exists:members,id'],
            'level' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $search = trim($validated['q'] ?? '');

        return [
            'member' => isset($validated['member']) ? (int) $validated['member'] : null,
            'level' => isset($validated['level']) ? (int) $validated['level'] : null,
            'page' => isset($validated['page']) ? (int) $validated['page'] : null,
            'q' => $search === '' ? null : $search,
        ];
    }
}
