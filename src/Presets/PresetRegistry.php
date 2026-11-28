<?php

namespace Plugins\G7\Builder\Presets;

/**
 * 프리셋 등록부(1d-2, 명령서 4-3) — 허용 목록은 이 상수 하나다.
 *
 * - 프리셋 하나 = 파일 하나(`resources/presets/<id>.json`). 파일 이름은 등록부 상수의 고정 경로로만 정한다 —
 *   디렉터리를 열거하지 않고, 요청값으로 경로를 만들지 않는다(검증을 통과한 id 를 상수 표에서 찾는다).
 * - 파일 필드: `id`·`name`(표시 이름)·`description`(한 줄)·`thumbnail`(SVG 사이트 경로 또는 빈 값)·`page`(스키마 판 1 구성).
 * - 요청값 검증({@see validId()}): 문자열이고, 32자 이하이고, 등록부 값과 **정확히** 같아야 한다(대소문자 구분, 앞뒤 공백 거부,
 *   배열 거부). 맞지 않으면 null — 호출처는 `?preset` 이 없는 것과 똑같이 처리한다.
 */
final class PresetRegistry
{
    /** 허용 목록(표시 순서) */
    public const IDS = ['community', 'magazine', 'landing', 'portfolio'];

    /** 고정 경로(플러그인 루트 기준) — id => 파일 */
    private const FILES = [
        'community' => 'resources/presets/community.json',
        'magazine' => 'resources/presets/magazine.json',
        'landing' => 'resources/presets/landing.json',
        'portfolio' => 'resources/presets/portfolio.json',
    ];

    public const MAX_ID_LENGTH = 32;

    /** 프리셋 SVG 의 사이트 경로 접두(코어 플러그인 자산 경로 — 새 라우트 없음, DECISIONS) */
    public const ASSET_PREFIX = '/api/plugins/assets/g7-builder/resources/presets/img/';

    /** 프리셋 파일 크기 상한(바이트) */
    public const MAX_FILE_BYTES = 262144;

    /** @var array<string, array<string, mixed>|null> 요청 안 기억 */
    private array $loaded = [];

    /**
     * @param  string|null  $root  플러그인 루트(기본: 이 파일 기준 — 시험에서 바꾼다)
     */
    public function __construct(private readonly ?string $root = null) {}

    /**
     * 요청값 → 허용된 id 또는 null. 입력값을 되돌려 쓰지 않는다.
     */
    public static function validId(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_ID_LENGTH) {
            return null;
        }

        return in_array($value, self::IDS, true) ? $value : null;
    }

    /**
     * 프리셋 파일(디코드). 없거나 형식이 틀리면 null.
     *
     * @return array{id: string, name: string, description: string, thumbnail: string, page: mixed}|null
     */
    public function get(string $id): ?array
    {
        if (self::validId($id) === null) {
            return null;
        }

        if (array_key_exists($id, $this->loaded)) {
            return $this->loaded[$id];
        }

        $raw = $this->raw($id);
        $doc = $raw === null ? null : json_decode($raw, true);
        $ok = is_array($doc) && ($doc['id'] ?? null) === $id && is_array($doc['page'] ?? null);

        return $this->loaded[$id] = $ok ? [
            'id' => $id,
            'name' => is_string($doc['name'] ?? null) ? $doc['name'] : $id,
            'description' => is_string($doc['description'] ?? null) ? $doc['description'] : '',
            'thumbnail' => is_string($doc['thumbnail'] ?? null) ? $doc['thumbnail'] : '',
            'page' => $doc['page'],
        ] : null;
    }

    /**
     * 내용 해시(캐시 키 칸 — 갱신 뒤 옛 캐시가 쓰이지 않게). 파일이 없으면 빈 문자열.
     */
    public function hash(string $id): string
    {
        $raw = self::validId($id) === null ? null : $this->raw($id);

        return $raw === null ? '' : substr(hash('sha256', $raw), 0, 12);
    }

    /**
     * 블록 데이터 캐시의 preset 칸 값 — `<id>@<내용 해시>`(허용 목록 밖은 null).
     */
    public function cacheTag(string $id): ?string
    {
        $hash = $this->hash($id);

        return $hash === '' ? null : $id.'@'.$hash;
    }

    /**
     * 관리자 카드용 목록(이름·설명·썸네일만, 표시 순서).
     *
     * @return list<array{id: string, name: string, description: string, thumbnail: string}>
     */
    public function cards(): array
    {
        $out = [];

        foreach (self::IDS as $id) {
            $doc = $this->get($id);

            if ($doc !== null) {
                $out[] = ['id' => $id, 'name' => $doc['name'], 'description' => $doc['description'], 'thumbnail' => $doc['thumbnail']];
            }
        }

        return $out;
    }

    /**
     * 고정 경로(등록부 상수에서만) — 검사 스크립트도 쓴다.
     */
    public function path(string $id): ?string
    {
        $file = self::FILES[$id] ?? null;

        return $file === null ? null : ($this->root ?? dirname(__DIR__, 2)).'/'.$file;
    }

    private function raw(string $id): ?string
    {
        $path = $this->path($id);

        if ($path === null || ! is_file($path) || filesize($path) > self::MAX_FILE_BYTES) {
            return null;
        }

        $raw = file_get_contents($path);

        return is_string($raw) ? $raw : null;
    }
}
