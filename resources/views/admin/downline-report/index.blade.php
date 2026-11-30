@extends('layouts.admin')

@section('title', $member ? 'Downline Report - ' . $member->member_code : 'Downline Report')
@section('page-title', 'Downline Report')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('admin.tree.index') }}">Sponsor Tree</a></li>
    <li class="breadcrumb-item active" aria-current="page">Downline Report</li>
@endsection

@section('page-actions')
    @if ($member)
        <a href="{{ route('admin.downline-report.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left-right me-1"></i>Change member
        </a>
        <a href="{{ route('admin.tree.index', ['member' => $member->id]) }}" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-diagram-3 me-1"></i>View in tree
        </a>
    @endif
@endsection

@section('content')
    {{--
        Member picker. Picking a suggestion opens that member's report at once;
        pressing Enter instead filters the member list below by what was typed.
    --}}
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.downline-report.index') }}" data-downline-picker
                  data-search-url="{{ route('admin.tree.search') }}">
                <input type="hidden" name="member" value="{{ $member?->id }}" data-downline-member>

                <label for="downline-search" class="form-label">
                    {{ $member ? 'Open another member' : 'Find a member' }}
                </label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="search"
                           id="downline-search"
                           name="q"
                           value="{{ $member ? '' : $search }}"
                           class="form-control"
                           placeholder="Type member ID, name or mobile, then pick from the list or press Enter"
                           autocomplete="off"
                           data-downline-search>
                    <button type="submit" class="btn btn-primary">Search</button>
                </div>

                <div class="list-group list-group-flush d-none mt-2" data-downline-results></div>
            </form>
        </div>
    </div>

    @if (! $member)
        {{-- Pick from a list: no ID needed. --}}
        <div class="card">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <strong>{{ $search ? 'Members matching "' . $search . '"' : 'Members with a team' }}</strong>
                    <span class="text-muted">&middot; {{ number_format($members->total()) }}</span>
                </div>
                @if ($search)
                    <a href="{{ route('admin.downline-report.index') }}" class="btn btn-sm btn-link">Show all team leaders</a>
                @else
                    <span class="small text-muted">Biggest direct team first</span>
                @endif
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Member ID</th>
                            <th>Name</th>
                            <th class="d-none d-md-table-cell">Mobile</th>
                            <th class="text-center">Direct</th>
                            <th class="text-center">Total team</th>
                            <th class="text-end">Report</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($members as $row)
                            @php $rowTotal = $memberTotals[$row->id]['total'] ?? 0; @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('admin.downline-report.index', ['member' => $row->id]) }}"
                                       class="fw-semibold text-decoration-none">{{ $row->member_code }}</a>
                                </td>
                                <td>{{ $row->name }}</td>
                                <td class="text-muted d-none d-md-table-cell">{{ $row->mobile }}</td>
                                <td class="text-center">{{ number_format($row->direct_referrals_count) }}</td>
                                <td class="text-center">{{ number_format($rowTotal) }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('admin.downline-report.index', ['member' => $row->id]) }}"
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-list-ol me-1"></i>Levels
                                    </a>
                                    @if ($rowTotal > 0)
                                        <a href="{{ route('admin.downline-report.export', ['format' => 'pdf', 'member' => $row->id]) }}"
                                           class="btn btn-sm btn-outline-danger" title="Download all levels as PDF">
                                            <i class="bi bi-file-earmark-pdf me-1"></i>PDF
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-5">
                                    <i class="bi bi-people fs-2 d-block mb-2 opacity-50"></i>
                                    {{ $search ? 'No member matches that search.' : 'No member has a team yet.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($members->hasPages())
                <div class="card-footer bg-white">{{ $members->links() }}</div>
            @endif
        </div>
    @else
        {{-- Where this member sits: every name opens that member's report. --}}
        <nav aria-label="Upline" class="mb-3">
            <ol class="breadcrumb small bg-white border rounded px-3 py-2 mb-0">
                <li class="breadcrumb-item text-muted"><i class="bi bi-diagram-3 me-1"></i>Upline</li>
                @foreach ($path as $ancestor)
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.downline-report.index', ['member' => $ancestor->id]) }}"
                           class="text-decoration-none" title="{{ $ancestor->name }}">{{ $ancestor->member_code }}</a>
                    </li>
                @endforeach
                <li class="breadcrumb-item active fw-semibold" aria-current="page">{{ $member->member_code }}</li>
            </ol>
        </nav>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-4">
                <div class="card stat-card h-100">
                    <div class="card-body">
                        <div class="stat-label">Member</div>
                        <div class="stat-value">{{ $member->member_code }}</div>
                        <div class="small text-muted">{{ $member->name }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4">
                <div class="card stat-card h-100">
                    <div class="card-body">
                        <div class="stat-label">Total team</div>
                        <div class="stat-value">{{ number_format($teamTotal) }}</div>
                        <div class="small text-muted">every level below</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4">
                <div class="card stat-card h-100">
                    <div class="card-body">
                        <div class="stat-label">Direct (Level 1)</div>
                        <div class="stat-value">{{ number_format($levelCounts[1] ?? 0) }}</div>
                        <div class="small text-muted">
                            {{ count($levelCounts) }} {{ Str::plural('level', count($levelCounts)) }} deep
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            {{-- Level summary: pick a level to preview, or download it straight away. --}}
            <div class="col-12 col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-white"><strong>Levels</strong></div>
                    <div class="list-group list-group-flush">
                        @foreach ($levelRows as $row)
                            @php
                                $isCurrent = $level === $row['level'];
                                $params = array_filter(['member' => $member->id, 'level' => $row['level']]);
                            @endphp
                            <div class="list-group-item d-flex justify-content-between align-items-center {{ $isCurrent ? 'active' : '' }}">
                                <a href="{{ route('admin.downline-report.index', $params) }}"
                                   class="flex-grow-1 text-decoration-none {{ $isCurrent ? 'text-white' : '' }}">
                                    {{ \App\Http\Controllers\Admin\DownlineReportController::levelLabel($row['level']) }}
                                    <span class="badge {{ $isCurrent ? 'text-bg-light' : 'text-bg-secondary' }} ms-1">
                                        {{ number_format($row['count']) }}
                                    </span>
                                </a>
                                @if ($row['count'] > 0)
                                    <a href="{{ route('admin.downline-report.export', ['format' => 'pdf'] + $params) }}"
                                       class="btn btn-sm {{ $isCurrent ? 'btn-light' : 'btn-outline-danger' }}"
                                       title="Download {{ \App\Http\Controllers\Admin\DownlineReportController::levelLabel($row['level']) }} as PDF">
                                        <i class="bi bi-file-earmark-pdf"></i>
                                    </a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Preview of the chosen level, exactly what the download contains. --}}
            <div class="col-12 col-lg-8">
                <div class="card">
                    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <strong>{{ \App\Http\Controllers\Admin\DownlineReportController::levelLabel($level) }}</strong>
                            <span class="text-muted">
                                &middot; {{ number_format($downline->total()) }} {{ Str::plural('member', $downline->total()) }}
                            </span>
                        </div>

                        @include('admin.partials.export-menu', [
                            'route' => 'admin.downline-report.export',
                            'params' => array_filter(['member' => $member->id, 'level' => $level]),
                            'count' => $downline->total(),
                            'label' => 'Download',
                        ])
                    </div>

                    @if ($downline->total() > $exportLimit)
                        <div class="alert alert-warning rounded-0 border-0 border-bottom small mb-0">
                            This selection has {{ number_format($downline->total()) }} members; a download holds the
                            first {{ number_format($exportLimit) }}. Download one level at a time to get everyone.
                        </div>
                    @endif

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Level</th>
                                    <th>Member ID</th>
                                    <th>Name</th>
                                    <th>Mobile</th>
                                    <th>Sponsor</th>
                                    <th class="text-center">Direct</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($downline as $person)
                                    <tr>
                                        <td><span class="badge text-bg-light border">L{{ $person->level }}</span></td>
                                        <td>
                                            <a href="{{ route('admin.members.show', $person) }}" class="fw-semibold text-decoration-none">
                                                {{ $person->member_code }}
                                            </a>
                                        </td>
                                        <td>
                                            <a href="{{ route('admin.downline-report.index', ['member' => $person->id]) }}"
                                               class="text-decoration-none text-body" title="Open {{ $person->name }}'s downline report">
                                                {{ $person->name }}
                                            </a>
                                        </td>
                                        <td class="text-muted">{{ $person->mobile }}</td>
                                        <td class="small">
                                            @if ($person->sponsor)
                                                <a href="{{ route('admin.downline-report.index', ['member' => $person->sponsor->id]) }}"
                                                   class="text-decoration-none" title="Downline report for this sponsor">
                                                    {{ $person->sponsor->member_code }}
                                                </a>
                                            @else
                                                &mdash;
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if ($person->direct_referrals_count)
                                                <a href="{{ route('admin.downline-report.index', ['member' => $person->id]) }}"
                                                   class="text-decoration-none" title="Downline report for this member">
                                                    {{ $person->direct_referrals_count }}
                                                </a>
                                            @else
                                                &mdash;
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $person->status->badgeClass() }}">
                                                {{ $person->status->label() }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-5">
                                            <i class="bi bi-diagram-2 fs-2 d-block mb-2 opacity-50"></i>
                                            {{ $level ? 'Nobody on this level.' : 'This member has no downline yet.' }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($downline->hasPages())
                        <div class="card-footer bg-white">{{ $downline->links() }}</div>
                    @endif
                </div>
            </div>
        </div>
    @endif
@endsection
