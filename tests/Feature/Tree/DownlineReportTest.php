<?php

namespace Tests\Feature\Tree;

use App\Models\Member;
use App\Models\User;
use App\Services\MemberTreeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DownlineReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $leader;

    private Member $direct1;

    private Member $direct2;

    private Member $level2;

    private Member $level3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();

        // leader -> direct1 -> level2 -> level3
        //        -> direct2
        $this->leader = Member::factory()->create(['name' => 'Team Leader']);
        $this->direct1 = Member::factory()->sponsoredBy($this->leader)->create(['name' => 'Direct One']);
        $this->direct2 = Member::factory()->sponsoredBy($this->leader)->create(['name' => 'Direct Two']);
        $this->level2 = Member::factory()->sponsoredBy($this->direct1)->create(['name' => 'Second Level']);
        $this->level3 = Member::factory()->sponsoredBy($this->level2)->create(['name' => 'Third Level']);
    }

    #[Test]
    public function a_guest_cannot_reach_the_report_or_its_downloads(): void
    {
        $this->get(route('admin.downline-report.index'))->assertRedirect(route('login'));
        $this->get(route('admin.downline-report.export', ['format' => 'pdf', 'member' => $this->leader->id]))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function without_a_member_the_page_lists_everyone_who_has_a_team(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.downline-report.index'))
            ->assertOk()
            ->assertSee('Members with a team')
            ->assertSee('Team Leader')
            ->assertSee('Direct One')
            ->assertSee('Second Level')
            ->assertDontSee('Direct Two')   // nobody under them
            ->assertSee(route('admin.downline-report.export', ['format' => 'pdf', 'member' => $this->leader->id]), false);
    }

    #[Test]
    public function a_typed_search_filters_the_list_without_knowing_an_id(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.downline-report.index', ['q' => 'Direct']))
            ->assertOk()
            ->assertSee('Members matching')
            ->assertSee('Direct One')
            ->assertSee('Direct Two')   // matches, even without a team
            ->assertDontSee('Third Level');
    }

    #[Test]
    public function a_chosen_member_shows_their_upline_as_links(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.downline-report.index', ['member' => $this->level3->id]))
            ->assertOk()
            ->assertSeeInOrder([
                $this->leader->member_code,
                $this->direct1->member_code,
                $this->level2->member_code,
                $this->level3->member_code,
            ])
            ->assertSee(route('admin.downline-report.index', ['member' => $this->direct1->id]), false);
    }

    #[Test]
    public function level_counts_are_grouped_by_distance_from_the_member(): void
    {
        $counts = app(MemberTreeService::class)->downlineLevelCounts($this->leader);

        $this->assertSame([1 => 2, 2 => 1, 3 => 1], $counts);
    }

    #[Test]
    public function the_page_lists_every_level_by_default(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.downline-report.index', ['member' => $this->leader->id]))
            ->assertOk()
            ->assertSee('All levels')
            ->assertSee('Direct (Level 1)')
            ->assertSee('Level 3')
            ->assertSee('Direct One')
            ->assertSee('Second Level')
            ->assertSee('Third Level');
    }

    #[Test]
    public function choosing_a_level_shows_only_that_level(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.downline-report.index', ['member' => $this->leader->id, 'level' => 1]))
            ->assertOk()
            ->assertSee('Direct One')
            ->assertSee('Direct Two')
            ->assertDontSee('Second Level')
            ->assertDontSee('Third Level');
    }

    #[Test]
    public function the_pdf_download_is_a_real_pdf_named_after_the_member_and_level(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.downline-report.export', [
                'format' => 'pdf',
                'member' => $this->leader->id,
                'level' => 2,
            ]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString(
            strtolower($this->leader->member_code).'-level-2',
            strtolower($response->headers->get('Content-Disposition'))
        );
    }

    #[Test]
    public function a_level_download_holds_only_that_level(): void
    {
        $csv = $this->actingAs($this->admin)
            ->get(route('admin.downline-report.export', [
                'format' => 'csv',
                'member' => $this->leader->id,
                'level' => 1,
            ]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Direct One', $csv);
        $this->assertStringContainsString('Direct Two', $csv);
        $this->assertStringNotContainsString('Second Level', $csv);
    }

    #[Test]
    public function an_all_levels_download_holds_the_whole_team_in_level_order(): void
    {
        $csv = $this->actingAs($this->admin)
            ->get(route('admin.downline-report.export', ['format' => 'csv', 'member' => $this->leader->id]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('All levels', $csv);
        $this->assertLessThan(strpos($csv, 'Second Level'), strpos($csv, 'Direct Two'));
        $this->assertLessThan(strpos($csv, 'Third Level'), strpos($csv, 'Second Level'));
    }

    #[Test]
    public function a_download_needs_a_member(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.downline-report.export', ['format' => 'pdf']))
            ->assertSessionHasErrors('member');
    }
}
