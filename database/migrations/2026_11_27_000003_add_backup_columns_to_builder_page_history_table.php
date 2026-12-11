<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The kind of a history row and its preset id (an additive migration: columns only).
 *
 * - `kind`: `publish` (the previous published layout kept on publishing — every older row is this) / `preset_backup`
 *   (the automatic backup before a preset is applied)
 * - `preset`: for a backup before a preset, the id of the preset applied then; otherwise null
 *
 * `down` drops the columns only. When an uninstall with "delete data too" makes the core roll migrations back in
 * reverse order, these columns go first and the table-creating migration then drops the table. A missing table or
 * column is skipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('builder_page_history')) {
            return;
        }

        Schema::table('builder_page_history', function (Blueprint $table) {
            if (! Schema::hasColumn('builder_page_history', 'kind')) {
                $table->string('kind', 20)->default('publish')->comment('이력 종류(publish·preset_backup)');
            }

            if (! Schema::hasColumn('builder_page_history', 'preset')) {
                $table->string('preset', 32)->nullable()->comment('프리셋 적용 전 백업이면 적용한 프리셋 id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('builder_page_history')) {
            return;
        }

        foreach (['preset', 'kind'] as $column) {
            if (Schema::hasColumn('builder_page_history', $column)) {
                Schema::table('builder_page_history', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
