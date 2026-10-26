<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\AnchorStatus;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewDecision;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewRule;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewStatus;
use Dskripchenko\LaravelAdminWiki\Events\PageStatusChanged;
use Dskripchenko\LaravelAdminWiki\Events\PageVersionDrafted;
use Dskripchenko\LaravelAdminWiki\Events\PageVersionPublished;
use Dskripchenko\LaravelAdminWiki\Events\ReviewCompleted;
use Dskripchenko\LaravelAdminWiki\Events\ReviewRequested;
use Dskripchenko\LaravelAdminWiki\Events\ReviewVoteCast;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;
use Dskripchenko\LaravelAdminWiki\Services\CommentThreads;
use Dskripchenko\LaravelAdminWiki\Services\PageReviews;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

final class PageReviewsTest extends TestCase
{
    public function test_without_review_pages_are_published_at_once(): void
    {
        $page = $this->page($this->space(), 'Guide', 'v1');
        $this->assertSame(PageStatus::Published, $page->status);
        $this->assertNotNull($page->verified_at);

        $result = $this->editor()->publish($page, 'v2');

        $this->assertFalse($result->pending);
        $this->assertSame('v2', $page->fresh()?->body());
        $this->assertNull($page->fresh()?->pending_version_id);
    }

    public function test_a_new_page_in_a_review_space_is_a_draft_until_approved(): void
    {
        Event::fake([ReviewRequested::class, ReviewVoteCast::class, ReviewCompleted::class, PageStatusChanged::class]);
        $space = $this->reviewSpace();
        $page = $this->page($space, 'Policy', 'v1');
        $this->assertSame(PageStatus::Draft, $page->fresh()?->status);
        $this->assertNull($page->fresh()?->verified_at);

        $review = $this->reviews()->submit($page, $this->user('1'), ['2', 'user:3', '1', ' ']);
        $this->assertSame(['2', '3'], PageReviews::reviewerIds($review), 'the submitter is not their own reviewer');
        $this->assertSame(PageStatus::InReview, $page->fresh()?->status);
        $this->assertSame($page->current_version_id, $review->version_id);

        $this->reviews()->approve($review, $this->user('2'));
        $this->assertSame(PageStatus::InReview, $page->fresh()?->status, 'the rule is "all"');
        $review = $this->reviews()->approve($review, $this->user('3'), 'fine');

        $this->assertSame(ReviewStatus::Approved, $review->status);
        $this->assertSame(PageStatus::Published, $page->fresh()?->status);
        $this->assertNotNull($page->fresh()?->verified_at);
        Event::assertDispatched(ReviewRequested::class);
        Event::assertDispatchedTimes(ReviewVoteCast::class, 2);
        Event::assertDispatched(ReviewCompleted::class, static fn (ReviewCompleted $e): bool => $e->published);
        Event::assertDispatched(PageStatusChanged::class, static fn (PageStatusChanged $e): bool => $e->from === PageStatus::InReview && $e->to === PageStatus::Published);
    }

    public function test_an_edit_of_a_published_page_waits_for_approval_while_the_published_one_stays(): void
    {
        $page = $this->publishedPage("one\ntwo\nthree");
        $v1 = $page->current_version_id;
        $thread = $this->app->make(CommentThreads::class)->start($page, $this->user('1'), 'Hm', 'three');
        Event::fake([PageVersionPublished::class, PageVersionDrafted::class]);

        $result = $this->editor()->publish($page, "ONE\ntwo\nthree", baseVersionId: $v1, user: $this->user('1'));

        $this->assertTrue($result->pending);
        $page->refresh();
        $this->assertSame($v1, $page->current_version_id, 'the published version stays current');
        $this->assertSame("one\ntwo\nthree", $page->body());
        $this->assertSame($result->version->id, $page->pending_version_id);
        $this->assertSame(PageStatus::Draft, $page->status);
        Event::assertNotDispatched(PageVersionPublished::class);
        Event::assertDispatched(PageVersionDrafted::class);

        // A second editor started from the published version: merged into the pending one.
        $second = $this->editor()->publish($page, "one\ntwo\nTHREE", baseVersionId: $v1, user: $this->user('4'));
        $this->assertTrue($second->merged);
        $this->assertTrue($second->pending);
        $this->assertSame("ONE\ntwo\nTHREE", $second->version->body);
        $this->assertSame($v1, $page->fresh()?->current_version_id);

        $review = $this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['2', '3'], ReviewRule::Any);
        $this->reviews()->approve($review, $this->user('3'));

        $page->refresh();
        $this->assertSame($second->version->id, $page->current_version_id);
        $this->assertNull($page->pending_version_id);
        $this->assertSame(PageStatus::Published, $page->status);
        Event::assertDispatched(PageVersionPublished::class, static fn (PageVersionPublished $e): bool => $e->version->id === $second->version->id);
        $this->assertSame($page->current_version_id, $thread->fresh()?->version_id, 'comments follow the approved version');
        $this->assertSame(AnchorStatus::Orphaned, $thread->fresh()?->anchor_status, '"three" became "THREE"');
    }

    public function test_requested_changes_return_the_page_to_draft_and_a_new_edit_starts_over(): void
    {
        $page = $this->publishedPage('v1');
        $this->editor()->publish($page, 'v2', user: $this->user('1'));
        $review = $this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['2', '3']);

        $this->assertRefused('Напишите, что нужно изменить', fn () => $this->reviews()->requestChanges($review, $this->user('2'), ' '));
        $review = $this->reviews()->requestChanges($review, $this->user('2'), 'Cite the source');

        $this->assertSame(ReviewStatus::ChangesRequested, $review->status);
        $this->assertSame(PageStatus::Draft, $page->fresh()?->status);
        $this->assertSame('Cite the source', $review->votes->firstWhere('reviewer_id', '2')?->note);
        $this->assertRefused('Согласование уже завершено', fn () => $this->reviews()->approve($review, $this->user('3')));

        $v3 = $this->editor()->publish($page->fresh() ?? $page, 'v3 with source', user: $this->user('1'));
        $this->assertTrue($v3->pending);
        $again = $this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['2']);
        $this->assertSame($v3->version->id, $again->version_id);
        $this->reviews()->approve($again, $this->user('2'));
        $this->assertSame('v3 with source', $page->fresh()?->body());
    }

    public function test_an_edit_during_review_supersedes_it(): void
    {
        $page = $this->publishedPage('v1');
        $this->editor()->publish($page, 'v2');
        $review = $this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['2']);

        $this->editor()->publish($page->fresh() ?? $page, 'v3');

        $this->assertSame(ReviewStatus::Superseded, $review->fresh()?->status);
        $this->assertSame(PageStatus::Draft, $page->fresh()?->status);
        $this->assertRefused('Согласование уже завершено', fn () => $this->reviews()->approve($review->fresh() ?? $review, $this->user('2')));
    }

    public function test_votes_are_checked(): void
    {
        $page = $this->publishedPage('v1');
        $this->assertRefused('Нет версии, которая ждёт согласования', fn () => $this->reviews()->submit($page, $this->user('1'), ['2']));
        $this->editor()->publish($page, 'v2');
        $this->assertRefused('Укажите согласующих (кроме себя)', fn () => $this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['1']));
        $review = $this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['2', '3']);
        $this->assertRefused('Страница уже на согласовании', fn () => $this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['2']));

        $this->assertRefused('Вас нет среди согласующих этой версии', fn () => $this->reviews()->approve($review, $this->user('9')));
        $this->reviews()->approve($review, $this->user('2'));
        $this->assertRefused('Вы уже высказались по этой версии', fn () => $this->reviews()->approve($review, $this->user('2')));
        $this->assertSame([$review->id], $this->reviews()->awaiting($this->user('3'))->pluck('id')->all());
        $this->assertSame([], $this->reviews()->awaiting($this->user('2'))->pluck('id')->all());

        $this->reviews()->withdraw($review, $this->user('1'));
        $this->assertSame(PageStatus::Draft, $page->fresh()?->status);
        $this->assertSame(ReviewStatus::Withdrawn, $review->fresh()?->status);
    }

    public function test_without_auto_publish_an_approval_waits_for_the_host(): void
    {
        $page = $this->publishedPage('v1');
        config(['admin-wiki.review.auto_publish' => false]);
        Event::fake([ReviewCompleted::class]);
        $pending = $this->editor()->publish($page, 'v2')->version;
        $review = $this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['2']);

        $review = $this->reviews()->approve($review, $this->user('2'));

        $this->assertSame(ReviewStatus::Approved, $review->status);
        $this->assertSame('v1', $page->fresh()?->body());
        Event::assertDispatched(ReviewCompleted::class, static fn (ReviewCompleted $e): bool => ! $e->published);

        $this->reviews()->publishApproved($review, $this->user('5'));
        $this->assertSame($pending->id, $page->fresh()?->current_version_id);
        $this->assertSame(PageStatus::Published, $page->fresh()?->status);
    }

    public function test_an_approval_replaced_by_a_newer_edit_is_not_published(): void
    {
        $page = $this->publishedPage('v1');
        config(['admin-wiki.review.auto_publish' => false]);
        $this->editor()->publish($page, 'v2');
        $review = $this->reviews()->approve($this->reviews()->submit($page->fresh() ?? $page, $this->user('1'), ['2']), $this->user('2'));
        $this->editor()->publish($page->fresh() ?? $page, 'v3');

        $this->assertRefused('Согласованную версию уже заменила новая правка', fn () => $this->reviews()->publishApproved($review));
        $this->assertSame('v1', $page->fresh()?->body());
    }

    public function test_an_accepted_proposal_in_a_review_space_waits_for_approval(): void
    {
        $page = $this->publishedPage('v1');
        $proposal = $this->app->make(ChangeProposals::class)->propose($page, 'v2', ProposalSource::Llm);

        $result = $this->app->make(ChangeProposals::class)->accept($proposal, $this->user('9'));

        $this->assertTrue($result->pending);
        $this->assertSame('v1', $page->fresh()?->body());
        $this->assertSame($result->version->id, $page->fresh()?->pending_version_id);
    }

    public function test_freshness_marks_pages_outdated_and_a_confirmation_or_publish_renews_them(): void
    {
        Carbon::setTestNow('2026-01-01 10:00:00');
        $space = $this->space();
        $space->forceFill(['freshness_days' => 30])->save();
        $stale = $this->page($space, 'Stale', 'v1');
        $renewed = $this->page($space, 'Renewed', 'v1');
        $other = $this->page($this->space('OPS'), 'No period', 'v1');

        Carbon::setTestNow('2026-01-20 10:00:00');
        $this->editor()->publish($renewed, 'v2');
        Carbon::setTestNow('2026-02-05 10:00:00');
        Event::fake([PageStatusChanged::class]);

        $this->artisan('wiki:mark-outdated')->expectsOutput('Pages marked outdated: 1')->assertSuccessful();

        $this->assertSame(PageStatus::Outdated, $stale->fresh()?->status);
        $this->assertSame(PageStatus::Published, $renewed->fresh()?->status);
        $this->assertSame(PageStatus::Published, $other->fresh()?->status);
        Event::assertDispatched(PageStatusChanged::class, static fn (PageStatusChanged $e): bool => $e->page->id === $stale->id && $e->to === PageStatus::Outdated);
        $this->assertSame([], $this->reviews()->markOutdated(), 'already outdated');

        $this->reviews()->confirmFresh($stale->fresh() ?? $stale, $this->user('1'));
        $this->assertSame(PageStatus::Published, $stale->fresh()?->status);
        $this->assertSame('2026-02-05', $stale->fresh()?->verified_at?->toDateString());
        $this->assertRefused('Страница не помечена устаревшей', fn () => $this->reviews()->confirmFresh($stale->fresh() ?? $stale));

        Carbon::setTestNow('2026-04-01 10:00:00');
        $this->reviews()->markOutdated();
        $this->editor()->publish($stale->fresh() ?? $stale, 'v2');
        $this->assertSame(PageStatus::Published, $stale->fresh()?->status, 'a new version renews it');
    }

    public function test_an_outdated_page_under_review_rules_gets_a_pending_version(): void
    {
        $page = $this->publishedPage('v1');
        $this->editor()->setStatus($page, PageStatus::Outdated);

        $this->assertTrue($this->editor()->publish($page->fresh() ?? $page, 'v2')->pending);
        $this->assertSame('v1', $page->fresh()?->body());
    }

    private function reviewSpace(string $key = 'POL'): Space
    {
        $space = $this->space($key, 'Policies');
        $space->forceFill(['review_required' => true])->save();

        return $space;
    }

    /**
     * A page in a review space, already approved once.
     */
    private function publishedPage(string $body): Page
    {
        $page = $this->page($this->reviewSpace(), 'Policy', $body);
        $this->reviews()->approve($this->reviews()->submit($page, $this->user('1'), ['2']), $this->user('2'));

        $page = $page->fresh() ?? $page;
        $this->assertSame(PageStatus::Published, $page->status);
        $this->assertSame(ReviewDecision::Approved, $this->reviews()->latest($page)?->votes->first()?->decision);

        return $page;
    }

    private function reviews(): PageReviews
    {
        return $this->app->make(PageReviews::class);
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }

    private function assertRefused(string $message, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected a refusal: '.$message);
        } catch (WikiException $e) {
            $this->assertSame($message, $e->translated());
        }
    }
}
