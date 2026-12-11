<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\FaqState;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * FAQ — questions as buttons that open their answers (plain text, line breaks kept) with core layout actions and page-local
 * state. Answers are always in the page and only hidden by a class; on the bot page every answer is open.
 */

/** @return array<string, mixed> view of the page with one FAQ block in a section of the given settings */
function g7b_faq_page(array $settings, array $props, bool $embed = true): array
{
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => $settings, 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'faq', 'props' => $props]]]]],
    ]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($r->ok, '정제 통과');

    return (new PageViewBuilder(BlockRegistry::defaults()))->build($r->config, 1, $embed);
}

T::case('FAQ — 스키마(항목 1~30, 질문 200·답 2000, 여럿·하나 펼침, 처음 항목 펼침, 줄·카드)', function (): void {
    T::true(BlockRegistry::defaults()->has('faq'), '등록부에 faq');
    $b = g7b_one_block(['type' => 'faq', 'props' => []]);
    T::same(2, count($b['props']['items']), '기본 항목 2개');
    T::same(['q' => '', 'a' => ''], $b['props']['items'][0], '항목 기본값');
    T::same(['multi', false, 'line'], [$b['props']['mode'], $b['props']['open_first'], $b['props']['style']], '기본 여럿 펼침·처음 닫힘·줄');
    T::same(1, count(g7b_one_block(['type' => 'faq', 'props' => ['items' => []]])['props']['items']), '하한 1');
    T::same(30, count(g7b_one_block(['type' => 'faq', 'props' => ['items' => array_fill(0, 40, ['q' => 'x'])]])['props']['items']), '상한 30');
    $x = g7b_one_block(['type' => 'faq', 'props' => ['items' => [['q' => '<b>질문</b>'.str_repeat('가', 250), 'a' => "<script>x</script>첫 줄\n둘째 줄".str_repeat('나', 2100)]],
        'mode' => 'accordion', 'open_first' => 'yes', 'style' => 'glass']]);
    $it = $x['props']['items'][0];
    T::same([200, 2000], [mb_strlen($it['q']), mb_strlen($it['a'])], '질문 200·답 2000');
    T::same([false, false, true], [str_contains($it['q'], '<b>'), str_contains($it['a'], '<script'), str_contains($it['a'], "\n")], '태그 지움·줄바꿈 유지');
    T::same(['multi', false, 'line'], [$x['props']['mode'], $x['props']['open_first'], $x['props']['style']], '목록 밖 → 기본');
});

T::case('FAQ — 화면 데이터(질문·답 빈 항목 뺌, 처음 펼침 문자열, 하나 펼침 표식, 상태 키는 블록 id, 톤)', function (): void {
    $blk = BlockRegistry::defaults()->get('faq');
    $v = $blk->view(['items' => [['q' => '첫 질문', 'a' => "답\n둘째 줄"], ['q' => '', 'a' => '답만'], ['q' => '셋째', 'a' => '']], 'mode' => 'single', 'open_first' => true, 'style' => 'card']);
    T::same([['q' => '첫 질문', 'a' => "답\n둘째 줄"]], $v['items'], '질문이나 답이 빈 항목 뺌');
    T::same([true, '|0|'], [$v['single'], $v['open_init']], '하나 펼침 · 처음 열린 번호 문자열(번호 0)');
    T::same('|', $blk->view(['items' => [['q' => 'q', 'a' => 'a']], 'open_first' => false])['open_init'], '처음 닫힘 → 빈 목록 문자열');
    T::same(false, $blk->view(['items' => [['q' => 'q', 'a' => 'a']]])['single'], '여럿 펼침');
    T::same(false, $blk->view(['items' => [['q' => '', 'a' => 'a'], ['q' => 'q', 'a' => '']]])['has_items'], '그릴 항목 없음');
    T::true(str_contains($v['a_closed_class'], 'gbuilder:hidden') && ! str_contains($v['a_class'], 'gbuilder:hidden'), '닫힘은 숨김 클래스만(답은 늘 그림)');
    T::true(str_contains($v['a_class'], 'gbuilder:whitespace-pre-line'), '줄바꿈 유지');
    T::true(str_contains($v['q_class'], 'gbuilder:focus-visible:ring-2'), '키보드 초점 보임');
    T::true(str_contains($v['card_class'], 'gbuilder:rounded-xl') && str_contains($v['card_class'], 'gbuilder:border'), '카드');
    $line = $blk->view(['items' => [['q' => 'q', 'a' => 'a']], 'style' => 'line'], Contrast::ON_DARK);
    T::true(str_contains($line['q_class'], 'gbuilder:text-white') && str_contains($line['a_class'], 'gbuilder:text-white'), '줄 + 어두운 섹션 → 흰 톤');
    T::same(false, str_contains($blk->view(['items' => [['q' => 'q']], 'style' => 'card'], Contrast::ON_DARK)['q_class'], 'gbuilder:text-white'), '카드는 톤 그대로');
    $page = g7b_faq_page(['width' => 'outer'], ['items' => [['q' => 'q', 'a' => 'a']]]);
    T::same('f-b1', $page['sections'][0]['cols'][0]['blocks'][0]['state_key'], '상태 키 = f-블록 id');
    T::same(false, $page['sections'][0]['cols'][0]['blocks'][0]['open_all'] ?? false, '사람 화면 데이터에는 모두 펼침 없음');
});

T::case('FAQ — 전체 폭: 줄 모양은 글자 옆 여백, 카드는 사각', function (): void {
    $line = g7b_faq_page(['width' => 'full'], ['items' => [['q' => 'q', 'a' => 'a']], 'style' => 'line'])['sections'][0]['cols'][0]['blocks'][0];
    T::true(str_contains($line['wrap_class'], 'gbuilder-fb'), '줄 → 옆 여백');
    $card = g7b_faq_page(['width' => 'full'], ['items' => [['q' => 'q', 'a' => 'a']], 'style' => 'card'])['sections'][0]['cols'][0]['blocks'][0];
    T::same(false, str_contains($card['wrap_class'], 'gbuilder-fb'), '카드 → 옆 여백 없음');
    T::true(str_contains($card['card_class'], 'gbuilder-sq'), '카드 사각');
});

T::case('FAQ — 상태 키 접두(같은 페이지에 템플릿이 여럿이어도 겹치지 않음)·봇 모두 펼침(순수 함수)', function (): void {
    $sections = g7b_faq_page(['width' => 'outer'], ['items' => [['q' => 'q', 'a' => 'a']]])['sections'];
    $a = FaqState::prefix($sections, 'e1');
    $b = FaqState::prefix($sections, 'e3');
    T::same(['e1-f-b1', 'e3-f-b1'], [$a[0]['cols'][0]['blocks'][0]['state_key'], $b[0]['cols'][0]['blocks'][0]['state_key']], '조각 번호 접두');
    $view = ['has_sections' => true, 'revision' => 1, 'sections' => $sections];
    $open = FaqState::openAll($view);
    T::same(true, $open['sections'][0]['cols'][0]['blocks'][0]['open_all'], '봇 경로 → 모두 펼침 표식');
    T::same(false, $view['sections'][0]['cols'][0]['blocks'][0]['open_all'] ?? false, '원본 화면 데이터는 그대로(값 복사)');
    $mixed = ['sections' => [['cols' => [['blocks' => [['id' => 'x', 'type' => 'text', 'title' => 't'], ['type' => 'faq', 'state_key' => 'f-y']]]]]]];
    $mixed['sections'] = FaqState::prefix($mixed['sections'], 'e2');
    $m = FaqState::openAll($mixed);
    T::same([false, true, 'e2-f-y'], [isset($m['sections'][0]['cols'][0]['blocks'][0]['open_all']), $m['sections'][0]['cols'][0]['blocks'][1]['open_all'], $m['sections'][0]['cols'][0]['blocks'][1]['state_key']], 'FAQ 블록만 바꿈');
    T::same(['x' => 1], FaqState::openAll(['x' => 1]), '모양이 다른 값은 그대로');
});

T::case('FAQ — 두 봇 경로가 모두 펼침을 건다(홈 봇 문맥 리스너, 일반 페이지 봇 자기 호출)', function (): void {
    $root = dirname(__DIR__, 2);
    $listener = (string) file_get_contents($root.'/src/Listeners/SeoHomeContextListener.php');
    T::true(str_contains($listener, 'FaqState::openAll($service->fill('), '홈 봇 문맥: 채운 화면 데이터를 모두 펼침으로');
    $mw = (string) file_get_contents($root.'/src/Http/Middleware/PageEmbedExtension.php');
    T::true(str_contains($mw, '$embedder->embed($data, $loopback ? Audience::guest() : Audience::caller(), $notice, $loopback)'), '페이지 봇 자기 호출만 모두 펼침');
});

T::case('FAQ — 방문자 레이아웃 노드(질문 단추·aria-expanded·aria-controls, 답은 조건 없이 그림, 봇 모두 펼침 식)', function (): void {
    $json = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json'), true);
    $found = [];
    $walk = static function (mixed $v) use (&$walk, &$found): void {
        if (! is_array($v)) {
            return;
        }
        if (is_string($v['if'] ?? null) && str_contains($v['if'], "blk.type === 'faq'")) {
            $found[] = $v;
        }
        foreach ($v as $x) {
            $walk($x);
        }
    };
    $walk($json);
    T::same(1, count($found), 'faq 노드 1개(목록)');
    $item = $found[0]['children'][0] ?? [];
    T::same(['fq', 'fi'], [$item['iteration']['item_var'] ?? null, $item['iteration']['index_var'] ?? null], '항목 반복(번호)');
    [$head, $answer] = $item['children'] ?? [[], []];
    $btn = $head['children'][0] ?? [];
    T::same(['H3', 'Button', 'button'], [$head['name'] ?? null, $btn['name'] ?? null, $btn['props']['type'] ?? null], '질문은 제목 안 단추');
    T::same('{{blk.state_key}}-a-{{fi}}', $btn['props']['aria-controls'] ?? null, 'aria-controls = 답 id');
    T::same('{{blk.state_key}}-a-{{fi}}', $answer['props']['id'] ?? null, '답 id');
    T::same('{{blk.state_key}}-q-{{fi}}', $btn['props']['id'] ?? null, '질문 id');
    T::same([null, null], [$answer['props']['role'] ?? null, $answer['props']['aria-labelledby'] ?? null], '답에는 랜드마크 역할·이름 없음(역할 없는 요소에 이름은 금지 — 질문 단추의 aria-controls 로 잇는다)');
    T::same('{{blk.open_all !== true}}', $btn['children'][1]['if'] ?? null, '펼침 표시(+/−)는 봇 화면(모두 펼침)에서 그리지 않음');
    T::same(false, isset($answer['if']), '답은 조건 없이 늘 그림');
    T::same('{{fq.a}}', $answer['text'] ?? null, '답 글자');
    T::true(str_contains((string) $answer['props']['className'], 'blk.open_all === true'), '답 클래스 식에 봇 모두 펼침');
    T::true(str_contains((string) $btn['props']['aria-expanded'], 'blk.open_all === true'), 'aria-expanded 도 같은 식');
    T::same(['click', 'setState', 'local'], [$btn['actions'][0]['type'] ?? null, $btn['actions'][0]['handler'] ?? null, $btn['actions'][0]['params']['target'] ?? null], '누르면 지역 상태');
    T::true(str_contains((string) ($btn['actions'][0]['params']['gbFaq'] ?? ''), '...(_local.gbFaq ?? {})'), '다른 블록 상태 유지(합치기)');
    T::same(false, isset($btn['actions'][0]['params']['merge']), '코어 기본 병합(깊은 병합) — 상태 값은 문자열이라 통째로 바뀐다');

    // the bot page expression evaluator (core PHP) — only when mounted
    if (! class_exists(\App\Seo\ExpressionEvaluator::class)) {
        fwrite(STDOUT, "건너뜀 [FAQ 봇 식] 코어 평가기 없음\n");

        return;
    }
    $ev = new \App\Seo\ExpressionEvaluator;
    // evaluate() takes the {{…}} template string (the layout value as it is)
    $ctx = static fn (bool $all, string $init = '|'): array => ['blk' => ['open_all' => $all, 'state_key' => 'e1-f-b1', 'open_init' => $init, 'a_class' => 'OPEN', 'a_closed_class' => 'SHUT'], 'fi' => 0, '_local' => []];
    T::same('OPEN', $ev->evaluate((string) $answer['props']['className'], $ctx(true)), '봇(모두 펼침) → 열린 클래스');
    T::same('true', $ev->evaluate((string) $btn['props']['aria-expanded'], $ctx(true)), '봇 aria-expanded true');
    T::same('SHUT', $ev->evaluate((string) $answer['props']['className'], $ctx(false)), '표식 없으면 닫힘(봇 평가기도 식을 해석함)');
    T::same('OPEN', $ev->evaluate((string) $answer['props']['className'], $ctx(false, '|0|')), '처음 펼침은 표식 없이도 열림');
});
