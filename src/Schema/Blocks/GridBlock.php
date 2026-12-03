<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `grid` — 기능 소개 격자(1d-1). 항목 1~12개: 아이콘(선택), 제목(40자), 설명(200자), 링크(선택, 검사기 — 제목에 건다).
 *
 * 열 수: 데스크톱 2~4(블록 실제 너비가 좁으면 줄어듦 — 0.9.0), 모바일 1~2(엔진 `responsive`). 모양: 카드(배경·테두리)·평면. 아이콘 색은 강조 톤.
 * 제목·설명이 모두 빈 항목은 그리지 않는다. 출력 때 링크를 한 번 더 검사한다.
 * 평면 모양이 배경 있는 섹션 위에 놓이면 글자·아이콘을 배경 대비 톤으로 바꾼다(카드는 카드 배경이 있어 그대로).
 */
final class GridBlock implements BlockType
{
    public const MIN = 1;

    public const MAX = 12;

    /**
     * 0.9.0: columns follow the block's own width (container query on the block card), not the window — a 4-column
     * grid in a content-width section or a narrow column steps down 4 → 3 → 2 → 1 at 768·576·384px of block width.
     */
    private const COLS = [
        '2' => 'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2',
        '3' => 'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3',
        '4' => 'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3 gbuilder:@3xl:grid-cols-4',
    ];

    private const COLS_MOBILE = ['1' => 'gbuilder:grid-cols-1', '2' => 'gbuilder:grid-cols-2'];

    private const ITEM = 'gbuilder:flex gbuilder:min-w-0 gbuilder:flex-col gbuilder:gap-2';

    private const CARD = 'gbuilder:rounded-xl gbuilder:border gbuilder:border-gray-100 gbuilder:bg-white gbuilder:p-5 gbuilder:shadow-sm gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    /** [제목, 설명, 아이콘] 글자 톤 — '' = 배경 없음(또는 카드) */
    private const TONE = [
        '' => [
            'gbuilder:text-gray-900 gbuilder:dark:text-white',
            'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
            'gbuilder:text-[color:var(--color-primary-600,#2563eb)] gbuilder:dark:text-[color:var(--color-primary-400,#60a5fa)]',
        ],
        // 1d-2(4-7, 1d-1 검토 #3): 톤 글자는 순수 흰·검정(서버 톤 판정 {@see Contrast::toneFor()} 과 같은 색)
        Contrast::ON_DARK => ['gbuilder:text-white', 'gbuilder:text-white', 'gbuilder:text-white'],
        Contrast::ON_LIGHT => ['gbuilder:text-black', 'gbuilder:text-black', 'gbuilder:text-black'],
    ];

    public function type(): string
    {
        return 'grid';
    }

    public function fields(): array
    {
        $item = [
            'icon' => ['kind' => 'icon', 'default' => ''],
            'title' => ['kind' => 'text', 'max' => 40, 'default' => ''],
            'body' => ['kind' => 'multiline', 'max' => 200, 'default' => ''],
            'href' => ['kind' => 'link', 'default' => ''],
        ];

        return [
            'items' => ['kind' => 'list', 'item' => $item, 'min' => self::MIN, 'max' => self::MAX,
                'default' => array_fill(0, 3, ['icon' => '', 'title' => '', 'body' => '', 'href' => ''])],
            'cols' => ['kind' => 'enum', 'values' => array_map('strval', array_keys(self::COLS)), 'default' => '3'],
            'cols_mobile' => ['kind' => 'enum', 'values' => array_map('strval', array_keys(self::COLS_MOBILE)), 'default' => '1'],
            'style' => ['kind' => 'enum', 'values' => ['card', 'flat'], 'default' => 'card'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $card = ($props['style'] ?? 'card') !== 'flat';
        [$titleTone, $bodyTone, $iconTone] = self::TONE[$card ? '' : ($tone ?? '')] ?? self::TONE[''];
        $items = [];

        foreach (is_array($props['items'] ?? null) ? $props['items'] : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $title = is_string($item['title'] ?? null) ? $item['title'] : '';
            $body = is_string($item['body'] ?? null) ? $item['body'] : '';
            if ($title === '' && $body === '') {
                continue;
            }
            $icon = is_string($item['icon'] ?? null) ? $item['icon'] : '';
            $href = LinkUrl::clean($item['href'] ?? '', LinkUrl::LINK);
            $items[] = [
                'icon' => $icon, 'has_icon' => $icon !== '',
                'title' => $title, 'has_title' => $title !== '',
                'body' => $body, 'has_body' => $body !== '',
                'href' => $href, 'has_link' => $href !== '' && $title !== '',
            ];
        }

        $cols = self::COLS[(string) ($props['cols'] ?? '')] ?? self::COLS['3'];
        $colsMobile = self::COLS_MOBILE[(string) ($props['cols_mobile'] ?? '')] ?? self::COLS_MOBILE['1'];

        return [
            'wrap_class' => 'gbuilder:w-full gbuilder:@container',
            'has_items' => $items !== [],
            'items' => $items,
            'grid_class' => 'gbuilder:grid gbuilder:gap-6 '.$cols,
            'grid_mobile_class' => 'gbuilder:grid gbuilder:gap-4 '.$colsMobile,
            'card_class' => self::ITEM.($card ? ' '.self::CARD : ''),
            'icon_class' => 'gbuilder:size-8 gbuilder:shrink-0 '.$iconTone,
            'title_class' => 'gbuilder:m-0 gbuilder:text-lg gbuilder:font-semibold gbuilder:leading-snug '.$titleTone,
            'link_class' => 'gbuilder:text-inherit gbuilder:underline-offset-4 gbuilder:hover:underline',
            'body_class' => 'gbuilder:m-0 gbuilder:whitespace-pre-line gbuilder:text-sm gbuilder:leading-relaxed '.$bodyTone,
        ];
    }
}
