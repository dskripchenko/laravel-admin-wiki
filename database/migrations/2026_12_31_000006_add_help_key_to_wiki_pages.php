<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The key of the screen a page is the help of (`r/clients`, `screens/…`,
 * `settings/…`, `dashboard`). One key per page and one page per key. Trashed
 * pages keep their key, as they keep their slug, so a restore never collides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wiki_pages', function (Blueprint $table): void {
            $table->string('help_key', 80)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('wiki_pages', function (Blueprint $table): void {
            $table->dropUnique(['help_key']);
            $table->dropColumn('help_key');
        });
    }
};
