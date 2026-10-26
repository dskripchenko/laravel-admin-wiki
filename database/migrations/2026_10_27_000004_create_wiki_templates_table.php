<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Page templates: global (space_id null) or of one space. The title and the
 * body carry {{ placeholders }} filled when a page is created from them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('space_id')->nullable()->constrained('wiki_spaces')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('kind', 16)->default('markdown');
            $table->string('title')->default('{{title}}');
            $table->longText('body');
            $table->string('created_by', 64)->nullable();
            $table->timestamps();

            $table->index(['space_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_templates');
    }
};
