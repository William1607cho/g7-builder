<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * 버튼 항목(1d-1) — 버튼 블록과 히어로가 같은 칸 선언·같은 검사기·같은 화면 데이터를 쓴다.
 *
 * 항목 칸: 글자(40자), 링크(검사기), 새 창, 모양(채움·외곽선·글자만), 크기(작게·보통·크게), 아이콘(선택), 아이콘 자리(앞·뒤).
 * 화면 데이터: 링크를 한 번 더 검사하고(이중 검사) 링크나 글자가 비면 그 버튼을 뺀다. 새 창이면 `rel="noopener noreferrer"`.
 * 색은 템플릿 강조색 변수(배경 없음)나 배경 대비 톤(흰·검정)만 쓴다 — 수동 글자색 칸은 없다.
 */
final class ButtonItems
{
    public const LABEL_MAX = 40;

    private const BASE = 'gbuilder:inline-flex gbuilder:items-center gbuilder:justify-center gbuilder:gap-2 gbuilder:rounded-lg gbuilder:border gbuilder:font-semibold gbuilder:no-underline gbuilder:transition-colors';

    private const SIZE = [
        'sm' => 'gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm',
        'md' => 'gbuilder:px-4 gbuilder:py-2 gbuilder:text-base',
        'lg' => 'gbuilder:px-6 gbuilder:py-3 gbuilder:text-lg',
    ];

    private const ICON_SIZE = [
        'sm' => 'gbuilder:size-4 gbuilder:shrink-0',
        'md' => 'gbuilder:size-5 gbuilder:shrink-0',
        'lg' => 'gbuilder:size-5 gbuilder:shrink-0',
    ];

    /** 모양 × 톤('' = 배경 없음, 다크는 중립 표식 변형) */
    private const STYLE = [
        '' => [
            'fill' => 'gbuilder:border-transparent gbuilder:bg-[color:var(--color-primary-700,#1d4ed8)] gbuilder:text-white gbuilder:hover:bg-[color:var(--color-primary-800,#1e40af)]',
            'outline' => 'gbuilder:border-[color:var(--color-primary-700,#1d4ed8)] gbuilder:bg-transparent gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:hover:bg-[color:var(--color-primary-50,#eff6ff)] gbuilder:dark:border-[color:var(--color-primary-400,#60a5fa)] gbuilder:dark:text-[color:var(--color-primary-300,#93c5fd)] gbuilder:dark:hover:bg-gray-800',
            'text' => 'gbuilder:border-transparent gbuilder:bg-transparent gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:underline-offset-4 gbuilder:hover:underline gbuilder:dark:text-[color:var(--color-primary-300,#93c5fd)]',
        ],
        Contrast::ON_DARK => [
            'fill' => 'gbuilder:border-transparent gbuilder:bg-white gbuilder:text-gray-900 gbuilder:hover:bg-gray-100',
            // 1d-2(4-7, 1d-1 검토 #4): hover 는 배경을 어둡게(밝게 하면 흰 사진 위 흰 글자 대비가 4.5 아래로 떨어진다)
            'outline' => 'gbuilder:border-white gbuilder:bg-transparent gbuilder:text-white gbuilder:hover:bg-black/20',
            'text' => 'gbuilder:border-transparent gbuilder:bg-transparent gbuilder:text-white gbuilder:underline-offset-4 gbuilder:hover:underline',
        ],
        Contrast::ON_LIGHT => [
            'fill' => 'gbuilder:border-transparent gbuilder:bg-gray-900 gbuilder:text-white gbuilder:hover:bg-gray-800',
            // 1d-2(4-7, 1d-1 검토 #3): 톤 글자는 순수 검정(서버 톤 판정과 같은 색 — 경계 배경에서도 4.5 이상)
            'outline' => 'gbuilder:border-gray-900 gbuilder:bg-transparent gbuilder:text-black gbuilder:hover:bg-black/5',
            'text' => 'gbuilder:border-transparent gbuilder:bg-transparent gbuilder:text-black gbuilder:underline-offset-4 gbuilder:hover:underline',
        ],
    ];

    /**
     * 항목 칸 선언.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function itemFields(): array
    {
        return [
            'label' => ['kind' => 'text', 'max' => self::LABEL_MAX, 'default' => ''],
            'href' => ['kind' => 'link', 'default' => ''],
            'new_tab' => ['kind' => 'bool', 'default' => false],
            'style' => ['kind' => 'enum', 'values' => ['fill', 'outline', 'text'], 'default' => 'fill'],
            'size' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
            'icon' => ['kind' => 'icon', 'default' => ''],
            'icon_pos' => ['kind' => 'enum', 'values' => ['before', 'after'], 'default' => 'before'],
        ];
    }

    /**
     * 버튼 목록 칸 선언(개수 상한·하한은 서버와 관리자 화면이 같이 읽는다).
     *
     * @return array<string, mixed>
     */
    public static function listField(int $min, int $max): array
    {
        return ['kind' => 'list', 'item' => self::itemFields(), 'min' => $min, 'max' => $max, 'default' => array_fill(0, $min, self::defaultItem())];
    }

    /**
     * One empty button with the field defaults.
     *
     * @return array<string, mixed>
     */
    public static function defaultItem(): array
    {
        $out = [];
        foreach (self::itemFields() as $name => $f) {
            $out[$name] = $f['default'];
        }

        return $out;
    }

    /**
     * 화면 데이터 — 그릴 버튼만(링크·글자가 있는 것).
     *
     * @param  mixed  $items  정제된 항목 목록
     * @param  string|null  $tone  배경 위 글자 톤({@see Contrast}). 배경이 없으면 null
     * @return list<array{label: string, href: string, target: string, rel: string, cls: string, icon: string, icon_before: bool, icon_after: bool, icon_cls: string}>
     */
    public static function view(mixed $items, ?string $tone): array
    {
        $palette = self::STYLE[$tone ?? ''] ?? self::STYLE[''];
        $out = [];

        foreach (is_array($items) ? $items : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $href = LinkUrl::clean($item['href'] ?? '', LinkUrl::LINK);
            $label = is_string($item['label'] ?? null) ? $item['label'] : '';
            if ($href === '' || $label === '') {
                continue;
            }
            $style = isset($palette[$item['style'] ?? '']) ? $item['style'] : 'fill';
            $size = isset(self::SIZE[$item['size'] ?? '']) ? $item['size'] : 'md';
            $icon = is_string($item['icon'] ?? null) ? $item['icon'] : '';
            $after = ($item['icon_pos'] ?? 'before') === 'after';
            $newTab = ($item['new_tab'] ?? false) === true;

            $out[] = [
                'label' => $label,
                'href' => $href,
                'target' => $newTab ? '_blank' : '_self',
                'rel' => $newTab ? 'noopener noreferrer' : '',
                'cls' => self::BASE.' '.self::SIZE[$size].' '.$palette[$style],
                'icon' => $icon,
                'icon_before' => $icon !== '' && ! $after,
                'icon_after' => $icon !== '' && $after,
                'icon_cls' => self::ICON_SIZE[$size],
            ];
        }

        return $out;
    }
}
