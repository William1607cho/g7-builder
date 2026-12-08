<?php

namespace Plugins\G7\Builder\Schema;

/**
 * 칸 선언(스키마) 하나로 값 하나를 정제한다 — 순수 함수.
 *
 * 칸 선언 형식(블록·섹션 설정이 함께 쓴다):
 *
 *   ['kind' => 'text',      'max' => 200,  'default' => '']
 *   ['kind' => 'multiline', 'max' => 5000, 'default' => '']
 *   ['kind' => 'enum',      'values' => ['sm', 'md', 'lg'], 'default' => 'md']
 *   ['kind' => 'bool',      'default' => false]
 *   ['kind' => 'color',     'default' => '']          // '' 또는 #rrggbb(소문자로 맞춘다)
 *   ['kind' => 'int',       'min' => 1, 'max' => 4, 'default' => 1]
 *   ['kind' => 'icon',      'default' => 'clock']     // 아이콘 목록({@see IconSet}) 안의 이름(1c)
 *   ['kind' => 'boards',    'default' => ['mode' => 'all', 'ids' => []]]   // 게시판 선택(1c)
 *   ['kind' => 'html',      'max' => 20000, 'default' => '']   // 코어 HTML 정제기({@see HtmlCleaner}, 1c)
 *   ['kind' => 'link',      'default' => '']          // 링크 주소 검사기({@see LinkUrl::LINK}, 1d-1) — 거부하면 빈 값
 *   ['kind' => 'image',     'default' => '']          // 이미지 주소(사이트 경로·https 만, {@see LinkUrl::IMAGE}, 1d-1)
 *   ['kind' => 'list', 'item' => [칸 선언…], 'min' => 1, 'max' => 3, 'default' => [항목…]]   // 반복 항목(1d-1)
 *   ['kind' => 'social_link', 'default' => '']   // https·mailto 만({@see LinkUrl::SOCIAL})
 *   ['kind' => 'upload_icon', 'default' => '']   // 올린 아이콘 주소 꼴만({@see IconRef})
 *   ['kind' => 'upload_image', 'default' => '']  // reference to an uploaded image, that shape only ({@see ImageRef})
 *   ['kind' => 'youtube', 'default' => '']       // a YouTube video or playlist address ({@see YoutubeUrl}) — '' when not taken
 *   ['kind' => 'map_code', 'default' => '']      // Google Maps embed code → the address put together again ({@see MapEmbed})
 *
 * 허용 목록 밖의 값·타입이 틀린 값은 기본값으로 바꾼다. 모르는 키는 {@see sanitizeAll()} 이 버린다.
 */
final class FieldSanitizer
{
    /** 게시판 선택 방식 — 전체·포함(고른 것만)·제외(고른 것 빼고) */
    public const BOARD_MODES = ['all', 'only', 'exclude'];

    /** 게시판 id 목록 상한 */
    public const MAX_BOARD_IDS = 500;

    /** 게시판 slug 표식 형식(1d-2) */
    public const SLUG_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}$/';

    /**
     * @param  array<string, mixed>  $field  칸 선언
     */
    public static function sanitize(array $field, mixed $value): mixed
    {
        $default = $field['default'] ?? null;

        return match ($field['kind'] ?? '') {
            'text' => PlainText::singleLine($value, (int) ($field['max'] ?? 0)),
            'multiline' => PlainText::multiLine($value, (int) ($field['max'] ?? 0)),
            'enum' => is_string($value) && in_array($value, (array) ($field['values'] ?? []), true) ? $value : $default,
            'bool' => is_bool($value) ? $value : (bool) $default,
            'color' => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtolower($value) : $default,
            'int' => self::intInRange($value, (int) ($field['min'] ?? 0), (int) ($field['max'] ?? 0), (int) $default),
            'icon' => is_string($value) && IconSet::has($value) ? $value : $default,
            'boards' => self::boards($value, is_array($default) ? $default : ['mode' => 'all', 'ids' => []]),
            'html' => HtmlCleaner::clean($value, (int) ($field['max'] ?? HtmlCleaner::MAX_LENGTH)),
            'link' => LinkUrl::clean($value, LinkUrl::LINK),
            'image' => LinkUrl::clean($value, LinkUrl::IMAGE),
            'social_link' => LinkUrl::clean($value, LinkUrl::SOCIAL),
            'upload_icon' => IconRef::clean($value),
            'upload_image' => ImageRef::clean($value),
            'youtube' => YoutubeUrl::clean($value),
            'map_code' => MapEmbed::clean($value),
            'list' => self::items($field, $value),
            default => $default,
        };
    }

    /**
     * 반복 항목 정제: 목록만 받고, 객체가 아닌 항목은 버리고, 항목마다 항목 칸 선언으로 정제, 상한으로 자르고, 하한보다 적으면
     * 항목 기본값으로 채운다.
     *
     * @param  array<string, mixed>  $field
     * @return list<array<string, mixed>>
     */
    public static function items(array $field, mixed $value): array
    {
        $itemFields = is_array($field['item'] ?? null) ? $field['item'] : [];
        $max = max(0, (int) ($field['max'] ?? 0));
        $min = min($max, max(0, (int) ($field['min'] ?? 0)));
        $out = [];

        foreach (is_array($value) && array_is_list($value) ? $value : [] as $item) {
            if (count($out) >= $max) {
                break;
            }
            if (is_array($item) && ($item === [] || ! array_is_list($item))) {
                $out[] = self::sanitizeAll($itemFields, $item);
            }
        }

        while (count($out) < $min) {
            $out[] = self::sanitizeAll($itemFields, []);
        }

        return $out;
    }

    /**
     * 비어 있지 않던 주소가 검사기에서 빈 값이 된 칸의 위치(관리자 안내 「허용되지 않는 주소」용). 반복 항목 안도 본다.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @return list<string> `칸` 또는 `칸[번호].항목칸`
     */
    public static function rejectedLinks(array $fields, mixed $values): array
    {
        $values = is_array($values) && ! array_is_list($values) ? $values : [];
        $out = [];

        foreach ($fields as $name => $field) {
            $kind = $field['kind'] ?? '';
            $in = $values[$name] ?? null;

            if ($kind === 'link' || $kind === 'image' || $kind === 'social_link') {
                if (LinkUrl::rejected($in, match ($kind) { 'image' => LinkUrl::IMAGE, 'social_link' => LinkUrl::SOCIAL, default => LinkUrl::LINK })) {
                    $out[] = (string) $name;
                }
            } elseif (($kind === 'youtube' && YoutubeUrl::rejected($in)) || ($kind === 'map_code' && MapEmbed::rejected($in))) {
                $out[] = (string) $name;
            } elseif ($kind === 'list' && is_array($in) && array_is_list($in)) {
                foreach (array_slice($in, 0, max(0, (int) ($field['max'] ?? 0))) as $i => $item) {
                    foreach (self::rejectedLinks(is_array($field['item'] ?? null) ? $field['item'] : [], $item) as $sub) {
                        $out[] = "{$name}[{$i}].{$sub}";
                    }
                }
            }
        }

        return $out;
    }

    /**
     * 게시판 선택 정제: 방식은 허용 목록 안(밖이면 기본 방식), id 는 양의 정수만·중복 없이·입력 순서대로 최대 500개.
     *
     * 1d-1(4-3): slug 표식(`slug`)은 「포함 + 고른 것 없음」일 때만 뜻이 있다({@see \Plugins\G7\Builder\Data\BoardScope::resolve()}).
     * 1d-2(4-3, 하위 호환 선택 칸): 프리셋이 게시판을 숫자 id 없이 slug 로 가리키도록 **모든 게시판 칸**에서 slug 표식을 받는다
     * (1d-1 은 기본값에 표식이 있는 티커의 `notice` 만). 형식은 {@see SLUG_PATTERN}. 옛 저장 데이터에는 티커 `notice` 말고 표식이
     * 남아 있을 수 없으므로(그 전 정제기가 버렸다) 옛 데이터의 정제 결과는 바뀌지 않는다. 표식은 열람 가능 게시판 안에서만 풀리므로
     * 권한을 넓히지 않는다.
     *
     * @param  array{mode?: string, ids?: list<int>, slug?: string}  $default
     * @return array{mode: string, ids: list<int>, slug?: string}
     */
    public static function boards(mixed $value, array $default): array
    {
        $value = is_array($value) && ! array_is_list($value) ? $value : [];
        $defaultMode = in_array($default['mode'] ?? null, self::BOARD_MODES, true) ? $default['mode'] : 'all';
        $mode = is_string($value['mode'] ?? null) && in_array($value['mode'], self::BOARD_MODES, true) ? $value['mode'] : $defaultMode;
        $ids = [];

        foreach (is_array($value['ids'] ?? null) ? $value['ids'] : [] as $id) {
            if (is_string($id) && preg_match('/^[1-9]\d{0,9}$/', $id) === 1) {
                $id = (int) $id;
            }

            if (is_int($id) && $id > 0 && ! in_array($id, $ids, true)) {
                $ids[] = $id;

                if (count($ids) >= self::MAX_BOARD_IDS) {
                    break;
                }
            }
        }

        $out = ['mode' => $mode, 'ids' => $ids];
        $slug = $value['slug'] ?? null;

        if (is_string($slug) && preg_match(self::SLUG_PATTERN, $slug) === 1 && $mode === 'only' && $ids === []) {
            $out['slug'] = $slug;
        }

        return $out;
    }

    /**
     * 선언된 칸만 남기고 정제한다. 선언에 없는 키는 버린다.
     *
     * @param  array<string, array<string, mixed>>  $fields  칸 이름 → 칸 선언
     * @param  mixed  $values  입력(객체가 아니면 모두 기본값)
     * @return array<string, mixed>
     */
    public static function sanitizeAll(array $fields, mixed $values): array
    {
        $values = is_array($values) && ! array_is_list($values) ? $values : [];
        $out = [];

        foreach ($fields as $name => $field) {
            // optional fields are not added when missing (stored blocks without them keep their exact form)
            if (($field['optional'] ?? false) === true && ! array_key_exists($name, $values)) {
                continue;
            }
            $out[$name] = array_key_exists($name, $values)
                ? self::sanitize($field, $values[$name])
                : ($field['default'] ?? null);
        }

        return $out;
    }

    private static function intInRange(mixed $value, int $min, int $max, int $default): int
    {
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            $value = (int) $value;
        }

        if (! is_int($value) || $value < $min || $value > $max) {
            return $default;
        }

        return $value;
    }
}
