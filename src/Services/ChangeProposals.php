<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Content\ContentValidator;
use Dskripchenko\LaravelAdminWiki\Diff\Differ;
use Dskripchenko\LaravelAdminWiki\Diff\DiffResult;
use Dskripchenko\LaravelAdminWiki\Diff\MergeResult;
use Dskripchenko\LaravelAdminWiki\Diff\ThreeWayMerge;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalStatus;
use Dskripchenko\LaravelAdminWiki\Events\ChangeProposalAccepted;
use Dskripchenko\LaravelAdminWiki\Events\ChangeProposalRejected;
use Dskripchenko\LaravelAdminWiki\Events\ChangeProposalSubmitted;
use Dskripchenko\LaravelAdminWiki\Exceptions\EditConflict;
use Dskripchenko\LaravelAdminWiki\Exceptions\ProposalConflict;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Change proposals: one mechanism for edits suggested by readers without
 * the right to edit, by language models and by a git import.
 *
 * A proposal holds a whole new body written against a version. Accepting
 * it publishes that body as the accepting user, merged three-way with the
 * current version when the page moved on since; a conflicting merge is
 * refused and the proposal stays open.
 *
 * The service does not check access: the caller (the panel, an API, a job)
 * decides who may propose and who may decide.
 */
class ChangeProposals
{
    public const MAX_LINKS = 20;

    public const MAX_RATIONALE = 10000;

    public function __construct(
        private readonly PageEditor $editor,
        private readonly ContentValidator $validator,
        private readonly Differ $differ,
        private readonly ThreeWayMerge $merger,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Records a proposal. It replaces the open proposals of the same page,
     * source and author — a repeated import or a corrected suggestion does
     * not pile up.
     *
     * @param  iterable<mixed>  $links  URLs or references backing the change
     * @param  int|null  $baseVersionId  the version the body was written against; null: the current one
     * @param  string|null  $title  a new title; null keeps the base version's
     * @param  string|null  $reference  where an automated proposal came from (a file path and commit, a run id)
     *
     * @throws WikiException
     */
    public function propose(
        Page $page,
        string $body,
        ProposalSource $source,
        ?Authenticatable $author = null,
        string $rationale = '',
        iterable $links = [],
        ?int $baseVersionId = null,
        ?string $title = null,
        ?string $reference = null,
    ): ChangeProposal {
        if ($page->trashed()) {
            throw new WikiException('Страница в корзине');
        }
        $this->validator->validate($page->kind, $body);
        $baseId = $baseVersionId ?? $page->current_version_id;
        $base = $baseId === null ? null : PageVersion::query()->where('page_id', $page->id)->find($baseId);
        if ($baseId !== null && $base === null) {
            throw new WikiException('Базовая версия не найдена');
        }
        $title = PageEditor::title($title ?? $base->title ?? $page->title);
        if ($base !== null && $base->body === $body && $base->title === $title) {
            throw new WikiException('Предложение ничего не меняет');
        }
        $rationale = trim($rationale);
        if (mb_strlen($rationale) > self::MAX_RATIONALE) {
            throw new WikiException('Обоснование длиннее :max символов', ['max' => self::MAX_RATIONALE]);
        }
        $authorId = UserKey::of($author);

        return DB::transaction(function () use ($page, $body, $source, $authorId, $rationale, $links, $base, $title, $reference): ChangeProposal {
            $proposal = ChangeProposal::query()->create([
                'page_id' => $page->id,
                'base_version_id' => $base?->id,
                'title' => $title,
                'body' => $body,
                'source' => $source,
                'rationale' => $rationale === '' ? null : $rationale,
                'links' => self::normalizeLinks($links),
                'reference' => $reference === null || trim($reference) === '' ? null : mb_substr(trim($reference), 0, 191),
                'author_id' => $authorId,
                'status' => ProposalStatus::Open,
            ]);
            $proposal->setRelation('page', $page);

            $replaced = ChangeProposal::query()
                ->where('page_id', $page->id)
                ->where('status', ProposalStatus::Open->value)
                ->where('source', $source->value)
                ->when($authorId === null, static fn ($q) => $q->whereNull('author_id'), static fn ($q) => $q->where('author_id', $authorId))
                ->whereKeyNot($proposal->id);
            $supersededIds = Cast::ints($replaced->pluck('id'));
            if ($supersededIds !== []) {
                ChangeProposal::query()->whereIn('id', $supersededIds)->update([
                    'status' => ProposalStatus::Superseded->value,
                    'superseded_by' => $proposal->id,
                    'updated_at' => now(),
                ]);
            }

            $this->events->dispatch(new ChangeProposalSubmitted($proposal, $supersededIds));

            return $proposal;
        });
    }

    /**
     * Publishes the proposal as the user. The version message names the
     * proposal and its source.
     *
     * @throws ProposalConflict when the page changed and the merge conflicts
     * @throws WikiException when the proposal is closed or the page is in the trash
     */
    public function accept(ChangeProposal $proposal, Authenticatable $user, string $note = ''): PublishResult
    {
        $this->assertOpen($proposal);
        $page = $proposal->page;
        $message = (string) __('Принято предложение #:id (источник: :source)', ['id' => $proposal->id, 'source' => $proposal->source->value]);
        $why = self::firstLine((string) $proposal->rationale);
        if ($why !== '') {
            $message .= ': '.$why;
        }

        return DB::transaction(function () use ($proposal, $page, $user, $note, $message): PublishResult {
            // Re-read under a lock: two editors deciding at once must not
            // both publish it.
            $locked = ChangeProposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($locked);

            try {
                $result = $this->editor->publish($page, $proposal->body, $proposal->title, $proposal->base_version_id, $user, $message, keepDraft: true);
            } catch (EditConflict $e) {
                throw new ProposalConflict($proposal, $e);
            }

            $this->close($proposal, ProposalStatus::Accepted, $user, $note, $result->version->id);
            $this->events->dispatch(new ChangeProposalAccepted($proposal, $result->version, UserKey::of($user)));

            return $result;
        });
    }

    /**
     * @throws WikiException when the proposal is closed
     */
    public function reject(ChangeProposal $proposal, Authenticatable $user, string $note = ''): ChangeProposal
    {
        return DB::transaction(function () use ($proposal, $user, $note): ChangeProposal {
            $locked = ChangeProposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($locked);
            $this->close($proposal, ProposalStatus::Rejected, $user, $note, null);
            $this->events->dispatch(new ChangeProposalRejected($proposal, UserKey::of($user)));

            return $proposal;
        });
    }

    /**
     * What the proposal changes, against the version it was written for.
     */
    public function diff(ChangeProposal $proposal): DiffResult
    {
        return $this->differ->diff($proposal->baseVersion->body ?? '', $proposal->body);
    }

    /**
     * How the proposal would merge into the current version: null when it
     * was written against the current version (it applies as is).
     */
    public function preview(ChangeProposal $proposal): ?MergeResult
    {
        $page = $proposal->page;
        $current = $page->current_version_id === null ? null : PageVersion::query()->find($page->current_version_id);
        $base = $proposal->baseVersion;
        if ($current === null || $base === null || $base->id === $current->id) {
            return null;
        }

        return $this->merger->merge($base->body, $proposal->body, $current->body);
    }

    /**
     * Open proposals of the page, oldest first.
     *
     * @return list<ChangeProposal>
     */
    public function open(Page $page): array
    {
        return array_values(ChangeProposal::query()->with('baseVersion')
            ->where('page_id', $page->id)->where('status', ProposalStatus::Open->value)
            ->orderBy('id')->get()->all());
    }

    /**
     * The latest closed proposals of the page, newest first.
     *
     * @return list<ChangeProposal>
     */
    public function closed(Page $page, int $limit = 20): array
    {
        return array_values(ChangeProposal::query()
            ->where('page_id', $page->id)->where('status', '!=', ProposalStatus::Open->value)
            ->orderByDesc('updated_at')->orderByDesc('id')->limit($limit)->get()->all());
    }

    /**
     * Trimmed, non-empty, unique, at most MAX_LINKS of at most 2000
     * characters each.
     *
     * @param  iterable<mixed>  $links
     * @return list<string>
     */
    public static function normalizeLinks(iterable $links): array
    {
        $out = [];
        foreach ($links as $link) {
            if (! is_string($link)) {
                continue;
            }
            $link = trim((string) preg_replace('/\s+/u', ' ', $link));
            if ($link !== '' && mb_strlen($link) <= 2000) {
                $out[$link] = $link;
            }
            if (count($out) >= self::MAX_LINKS) {
                break;
            }
        }

        return array_values($out);
    }

    private function assertOpen(ChangeProposal $proposal): void
    {
        if (! $proposal->isOpen()) {
            throw new WikiException('Предложение #:id уже рассмотрено', ['id' => $proposal->id]);
        }
    }

    private function close(ChangeProposal $proposal, ProposalStatus $status, Authenticatable $user, string $note, ?int $versionId): void
    {
        $note = mb_substr(trim($note), 0, 500);
        $proposal->forceFill([
            'status' => $status,
            'decided_by' => UserKey::of($user),
            'decided_at' => now(),
            'decision_note' => $note === '' ? null : $note,
            'version_id' => $versionId,
        ])->save();
    }

    private static function firstLine(string $text): string
    {
        $line = trim(strtok(trim($text), "\n") ?: '');

        return mb_strlen($line) > 200 ? mb_substr($line, 0, 199).'…' : $line;
    }
}
