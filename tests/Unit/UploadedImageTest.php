<?php

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Http\Middleware\NoStoreResponse;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\HeroBlock;
use Plugins\G7\Builder\Schema\Blocks\ImageBlock;
use Plugins\G7\Builder\Schema\Blocks\UploadedPicture;
use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Store\RefUsage;
use Plugins\G7\Builder\Support\ImageStore;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * Uploaded images in blocks: the image block and the hero background take a reference to an uploaded image next to the
 * address they already had. With a reference the block draws a `<picture>`: 1280 and 2560 wide copies for wide
 * screens, the 640 square below 768px (shown 1:1). An image by address is drawn exactly as before.
 */

function g7b_ref(string $letter, int $w, int $h, string $ext = 'webp'): string
{
    return ImageRef::PREFIX.ImageRef::baseName(str_repeat($letter, 32), $w, $h, $ext);
}

/** The first admin layout node with the test id ([] when there is none). */
function g7b_one_node(mixed $tree, string $testId): array
{
    return g7b_ts_node($tree, $testId)[0] ?? [];
}

T::case('칸 — 올린 이미지 참조와 자르기 기준(선택 칸), 주소 칸은 그대로', function (): void {
    $f = (new ImageBlock)->fields();
    T::same(['src', 'upload', 'focus', 'alt'], array_slice(array_keys($f), 0, 4), '주소 칸 다음에 두 칸');
    T::same(['kind' => 'image', 'default' => ''], $f['src'], '주소 칸 선언 그대로');
    T::same(['kind' => 'upload_image', 'default' => '', 'address' => 'src', 'focus' => 'focus', 'optional' => true], $f['upload'], '참조 칸');
    T::same(['kind' => 'enum', 'values' => ['1', '2', '3', '4', '5', '6', '7', '8', '9'], 'default' => '5', 'optional' => true], $f['focus'], '자르기 기준 칸(기본 가운데)');
    $h = (new HeroBlock)->fields();
    T::same(['address' => 'bg_image', 'focus' => 'bg_focus', 'show_when' => ['background', 'image']], array_intersect_key($h['bg_upload'], ['address' => 1, 'focus' => 1, 'show_when' => 1]), '배너 배경 참조 칸');
    T::same(true, $h['bg_focus']['optional'] && $h['bg_upload']['optional'], '배너 두 칸도 선택 칸');

    $ref = g7b_ref('a', 2560, 1920);
    $old = FieldSanitizer::sanitizeAll($f, ['src' => '/a.png']);
    T::same(false, array_key_exists('upload', $old) || array_key_exists('focus', $old), '옛 블록에는 새 칸이 생기지 않음');
    $s = FieldSanitizer::sanitizeAll($f, ['upload' => $ref, 'focus' => '9']);
    T::same([$ref, '9'], [$s['upload'], $s['focus']], '참조·기준 저장');
    $bad = FieldSanitizer::sanitizeAll($f, ['upload' => 'https://example.com/a.png', 'focus' => '0']);
    T::same(['', '5'], [$bad['upload'], $bad['focus']], '참조 꼴이 아니면 빈 값, 밖 기준은 가운데');
    T::same([], FieldSanitizer::rejectedLinks($f, ['upload' => 'x']), '참조 칸은 「허용되지 않는 주소」 안내 대상이 아님');
});

T::case('이미지 블록 — 올린 이미지가 있으면 picture 재료, 없으면 옛 화면 데이터 그대로', function (): void {
    $b = new ImageBlock;
    $view = static fn (array $p): array => $b->view(FieldSanitizer::sanitizeAll($b->fields(), $p));
    $ref = g7b_ref('a', 2560, 1920);
    $plain = $view(['src' => '/a.png', 'alt' => '대체', 'fit' => 'cover']);
    T::same(false, isset($plain['has_picture']) || isset($plain['pic']), '주소 이미지에는 새 키 없음');
    T::same(json_encode($plain), json_encode($view(['src' => '/a.png', 'alt' => '대체', 'fit' => 'cover', 'upload' => '', 'focus' => '3'])), '빈 참조면 같은 바이트');
    T::same(false, str_contains($plain['img_class'], 'max-md'), '주소 이미지는 휴대폰에서도 원래 비율');

    $v = $view(['src' => '/a.png', 'upload' => $ref, 'focus' => '3', 'alt' => '대체']);
    T::same([true, true, $ref], [$v['has_image'], $v['has_picture'], $v['src']], '올린 이미지가 주소보다 먼저');
    T::same(['has_picture', 'pic'], array_slice(array_keys($v), -2), '새 키는 화면 데이터 끝에');
    T::same([
        'src' => $ref, 'width' => 1280, 'height' => 960,
        'srcset' => $ref.' 1280w, '.ImageRef::PREFIX.str_repeat('a', 32).'-2560x1920-x.webp 2560w', 'sizes' => '100vw',
        'square' => ImageRef::PREFIX.str_repeat('a', 32).'-2560x1920-s3.webp', 'square_size' => 640,
        'media' => '(max-width: 767px)', 'loading' => 'lazy', 'priority' => 'auto',
    ], $v['pic'], 'picture 재료');
    T::true(str_ends_with($v['img_class'], ' gbuilder:max-md:aspect-square gbuilder:max-md:object-cover'), '휴대폰 폭에서 1:1');

    $small = $view(['upload' => g7b_ref('b', 600, 400, 'png')]);
    T::same(['', '', '', 600, 400], [$small['pic']['square'], $small['pic']['srcset'], $small['pic']['sizes'], $small['pic']['width'], $small['pic']['height']], '작은 이미지: 정방형·폭 목록 없음');
    T::same(false, str_contains($small['img_class'], 'max-md'), '정방형 벌이 없으면 휴대폰에서도 원래 비율');
    T::same(true, $view(['upload' => $ref, 'caption_pos' => 'overlay', 'caption' => '설명'])['overlay'], '겹침 캡션은 올린 이미지에도 그대로');
    T::same(false, $view(['upload' => $ref, 'decorative' => true, 'alt' => 'x'])['alt'] !== '', '장식 이미지 규칙도 그대로');
});

T::case('배너(히어로) — 배경이 이미지일 때만 올린 배경을 쓰고, 휴대폰에서 1:1', function (): void {
    $b = new HeroBlock;
    $view = static fn (array $p): array => $b->view(FieldSanitizer::sanitizeAll($b->fields(), ['title' => '제목'] + $p));
    $ref = g7b_ref('c', 2400, 1600);
    $plain = $view(['background' => 'image', 'bg_image' => '/h.png']);
    T::same(false, isset($plain['has_bg_picture']) || isset($plain['pic']) || str_contains($plain['wrap_class'], 'max-md'), '주소 배경은 그대로');
    $v = $view(['background' => 'image', 'bg_image' => '/h.png', 'bg_upload' => $ref, 'bg_focus' => '2']);
    // the block view keeps the uploaded picture default (lazy) — the page builder makes the first picture eager
    T::same([true, true, $ref, 'lazy'], [$v['has_bg_image'], $v['has_bg_picture'], $v['bg_src'], $v['pic']['loading']], '올린 배경이 주소보다 먼저(곧바로 불러올지는 페이지에서 첫 그림일 때)');
    T::true(str_ends_with($v['pic']['square'], '-s2.webp') && str_ends_with($v['wrap_class'], ' gbuilder:max-md:aspect-square'), '정방형 벌과 1:1');
    T::true(str_contains($v['title_class'], 'gbuilder:text-white'), '이미지 배경 위 흰 글자 그대로');
    $off = $view(['background' => 'color', 'bg_color' => '#112233', 'bg_upload' => $ref]);
    T::same(false, isset($off['has_bg_picture']) || $off['has_bg_image'], '배경이 이미지가 아니면 올린 배경을 쓰지 않음');
});

T::case('화면 데이터 — sizes 는 섹션 폭과 열 수로, 첫 섹션의 첫 그림만 곧바로·높은 우선순위', function (): void {
    $ref = g7b_ref('a', 2560, 1920);
    $img = static fn (string $id, array $props = []): array => ['id' => $id, 'type' => 'image', 'props' => ['upload' => $ref] + $props];
    $section = static fn (string $id, string $width, array $columns): array => ['id' => $id, 'settings' => ['width' => $width, 'padding' => 'md', 'background' => ''], 'columns' => $columns];
    $config = ['sections' => [
        $section('s1', 'full', [['id' => 'c1', 'blocks' => [$img('b1'), $img('b2')]]]),
        $section('s2', 'outer', [['id' => 'c1', 'blocks' => [$img('b3')]], ['id' => 'c2', 'blocks' => [['id' => 'b4', 'type' => 'image', 'props' => ['src' => '/a.png']]]]]),
        $section('s3', 'content', [['id' => 'c1', 'blocks' => [$img('b5')]], ['id' => 'c2', 'blocks' => []], ['id' => 'c3', 'blocks' => []]]),
    ]];
    $builder = new PageViewBuilder(BlockRegistry::defaults());
    $view = $builder->build($config, 1);
    $pic = static fn (int $s, int $c, int $b): ?array => $view['sections'][$s]['cols'][$c]['blocks'][$b]['pic'] ?? null;
    T::same(['100vw', 'eager', 'high'], [$pic(0, 0, 0)['sizes'], $pic(0, 0, 0)['loading'], $pic(0, 0, 0)['priority']], '전체 폭 · 첫 그림');
    T::same(['100vw', 'lazy', 'auto'], [$pic(0, 0, 1)['sizes'], $pic(0, 0, 1)['loading'], $pic(0, 0, 1)['priority']], '같은 섹션의 둘째 그림은 늦게');
    // page side gutters and column gaps are taken off below the section's maximum width
    T::same(['(min-width: 1280px) 596px, calc((100vw - 88px) / 2)', 'lazy'], [$pic(1, 0, 0)['sizes'], $pic(1, 0, 0)['loading']], '와이드 2열');
    T::same(null, $pic(1, 1, 0), '주소 이미지에는 picture 재료 없음');
    T::same('(min-width: 960px) 283px, calc((100vw - 112px) / 3)', $pic(2, 0, 0)['sizes'], '본문 폭 3열');
    T::true(str_contains($view['sections'][0]['cols'][0]['blocks'][0]['img_class'], PageViewBuilder::SQUARE), '전체 폭: 바깥 모서리 사각 그대로');

    $late = $builder->build(['sections' => [$section('s1', 'full', [['id' => 'c1', 'blocks' => [['id' => 't', 'type' => 'image', 'props' => ['src' => '']]]]]), $section('s2', 'full', [['id' => 'c1', 'blocks' => [$img('b1')]]])]], 1);
    T::same(['lazy', 'auto'], [$late['sections'][1]['cols'][0]['blocks'][0]['pic']['loading'], $late['sections'][1]['cols'][0]['blocks'][0]['pic']['priority']], '둘째 섹션의 그림은 첫 화면 그림이 아님');
    T::same('eager', $builder->build($config, 1)['sections'][0]['cols'][0]['blocks'][0]['pic']['loading'], '다시 만들어도 같은 결과(앞 호출의 상태가 남지 않음)');
    $hero = $builder->build(['sections' => [$section('s1', 'outer', [['id' => 'c1', 'blocks' => [['id' => 'h', 'type' => 'hero', 'props' => ['title' => 't', 'background' => 'image', 'bg_upload' => $ref]]]]])]], 1);
    $hp = $hero['sections'][0]['cols'][0]['blocks'][0]['pic'];
    T::same(['(min-width: 1280px) 1216px, calc(100vw - 64px)', 'eager', 'high'], [$hp['sizes'], $hp['loading'], $hp['priority']], '배너 배경도 같은 규칙');

    $byAddress = ['id' => 't', 'type' => 'image', 'props' => ['src' => '/a.png']];
    $after = $builder->build(['sections' => [$section('s1', 'full', [['id' => 'c1', 'blocks' => [$byAddress, $img('b1')]]])]], 1);
    T::same(['lazy', 'auto'], [$after['sections'][0]['cols'][0]['blocks'][1]['pic']['loading'], $after['sections'][0]['cols'][0]['blocks'][1]['pic']['priority']], '주소 이미지 뒤의 올린 그림은 첫 그림이 아님');
    $heroFirst = ['id' => 'h', 'type' => 'hero', 'props' => ['title' => 't', 'background' => 'image', 'bg_image' => '/a.png']];
    $after = $builder->build(['sections' => [$section('s1', 'full', [['id' => 'c1', 'blocks' => [$heroFirst, $img('b1')]]])]], 1);
    T::same('lazy', $after['sections'][0]['cols'][0]['blocks'][1]['pic']['loading'], '주소 배경 배너 뒤의 올린 그림도');
    $empty = ['id' => 't', 'type' => 'image', 'props' => ['src' => '']];
    $plain = ['id' => 'h', 'type' => 'hero', 'props' => ['title' => 't', 'background' => 'color']];
    $after = $builder->build(['sections' => [$section('s1', 'full', [['id' => 'c1', 'blocks' => [$empty, $plain, $img('b1')]]])]], 1);
    T::same('eager', $after['sections'][0]['cols'][0]['blocks'][2]['pic']['loading'], '그림이 없는 블록 뒤라면 첫 그림');
});

T::case('레이아웃 — 올린 이미지는 g7-builder.Picture 안의 Img, 주소 이미지는 옛 노드', function (): void {
    foreach (['home.json', 'page-show.json'] as $file) {
        $json = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/'.$file);
        T::same(4, substr_count($json, '"name": "g7-builder.Picture"') + substr_count($json, '"name":"g7-builder.Picture"'), $file.': Picture 4곳(이미지 링크 있음·없음, 배너 배경, 슬라이드)');
        T::same(3, substr_count($json, '"square": "{{blk.pic?.square ?? \'\'}}"') + substr_count($json, '"square":"{{blk.pic?.square ?? \'\'}}"'), $file.': 정방형 벌 주소는 서버 값');
        T::true(str_contains($json, "blk.has_link !== true && blk.has_picture !== true") && str_contains($json, "blk.has_link !== true && blk.has_picture === true"), $file.': 둘 중 하나만 그림');
        T::true(str_contains($json, "blk.type === 'hero' && blk.has_bg_image === true && blk.has_bg_picture !== true") && str_contains($json, "blk.type === 'hero' && blk.has_bg_picture === true"), $file.': 배너 배경도 둘 중 하나');
        T::same(0, substr_count($json, '<picture'), $file.': 레이아웃에 HTML 문자열 없음');
    }
});

T::case('화면 스크립트 — Picture 는 저장된 정방형 벌 주소와 max-width 조건만 source 로 넣는다', function (): void {
    foreach (['resources/js/main.js', 'dist/js/plugin.iife.js'] as $file) {
        $src = (string) file_get_contents(dirname(__DIR__, 2).'/'.$file);
        T::true(str_contains($src, "registerExtensionComponent(PICTURE, Picture, { name: PICTURE, type: 'composite' })") && str_contains($src, "var PICTURE = ID + '.Picture'"), $file.': 등록 이름 g7-builder.Picture');
        T::true(str_contains($src, 'SQUARE_URL.test(props.square)') && str_contains($src, 'MEDIA_RULE.test(props.media)'), $file.': 두 값 모두 꼴 검사');
        // the build has its indentation taken out (g7b_js_has also looks for the piece as the build leaves it)
        T::true(g7b_js_has($src, "React.createElement(\n            'picture'") && str_contains($src, "React.createElement('source'"), $file.': picture · source 요소');
        T::same(0, substr_count($src, 'innerHTML') + substr_count($src, 'dangerouslySetInnerHTML'), $file.': HTML 문자열을 넣지 않음');
        T::true(str_contains($src, "registerHandler(ID + '.setImage', setImage") && str_contains($src, '!IMAGE_REF.test(p.url)') && str_contains($src, '!FIELD_RULE.test(p.field)') && str_contains($src, 'var FIELD_RULE = /^(?:[a-z]{1,12}_)?upload$/;') && str_contains($src, "local.gbImgBusy !== p.block + ':' + p.field"), $file.': 이미지 넣기 핸들러 — 참조 꼴·칸 이름·올리기 표식');
    }
    $rule = '/^\/api\/plugins\/g7-builder\/images\/[a-f0-9]{32}-[1-9][0-9]{0,3}x[1-9][0-9]{0,4}-s[1-9]\.(?:webp|jpg|png)$/';
    T::same(1, preg_match($rule, ImageRef::picture(g7b_ref('a', 2560, 1920), 7)['square_src']), '서버가 주는 정방형 주소는 스크립트 규칙에 맞음');
    T::same(0, preg_match($rule, g7b_ref('a', 2560, 1920)), '다른 벌 주소는 source 가 되지 않음');
    T::same(1, preg_match('/^\(max-width: [1-9][0-9]{2,3}px\)$/', UploadedPicture::NARROW), '서버가 주는 조건도 규칙에 맞음');
    T::same(1, preg_match('/^\/api\/plugins\/g7-builder\/images\/[a-f0-9]{32}-[1-9][0-9]{0,3}x[1-9][0-9]{0,4}\.(?:webp|jpg|png)$/', g7b_ref('a', 2560, 1920)), '참조는 이미지 넣기 핸들러 규칙에 맞음');
});

T::case('라우트·응답 — 공개 읽기는 이름 꼴 고정, 올리기·지우기는 관리자 묶음 안, 찾은 파일만 오래 캐시', function (): void {
    $routes = (string) file_get_contents(dirname(__DIR__, 2).'/src/routes/api.php');
    $admin = (int) strpos($routes, "Route::prefix('admin')");
    T::true($admin > 0, '관리자 묶음 있음');
    $public = (int) strpos($routes, "Route::get('images/{name}', [ImageController::class, 'show'])");
    T::true($public > 0 && $public < $admin, '공개 읽기는 관리자 묶음 밖');
    foreach (["Route::get('images', [ImageAdminController::class, 'index'])", "Route::post('images', [ImageAdminController::class, 'store'])", "Route::delete('images/{name}', [ImageAdminController::class, 'destroy'])"] as $line) {
        T::true((int) strpos($routes, $line) > $admin, '관리자 묶음 안: '.$line);
    }
    T::true(str_contains($routes, "->where('name', ImageRef::ROUTE_PATTERN)") && str_contains($routes, "->where('name', ImageRef::BASE_ROUTE_PATTERN)"), '이름 꼴 제약');
    T::true(str_contains($routes, "->middleware(['throttle:'.BuilderServiceProvider::IMAGE_READ_LIMIT])") && str_contains($routes, "->middleware('throttle:'.BuilderServiceProvider::IMAGE_UPLOAD_LIMIT)"), '따로 세는 한도');
    T::true(str_contains($routes, "->middleware(['auth:sanctum', 'permission:admin,g7-builder.pages.manage'])"), '관리자 묶음 권한 그대로');
    foreach ([[str_repeat('a', 32).'-2560x1920.webp', 1], [str_repeat('a', 32).'-2560x1920-x.jpg', 1], [str_repeat('a', 32).'-2560x1920-s9.png', 1], ['../'.str_repeat('a', 32).'-2560x1920.webp', 0], [str_repeat('a', 32).'-2560x1920.svg', 0], [str_repeat('a', 32).'.webp', 0]] as [$name, $ok]) {
        T::same($ok, preg_match('/^(?:'.ImageRef::ROUTE_PATTERN.')$/D', $name), '공개 이름 꼴: '.$name);
    }
    T::same(0, preg_match('/^(?:'.ImageRef::BASE_ROUTE_PATTERN.')$/D', str_repeat('a', 32).'-2560x1920-x.webp'), '지우기는 기준 이름만');

    $provider = (string) file_get_contents(dirname(__DIR__, 2).'/src/Providers/BuilderServiceProvider.php');
    T::true(str_contains($provider, "RateLimiter::for(self::IMAGE_UPLOAD_LIMIT, static fn (Request \$r): Limit => Limit::perMinute(30)->by('iu'"), '올리기 한도: 사용자당 분당 30회(아이콘과 같음, 따로 셈)');
    T::true(str_contains($provider, "RateLimiter::for(self::IMAGE_READ_LIMIT, static fn (Request \$r): Limit => Limit::perMinute(1200)->by('i'"), '읽기 한도: 주소당 분당 1200회');
    $h = ImageStore::headers(str_repeat('a', 32).'-2560x1920-s5.webp');
    T::same(['image/webp', 'nosniff', "default-src 'none'; sandbox"], [$h['Content-Type'], $h['X-Content-Type-Options'], $h['Content-Security-Policy']], '머리');
    T::same('images', ImageStore::CATEGORY, '아이콘과 다른 하위 폴더');
    $req = g7b_fake_route_request(...);
    $res = g7b_fake_status_response(...);
    T::same(true, NoStoreResponse::isPublicFile($req('api.plugins.g7-builder.images.show'), $res(200)), '찾은 이미지');
    T::same(false, NoStoreResponse::isPublicFile($req('api.plugins.g7-builder.images.show'), $res(404)), '없는 이미지 → 캐시 금지');
    T::same(false, NoStoreResponse::isPublicFile($req('api.plugins.g7-builder.admin.images.index'), $res(200)), '관리자 목록 → 캐시 금지');
});

T::case('쓰임 — 발행본·초안·프리셋 칸이면 current, 이력에만 있으면 history, 없으면 unused', function (): void {
    G7bDb::reset();
    $cfg = static fn (string $ref): string => (string) json_encode(['sections' => [['columns' => [['blocks' => [['type' => 'image', 'props' => ['upload' => $ref]]]]]]]]);
    [$a, $b, $c, $d, $e] = array_map(static fn (string $x): string => g7b_ref($x, 800, 600), ['a', 'b', 'c', 'd', 'e']);
    $name = static fn (string $ref): string => substr($ref, strlen(ImageRef::PREFIX));
    G7bDb::insert('builder_pages', ['page_key' => 'home', 'status' => 'published', 'config' => $cfg($a)]);
    G7bDb::insert('builder_pages', ['page_key' => 'home', 'status' => 'draft', 'config' => $cfg($b)]);
    G7bDb::insert('builder_pages', ['page_key' => 'slot-1', 'status' => 'preset', 'config' => $cfg($c)]);
    G7bDb::insert('builder_page_history', ['page_key' => 'home', 'config' => $cfg($d)]);
    G7bDb::insert('builder_page_history', ['page_key' => 'home', 'config' => $cfg($a)]);
    T::same([$name($a) => 'current', $name($b) => 'current', $name($c) => 'current', $name($d) => 'history', $name($e) => 'unused'],
        (new RefUsage)->of(array_map($name, [$a, $b, $c, $d, $e]), ImageRef::collect(...)), '쓰임');
});

T::case('관리자 — 이미지 칸: 미리보기 칸·주소·고르기·자르기 기준 아홉, 쓸 수 없으면 흐리게 + 이유', function (): void {
    $l = g7b_ts_layout();
    $json = (string) json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach (['image-upload', 'hero-bg_upload'] as $f) {
        $t = 'gbuilder-admin-f-'.$f;
        foreach (['-cell', '-frame', '-preview', '-clear', '-busy', '-state', '-focus-label', '-error'] as $part) {
            T::same(1, substr_count($json, '"data-testid":"'.$t.$part.'"'), $f.$part.' 1개');
        }
        T::same(1, substr_count($json, '"data-testid":"'.$t.'-upload-{{ci + 1}}-{{bi + 1}}"'), $f.' 파일 입력 1개');
        T::same(1, substr_count($json, '"data-testid":"'.$t.'-pick-{{ci + 1}}-{{bi + 1}}"'), $f.' 고르기 단추 1개');
    }
    $up = g7b_one_node($l,'gbuilder-admin-f-image-upload-upload-{{ci + 1}}-{{bi + 1}}');
    T::same(['file', '.png,.webp,.jpg,.jpeg'], [$up['props']['type'] ?? null, $up['props']['accept'] ?? null], '누르면 바로 파일 고르기(PNG·WebP·JPG)');
    T::same(['handler' => 'g7-builder.uploadStart', 'params' => ['kind' => 'Img', 'file' => '{{$event.target.files[0]}}']], $up['actions'][0]['actions'][1] ?? null, 'the picked file is noted before the upload');
    $call = $up['actions'][0]['actions'][2] ?? [];
    T::same(['apiCall', AdminLayoutGenerator::IMAGES_API, 'POST', 'multipart/form-data', ['image' => '{{$event.target.files[0]}}']],
        [$call['handler'] ?? null, $call['target'] ?? null, $call['params']['method'] ?? null, $call['params']['contentType'] ?? null, $call['params']['body'] ?? null], '고르자마자 올림');
    $ok = $call['onSuccess'][0] ?? [];
    T::same(['g7-builder.setImage', '{{blk.id}}', 'upload', '{{response.data.url}}'], [$ok['handler'] ?? null, $ok['params']['block'] ?? null, $ok['params']['field'] ?? null, $ok['params']['url'] ?? null], '참조는 지금 편집 중인 구성의 그 블록에');
    T::same('{{$event.target.files[0]}}', $ok['params']['file'] ?? null, 'the answer carries its picked file');
    $done = ['handler' => 'g7-builder.uploadDone', 'params' => ['kind' => 'Img', 'key' => "{{(blk.id + ':upload')}}", 'file' => '{{$event.target.files[0]}}']];
    T::same($done, $call['onSuccess'][1] ?? null, 'the end of this upload: its own mark only');
    T::same(['g7-builder.uploadDone', $done['params'] + ['msg' => '{{error.message}}']], [$call['onError'][0]['handler'] ?? null, $call['onError'][0]['params'] ?? null], '거부 사유는 칸 아래 한 줄');
    T::true(in_array('g7-builder.setImage', AdminLayoutGenerator::ALLOWED_HANDLERS, true), '허용 핸들러 목록');

    $focus = g7b_one_node($l,'gbuilder-admin-f-image-upload-focus-9');
    T::true(str_contains((string) $focus['props']['disabled'], "String(blk.props?.upload ?? '') !== ''") && str_contains((string) $focus['props']['disabled'], 'has_square === true'), '올린 이미지 + 정방형 벌이 있을 때만 쓸 수 있음');
    T::true(str_contains((string) $focus['props']['title'], 'focus_off.none') && str_contains((string) $focus['props']['title'], 'focus_off.small'), '흐린 이유 두 가지');
    T::true(str_contains((string) json_encode($focus['actions']), "focus: '9'"), '누르면 기준 9');
    T::same('$t:g7-builder.admin.focus.9', $focus['props']['aria-label'], '이름 = 자리');
    $addr = g7b_one_node($l,'gbuilder-admin-f-image-src');
    T::true(str_contains((string) json_encode($addr['actions']), 'src: $event.target.value'), '주소 칸은 그 칸 안에서 그대로 주소를 씀');
    T::same(1, substr_count($json, '"data-testid":"gbuilder-admin-f-hero-bg_image"'), '배너 배경 주소 칸도 1개');
    $cell = g7b_one_node($l, 'gbuilder-admin-f-hero-bg_upload-cell');
    T::true($cell !== [], '배너 배경 칸');
    // laid out by the width of the field around it (a block form can be a narrow column on a wide screen)
    T::same(2, substr_count($json, '"className":"gbuilder:flex gbuilder:flex-col gbuilder:gap-1 gbuilder:@container"'), '이미지 칸을 감싼 칸이 폭 기준(이미지·배너 배경)');
    $row = (string) $cell['props']['className'];
    T::true(str_contains($row, 'gbuilder:grid-cols-[repeat(3,32px)_minmax(0,1fr)]') && str_contains($row, 'gbuilder:@md:grid-cols-[112px_minmax(0,1fr)_repeat(3,26px)]'), '좁으면 미리보기 칸 + 글, 넓으면 끝에 자르기 기준 세 열');
    $f1 = (string) g7b_one_node($l, 'gbuilder-admin-f-image-upload-focus-1')['props']['className'];
    $f9 = (string) g7b_one_node($l, 'gbuilder-admin-f-image-upload-focus-9')['props']['className'];
    T::true(str_contains($f1, 'gbuilder:col-start-1 gbuilder:row-start-6 gbuilder:@md:col-start-3 gbuilder:@md:row-start-2') && str_contains($f9, 'gbuilder:col-start-3 gbuilder:row-start-8 gbuilder:@md:col-start-5 gbuilder:@md:row-start-4'), '자르기 기준 3 × 3: 좁으면 미리보기 칸 아래, 넓으면 칸 끝');
    // a span class sets start and end together: wherever the wide layout changes a span it names the start again
    foreach (['-frame', '-busy', '-clear'] as $part) {
        T::true(str_contains((string) g7b_one_node($l, 'gbuilder-admin-f-image-upload'.$part)['props']['className'], 'gbuilder:@md:col-span-1 gbuilder:@md:col-start-1'), '넓은 배치: 미리보기 칸 부품은 첫 열에 고정 '.$part);
    }
    T::true(str_contains((string) g7b_one_node($l, 'gbuilder-admin-f-image-upload-state')['props']['className'], 'gbuilder:@md:row-span-1 gbuilder:@md:row-start-3'), '넓은 배치: 상태 글자는 셋째 줄에 고정');
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    T::true(str_contains($css, 'container-type') && str_contains($css, '@container (width >= 28rem)'), '빌드된 CSS 에 칸 폭 규칙');
    T::same(1, substr_count($json, '"if":'.json_encode(g7b_open_if("{{blk.type === 'hero' && (blk.props?.background ?? 'none') === 'image'}}"), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), '배경이 이미지일 때만: 올린 배경 칸(주소 칸은 그 칸 안, 덮개는 설정 표 안에서 흐림)');
});

T::case('관리자 — 「올린 파일」: 아이콘·이미지 탭, 이미지 줄(가장 큰 벌의 크기·저장 벌·쓰임), 지우기는 흐림 + 이유', function (): void {
    $l = g7b_ts_layout();
    $json = (string) json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $toggle = g7b_one_node($l,'gbuilder-admin-icons-toggle');
    T::same('$t:g7-builder.admin.files_title', $toggle['text'] ?? null, '머리줄 단추 「올린 파일」');
    foreach (['icons', 'images'] as $t) {
        $tab = g7b_one_node($l,'gbuilder-admin-files-tab-'.$t);
        T::same(['target' => 'local', 'filesImages' => $t === 'images'], $tab['actions'][0]['params'] ?? null, $t.' 탭');
    }
    T::same(1, substr_count($json, '"data-testid":"gbuilder-admin-icons-list"') + 0, '아이콘 목록');
    $list = g7b_one_node($l,'gbuilder-admin-images');
    T::same('{{_local.filesImages === true}}', $list['if'] ?? null, '이미지 탭일 때만');
    $row = $list['children'][0] ?? [];
    T::same('{{gbuilderImages?.data?.images ?? []}}', $row['iteration']['source'] ?? null, '이미지마다 한 줄');
    foreach (['size', 'bytes', 'usage-current', 'usage-history', 'usage-unused', 'delete', 'reason'] as $part) {
        T::same(1, substr_count($json, '"data-testid":"gbuilder-admin-image-'.$part.'-{{im.name}}"'), '줄: '.$part);
    }
    $del = g7b_one_node($l,'gbuilder-admin-image-delete-{{im.name}}');
    T::same("{{im.usage === 'current'}}", $del['props']['disabled'] ?? null, '쓰는 이미지는 지우기 흐림');
    $reason = g7b_one_node($l,'gbuilder-admin-image-reason-{{im.name}}');
    T::true(str_contains((string) $reason['props']['className'], 'gbuilder:invisible'), '이유 자리는 늘 있음(줄이 움직이지 않음)');
    T::true(str_contains($json, AdminLayoutGenerator::IMAGES_API."/{{_global.gbuilderImageDel?.name}}{{_global.gbuilderImageDel?.usage === 'history' ? '?confirm=history' : ''}}"), '이력에서만 쓰면 확인을 붙여 지움');
    $pick = g7b_one_node($l,'gbuilder-admin-image-pick-{{im.name}}');
    T::same('{{_global.gbImgList ?? []}}', $pick['iteration']['source'] ?? null, '고르기 창: 올린 이미지 타일');
    T::true(str_contains((string) json_encode($pick['actions']), '$parent._local') && str_contains((string) json_encode($pick['actions']), 'upload: im.url') && str_contains((string) json_encode($pick['actions']), 'bg_upload: im.url'), '고르면 그 블록의 그 칸에(이미지·배너 배경)');
    foreach (['ko', 'en'] as $lang) {
        $t = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/'.$lang.'.json'), true);
        T::same(9, count($t['admin']['focus'] ?? []), $lang.': 자르기 기준 이름 아홉');
        T::true(($t['admin']['files_title'] ?? '') !== '' && ($t['admin']['files_tab']['images'] ?? '') !== '' && ($t['editor']['data_source']['gbuilderImages'] ?? '') !== '', $lang.': 문구');
        T::same(false, str_contains((string) ($t['admin']['image_hint'] ?? ''), '아직 없습니다') || str_contains((string) ($t['admin']['image_hint'] ?? ''), 'not available yet'), $lang.': 「업로드는 아직 없습니다」 안내는 지움');
    }
    foreach (['ko', 'en'] as $lang) {
        $m = require dirname(__DIR__, 2).'/lang/'.$lang.'/messages.php';
        foreach (['uploaded', 'reused', 'missing', 'rejected_empty', 'rejected_too_large', 'rejected_type', 'rejected_content', 'rejected_mismatch', 'rejected_animated', 'rejected_trailing', 'rejected_too_long', 'rejected_too_many_pixels', 'rejected_unsupported', 'save_failed', 'not_found', 'in_use', 'history_confirm', 'deleted'] as $k) {
            T::true(is_string($m['image_'.$k] ?? null) && $m['image_'.$k] !== '', $lang.': 응답 문구 image_'.$k);
        }
    }
});
