<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A suggested new body (and title) of a page, written against a version.
 *
 * @property int $id
 * @property int $page_id
 * @property int|null $base_version_id
 * @property string $title
 * @property string $body
 * @property ProposalSource $source
 * @property string|null $rationale
 * @property list<string>|null $links
 * @property string|null $reference
 * @property string|null $author_id
 * @property ProposalStatus $status
 * @property string|null $decided_by
 * @property CarbonInterface|null $decided_at
 * @property string|null $decision_note
 * @property int|null $version_id
 * @property int|null $superseded_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Page $page
 * @property-read PageVersion|null $baseVersion
 */
class ChangeProposal extends Model
{
    protected $table = 'wiki_change_proposals';

    protected $guarded = ['id'];

    protected $casts = [
        'page_id' => 'integer',
        'base_version_id' => 'integer',
        'version_id' => 'integer',
        'superseded_by' => 'integer',
        'source' => ProposalSource::class,
        'status' => ProposalStatus::class,
        'links' => 'array',
        'decided_at' => 'datetime',
    ];

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id')->withTrashed();
    }

    /** @return BelongsTo<PageVersion, $this> */
    public function baseVersion(): BelongsTo
    {
        return $this->belongsTo(PageVersion::class, 'base_version_id');
    }

    public function isOpen(): bool
    {
        return $this->status === ProposalStatus::Open;
    }

    /**
     * @return list<string>
     */
    public function linkList(): array
    {
        $links = $this->links;

        return is_array($links) ? array_values(array_filter($links, 'is_string')) : [];
    }
}
