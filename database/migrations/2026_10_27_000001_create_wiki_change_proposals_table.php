<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Suggested edits: from readers without the right to edit, from language
 * models and from a git import. The proposed body is stored whole, next to
 * the version it was written against, so it can be diffed and merged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_change_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->unsignedBigInteger('base_version_id')->nullable();
            $table->string('title');
            $table->longText('body');
            $table->string('source', 16);
            $table->text('rationale')->nullable();
            $table->json('links')->nullable();
            // Where an automated proposal came from: a file path and commit, a run id.
            $table->string('reference', 191)->nullable();
            $table->string('author_id', 64)->nullable();
            $table->string('status', 16)->default('open');
            $table->string('decided_by', 64)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedBigInteger('version_id')->nullable();
            $table->unsignedBigInteger('superseded_by')->nullable();
            $table->timestamps();

            $table->index(['page_id', 'status']);
            $table->index(['status', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_change_proposals');
    }
};
