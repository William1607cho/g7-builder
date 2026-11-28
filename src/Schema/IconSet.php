<?php

namespace Plugins\G7\Builder\Schema;

/**
 * 블록 제목 아이콘 허용 목록 — `resources/icons/icons.json`(단일 원본)의 이름.
 *
 * 같은 파일로 생성기가 인라인 SVG 묶음(`dist/js/plugin.iife.js`)과 관리자 선택기 목록을 만든다.
 * 목록 밖 이름은 정제에서 칸 기본값으로 바꾼다(묶음에 없는 아이콘은 빈칸이 되므로). 순수 클래스(파일 읽기만).
 */
final class IconSet
{
    public const NAME_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+){0,5}$/';

    /** @var list<string>|null */
    private static ?array $cache = null;

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $path = dirname(__DIR__, 2).'/resources/icons/icons.json';
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $icons = is_array($data['icons'] ?? null) ? $data['icons'] : [];
        $out = [];

        foreach ($icons as $name) {
            if (is_string($name) && preg_match(self::NAME_PATTERN, $name) === 1 && ! in_array($name, $out, true)) {
                $out[] = $name;
            }
        }

        return self::$cache = $out;
    }

    public static function has(string $name): bool
    {
        return in_array($name, self::names(), true);
    }
}
