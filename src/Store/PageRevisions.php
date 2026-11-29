<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;

/**
 * 게시 판 번호 — 페이지(키) 안에서 늘 커진다. 같은 (페이지 키, 판 번호)가 다른 게시 내용을 가리키지 않게 한다.
 *
 * 판 번호는 블록 데이터 캐시 범위와 화면 데이터 키에 들어간다. 그래서
 * - 다음 판 = (지금 게시본 · 이력 · 판 표식 줄 가운데 가장 큰 판) + 1
 * - 게시본을 지울 때 그 판 번호를 같은 표의 `status = revmark` 한 줄에 남긴다 — 이력에 들지 않은 게시본(첫 게시본 등)을
 *   지운 뒤 다시 게시해도 옛 번호를 다시 쓰지 않는다. 남은 번호보다 작은 판은 남기지 않는다(줄지 않는다).
 * - 표식 줄은 판 번호만 쓴다(config `{}`). 다른 조회는 늘 `draft`·`published`·`meta` 조건을 걸어 이 줄을 읽지 않는다.
 * - 묶음을 지우고 같은 이름으로 다시 만들면 표식 줄도 함께 지워진다 — 그 경로는 블록 데이터 세대 올리기가 맡는다.
 * - 날것 SQL·표 별칭 없음.
 */
final class PageRevisions
{
    public const STATUS_MARK = 'revmark';

    private const PAGES = 'builder_pages';

    public function next(string $pageKey): int
    {
        $published = (int) DB::table(self::PAGES)->where('page_key', $pageKey)->where('status', PageStore::STATUS_PUBLISHED)->max('revision');
        $mark = (int) DB::table(self::PAGES)->where('page_key', $pageKey)->where('status', self::STATUS_MARK)->max('revision');
        $history = (int) DB::table(PageHistory::TABLE)->where('page_key', $pageKey)->max('revision');

        return max($published, $mark, $history) + 1;
    }

    /**
     * 지울 게시본의 판 번호를 남긴다 — 부르는 쪽 트랜잭션 안에서, 게시본을 지우기 전에.
     */
    public function remember(string $pageKey, int $revision): void
    {
        if ($revision <= 0) {
            return;
        }

        $row = DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', self::STATUS_MARK)
            ->lockForUpdate()
            ->first(['id', 'revision']);
        $now = now();

        if ($row === null) {
            DB::table(self::PAGES)->insert([
                'page_key' => $pageKey,
                'status' => self::STATUS_MARK,
                'schema_version' => 1,
                'revision' => $revision,
                'config' => '{}',
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        if ((int) $row->revision < $revision) {
            DB::table(self::PAGES)
                ->where('id', $row->id)
                ->where('status', self::STATUS_MARK)
                ->update(['revision' => $revision, 'updated_at' => $now]);
        }
    }
}
