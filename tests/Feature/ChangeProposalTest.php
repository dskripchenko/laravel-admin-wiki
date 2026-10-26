<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Access\PageAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\ContributionAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalStatus;
use Dskripchenko\LaravelAdminWiki\Events\ChangeProposalAccepted;
use Dskripchenko\LaravelAdminWiki\Events\ChangeProposalRejected;
use Dskripchenko\LaravelAdminWiki\Events\ChangeProposalSubmitted;
use Dskripchenko\LaravelAdminWiki\Events\PageVersionPublished;
use Dskripchenko\LaravelAdminWiki\Exceptions\InvalidContent;
use Dskripchenko\LaravelAdminWiki\Exceptions\ProposalConflict;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageDraft;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Event;

final class ChangeProposalTest extends TestCase
{
    public function test_a_proposal_records_the_base_version_and_its_diff(): void
    {
        $reader = $this->user('7');
        $page = $this->page($this->space(), 'Guide', "one\ntwo\nthree");

        $proposal = $this->proposals()->propose($page, "one\nTWO\nthree", ProposalSource::User, $reader, ' Typo ', ['https://example.com/a', ' https://example.com/a ', '', 5]);

        $this->assertSame(ProposalStatus::Open, $proposal->status);
        $this->assertSame($page->current_version_id, $proposal->base_version_id);
        $this->assertSame('Guide', $proposal->title);
        $this->assertSame('7', $proposal->author_id);
        $this->assertSame('Typo', $proposal->rationale);
        $this->assertSame(['https://example.com/a'], $proposal->fresh()?->linkList());
        $diff = $this->proposals()->diff($proposal);
        $this->assertSame(1, $diff->added);
        $this->assertSame(1, $diff->removed);
        $this->assertNull($this->proposals()->preview($proposal), 'written against the current version');
        $this->assertSame(1, $page->versions()->count(), 'a proposal publishes nothing');
    }

    public function test_a_proposal_must_change_something_and_be_valid(): void
    {
        $page = $this->page($this->space(), 'Guide', 'same');
        $api = $this->page($this->space('API'), 'Spec', "openapi: 3.0.3\npaths: {}\n", kind: PageKind::OpenApi);

        $this->assertThrowsWiki('Предложение ничего не меняет', fn () => $this->proposals()->propose($page, 'same', ProposalSource::User));
        $this->expectException(InvalidContent::class);
        $this->proposals()->propose($api, 'not a spec', ProposalSource::Llm);
    }

    public function test_a_title_only_proposal_is_allowed(): void
    {
        $page = $this->page($this->space(), 'Guide', 'same');
        $proposal = $this->proposals()->propose($page, 'same', ProposalSource::User, title: 'Better title');

        $this->proposals()->accept($proposal, $this->user('1'));

        $this->assertSame('Better title', $page->fresh()?->title);
    }

    public function test_a_new_proposal_supersedes_the_open_ones_of_the_same_author_and_source(): void
    {
        Event::fake([ChangeProposalSubmitted::class]);
        $page = $this->page($this->space(), 'Guide', 'v1');
        $ann = $this->user('1');

        $first = $this->proposals()->propose($page, 'ann 1', ProposalSource::User, $ann);
        $bob = $this->proposals()->propose($page, 'bob', ProposalSource::User, $this->user('2'));
        $git = $this->proposals()->propose($page, 'from git', ProposalSource::Git, reference: 'docs/guide.md@abc');
        $second = $this->proposals()->propose($page, 'ann 2', ProposalSource::User, $ann);
        $git2 = $this->proposals()->propose($page, 'from git again', ProposalSource::Git, reference: 'docs/guide.md@def');

        $this->assertSame(ProposalStatus::Superseded, $first->fresh()?->status);
        $this->assertSame($second->id, $first->fresh()?->superseded_by);
        $this->assertSame(ProposalStatus::Superseded, $git->fresh()?->status);
        $this->assertSame(
            [$bob->id, $second->id, $git2->id],
            array_map(static fn (ChangeProposal $p): int => $p->id, $this->proposals()->open($page)),
        );
        Event::assertDispatched(ChangeProposalSubmitted::class, static fn (ChangeProposalSubmitted $e): bool => $e->proposal->id === $second->id && $e->supersededIds === [$first->id]);
        Event::assertDispatchedTimes(ChangeProposalSubmitted::class, 5);
    }

    public function test_accepting_publishes_as_the_accepting_user_and_names_the_source(): void
    {
        Event::fake([ChangeProposalAccepted::class, PageVersionPublished::class]);
        $page = $this->page($this->space(), 'Guide', "one\ntwo");
        $editor = $this->user('9');
        $proposal = $this->proposals()->propose($page, "one\nTWO", ProposalSource::Llm, null, "The API renamed it.\nMore detail.", ['GAL-12']);

        $result = $this->proposals()->accept($proposal, $editor, 'thanks');

        $this->assertTrue($result->created);
        $this->assertSame("one\nTWO", $page->fresh()?->body());
        $this->assertSame('9', $result->version->author_id);
        $this->assertSame('Принято предложение #'.$proposal->id.' (источник: llm): The API renamed it.', $result->version->message);
        $proposal->refresh();
        $this->assertSame(ProposalStatus::Accepted, $proposal->status);
        $this->assertSame('9', $proposal->decided_by);
        $this->assertSame('thanks', $proposal->decision_note);
        $this->assertSame($result->version->id, $proposal->version_id);
        Event::assertDispatched(ChangeProposalAccepted::class, static fn (ChangeProposalAccepted $e): bool => $e->version->id === $result->version->id && $e->userId === '9');
        Event::assertDispatched(PageVersionPublished::class, static fn (PageVersionPublished $e): bool => $e->version->id === $result->version->id);

        $this->assertThrowsWiki('Предложение #'.$proposal->id.' уже рассмотрено', fn () => $this->proposals()->accept($proposal, $editor));
    }

    public function test_accepting_keeps_the_accepting_users_own_draft(): void
    {
        $page = $this->page($this->space(), 'Guide', 'v1');
        $editor = $this->user('9');
        $this->editor()->saveDraft($page, $editor, 'my unfinished work');
        $proposal = $this->proposals()->propose($page, 'v2', ProposalSource::User, $this->user('1'));

        $this->proposals()->accept($proposal, $editor);

        $this->assertSame('my unfinished work', PageDraft::query()->firstOrFail()->body);
    }

    public function test_a_proposal_on_an_older_version_is_merged(): void
    {
        $page = $this->page($this->space(), 'Guide', "one\ntwo\nthree");
        $proposal = $this->proposals()->propose($page, "ONE\ntwo\nthree", ProposalSource::User, $this->user('1'));
        $this->editor()->publish($page, "one\ntwo\nTHREE");

        $preview = $this->proposals()->preview($proposal->fresh() ?? $proposal);
        $this->assertNotNull($preview);
        $this->assertTrue($preview->isClean());

        $result = $this->proposals()->accept($proposal, $this->user('9'));

        $this->assertTrue($result->merged);
        $this->assertSame("ONE\ntwo\nTHREE", $page->fresh()?->body());
    }

    public function test_a_conflicting_proposal_is_refused_and_stays_open(): void
    {
        $page = $this->page($this->space(), 'Guide', "one\ntwo");
        $proposal = $this->proposals()->propose($page, "one\nTwo (proposed)", ProposalSource::Git, reference: 'docs/guide.md');
        $this->editor()->publish($page, "one\nTWO (edited)");

        $preview = $this->proposals()->preview($proposal->fresh() ?? $proposal);
        $this->assertNotNull($preview);
        $this->assertFalse($preview->isClean());

        try {
            $this->proposals()->accept($proposal, $this->user('9'));
            $this->fail('A conflict must be refused');
        } catch (ProposalConflict $e) {
            $this->assertSame(1, count($e->conflict->merge->conflicts));
            $this->assertStringContainsString('расходится с текущей версией 2', $e->translated());
        }

        $this->assertSame(ProposalStatus::Open, $proposal->fresh()?->status);
        $this->assertSame("one\nTWO (edited)", $page->fresh()?->body());
        $this->assertSame(2, $page->versions()->count());
    }

    public function test_rejecting_closes_the_proposal(): void
    {
        Event::fake([ChangeProposalRejected::class]);
        $page = $this->page($this->space(), 'Guide', 'v1');
        $proposal = $this->proposals()->propose($page, 'v2', ProposalSource::User, $this->user('1'));

        $this->proposals()->reject($proposal, $this->user('9'), 'not accurate');

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Rejected, $proposal->status);
        $this->assertSame('not accurate', $proposal->decision_note);
        $this->assertSame('v1', $page->fresh()?->body());
        $this->assertSame([$proposal->id], array_map(static fn (ChangeProposal $p): int => $p->id, $this->proposals()->closed($page)));
        Event::assertDispatched(ChangeProposalRejected::class);
        $this->assertThrowsWiki('Предложение #'.$proposal->id.' уже рассмотрено', fn () => $this->proposals()->reject($proposal, $this->user('9')));
    }

    public function test_a_trashed_page_takes_no_proposals(): void
    {
        $page = $this->page($this->space(), 'Guide', 'v1');
        $proposal = $this->proposals()->propose($page, 'v2', ProposalSource::User);
        $this->tree()->trash($page);

        $this->assertThrowsWiki('Страница в корзине', fn () => $this->proposals()->propose($page, 'v3', ProposalSource::User));
        $this->assertThrowsWiki('Страница в корзине', fn () => $this->proposals()->accept($proposal->fresh() ?? $proposal, $this->user('9')));
    }

    public function test_who_may_propose_by_default_and_with_a_contribution_access(): void
    {
        $page = $this->page($this->space(), 'Guide', 'v1');
        $access = $this->app->make(PageAccess::class);

        $this->assertTrue($access->canPropose($this->user('1'), $page));
        $this->assertFalse($access->canPropose(null, $page), 'anonymous callers do not propose');

        $this->app->forgetScopedInstances();
        $this->app->instance(WikiAccess::class, new class implements WikiAccess
        {
            public function canView(?Authenticatable $user, Space $space): bool
            {
                return true;
            }

            public function canEdit(?Authenticatable $user, Space|Page $target): bool
            {
                return false;
            }

            public function canAdminister(?Authenticatable $user, Space $space): bool
            {
                return false;
            }

            public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder
            {
                return $query;
            }
        });
        $this->assertTrue($this->app->make(PageAccess::class)->canPropose($this->user('1'), $page), 'without ContributionAccess: every signed-in viewer');

        $this->app->forgetScopedInstances();
        $this->app->instance(WikiAccess::class, new class implements ContributionAccess, WikiAccess
        {
            public function canView(?Authenticatable $user, Space $space): bool
            {
                return true;
            }

            public function canEdit(?Authenticatable $user, Space|Page $target): bool
            {
                return false;
            }

            public function canAdminister(?Authenticatable $user, Space $space): bool
            {
                return false;
            }

            public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder
            {
                return $query;
            }

            public function canPropose(?Authenticatable $user, Page $page): bool
            {
                return false;
            }

            public function canComment(?Authenticatable $user, Page $page): bool
            {
                return true;
            }
        });
        $this->assertFalse($this->app->make(PageAccess::class)->canPropose($this->user('1'), $page));
        $this->assertTrue($this->app->make(PageAccess::class)->canComment($this->user('1'), $page));
    }

    private function proposals(): ChangeProposals
    {
        return $this->app->make(ChangeProposals::class);
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }

    private function assertThrowsWiki(string $message, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected a refusal: '.$message);
        } catch (WikiException $e) {
            $this->assertSame($message, $e->translated());
        }
    }
}
