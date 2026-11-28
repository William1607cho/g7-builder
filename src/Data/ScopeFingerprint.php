<?php

namespace Plugins\G7\Builder\Data;

/**
 * 권한 범위 지문 — 순수 함수(1d-3, 명령서 4-2).
 *
 * 로그인 사용자의 블록 데이터 캐시를 「권한 범위가 같은 사용자끼리만」 나누려고 쓴다. 입력은 코어에서 값으로 얻은
 * 사용자별 요인({@see CoreScopeFacts::collect()})이고, 사용자 id·이메일·토큰 같은 개인 식별값은 받지 않는다.
 *
 * 입력 칸(모두 게시판 id 또는 역할 id 의 정수 목록):
 * - `list`·`read`: 목록·읽기 권한이 있는 게시판(코어 7.2.0 사용자 화면은 둘 다 `posts.read` — 같은 값이 온다)
 * - `read_role`·`read_self`: 읽기 범위가 「소유역할」·「본인」인 게시판(나머지는 전체)
 * - `roles`: 소유역할 범위가 하나라도 있을 때만 내 역할 id(없으면 빈 목록)
 * - `secret_all`·`secret_role`·`secret_self`: 비밀글 열람 권한이 있는 게시판을 유효 범위별로
 * - `manager`: 게시판 관리자 권한이 있는 게시판
 *
 * 지문 = 정해진 칸 순서·정렬한 목록의 JSON 에 sha256, 16진 앞 32자. 칸이 빠지거나 정수 목록이 아니면 null(지문 없음 → 캐시를 건너뛴다).
 * 지문 원문(JSON)은 어디에도 남기지 않는다.
 */
final class ScopeFingerprint
{
    /** 칸 구성이 바뀌면 올린다(옛 지문과 섞이지 않게) */
    public const VERSION = 1;

    public const LENGTH = 32;

    /** 정해진 칸 순서 */
    public const FIELDS = ['list', 'read', 'read_role', 'read_self', 'roles', 'secret_all', 'secret_role', 'secret_self', 'manager'];

    /**
     * @param  array<string, mixed>  $facts
     */
    public static function of(array $facts): ?string
    {
        $canonical = self::canonical($facts);

        return $canonical === null ? null : substr(hash('sha256', $canonical), 0, self::LENGTH);
    }

    /**
     * 정해진 순서의 JSON(시험용으로 공개 — 로그·보고서에 남기지 않는다).
     *
     * @param  array<string, mixed>  $facts
     */
    public static function canonical(array $facts): ?string
    {
        $out = ['v' => self::VERSION];

        foreach (self::FIELDS as $field) {
            $ids = self::ids($facts[$field] ?? null);
            if ($ids === null) {
                return null;
            }
            $out[$field] = $ids;
        }

        return json_encode($out, JSON_THROW_ON_ERROR);
    }

    /**
     * 읽기 범위가 「본인」인 게시판 — 결과가 사용자 id 로 갈리므로 그 게시판 최근글은 캐시를 건너뛴다.
     *
     * @param  array<string, mixed>|null  $facts
     * @return array<int, true>
     */
    public static function selfBoards(?array $facts): array
    {
        $ids = self::ids($facts['read_self'] ?? null) ?? [];

        return array_fill_keys($ids, true);
    }

    /**
     * 양의 정수 목록 → 정렬·중복 제거. 목록이 아니거나 정수가 아닌 값이 있으면 null.
     *
     * @return list<int>|null
     */
    private static function ids(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $out = [];
        foreach ($value as $id) {
            if (! is_int($id) || $id < 1) {
                return null;
            }
            $out[$id] = $id;
        }
        sort($out);

        return array_values($out);
    }
}
