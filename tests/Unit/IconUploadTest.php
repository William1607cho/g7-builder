<?php

use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Support\IconImage;

/*
 * Uploaded icons: only PNG, WebP and JPEG whose extension and content agree, at most 256 KB and 512 × 512 px. SVG and
 * anything else are refused. The server names the file from its content (same content → same file). Every file is
 * encoded again (metadata and anything after the image go away); a type the server cannot encode is refused. The real
 * encoders (Imagick, GD) need image extensions this test container lacks — they are checked on a server that has them.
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

T::case('아이콘 업로드 — 늘 다시 인코딩: 인코더가 없으면 거부(원본을 그대로 두지 않음), 결과가 다른 형식·상한 초과면 거부', function (): void {
    $png = base64_decode(G7B_PNG);
    $webp = base64_decode(G7B_WEBP);
    $calls = [];
    $fake = static function (string $b, string $t) use (&$calls, $png, $webp): ?string {
        $calls[] = $t;

        return ['png' => $png, 'webp' => $webp, 'jpg' => base64_decode(G7B_JPG)][$t];
    };
    $r = IconImage::normalize($png.'TRAILING', 'png', $fake);
    T::same([$png, null], [$r['bytes'], $r['reason']], '저장하는 것 = 인코더 결과(원본 아님)');
    T::same(['png'], $calls, '인코더를 늘 부름');
    T::same([null, 'content'], array_values(IconImage::normalize($png, 'png', static fn (): ?string => null)), '디코딩 실패 → content');
    T::same([null, 'content'], array_values(IconImage::normalize($png, 'png', static fn (): string => $webp)), '결과가 다른 형식 → content');
    T::same([null, 'too_large'], array_values(IconImage::normalize($png, 'png', static fn (): string => base64_decode(G7B_WIDE))), '결과가 512px 초과 → too_large');
    T::same([null, 'too_large'], array_values(IconImage::normalize($png, 'png', static fn (): string => $png.str_repeat("\0", IconImage::MAX_BYTES))), '결과가 256KB 초과 → too_large');
    T::same(null, IconImage::encoder('gif'), '모르는 형식 → 인코더 없음');
    foreach (['png', 'jpg', 'webp'] as $t) {
        if (IconImage::encoder($t) === null) {
            T::same(['bytes' => null, 'reason' => 'unsupported'], IconImage::normalize($png, $t), $t.' 인코더 없는 서버 → unsupported(원본 저장 없음)');
        }
    }
    T::same(false, method_exists(IconImage::class, 'endsCleanly'), '끝 검사만으로 받는 길 없음');
    T::same(1, preg_match('/^[a-f0-9]{32}\.png$/', IconImage::fileName($png, 'png')), '이름 = 내용 해시 32자 + 형식');
    T::same(IconImage::fileName($png, 'png'), IconImage::fileName($png, 'png'), '같은 내용 → 같은 이름(다시 씀)');
});

/** in-memory icon files for the flow tests */
final class G7bFakeIconFiles implements \Plugins\G7\Builder\Support\IconFileStore
{
    /** @var array<string, string> */
    public array $files = [];

    public bool $failPut = false;

    public function exists(string $name): bool
    {
        return isset($this->files[$name]);
    }

    public function put(string $bytes, string $type): array
    {
        if ($this->failPut) {
            throw new RuntimeException('write');
        }
        $name = IconImage::fileName($bytes, $type);
        $reused = isset($this->files[$name]);
        $this->files[$name] = $bytes;

        return ['name' => $name, 'url' => IconRef::PREFIX.$name, 'reused' => $reused];
    }

    public function delete(string $name): bool
    {
        $had = isset($this->files[$name]);
        unset($this->files[$name]);

        return $had;
    }
}

T::case('아이콘 올리기 흐름 — 201 새 파일·200 같은 그림 다시 씀·422 사유별(인코더 없음 포함)·500 저장 실패', function (): void {
    $files = new G7bFakeIconFiles;
    $flow = new \Plugins\G7\Builder\Support\IconUploadFlow($files);
    $png = base64_decode(G7B_PNG);
    $enc = static fn (string $b): string => $png;
    $r = $flow->upload($png.'X', 'png', $enc);
    T::same([201, 'icon_uploaded', false], [$r['status'], $r['message'], $r['data']['reused']], '새 파일');
    T::same([$png], array_values($files->files), '저장된 바이트 = 다시 인코딩 결과');
    $r = $flow->upload($png, 'png', $enc);
    T::same([200, 'icon_reused', true], [$r['status'], $r['message'], $r['data']['reused']], '같은 그림 → 같은 파일');
    T::same(1, count($files->files), '파일 하나');
    foreach ([['svg', '<svg/>', 'icon_rejected_type'], ['jpg', $png, 'icon_rejected_mismatch'], ['png', '', 'icon_rejected_empty']] as [$ext, $b, $key]) {
        $r = $flow->upload($b, $ext, $enc);
        T::same([422, $key], [$r['status'], $r['message']], $key);
    }
    $r = $flow->upload($png, 'png', static fn (): ?string => null);
    T::same([422, 'icon_rejected_content'], [$r['status'], $r['message']], '디코딩 실패');
    if (IconImage::encoder('png') === null) {
        $r = $flow->upload($png, 'png');
        T::same([422, 'icon_rejected_unsupported'], [$r['status'], $r['message']], '인코더 없는 서버');
    }
    $files->failPut = true;
    $r = $flow->upload(base64_decode(G7B_JPG), 'jpg', static fn (): string => base64_decode(G7B_JPG));
    T::same([500, 'icon_save_failed', true], [$r['status'], $r['message'], $r['error'] instanceof Throwable], '저장 실패 → 500, 다른 문구');
});

T::case('아이콘 지우기 흐름 — 없음 404, 쓰는 중 409, 이력만이면 확인 없이 409·확인하면 지움, 안 쓰면 지움', function (): void {
    $files = new G7bFakeIconFiles;
    $flow = new \Plugins\G7\Builder\Support\IconUploadFlow($files);
    $name = str_repeat('c', 32).'.png';
    T::same([404, 'icon_not_found'], array_slice(array_values($flow->delete($name, 'unused', true)), 0, 2), '없음');
    $files->files[$name] = 'x';
    T::same(409, $flow->delete($name, 'current', true)['status'], '쓰는 중 → 확인해도 409');
    T::same([409, 'icon_history_confirm'], array_slice(array_values($flow->delete($name, 'history', false)), 0, 2), '이력만 + 확인 없음');
    T::true(isset($files->files[$name]), '아직 있음');
    T::same([200, 'icon_deleted'], array_slice(array_values($flow->delete($name, 'history', true)), 0, 2), '이력만 + 확인 → 지움');
    T::same(false, isset($files->files[$name]), '지워짐');
    $files->files[$name] = 'x';
    T::same(200, $flow->delete($name, 'unused', false)['status'], '안 쓰면 확인 없이 지움');
});

T::case('아이콘 쓰임 — 발행본·초안·프리셋 칸이면 current, 이력에만 있으면 history, 없으면 unused', function (): void {
    G7bDb::reset();
    $p = IconRef::PREFIX;
    $cfg = static fn (string $n): string => json_encode(['sections' => [['columns' => [['blocks' => [['type' => 'social', 'props' => ['items' => [['image' => $p.$n]]]]]]]]]]);
    [$a, $b, $c, $d, $e] = array_map(static fn (string $x): string => str_repeat($x, 32).'.png', ['a', 'b', 'c', 'd', 'e']);
    G7bDb::insert('builder_pages', ['page_key' => 'home', 'status' => 'published', 'config' => $cfg($a)]);
    G7bDb::insert('builder_pages', ['page_key' => 'home', 'status' => 'draft', 'config' => $cfg($b)]);
    G7bDb::insert('builder_pages', ['page_key' => 'slot-1', 'status' => 'preset', 'config' => $cfg($c)]);
    G7bDb::insert('builder_page_history', ['page_key' => 'home', 'config' => $cfg($d)]);
    G7bDb::insert('builder_page_history', ['page_key' => 'home', 'config' => $cfg($a)]);
    T::same([$a => 'current', $b => 'current', $c => 'current', $d => 'history', $e => 'unused'], (new \Plugins\G7\Builder\Store\IconUsage)->of([$a, $b, $c, $d, $e]), '쓰임');
});

T::case('아이콘 응답 — 형식 고정·nosniff·sandbox, 찾은 파일만 오래 캐시(그 밖은 캐시 금지 그대로)', function (): void {
    $h = \Plugins\G7\Builder\Support\IconStore::headers(str_repeat('a', 32).'.webp');
    T::same(['image/webp', 'nosniff', "default-src 'none'; sandbox"], [$h['Content-Type'], $h['X-Content-Type-Options'], $h['Content-Security-Policy']], '머리');
    T::same('image/jpeg', \Plugins\G7\Builder\Support\IconStore::headers(str_repeat('a', 32).'.jpg')['Content-Type'], 'jpg');
    $req = static fn (?string $route): object => new class ($route)
    {
        public function __construct(private ?string $n) {}

        public function route(): object
        {
            return new class ($this->n)
            {
                public function __construct(private ?string $n) {}

                public function getName(): ?string
                {
                    return $this->n;
                }
            };
        }
    };
    $res = static fn (int $s): object => new class ($s)
    {
        public function __construct(private int $s) {}

        public function getStatusCode(): int
        {
            return $this->s;
        }
    };
    $N = \Plugins\G7\Builder\Http\Middleware\NoStoreResponse::class;
    T::same(true, $N::isIconFile($req('api.plugins.g7-builder.icons.show'), $res(200)), '찾은 아이콘');
    T::same(false, $N::isIconFile($req('api.plugins.g7-builder.icons.show'), $res(404)), '없는 아이콘 → 캐시 금지');
    T::same(false, $N::isIconFile($req('api.plugins.g7-builder.icons.show'), $res(429)), '한도 초과 → 캐시 금지');
    T::same(false, $N::isIconFile($req('api.plugins.g7-builder.pages.show'), $res(200)), '화면 데이터 → 캐시 금지');
    T::same(false, $N::isIconFile($req('api.plugins.g7-builder.admin.icons.index'), $res(200)), '관리자 목록 → 캐시 금지');
    T::same('public, max-age=31536000, immutable', $N::ICON_CACHE, '이름이 내용 해시라 오래 캐시');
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
    // named rate limits (an unnamed throttle shares its counter with the other unnamed ones)
    T::true(str_contains($routes, "->middleware(['throttle:g7-builder-icons'])\n    ->name('icons.show')"), '공개 읽기 = 이름 있는 한도');
    T::true(str_contains($routes, "->middleware('throttle:g7-builder-icon-upload')\n        ->name('icons.store')"), '올리기 = 이름 있는 한도');
    $provider = (string) file_get_contents(dirname(__DIR__, 2).'/src/Providers/BuilderServiceProvider.php');
    T::true(str_contains($provider, "ICON_READ_LIMIT = 'g7-builder-icons'") && str_contains($provider, "ICON_UPLOAD_LIMIT = 'g7-builder-icon-upload'"), '한도 이름 = 라우트');
    T::true(str_contains($provider, 'RateLimiter::for(self::ICON_READ_LIMIT') && str_contains($provider, 'RateLimiter::for(self::ICON_UPLOAD_LIMIT'), '두 한도 등록');
});
