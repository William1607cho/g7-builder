<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * `text` 블록 — 제목과 본문(일반 텍스트).
 *
 * - 제목: 한 줄, 200자
 * - 본문: 여러 줄, 5000자(줄바꿈은 화면에서 `whitespace-pre-line` 으로 보인다)
 * - 크기 단계: sm·md·lg
 * - 정렬: left·center·right
 */
final class TextBlock implements BlockType
{
    /** 크기 단계 → 제목 클래스 */
    private const TITLE_SIZE = [
        'sm' => 'gbuilder:text-lg',
        'md' => 'gbuilder:text-2xl',
        'lg' => 'gbuilder:text-4xl',
    ];

    /** 크기 단계 → 본문 클래스 */
    private const BODY_SIZE = [
        'sm' => 'gbuilder:text-sm',
        'md' => 'gbuilder:text-base',
        'lg' => 'gbuilder:text-lg',
    ];

    /** 정렬 → 감싸개 클래스 */
    private const ALIGN = [
        'left' => 'gbuilder:text-left',
        'center' => 'gbuilder:text-center',
        'right' => 'gbuilder:text-right',
    ];

    private const TITLE_BASE = 'gbuilder:font-bold gbuilder:leading-tight';

    private const BODY_BASE = 'gbuilder:whitespace-pre-line gbuilder:leading-relaxed';

    /**
     * 글자 색 — 배경 없음(템플릿 강조색·다크 표식) / 어두운 배경 위 / 밝은 배경 위.
     *
     * 1b-2 단계 F 실측(대비비 4.5 이상 기준): 배경 없는 제목은 강조색 600(#cf5730, 바탕 대비 3.97)에서 700(#ab4b2b, 약 5.3)으로,
     * 밝은 배경 위 본문은 gray-900(#cf5730 위 4.28)에서 제목과 같은 gray-950(4.85)으로 바꿨다.
     * 1d-2(4-7, 1d-1 검토 #3): 톤 글자는 순수 흰·검정 — 서버 톤 판정({@see Contrast::toneFor()})이 쓰는 바로 그 색이라 경계 배경
     * (#757575~#767676)에서도 대비가 4.5 이상이다(흰·검 중 큰 쪽의 최저 ≈ 4.58). gray-950·gray-100 은 경계에서 4.19~4.43 이었다.
     */
    private const TITLE_COLOR = [
        '' => 'gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:dark:text-[color:var(--color-primary-400,#60a5fa)]',
        Contrast::ON_DARK => 'gbuilder:text-white',
        Contrast::ON_LIGHT => 'gbuilder:text-black',
    ];

    private const BODY_COLOR = [
        '' => 'gbuilder:text-gray-700 gbuilder:dark:text-gray-300',
        Contrast::ON_DARK => 'gbuilder:text-white',
        Contrast::ON_LIGHT => 'gbuilder:text-black',
    ];

    public function type(): string
    {
        return 'text';
    }

    public function fields(): array
    {
        return [
            'title' => ['kind' => 'text', 'max' => 200, 'default' => ''],
            'body' => ['kind' => 'multiline', 'max' => 5000, 'default' => ''],
            'size' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
            'align' => ['kind' => 'enum', 'values' => ['left', 'center', 'right'], 'default' => 'left'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $size = isset(self::TITLE_SIZE[$props['size'] ?? '']) ? $props['size'] : 'md';
        $align = isset(self::ALIGN[$props['align'] ?? '']) ? $props['align'] : 'left';
        $tone = isset(self::TITLE_COLOR[$tone ?? '']) ? (string) $tone : '';
        $title = (string) ($props['title'] ?? '');
        $body = (string) ($props['body'] ?? '');

        return [
            'title' => $title,
            'body' => $body,
            'has_title' => $title !== '',
            'has_body' => $body !== '',
            'wrap_class' => 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2 '.self::ALIGN[$align],
            'title_class' => self::TITLE_BASE.' '.self::TITLE_COLOR[$tone].' '.self::TITLE_SIZE[$size],
            'body_class' => self::BODY_BASE.' '.self::BODY_COLOR[$tone].' '.self::BODY_SIZE[$size],
        ];
    }
}
