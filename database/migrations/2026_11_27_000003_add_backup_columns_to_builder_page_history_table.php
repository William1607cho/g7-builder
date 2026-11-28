<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 1d-2(명령서 4-6) — 이력 한 줄의 종류와 프리셋 id(추가형 마이그레이션: 칸만 더한다).
 *
 * - `kind`: `publish`(게시할 때 남긴 그 전 게시본 — 기존 줄은 모두 이것) / `preset_backup`(프리셋 적용 전 자동 백업)
 * - `preset`: 프리셋 적용 전 백업이면 그때 적용한 프리셋 id, 아니면 null
 *
 * 되돌리기(`down`)는 칸만 지운다. 「데이터도 함께 삭제」 제거에서 코어가 마이그레이션을 역순으로 되돌리면
 * 이 칸이 먼저 지워지고, 그다음 표 생성 마이그레이션이 표를 지운다. 표나 칸이 없으면 건너뛴다.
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
