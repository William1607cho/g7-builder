<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Support\PageKeys;

/**
 * 블록 묶음(`embed-<이름>`) 기록 — 새 표 없이 `builder_pages` 에 `status = meta` 한 줄로 둔다(2a, 설계 D-06).
 *
 * - 묶음이 「있다」 = 그 키의 `meta` 줄이 있다. 초안·게시본·이력은 지금까지처럼 같은 키의 `draft`·`published` 줄과 이력 표.
 * - `meta` 줄의 `config` 는 `{"label": 표시 이름}` 뿐이다. 판 번호는 0, 스키마 판은 1.
 * - 홈에는 `meta` 줄이 없다(홈은 늘 있다 — 표시 이름은 관리자 언어 파일).
 * - 다른 조회({@see PageStore})는 늘 `draft`·`published` 조건을 걸어 이 줄을 읽지 않는다.
 * - 묶음 이름(키)은 바꾸지 않는다 — 바꾸는 메서드를 두지 않는다(페이지 버전 이력 속 옛 본문의 코드를 지키려고).
 * - 날것 SQL·표 별칭 없음(정본 3장 U).
 */
final class BundleStore
{
    public const STATUS_META = 'meta';

    /** 묶음 수 상한(서버 검사) */
    public const MAX_BUNDLES = 50;

    public const META_SCHEMA = 1;

    private const PAGES = 'builder_pages';

    public function exists(string $pageKey): bool
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return false;
        }

        return DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', self::STATUS_META)
            ->first(['id']) !== null;
    }

    public function count(): int
    {
        return DB::table(self::PAGES)->where('status', self::STATUS_META)->count();
    }

    /**
     * 묶음을 만든다(한 트랜잭션: 상한 확인 → 넣기).
     *
     * @return string `created` / `exists`(같은 이름이 있음) / `limit`(상한) / `invalid`(형식이 틀린 키)
     */
    public function create(string $pageKey, string $label, ?int $userId): string
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return 'invalid';
        }

        return DB::transaction(function () use ($pageKey, $label, $userId): string {
            $rows = DB::table(self::PAGES)
                ->where('status', self::STATUS_META)
                ->lockForUpdate()
                ->get(['page_key']);
            $keys = [];

            foreach ($rows as $row) {
                $keys[] = (string) $row->page_key;
            }

            if (in_array($pageKey, $keys, true)) {
                return 'exists';
            }

            if (count($keys) >= self::MAX_BUNDLES) {
                return 'limit';
            }

            // 같은 키로 남은 줄(지우기와 겹친 쓰기가 남긴 초안·게시본·이력)은 새 묶음에 이어지지 않게 먼저 지운다 —
            // 새 묶음은 늘 빈 상태에서 시작한다(옛 게시본이 다시 나오지 않게).
            DB::table(PageHistory::TABLE)->where('page_key', $pageKey)->delete();
            DB::table(self::PAGES)->where('page_key', $pageKey)->delete();

            $now = now();
            DB::table(self::PAGES)->insert([
                'page_key' => $pageKey,
                'status' => self::STATUS_META,
                'schema_version' => self::META_SCHEMA,
                'revision' => 0,
                'config' => self::encodeLabel($label),
                'updated_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return 'created';
        });
    }

    /** 표시 이름(묶음이 없으면 null) */
    public function label(string $pageKey): ?string
    {
        $row = DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', self::STATUS_META)
            ->first(['config']);

        return $row === null ? null : self::decodeLabel($row->config);
    }

    /**
     * 표시 이름만 바꾼다(키는 그대로).
     *
     * @return bool 묶음이 있어 바꿨는가
     */
    public function setLabel(string $pageKey, string $label, ?int $userId): bool
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return false;
        }

        return DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', self::STATUS_META)
            ->update(['config' => self::encodeLabel($label), 'updated_by' => $userId, 'updated_at' => now()]) > 0;
    }

    /**
     * 목록 — 홈(맨 위) + 묶음(키 순). 게시 여부·마지막 게시 시각·판 번호는 `published` 줄에서.
     *
     * @return list<array{key: string, name: string|null, label: string|null, home: bool, published: bool, published_at: string|null, revision: int}>
     */
    public function all(): array
    {
        $rows = DB::table(self::PAGES)
            ->whereIn('status', [self::STATUS_META, PageStore::STATUS_PUBLISHED])
            ->get(['page_key', 'status', 'config', 'revision', 'updated_at']);
        $labels = [];
        $published = [];

        foreach ($rows as $row) {
            $key = (string) $row->page_key;

            if ($row->status === self::STATUS_META && PageKeys::isEmbed($key)) {
                $labels[$key] = self::decodeLabel($row->config);
            } elseif ($row->status === PageStore::STATUS_PUBLISHED) {
                $published[$key] = ['at' => $row->updated_at !== null ? (string) $row->updated_at : null, 'revision' => (int) $row->revision];
            }
        }

        ksort($labels, SORT_STRING);
        $out = [self::entry(PageKeys::HOME, null, $published[PageKeys::HOME] ?? null)];

        foreach ($labels as $key => $label) {
            $out[] = self::entry($key, $label, $published[$key] ?? null);
        }

        return $out;
    }

    /**
     * 묶음을 지운다 — 그 키의 기록·초안·게시본과 이력을 한 트랜잭션으로. 홈과 형식이 틀린 키는 지우지 않는다.
     *
     * @return array{pages: int, history: int}|null 지운 줄 수(묶음이 없거나 지울 수 없는 키면 null)
     */
    public function delete(string $pageKey): ?array
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return null;
        }

        return DB::transaction(function () use ($pageKey): ?array {
            $meta = DB::table(self::PAGES)
                ->where('page_key', $pageKey)
                ->where('status', self::STATUS_META)
                ->lockForUpdate()
                ->first(['id']);

            if ($meta === null) {
                return null;
            }

            $history = DB::table(PageHistory::TABLE)->where('page_key', $pageKey)->delete();
            $pages = DB::table(self::PAGES)->where('page_key', $pageKey)->delete();

            return ['pages' => $pages, 'history' => $history];
        });
    }

    /**
     * @param  array{at: string|null, revision: int}|null  $published
     * @return array{key: string, name: string|null, label: string|null, home: bool, published: bool, published_at: string|null, revision: int}
     */
    private static function entry(string $key, ?string $label, ?array $published): array
    {
        return [
            'key' => $key,
            'name' => PageKeys::name($key),
            'label' => $label,
            'home' => PageKeys::isHome($key),
            'published' => $published !== null,
            'published_at' => $published['at'] ?? null,
            'revision' => $published['revision'] ?? 0,
        ];
    }

    private static function encodeLabel(string $label): string
    {
        return json_encode(['label' => $label], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function decodeLabel(mixed $raw): string
    {
        $doc = json_decode((string) $raw, true);

        return is_array($doc) && is_string($doc['label'] ?? null) ? $doc['label'] : '';
    }
}
