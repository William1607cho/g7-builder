<?php

use Plugins\G7\Builder\Embed\PageLinker;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PresetApplier;

/*
 * Preset slots 1–4: one `builder_pages` row per overwritten slot (key `preset-N`, status `preset`), the bundled file
 * otherwise; never a template, a page code or a page row; applying a slot uses its current content.
 * Runs the real store classes on the in-memory database fake.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

function g7b_slot_cfg(string $title): array
{
    return (new PageSanitizer(BlockRegistry::defaults()))->sanitize(['_meta' => ['version' => 1], 'sections' => [
        ['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => $title]]]]]],
    ]])->config;
}

T::case('슬롯 번호 — 문자열 1~4 와 정수 1~4 만', function (): void {
    foreach (['1' => 1, '2' => 2, '3' => 3, '4' => 4] as $in => $out) {
        T::same($out, PresetSlots::number((string) $in), '받음: '.$in);
        T::same($out, PresetSlots::number($out), '정수 받음: '.$out);
    }
    foreach (['0', '5', '01', ' 1', '1 ', '+1', '1.0', '١', 'community', '', ['1'], null, 0, 5, 1.0] as $bad) {
        T::same(null, PresetSlots::number($bad), '거부: '.json_encode($bad));
    }
    T::same(['preset-1', 'preset-4'], [PresetSlots::key(1), PresetSlots::key(4)], '키');
    T::same(PresetRegistry::IDS, array_values(PresetSlots::DEFAULTS), '슬롯 1~4 기본값 = 기본 프리셋 4종 순서');
});

T::case('덮어쓰기·읽기·되돌리기 — 슬롯마다 한 줄, 다시 쓰면 바꿈, 되돌리면 줄 없음', function (): void {
    G7bDb::reset();
    $slots = new PresetSlots;
    T::same(null, $slots->find(2), '처음엔 기본값(줄 없음)');
    $slots->save(2, g7b_slot_cfg('첫'), '소개 템플릿', 'embed-about', 1, 7);
    $row = (new PresetSlots)->find(2);
    T::same(['소개 템플릿', 'embed-about', '첫'], [$row['label'], $row['from'], $row['page']['sections'][0]['columns'][0]['blocks'][0]['props']['title'] ?? null], '이름·출처·구성');
    $hash = $row['hash'];
    (new PresetSlots)->save(2, g7b_slot_cfg('둘'), '소개 템플릿', 'embed-about', 1, 7);
    $rows = array_values(array_filter(G7bDb::$tables['builder_pages'], static fn (array $r): bool => $r['page_key'] === 'preset-2'));
    T::same([1, 'preset'], [count($rows), $rows[0]['status']], '슬롯 줄 하나(상태 preset)');
    T::true((new PresetSlots)->find(2)['hash'] !== $hash, '다시 쓰면 캐시 표식 칸이 바뀜');
    T::same([true, false], [(new PresetSlots)->reset(2), (new PresetSlots)->reset(2)], '되돌리기 — 줄이 있었음 / 이미 기본값');
    T::same(null, (new PresetSlots)->find(2), '기본값으로');
    T::same(false, (new PresetSlots)->reset(9), '없는 번호');
});

T::case('카드 4장 — 기본값은 파일 이름·설명, 덮어쓴 슬롯은 템플릿 이름·출처·기본값 이름', function (): void {
    G7bDb::reset();
    $files = new PresetRegistry(dirname(__DIR__, 2));
    (new PresetSlots)->save(3, g7b_slot_cfg('x'), '', 'home', 1, null);
    $cards = (new PresetSlots)->cards($files);
    T::same([1, 2, 3, 4], array_column($cards, 'slot'), '슬롯 차례');
    T::same([false, false, true, false], array_column($cards, 'modified'), '3번만 덮어씀');
    T::same(['', 'home', (string) $files->get('landing')['name']], [$cards[2]['name'], $cards[2]['from'], $cards[2]['default_name']], '홈에서 온 슬롯 — 이름 빈 값(화면은 「홈」)·기본값 이름');
    T::same([(string) $files->get('community')['name'], (string) $files->get('community')['description']], [$cards[0]['name'], $cards[0]['description']], '기본값 슬롯');
});

T::case('목록·키·본문 코드에 슬롯이 나오지 않음 — 템플릿 목록·묶음 확인·페이지 키·초안/게시 조회', function (): void {
    G7bDb::reset();
    (new BundleStore)->create('embed-about', '소개', 1);
    foreach ([1, 2, 3, 4] as $n) {
        (new PresetSlots)->save($n, g7b_slot_cfg('s'.$n), '소개', 'embed-about', 1, 1);
    }
    T::same(['home', 'embed-about'], array_column((new BundleStore)->all(), 'key'), '템플릿 목록에 없음');
    T::same(1, (new BundleStore)->count(), '묶음 수에 안 셈');
    foreach (['preset-1', 'preset-4'] as $key) {
        T::same([false, false, false], [PageKeys::isValid($key), (new BundleStore)->exists($key), (new PageAccess(new BundleStore))->known($key)], $key.' — 페이지 키 아님');
        T::same([null, null], [(new PageStore)->find($key, PageStore::STATUS_DRAFT), (new PageStore)->find($key, PageStore::STATUS_PUBLISHED)], $key.' — 초안·게시본 조회에 안 나옴');
    }
    // a page body code with the name `preset-1` points to the template `embed-preset-1`, never to the slot row
    T::same(['preset-1'], PageLinker::names('<p>[빌더페이지내용:preset-1]</p>'), '본문 코드 이름');
    T::same('embed-preset-1', 'embed-'.PageLinker::names('<p>[빌더페이지내용:preset-1]</p>')[0], '본문 코드는 embed- 템플릿 키로만');
    T::same(false, (new BundleStore)->exists('embed-preset-1'), '그 템플릿은 없음(빈 자리)');
});

T::case('적용 — 슬롯 번호면 지금 내용(덮어쓴 구성, 아니면 기본값), 이력 표식은 preset-N / 기본 id', function (): void {
    G7bDb::reset();
    [$applier, $store] = g7b_slot_applier();
    $r = $applier->apply('home', '2', 1);
    T::same([true, 'magazine'], [$r['ok'], $r['preset']], '기본값 슬롯 → 매거진형 파일');
    (new PresetSlots)->save(2, g7b_slot_cfg('덮어쓴 구성'), '소개', 'embed-about', 1, 1);
    [$applier, $store] = g7b_slot_applier();
    $r = $applier->apply('home', '2', 1);
    T::same([true, 'preset-2'], [$r['ok'], $r['preset']], '덮어쓴 슬롯');
    T::same('덮어쓴 구성', $store->find('home', PageStore::STATUS_DRAFT)['config']['sections'][0]['columns'][0]['blocks'][0]['props']['title'] ?? null, '초안에 덮어쓴 구성');
    T::same([true, 'landing'], [$applier->apply('home', 'landing', 1)['ok'], 'landing'], '문자열 id 도 그대로');
    T::same('invalid_preset', $applier->apply('home', '5', 1)['error'], '없는 번호');
});

/** @return array{0: PresetApplier, 1: PageStore} */
function g7b_slot_applier(): array
{
    $store = new PageStore;

    return [new PresetApplier($store, new PageSanitizer(BlockRegistry::defaults()), new G7bBackupInvalidator, new \Plugins\G7\Builder\Presets\PresetSource(new PresetRegistry(dirname(__DIR__, 2)), new PresetSlots), new G7bAdminBoards), $store];
}
