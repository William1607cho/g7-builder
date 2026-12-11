<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SectionSettings;

/** @return array<string, array<string, mixed>> section setting fields declared `optional` */
function g7b_optional_settings(): array
{
    return array_filter(SectionSettings::fields(), static fn (array $f): bool => ($f['optional'] ?? false) === true);
}

/** Section settings cleaning and compatibility with the first layout data */
function g7b_settings(mixed $in): array
{
    // the four base fields (block border fields are optional — UiBorderSettingsTest)
    return array_diff_key(FieldSanitizer::sanitizeAll(SectionSettings::fields(), $in), g7b_optional_settings());
}

T::case('섹션 설정 — 칸 여덟 선언, 빈 입력에 남는 기본값은 넷', function (): void {
    T::same(['background', 'border_color', 'border_width', 'border_style', 'border_radius', 'padding', 'width', 'hide_mobile'], array_keys(SectionSettings::fields()), '칸 이름·순서(블록 테두리 묶음은 배경색 아래)');
    T::same(['background' => '', 'padding' => 'md', 'width' => 'content', 'hide_mobile' => false], g7b_settings([]), '빈 입력은 기본값');
    T::same(['background' => '', 'padding' => 'md', 'width' => 'content', 'hide_mobile' => false], g7b_settings('x'), '객체가 아니면 기본값');
});

T::case('section border fields are optional by their declaration — old stored sections keep their exact form', function (): void {
    T::same(['border_color', 'border_width', 'border_style', 'border_radius'], array_keys(g7b_optional_settings()), 'optional fields declared on the fields');
    $san = new PageSanitizer(BlockRegistry::defaults());
    $doc = static fn (array $settings): array => ['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'settings' => $settings, 'columns' => [['id' => 'c1', 'width' => 1, 'blocks' => []]]]]];
    // 0.7.x–0.8.x stored section: no border group
    $old = ['background' => '', 'padding' => 'sm', 'width' => 'outer', 'hide_mobile' => false];
    T::same($old, $san->sanitize($doc($old), 'home')->config['sections'][0]['settings'] ?? null, 'no border group: nothing added');
    // 0.9.0+ stored section with a border
    $bordered = ['background' => '#112233', 'border_color' => '#445566', 'border_width' => '2', 'border_style' => 'dashed', 'border_radius' => '0', 'padding' => 'md', 'width' => 'content', 'hide_mobile' => true];
    T::same($bordered, $san->sanitize($doc($bordered), 'home')->config['sections'][0]['settings'] ?? null, 'border group kept in place');
    // only the colour given: the other three are not added
    $colour = ['background' => '', 'border_color' => '#445566', 'padding' => 'md', 'width' => 'content', 'hide_mobile' => false];
    T::same($colour, $san->sanitize($doc($colour), 'home')->config['sections'][0]['settings'] ?? null, 'only the given border field');
    T::same(['background' => '', 'padding' => 'md', 'width' => 'content', 'hide_mobile' => false], $san->sanitize(['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'settings' => ['x'], 'columns' => [['id' => 'c1', 'width' => 1, 'blocks' => []]]]]], 'home')->config['sections'][0]['settings'] ?? null, 'a list for settings: defaults, no border group');
});

T::case('섹션 설정 — 배경색은 #rrggbb 또는 없음', function (): void {
    T::same('#0a1b2c', g7b_settings(['background' => '#0A1B2C'])['background'], '대문자 → 소문자');
    T::same('', g7b_settings(['background' => ''])['background'], '빈 값 = 없음');

    foreach (['red', '#fff', '#12345', '#1234567', 'rgb(1,2,3)', '#gg0000', ' #123456', 12, null, true] as $bad) {
        T::same('', g7b_settings(['background' => $bad])['background'], '형식 밖 → 없음: '.var_export($bad, true));
    }
});

T::case('섹션 설정 — 여백 none·sm·md·lg, 폭 content·outer·full, 모바일 숨김 bool', function (): void {
    foreach (['none', 'sm', 'md', 'lg'] as $p) {
        T::same($p, g7b_settings(['padding' => $p])['padding'], "여백 {$p}");
    }

    T::same('md', g7b_settings(['padding' => 'xl'])['padding'], '여백 밖 값 → md');
    T::same('content', g7b_settings(['width' => 'content'])['width'], '폭 content');
    T::same('outer', g7b_settings(['width' => 'outer'])['width'], '폭 outer');
    T::same('full', g7b_settings(['width' => 'full'])['width'], '폭 full');
    T::same('content', g7b_settings(['width' => 'huge'])['width'], '폭 밖 값 → content');
    T::same(true, g7b_settings(['hide_mobile' => true])['hide_mobile'], '숨김 true');
    T::same(false, g7b_settings(['hide_mobile' => 'true'])['hide_mobile'], '문자열 true 는 bool 아님 → false');
    T::same(false, g7b_settings(['hide_mobile' => 1])['hide_mobile'], '정수 1 은 bool 아님 → false');
});

T::case('옛 데이터 호환 — 맥락 없는 판 1 은 판 2 로(폭 그대로), 옛 폭 값은 content, 없는 키는 기본값', function (): void {
    // the same shape as the first published test layout
    $old = [
        '_meta' => ['version' => 1],
        'sections' => [
            ['id' => 't1hero', 'settings' => ['padding' => 'md', 'width' => 'normal'], 'columns' => [
                ['id' => 't1c1', 'blocks' => [['id' => 't1b1', 'type' => 'text', 'props' => ['title' => 'GBT1HEROTITLE', 'body' => "첫 줄\n둘째 줄", 'size' => 'lg', 'align' => 'center']]]],
            ]],
            ['id' => 't2three', 'settings' => ['background' => '#cf5730', 'padding' => 'sm', 'width' => 'wide'], 'columns' => [
                ['id' => 't2c1', 'blocks' => [['id' => 't2b1', 'type' => 'text', 'props' => ['title' => 'A']]]],
                ['id' => 't2c2', 'blocks' => []],
                ['id' => 't2c3', 'width' => 2, 'blocks' => []],
            ]],
            ['id' => 'nosettings', 'columns' => [['blocks' => []]]],
            ['id' => 'narrowfull', 'settings' => ['width' => 'narrow'], 'columns' => [['blocks' => []]]],
            ['id' => 'keepfull', 'settings' => ['width' => 'full', 'hide_mobile' => true], 'columns' => [['blocks' => []]]],
        ],
    ];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($old);

    T::true($r->ok, '정제 성공(거부 아님)');
    T::same(['version' => 2], $r->config['_meta'], '판 번호 2(맥락 없음 — 폭 값은 바꾸지 않음)');
    T::same([], $r->notes, '경고 없음(옛 폭 값도 허용 목록 밖 값으로 조용히 기본값)');
    $s = $r->config['sections'];
    T::same(['background' => '', 'padding' => 'md', 'width' => 'content', 'hide_mobile' => false], $s[0]['settings'], 'normal → content, 없는 키 기본값');
    T::same(['background' => '#cf5730', 'padding' => 'sm', 'width' => 'content', 'hide_mobile' => false], $s[1]['settings'], 'wide → content, 배경 유지');
    T::same(['background' => '', 'padding' => 'md', 'width' => 'content', 'hide_mobile' => false], $s[2]['settings'], 'settings 없음 → 기본값');
    T::same('content', $s[3]['settings']['width'], 'narrow → content');
    T::same(['background' => '', 'padding' => 'md', 'width' => 'full', 'hide_mobile' => true], $s[4]['settings'], 'full·숨김 유지');
    T::same(2, $s[1]['columns'][2]['width'], '열 폭 값 유지');
    T::same('GBT1HEROTITLE', $s[0]['columns'][0]['blocks'][0]['props']['title'], '블록 내용 유지');

    $again = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($r->config);
    T::same($r->config, $again->config, '정제 결과를 다시 정제해도 같다(멱등)');
});
