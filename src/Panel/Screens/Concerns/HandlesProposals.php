<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns;

use Dskripchenko\LaravelAdmin\Action\ModalAction;
use Dskripchenko\LaravelAdmin\Contracts\Renderable;
use Dskripchenko\LaravelAdmin\Field\Code;
use Dskripchenko\LaravelAdmin\Field\Input;
use Dskripchenko\LaravelAdmin\Field\Markdown as MarkdownField;
use Dskripchenko\LaravelAdmin\Field\Select;
use Dskripchenko\LaravelAdmin\Field\TagsInput;
use Dskripchenko\LaravelAdmin\Field\Textarea;
use Dskripchenko\LaravelAdmin\Layout\Layout;
use Dskripchenko\LaravelAdmin\Resource\ActionFailedException;
use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Change proposals on the page screen: "Suggest an edit" for readers who
 * may not edit, the open proposals with their diffs, accept and reject for
 * editors.
 */
trait HandlesProposals
{
    /** @var list<ChangeProposal>|null */
    private ?array $openProposals = null;

    /**
     * @return list<ChangeProposal>
     */
    protected function openProposals(Page $page): array
    {
        return $this->openProposals ??= app(ChangeProposals::class)->open($page);
    }

    /**
     * @return list<array{id: int, source: string, title: string, author: string|null, created_at: string|null, rationale: string|null, links: list<string>, reference: string|null, base_version: int|null, applies: string, added: int, removed: int, unified: string}>
     */
    protected function proposalState(Page $page): array
    {
        $service = app(ChangeProposals::class);
        $names = $this->proposalAuthors($page);
        $rows = [];
        foreach ($this->openProposals($page) as $proposal) {
            $proposal->setRelation('page', $page);
            $diff = $service->diff($proposal);
            $preview = $service->preview($proposal);
            $rows[] = [
                'id' => $proposal->id,
                'source' => $proposal->source->value,
                'title' => $proposal->title,
                'author' => $proposal->author_id === null ? null : ($names[$proposal->author_id] ?? $proposal->author_id),
                'created_at' => self::datetime($proposal->created_at),
                'rationale' => $proposal->rationale,
                'links' => $proposal->linkList(),
                'reference' => $proposal->reference,
                'base_version' => $proposal->baseVersion?->number,
                'applies' => $preview === null ? 'current' : ($preview->isClean() ? 'merges' : 'conflicts'),
                'added' => $diff->added,
                'removed' => $diff->removed,
                'unified' => $diff->unified('v'.($proposal->baseVersion->number ?? 0), '#'.$proposal->id),
            ];
        }

        return $rows;
    }

    /**
     * The "Proposals" tab: one accordion section per open proposal.
     *
     * @return list<Renderable>
     */
    protected function proposalsTab(Page $page): array
    {
        $rows = $this->proposalState($page);
        if ($rows === []) {
            return [Layout::markdown(__('Открытых предложений нет.'))];
        }
        $sources = ProposalSource::labels();
        $accordion = Layout::accordion();
        foreach ($rows as $row) {
            $title = '#'.$row['id'].' · '.__($sources[$row['source']] ?? $row['source'])
                .($row['author'] !== null ? ' · '.$row['author'] : '')
                .' · '.substr((string) $row['created_at'], 0, 16);
            $children = [Layout::markdown($this->proposalSummary($page, $row))];
            if ($row['unified'] !== '') {
                $children[] = Layout::code($row['unified'], 'diff')->maxHeight('50vh');
            }
            $accordion->section($title, $children);
        }

        return [$accordion->multi()];
    }

    /**
     * @return list<\Dskripchenko\LaravelAdmin\Action\Action>
     */
    protected function proposeAction(Page $page, bool $canEdit): array
    {
        $body = $page->kind === PageKind::OpenApi
            ? Code::make('proposal_body')->title(__('Спецификация (YAML или JSON)'))->language('yaml')->height(420)->default($page->body())
            : MarkdownField::make('proposal_body')->title(__('Текст'))->height('420px')->default($page->body());

        return [
            ModalAction::make(__('Предложить правку'))->withName('propose')->method('proposeChange')->icon('git-pull-request')
                ->canSee(! $canEdit && $this->pageAccess()->canPropose($this->user(), $page))
                ->modalSize('xl')->fields([
                    Input::make('proposal_title')->title(__('Заголовок'))->default($page->title)->required(),
                    $body,
                    Textarea::make('proposal_rationale')->title(__('Почему это нужно изменить')),
                    TagsInput::make('proposal_links')->title(__('Ссылки на источники')),
                ]),
        ];
    }

    /**
     * Accept and reject, for the "More" menu.
     *
     * @return list<\Dskripchenko\LaravelAdmin\Action\Action>
     */
    protected function decideProposalActions(Page $page, bool $canEdit): array
    {
        $options = [];
        $sources = ProposalSource::labels();
        $names = $this->proposalAuthors($page);
        foreach ($this->openProposals($page) as $proposal) {
            $author = $proposal->author_id === null ? '' : ' · '.($names[$proposal->author_id] ?? $proposal->author_id);
            $options[$proposal->id] = '#'.$proposal->id.' · '.__($sources[$proposal->source->value] ?? $proposal->source->value).$author;
        }
        $visible = $canEdit && $options !== [];

        return [
            ModalAction::make(__('Принять предложение'))->withName('accept_proposal')->method('acceptProposal')
                ->permission(Permissions::EDIT)->canSee($visible)->fields([
                    Select::make('proposal_id')->title(__('Предложение'))->options($options)->required(),
                    Input::make('decision_note')->title(__('Комментарий')),
                ]),
            ModalAction::make(__('Отклонить предложение'))->withName('reject_proposal')->method('rejectProposal')
                ->permission(Permissions::EDIT)->canSee($visible)->fields([
                    Select::make('proposal_id')->title(__('Предложение'))->options($options)->required(),
                    Input::make('decision_note')->title(__('Причина')),
                ]),
        ];
    }

    /**
     * Proposes a change of the page to its editors.
     *
     * @input integer $page_id The page.
     * @input string $proposal_body The proposed text of the page.
     * @input string ?$proposal_title The proposed title.
     * @input string ?$proposal_rationale Why the change is proposed.
     * @input array ?$proposal_links Links the proposal rests on; a single string with commas is taken as well.
     * @input integer ?$current_version_id The version the proposal is based on.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function proposeChange(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->user();
        if ($user === null || ! $this->pageAccess()->canPropose($user, $page)) {
            throw new HttpException(403, (string) __('Нет права предлагать правки этой страницы'));
        }
        $links = $state['proposal_links'] ?? [];
        if (is_string($links)) {
            $links = explode(',', $links);
        }
        $proposal = $this->attempt(fn () => app(ChangeProposals::class)->propose(
            $page,
            Cast::string($state['proposal_body'] ?? ''),
            ProposalSource::User,
            $user,
            Cast::string($state['proposal_rationale'] ?? ''),
            is_array($links) ? $links : [],
            Cast::nullableInt($state['current_version_id'] ?? null),
            Cast::string($state['proposal_title'] ?? '') === '' ? null : Cast::string($state['proposal_title']),
        ));

        return ['message' => __('Предложение #:id отправлено редакторам страницы', ['id' => $proposal->id]), 'refresh' => true];
    }

    /**
     * Accepts a proposal: its text becomes a new version of the page.
     *
     * @input integer $page_id The page.
     * @input integer $proposal_id The proposal.
     * @input string ?$decision_note The note of the decision.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function acceptProposal(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $proposal = $this->proposalOf($page, $state);
        $result = $this->attempt(fn () => app(ChangeProposals::class)->accept($proposal, $user, Cast::string($state['decision_note'] ?? '')));

        $message = $result->created
            ? __('Предложение #:id принято: версия :number', ['id' => $proposal->id, 'number' => $result->version->number])
            : __('Предложение #:id принято: страница уже содержала этот текст', ['id' => $proposal->id]);

        return ['message' => $message, 'refresh' => true, 'version' => $result->version->number, 'merged' => $result->merged];
    }

    /**
     * Rejects a proposal.
     *
     * @input integer $page_id The page.
     * @input integer $proposal_id The proposal.
     * @input string ?$decision_note Why.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function rejectProposal(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $proposal = $this->proposalOf($page, $state);
        $this->attempt(fn () => app(ChangeProposals::class)->reject($proposal, $user, Cast::string($state['decision_note'] ?? '')));

        return ['message' => __('Предложение #:id отклонено', ['id' => $proposal->id]), 'refresh' => true];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function proposalOf(Page $page, array $state): ChangeProposal
    {
        $id = Cast::nullableInt($state['proposal_id'] ?? null);
        $proposal = $id === null ? null : ChangeProposal::query()->where('page_id', $page->id)->find($id);
        if ($proposal === null) {
            throw new ActionFailedException(__('Предложение не найдено'));
        }
        $proposal->setRelation('page', $page);

        return $proposal;
    }

    /**
     * @param  array{id: int, source: string, title: string, author: string|null, created_at: string|null, rationale: string|null, links: list<string>, reference: string|null, base_version: int|null, applies: string, added: int, removed: int, unified: string}  $row
     */
    private function proposalSummary(Page $page, array $row): string
    {
        $lines = [];
        if ($row['title'] !== $page->title) {
            $lines[] = '**'.__('Заголовок').':** '.Markdown::escape($row['title']);
        }
        $rationale = trim((string) $row['rationale']);
        if ($rationale !== '') {
            $lines[] = '**'.__('Обоснование').':**';
            foreach (preg_split('/\R/u', $rationale) ?: [] as $line) {
                $lines[] = '> '.$line;
            }
            $lines[] = '';
        }
        if ($row['links'] !== []) {
            $lines[] = '**'.__('Ссылки').':**';
            foreach ($row['links'] as $link) {
                $lines[] = '- '.(preg_match('#^https?://#i', $link) === 1 ? Markdown::link($link, $link) : Markdown::escape($link));
            }
            $lines[] = '';
        }
        if ($row['reference'] !== null && $row['reference'] !== '') {
            $lines[] = '**'.__('Источник').':** `'.str_replace('`', "'", $row['reference']).'`';
        }
        $current = $page->currentVersion->number ?? 0;
        $lines[] = '*'.match ($row['applies']) {
            'current' => __('Написано для текущей версии v:number.', ['number' => $current]),
            'merges' => __('Написано для версии v:base, текущая — v:number: правки объединятся без конфликтов.', ['base' => (int) $row['base_version'], 'number' => $current]),
            default => __('Написано для версии v:base, текущая — v:number: правки конфликтуют, принять его нельзя.', ['base' => (int) $row['base_version'], 'number' => $current]),
        }.'* +'.$row['added'].' −'.$row['removed'];

        return implode("\n", $lines);
    }

    /**
     * @return array<string, string>
     */
    private function proposalAuthors(Page $page): array
    {
        $ids = [];
        foreach ($this->openProposals($page) as $proposal) {
            if ($proposal->author_id !== null) {
                $ids[] = $proposal->author_id;
            }
        }

        return $ids === [] ? [] : app(UserDirectory::class)->names($ids);
    }
}
