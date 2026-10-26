<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * User ids are strings: the host may key users by integers or UUIDs, and the
 * pack never joins its tables to the user table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_spaces', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('name');
            $table->string('type', 16)->default('team');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('home_page_id')->nullable();
            $table->string('owner_id', 64)->nullable()->index();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('wiki_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('space_id')->constrained('wiki_spaces')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->unsignedInteger('position')->default(0);
            $table->string('kind', 16)->default('markdown');
            $table->string('title');
            $table->string('slug', 191);
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->string('updated_by', 64)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->string('trash_batch', 36)->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            // Trashed pages keep their slug, so a restore never collides.
            $table->unique(['space_id', 'slug']);
            $table->index(['space_id', 'parent_id', 'position']);
        });

        Schema::create('wiki_page_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->longText('body');
            $table->string('hash', 64);
            $table->string('author_id', 64)->nullable();
            $table->string('message', 500)->default('');
            $table->timestamp('created_at')->nullable();

            $table->unique(['page_id', 'number']);
        });

        Schema::create('wiki_page_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->string('user_id', 64);
            $table->unsignedBigInteger('base_version_id')->nullable();
            $table->string('title');
            $table->longText('body');
            $table->timestamps();

            $table->unique(['page_id', 'user_id']);
        });

        Schema::create('wiki_page_labels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->string('label', 64)->index();

            $table->unique(['page_id', 'label']);
        });

        Schema::create('wiki_favourites', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 64);
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'page_id']);
        });

        Schema::create('wiki_watches', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 64);
            $table->string('target_type', 16);
            $table->unsignedBigInteger('target_id');
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'target_type', 'target_id']);
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('wiki_page_views', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 64);
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->timestamp('viewed_at');

            $table->unique(['user_id', 'page_id']);
            $table->index(['user_id', 'viewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_page_views');
        Schema::dropIfExists('wiki_watches');
        Schema::dropIfExists('wiki_favourites');
        Schema::dropIfExists('wiki_page_labels');
        Schema::dropIfExists('wiki_page_drafts');
        Schema::dropIfExists('wiki_page_versions');
        Schema::dropIfExists('wiki_pages');
        Schema::dropIfExists('wiki_spaces');
    }
};
