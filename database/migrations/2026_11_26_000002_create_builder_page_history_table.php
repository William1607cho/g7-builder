<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 빌더 게시 이력 — 새로 게시할 때 그 전 게시본을 한 줄 남긴다. 페이지마다 최근 10개만 둔다.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('builder_page_history', function (Blueprint $table) {
            $table->id()->comment('고유 ID');
            $table->string('page_key', 40)->comment('페이지 키');
            $table->unsignedInteger('revision')->comment('그 게시본의 게시 판 번호');
            $table->unsignedSmallInteger('schema_version')->comment('구성 스키마 판 번호');
            $table->longText('config')->comment('그 게시본의 구성 JSON');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('그 게시본의 수정자 회원 ID');
            $table->timestamp('published_at')->nullable()->comment('그 게시본이 게시된 시각');
            $table->timestamp('archived_at')->nullable()->comment('이력으로 옮긴 시각');

            $table->index(['page_key', 'id'], 'builder_page_history_key_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('builder_page_history', function (Blueprint $table) {
                $table->comment('빌더 게시 이력 (페이지마다 최근 10개)');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('builder_page_history');
    }
};
