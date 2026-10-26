<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewRule;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageReviews;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Testing\TestResponse;

final class ReviewPanelTest extends TestCase
{
    public function test_space_settings_switch_review_and_freshness_on(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::SPACES.'.*']);
        $space = $this->space();

        $this->postResourceUpdate('wiki-spaces', $space->id, [
            'name' => 'Documentation', 'type' => 'team', 'review_required' => true, 'review_rule' => 'any', 'freshness_days' => 90,
        ])->assertSuccessful();

        $space->refresh();
        $this->assertTrue($space->review_required);
        $this->assertSame(ReviewRule::Any, $space->review_rule);
        $this->assertSame(90, $space->freshness_days);
    }

    public function test_an_editor_publishes_into_review_and_sends_it_to_reviewers(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $page = $this->approvedPage('v1');

        $this->screen('publish', ['page_id' => $page->id, 'body' => 'v2', 'edit_title' => 'Policy', 'base_version_id' => $page->current_version_id])->assertOk();
        $this->assertSame('v1', $page->fresh()?->body());

        $response = $this->getJson('/api/admin/wiki-page/state?space=POL&slug=policy')->assertOk();
        $state = $response->json('payload.state');
        $this->assertSame('draft', $state['page_status']);
        $this->assertSame(3, $state['pending_version']);
        $this->assertSame('v2', $state['body'], 'the editor continues from the pending version');
        $this->assertSame($page->fresh()?->pending_version_id, $state['base_version_id']);
        $this->assertSame([3, 2, 1], array_column($state['versions'], 'number'));
        $this->assertFalse($state['versions'][0]['published']);
        $layout = (string) json_encode($response->json('payload'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Version v3 waits for approval (draft); readers see the published version v2.', $layout);
        $this->assertStringContainsString('"name":"submit_review"', $layout);
        $this->assertStringContainsString('+v2', $layout, 'the review tab shows the diff');

        $this->screen('submitReview', ['page_id' => $page->id, 'reviewers' => ['5', '6'], 'review_rule' => 'all'])->assertOk();
        $this->assertSame(PageStatus::InReview, $page->fresh()?->status);
        $this->assertSame(['5', '6'], array_column($this->getJson('/api/admin/wiki-page/state?space=POL&slug=policy')->json('payload.state.review.votes'), 'reviewer_id'));

        $this->screen('withdrawReview', ['page_id' => $page->id])->assertOk();
        $this->assertSame(PageStatus::Draft, $page->fresh()?->status);
    }

    public function test_a_reviewer_approves_from_the_page(): void
    {
        $me = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $page = $this->approvedPage('v1');
        $this->editor()->publish($page, 'v2', user: $this->someone('99'));
        $this->app->make(PageReviews::class)->submit($page->fresh() ?? $page, $this->someone('99'), [(string) $me->getAuthIdentifier()]);

        // A reviewer reads what they approve, even without the right to edit.
        $this->getJson('/api/admin/wiki-page/state?space=POL&slug=policy')->assertSee('+v2', false);
        $this->getJson('/api/admin/wiki-diff/state?space=POL&slug=policy&from=2&to=3')->assertOk()->assertJsonPath('payload.state.found', true);

        $names = (string) json_encode($this->getJson('/api/admin/wiki-page/state?space=POL&slug=policy')->json('payload'));
        $this->assertStringContainsString('"name":"approve_review"', $names);

        $this->screen('approveReview', ['page_id' => $page->id, 'review_note' => 'ok'])->assertOk()
            ->assertJsonPath('payload.message', 'Approved and published');
        $this->assertSame('v2', $page->fresh()?->body());
        $this->assertSame(PageStatus::Published, $page->fresh()?->status);
        $this->screen('approveReview', ['page_id' => $page->id])->assertForbidden();
    }

    public function test_readers_see_neither_unpublished_versions_nor_their_diff(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $page = $this->approvedPage('v1');
        $this->editor()->publish($page, 'secret draft', user: $this->someone('1'));

        $state = $this->getJson('/api/admin/wiki-page/state?space=POL&slug=policy')->assertOk()->json('payload.state');
        $this->assertSame([2, 1], array_column($state['versions'], 'number'));
        $this->getJson('/api/admin/wiki-page/state?space=POL&slug=policy')->assertDontSee('secret draft');
        $this->getJson('/api/admin/wiki-diff/state?space=POL&slug=policy&from=2&to=3')->assertOk()->assertJsonPath('payload.state.found', false);
        $this->getJson('/api/admin/wiki-diff/state?space=POL&slug=policy&from=1&to=2')->assertOk()->assertJsonPath('payload.state.found', true);
    }

    public function test_an_editor_confirms_an_outdated_page(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $page = $this->page($this->space(), 'Runbook', 'v1');
        $this->editor()->setStatus($page, PageStatus::Outdated);

        $layout = (string) json_encode($this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=runbook')->json('payload'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('This page is outdated', $layout);

        $this->screen('confirmFresh', ['page_id' => $page->id])->assertOk();
        $this->assertSame(PageStatus::Published, $page->fresh()?->status);
    }

    /**
     * A page in a review space (POL), approved once: versions 1 and 2.
     */
    private function approvedPage(string $body): Page
    {
        $space = $this->space('POL', 'Policies');
        $space->forceFill(['review_required' => true])->save();
        $page = $this->page($space, 'Policy', 'draft');
        $this->editor()->publish($page, $body, user: $this->someone('1'));
        $reviews = $this->app->make(PageReviews::class);
        $reviews->approve($reviews->submit($page->fresh() ?? $page, $this->someone('1'), ['2']), $this->someone('2'));

        return Page::query()->findOrFail($page->id);
    }

    private function someone(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function screen(string $method, array $payload): TestResponse
    {
        return $this->postJson('/api/admin/wiki-page/runMethod', ['method' => $method, 'payload' => $payload]);
    }
}
