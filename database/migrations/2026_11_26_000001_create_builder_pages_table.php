<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 빌더 페이지 구성 — 페이지 키 + 상태(draft·published) 한 줄씩.
 *
 * 테이블명에 `g7_` 를 직접 붙이지 않는다 — 코어가 `DB_PREFIX` 로 이미 붙인다.
 * 인덱스명을 명시한다 — 자동 생성명은 prefix 가 섞여 길이·중복 문제가 난다.
 * 조회는 늘 `status` 조건을 건다(초안이 공개 경로로 새지 않게).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('builder_pages', function (Blueprint $table) {
            $table->id()->comment('고유 ID');
            $table->string('page_key', 40)->comment('페이지 키 (1b-1 은 home 만)');
            $table->string('status', 16)->comment('상태 draft|published');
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
