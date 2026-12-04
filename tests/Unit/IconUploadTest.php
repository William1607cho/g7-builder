<?php

use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Support\IconImage;

/*
 * Uploaded icons: only PNG, WebP and JPEG whose extension and content agree, at most 256 KB and 512 × 512 px. SVG and
 * anything else are refused. The server names the file from its content (same content → same file). Where the server
 * can decode images, the file is encoded again (metadata and anything after the image go away); otherwise only images
 * that end where their format says are taken.
 */

const G7B_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAQAAAADCAIAAAA7ljmRAAAAFElEQVR4nGM8ISfHAANMDEgAhQMAJtoBCkAAOw8AAAAASUVORK5CYII=';
const G7B_JPG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAADAAQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDkKKKK8U/TD//Z';
const G7B_WEBP = 'UklGRjoAAABXRUJQVlA4IC4AAACwAQCdASoEAAMAAUAmJaACdLoABDAAAP7x3I/4DdfFtMv/vYL/3YL/3YL/WwAA';
const G7B_WIDE = 'iVBORw0KGgoAAAANSUhEUgAAAgEAAAACCAIAAABOj5ixAAAAGUlEQVR4nO3BAQEAAACCIP+vbkhAAQAAbwYMCAABYwXxCAAAAABJRU5ErkJggg==';

T::case('아이콘 업로드 — 받는 것: PNG·WebP·JPEG(확장자와 내용이 맞을 때), 크기·가로세로 기록', function (): void {
    foreach ([['png', G7B_PNG], ['jpg', G7B_JPG], ['jpeg', G7B_JPG], ['webp', G7B_WEBP], ['PNG', G7B_PNG]] as [$ext, $b64]) {
        $r = IconImage::inspect(base64_decode($b64), $ext);
        T::same([true, null], [$r['ok'], $r['reason']], $ext.' 받음');
        T::same([4, 3], [$r['width'], $r['height']], $ext.' 크기');
    }
    T::same('jpg', IconImage::inspect(base64_decode(G7B_JPG), 'jpeg')['type'], 'jpeg → jpg 로 맞춤');
});

T::case('아이콘 업로드 — 거부: SVG·확장자만 바꾼 파일·내용과 다른 확장자·빈 파일·256KB 초과·512px 초과·모르는 확장자', function (): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
    $cases = [
        ['svg', $svg, 'type'],
        ['png', $svg, 'content'],
        ['jpg', base64_decode(G7B_PNG), 'mismatch'],
        ['png', base64_decode(G7B_WEBP), 'mismatch'],
        ['gif', base64_decode(G7B_PNG), 'type'],
        ['', base64_decode(G7B_PNG), 'type'],
        ['png', '', 'empty'],
        ['png', base64_decode(G7B_PNG).str_repeat("\0", IconImage::MAX_BYTES), 'too_large'],
        ['png', base64_decode(G7B_WIDE), 'too_wide'],
        ['php', '<?php echo 1;', 'type'],
        ['png', "GIF89a\x01\x00\x01\x00", 'content'],
    ];
    foreach ($cases as $i => [$ext, $bytes, $why]) {
        $r = IconImage::inspect($bytes, $ext);
        T::same([false, $why], [$r['ok'], $r['reason']], "#{$i} {$ext} 거부({$why})");
    }
    T::same(262144, IconImage::MAX_BYTES, '256KB');
    T::same(512, IconImage::MAX_SIDE, '512px');
});

T::case('아이콘 업로드 — 덧붙인 내용: 다시 인코딩할 수 없으면 형식 끝 뒤의 바이트가 있으면 거부, 끝이 맞으면 받음', function (): void {
    foreach ([['png', G7B_PNG], ['jpg', G7B_JPG], ['webp', G7B_WEBP]] as [$type, $b64]) {
        $clean = base64_decode($b64);
        T::same(true, IconImage::endsCleanly($clean, $type), $type.' 끝 맞음');
        T::same(false, IconImage::endsCleanly($clean.'<?php system($_GET[1]);', $type), $type.' 뒤에 덧붙임 → 거부');
    }
    T::same(false, IconImage::endsCleanly(substr(base64_decode(G7B_PNG), 0, -4), 'png'), '잘린 PNG');
});

T::case('아이콘 업로드 — 다시 인코딩(가능하면): 결과도 같은 형식·같은 크기이고 덧붙인 내용 없음, 이름은 내용 해시', function (): void {
    $png = base64_decode(G7B_PNG);
    $out = IconImage::normalize($png.'TRAILING', 'png');
    if (! IconImage::canReencode('png')) {
        // 이 시험 컨테이너에 GD·Imagick 이 없으면: 덧붙인 내용은 거부(아래), 깨끗한 파일은 그대로
        T::same(null, $out, '다시 인코딩 못 함 + 덧붙임 → 거부');
        T::same($png, IconImage::normalize($png, 'png'), '다시 인코딩 못 함 + 깨끗함 → 그대로');
        fwrite(STDOUT, "건너뜀 [아이콘 다시 인코딩] 이 컨테이너에 GD·Imagick 없음 — 이미지 확장이 있는 서버에서 실측으로 확인\n");
    } else {
        T::true(is_string($out) && ! str_contains((string) $out, 'TRAILING'), '덧붙인 내용 사라짐');
        $r = IconImage::inspect((string) $out, 'png');
        T::same([true, 4, 3], [$r['ok'], $r['width'], $r['height']], '같은 형식·크기');
    }
    T::same(1, preg_match('/^[a-f0-9]{32}\.png$/', IconImage::fileName($png, 'png')), '이름 = 내용 해시 32자 + 형식');
    T::same(IconImage::fileName($png, 'png'), IconImage::fileName($png, 'png'), '같은 내용 → 같은 이름(다시 씀)');
});

T::case('아이콘 주소 — 빌더 아이콘 경로 꼴만 받음, 구성에서 모으기, 없는 파일은 빈 값으로', function (): void {
    $name = str_repeat('a', 32).'.png';
    T::same(IconRef::PREFIX.$name, IconRef::clean(IconRef::PREFIX.$name), '받음');
    foreach (['https://evil.test/x.png', IconRef::PREFIX.'../x.png', IconRef::PREFIX.str_repeat('a', 31).'.png', IconRef::PREFIX.$name.'?x=1', IconRef::PREFIX.str_repeat('A', 32).'.png',
        IconRef::PREFIX.str_repeat('a', 32).'.svg', ' '.IconRef::PREFIX.$name, 'javascript:alert(1)', 7, null] as $bad) {
        T::same('', IconRef::clean($bad), '거부 '.json_encode($bad));
    }
    T::same($name, IconRef::nameOf(IconRef::PREFIX.$name), '파일 이름');
    $other = str_repeat('b', 32).'.webp';
    $cfg = ['sections' => [['columns' => [['blocks' => [
        ['type' => 'social', 'props' => ['items' => [['image' => IconRef::PREFIX.$name], ['image' => IconRef::PREFIX.$other], ['image' => '']]]],
        ['type' => 'text', 'props' => ['title' => IconRef::PREFIX.$name]],
    ]]]]]];
    T::same([$name, $other], IconRef::collect($cfg), '구성 안 모든 아이콘 주소(중복 없이)');
    $kept = IconRef::dropMissing($cfg, static fn (string $n): bool => $n === $name);
    T::same([IconRef::PREFIX.$name, '', ''], array_column($kept['sections'][0]['columns'][0]['blocks'][0]['props']['items'], 'image'), '없는 파일 주소는 빈 값(이름 글자로 보임)');
});

T::case('아이콘 라우트 — 공개는 이름 꼴 고정 GET 하나, 올리기·목록·지우기는 빌더 권한 묶음 안', function (): void {
    $routes = (string) file_get_contents(dirname(__DIR__, 2).'/src/routes/api.php');
    T::same(1, preg_match("#Route::get\('icons/\{name\}', \[IconController::class, 'show'\]\)\s*->where\('name', '\[a-f0-9\]\{32\}\\\\.\(png\|webp\|jpg\)'\)#", $routes), '공개 GET 이름 꼴');
    $at = (int) strpos($routes, "Route::prefix('admin')");
    T::true(str_contains(substr($routes, $at, 200), "'auth:sanctum', 'permission:admin,g7-builder.pages.manage'"), '관리자 묶음 미들웨어');
    foreach (["Route::get('icons'", "Route::post('icons'", "Route::delete('icons/{name}'"] as $r) {
        T::same(1, substr_count($routes, $r), $r.' 는 파일 전체에 하나');
        T::true((int) strpos($routes, $r) > $at, $r.' 는 관리자 묶음(auth:sanctum + permission:admin,g7-builder.pages.manage) 안');
    }
    T::same(1, substr_count($routes, "'icons/{name}', [IconController::class"), '공개 쪽에는 읽기 하나뿐');
});
