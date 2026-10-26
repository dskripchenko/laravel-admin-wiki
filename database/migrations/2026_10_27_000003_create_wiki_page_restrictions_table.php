<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Page restrictions: who may view (inherited by descendants) and who may
 * edit a page, as subjects `user:<id>` and `group:<name>`. A page without
 * rows of a type is not restricted for it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_page_restrictions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->string('type', 8);
            $table->string('subject', 191);
            $table->timestamp('created_at')->nullable();

            $table->unique(['page_id', 'type', 'subject']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_page_restrictions');
    }
};
