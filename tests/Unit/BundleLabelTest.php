<?php

use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Support\BundleLabel;
use Plugins\G7\Builder\Support\RenameGuard;

/*
 * 2a 명령서 5-2(C2) — 묶음 이름(키) 변경 불가·표시 이름(1~50자, 출력 때 이스케이프).
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

T::case('2a 5-2 표시 이름 다듬기 — 1~50자, 앞뒤 공백 제거, 줄바꿈·제어·서식 문자 거부', function (): void {
    T::same('UI 시험', BundleLabel::clean('UI 시험'), '그대로');
    T::same('가', BundleLabel::clean("  가\t "), '앞뒤 공백(탭 포함) 제거');
    T::same('가', BundleLabel::clean("\u{3000}가\u{3000}"), '앞뒤 전각 공백 제거');
    T::same(str_repeat('가', 50), BundleLabel::clean(str_repeat('가', 50)), '50자(글자 수)');
    foreach (['', '   ', "\u{3000}", str_repeat('가', 51), "가\n나", "가\r나", "가\t나", "가\u{0007}나", "가\u{200B}나", "가\u{202E}나", "가\u{2028}나", "\xff\xfe"] as $bad) {
        T::same(null, BundleLabel::clean($bad), '거부: '.json_encode($bad));
    }
    foreach ([null, 1, true, ['가']] as $bad) {
        T::same(null, BundleLabel::clean($bad), '거부(타입): '.json_encode($bad));
    }
    $tag = '<script>alert(1)</script> & "x"';
    T::same($tag, BundleLabel::clean($tag), '태그·따옴표는 바꾸지 않고 저장(출력 때 이스케이프)');
    T::same('&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;x&quot;', BundleLabel::escape($tag), 'HTML 로 낼 때 이스케이프');
});

T::case('2a 5-2 이름 변경 시도 판정 — 주소와 다른 키·이름이 본문에 있으면 거부', function (): void {
    $k = 'embed-a';
    T::same(false, RenameGuard::attempted([], $k), '빈 본문');
    T::same(false, RenameGuard::attempted(['config' => ['sections' => []], 'label' => 'x'], $k), '구성·표시 이름만');
    T::same(false, RenameGuard::attempted(['page' => 'embed-a', 'page_key' => 'embed-a', 'key' => 'embed-a', 'name' => 'a'], $k), '같은 값은 바꾸는 것이 아님');
    foreach ([['page' => 'embed-b'], ['page_key' => 'embed-b'], ['key' => 'embed-b'], ['name' => 'b'], ['name' => 'embed-a'], ['page' => null], ['name' => null], ['key' => ['embed-a']], ['name' => 'A']] as $body) {
        T::same(true, RenameGuard::attempted($body, $k), '거부: '.json_encode($body));
    }
    T::same(true, RenameGuard::attempted(['name' => 'home'], 'home'), '홈은 이름 칸 자체가 없다(판정 불가 → 거부 쪽)');
});

T::case('2a 5-2 저장소 — 표시 이름만 바뀌고 키는 그대로, 홈·없는 묶음은 바뀌지 않음', function (): void {
    G7bDb::reset();
    $b = new BundleStore;
    $b->create('embed-a', '처음', 1);
    T::same(true, $b->setLabel('embed-a', '<b>둘째</b>', 2), '바꿈');
    T::same('<b>둘째</b>', $b->label('embed-a'), '받은 글자 그대로 저장');
    T::same(['embed-a'], array_column(G7bDb::$tables['builder_pages'], 'page_key'), '키 그대로(줄 하나)');
    T::same(false, $b->setLabel('embed-b', 'x', 1), '없는 묶음');
    T::same(false, $b->setLabel('home', 'x', 1), '홈 표시 이름은 저장소에 없다(언어 파일 고정)');
    T::same(null, $b->label('home'), '홈 기록 없음');
});

T::case('2a 5-2 입구 — 이름 변경 입구 없음, 표시 이름 라우트는 묶음 키만, 저장도 이름 변경 판정', function (): void {
    $root = dirname(__DIR__, 2);
    $routes = (string) file_get_contents($root.'/src/routes/api.php');
    T::same(0, preg_match('/rename/i', $routes), '라우트에 rename 없음');
    T::same(1, substr_count($routes, "Route::patch('bundles/{page}'"), '표시 이름 라우트 1');
    T::true(str_contains($routes, "->where('page', 'embed-[a-z0-9-]{1,32}')"), '표시 이름 라우트는 묶음 키만(홈 입구 없음)');
    $ctl = (string) file_get_contents($root.'/src/Http/Controllers/Admin/BundleAdminController.php');
    T::same(0, preg_match('/function\s+rename/i', $ctl), '이름 변경 메서드 없음');
    $fn = substr($ctl, (int) strpos($ctl, 'function updateLabel('));
    T::true(strpos($fn, 'RenameGuard::attempted') < strpos($fn, 'BundleLabel::clean'), '표시 이름 바꾸기 안에서 이름 변경 판정이 먼저');
    $store = (string) file_get_contents($root.'/src/Store/BundleStore.php');
    T::same(0, preg_match("/update\(\[[^\]]*'page_key'/", $store), '저장소가 page_key 를 바꾸는 update 없음');
    $page = (string) file_get_contents($root.'/src/Http/Controllers/Admin/PageAdminController.php');
    T::true(str_contains($page, 'PageKeys::isEmbed($page) && RenameGuard::attempted($request->all(), $page)'), '초안 저장(묶음)도 이름 변경 거부');
});
