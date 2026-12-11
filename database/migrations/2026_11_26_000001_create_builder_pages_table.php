<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builder page layouts — one row per page key and state (draft, published).
 *
 * The table name has no `g7_` of its own: the core adds `DB_PREFIX`. The index is named, because a generated name would
 * hold the prefix too (too long, or the same twice). Every query filters by `status` (so a draft never reaches a public
 * path).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('builder_pages', function (Blueprint $table) {
            $table->id()->comment('고유 ID');
            $table->string('page_key', 40)->comment('페이지 키 (home, embed-<이름>, preset-<1~4>)');
            $table->string('status', 16)->comment('상태 draft|published, 템플릿 기록 meta, 프리셋 칸 preset, 판 번호 기억 revmark');
            $table->unsignedSmallInteger('schema_version')->comment('구성 스키마 판 번호');
            $table->unsignedInteger('revision')->default(0)->comment('게시 판 번호 (초안은 0)');
            $table->longText('config')->comment('정제된 구성 JSON');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('수정자 회원 ID (명령 실행은 null)');
            $table->timestamps();

            $table->unique(['page_key', 'status'], 'builder_pages_key_status_uq');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('builder_pages', function (Blueprint $table) {
                $table->comment('빌더 페이지 구성 (페이지 키·상태별 한 줄)');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('builder_pages');
    }
};
