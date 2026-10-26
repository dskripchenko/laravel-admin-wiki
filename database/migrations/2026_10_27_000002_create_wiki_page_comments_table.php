<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Inline comments. A thread is its first comment (parent_id null) with the
 * anchor — a quote of the page's Markdown with a little context on each
 * side and its offset in code points, as in a W3C Web Annotation
 * TextQuoteSelector — and replies pointing at it. version_id is the version
 * the anchor was last checked against; an orphaned thread keeps the quote
 * and context it was last found with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_page_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->unsignedBigInteger('version_id')->nullable();
            $table->string('author_id', 64)->nullable();
            $table->text('body');
            $table->text('quote')->nullable();
            $table->string('prefix', 255)->nullable();
            $table->string('suffix', 255)->nullable();
            $table->unsignedInteger('offset_start')->nullable();
            $table->unsignedInteger('offset_end')->nullable();
            // Thread roots only: anchored, orphaned or page (no quote).
            $table->string('anchor_status', 16)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolved_by', 64)->nullable();
            $table->timestamps();

            $table->index(['page_id', 'parent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_page_comments');
    }
};
