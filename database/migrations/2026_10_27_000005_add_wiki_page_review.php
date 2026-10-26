<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Review and freshness.
 *
 * A space may require review: an edit of a published page then becomes a
 * pending version (pages.pending_version_id) while the published one stays
 * current, until the reviewers approve it. pages.status is the projection
 * of that process: draft, in_review, published, outdated. A space's
 * freshness_days marks published pages outdated when nobody published or
 * confirmed them for that long (pages.verified_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wiki_spaces', function (Blueprint $table): void {
            $table->boolean('review_required')->default(false);
            $table->string('review_rule', 8)->default('all');
            $table->unsignedInteger('freshness_days')->nullable();
        });

        Schema::table('wiki_pages', function (Blueprint $table): void {
            $table->string('status', 16)->default('published');
            $table->unsignedBigInteger('pending_version_id')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->index(['status', 'verified_at']);
        });

        Schema::create('wiki_page_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->unsignedBigInteger('version_id');
            $table->string('status', 24)->default('open');
            $table->string('rule', 8)->default('all');
            $table->string('requested_by', 64)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['page_id', 'status']);
        });

        Schema::create('wiki_page_review_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained('wiki_page_reviews')->cascadeOnDelete();
            $table->string('reviewer_id', 64);
            $table->string('decision', 24)->default('pending');
            $table->string('note', 1000)->nullable();
            $table->timestamp('decided_at')->nullable();

            $table->unique(['review_id', 'reviewer_id']);
            $table->index('reviewer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_page_review_votes');
        Schema::dropIfExists('wiki_page_reviews');
        Schema::table('wiki_pages', function (Blueprint $table): void {
            $table->dropIndex(['status', 'verified_at']);
            $table->dropColumn(['status', 'pending_version_id', 'verified_at']);
        });
        Schema::table('wiki_spaces', function (Blueprint $table): void {
            $table->dropColumn(['review_required', 'review_rule', 'freshness_days']);
        });
    }
};
