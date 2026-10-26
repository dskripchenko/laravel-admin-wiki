<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalStatus;
use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Testing\TestResponse;

final class ProposalPanelTest extends TestCase
{
    public function test_a_reader_suggests_an_edit(): void
    {
        $reader = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $page = $this->page($this->space(), 'Guide', "one\ntwo");

        $response = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=guide')->assertOk();
        $this->assertContains('propose', $this->actionNames($response));
        $this->assertNotContains('edit', $this->actionNames($response));

        $this->screen('proposeChange', [
            'page_id' => $page->id, 'current_version_id' => $page->current_version_id,
            'proposal_title' => 'Guide', 'proposal_body' => "one\nTWO",
            'proposal_rationale' => 'Typo', 'proposal_links' => ['https://example.com/spec'],
        ])->assertOk()->assertJsonPath('payload.refresh', true);

        $proposal = ChangeProposal::query()->firstOrFail();
        $this->assertSame(ProposalSource::User, $proposal->source);
        $this->assertSame((string) $reader->getAuthIdentifier(), $proposal->author_id);
        $this->assertSame(['https://example.com/spec'], $proposal->linkList());

        // A reader cannot decide.
        $this->screen('acceptProposal', ['page_id' => $page->id, 'proposal_id' => $proposal->id])->assertForbidden();
        $this->screen('rejectProposal', ['page_id' => $page->id, 'proposal_id' => $proposal->id])->assertForbidden();
        $this->assertSame(ProposalStatus::Open, $proposal->fresh()?->status);
    }

    public function test_an_editor_sees_the_proposals_with_their_diff_and_accepts_one(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $page = $this->page($this->space(), 'Guide', "one\ntwo");
        $proposal = $this->app->make(ChangeProposals::class)->propose($page, "one\nTWO", ProposalSource::Llm, rationale: 'Renamed upstream', links: ['https://example.com/changelog']);

        $response = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=guide')->assertOk();
        $state = $response->json('payload.state');
        $this->assertSame([$proposal->id], array_column($state['proposals'], 'id'));
        $this->assertSame('current', $state['proposals'][0]['applies']);
        $this->assertStringContainsString("-two\n+TWO", $state['proposals'][0]['unified']);
        $layout = (string) json_encode($response->json('payload.layout'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('Proposals (1)', $layout);
        $this->assertStringContainsString('> Renamed upstream', $layout);
        $this->assertStringContainsString('[https://example.com/changelog](https://example.com/changelog)', $layout);
        $names = $this->actionNames($response);
        $this->assertNotContains('propose', $names, 'editors edit directly');

        $this->screen('acceptProposal', ['page_id' => $page->id, 'proposal_id' => $proposal->id, 'decision_note' => 'ok'])
            ->assertOk()->assertJsonPath('payload.message', 'Proposal #'.$proposal->id.' accepted: version 2');
        $this->assertSame("one\nTWO", $page->fresh()?->body());
        $this->assertSame([], $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=guide')->json('payload.state.proposals'));
    }

    public function test_a_conflicting_proposal_is_refused_with_a_clear_error(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $page = $this->page($this->space(), 'Guide', "one\ntwo");
        $proposal = $this->app->make(ChangeProposals::class)->propose($page, "one\nproposed", ProposalSource::Git);
        $this->editor()->publish($page, "one\nedited");

        $this->assertSame('conflicts', $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=guide')->json('payload.state.proposals.0.applies'));
        $this->screen('acceptProposal', ['page_id' => $page->id, 'proposal_id' => $proposal->id])
            ->assertStatus(422)
            ->assertJsonPath('payload.message', 'Proposal #'.$proposal->id.' conflicts with the current version 2 (1 conflict(s)). Ask the author to update the proposal or carry the change over by hand');

        $this->screen('rejectProposal', ['page_id' => $page->id, 'proposal_id' => $proposal->id, 'decision_note' => 'outdated'])->assertOk();
        $this->assertSame(ProposalStatus::Rejected, $proposal->fresh()?->status);
    }

    /**
     * @return list<string>
     */
    private function actionNames(TestResponse $response): array
    {
        $names = [];
        $walk = static function (mixed $node) use (&$walk, &$names): void {
            if (! is_array($node)) {
                return;
            }
            if (($node['kind'] ?? null) === 'action' && is_string($node['name'] ?? null)) {
                $names[] = $node['name'];
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk($response->json('payload'));

        return $names;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function screen(string $method, array $payload): TestResponse
    {
        return $this->postJson('/api/admin/wiki-page/runMethod', ['method' => $method, 'payload' => $payload]);
    }
}
