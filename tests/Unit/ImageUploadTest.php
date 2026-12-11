<?php

use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Store\RefUsage;
use App\Contracts\Extension\StorageInterface;
use Plugins\G7\Builder\Support\ImageEncoder;
use Plugins\G7\Builder\Support\ImageFileStore;
use Plugins\G7\Builder\Support\ImageStore;
use Plugins\G7\Builder\Support\ImageHeader;
use Plugins\G7\Builder\Schema\ImageSizes;
use Plugins\G7\Builder\Support\ImageUpload;
use Plugins\G7\Builder\Support\ImageUploadFlow;

/*
 * Uploaded images: PNG, WebP and JPEG whose extension and content agree, at most 5 MB, 16,383 pixels a side and 40
 * million pixels for a sequential JPEG or 20 million for anything decoded whole (read from the file header before
 * anything is decoded). SVG, moving images and files with anything after the image are refused.
 * Every upload is stored as resized copies only: 1280 wide, 2560 wide (when the original is wider than 1280) and
 * 640 × 640 squares cut at nine places (when the largest copy is at least 640 on its short side). Never larger than
 * the original. The server names the files with a random value and the size of the largest stored copy (which is the
 * size of the original when that is at most 2560 wide) — nothing in a name is made from the uploaded bytes; the content
 * hash used to find an upload again is kept apart from the public files.
 * The encoders themselves need an image library (Imagick or GD); what is tested here is everything around them.
 */

/** A PNG made of chunks only (header parsing reads sizes without decoding pixels). */
function g7b_png_bytes(int $w, int $h, string $extra = '', string $after = ''): string
{
    $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

    return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)).$extra.$chunk('IDAT', (string) gzcompress("\0\0\0\0"))
        .$chunk('IEND', '').$after;
}

/** A WebP container with an extended header (canvas size, flags) and one more chunk. */
function g7b_webp_x(int $w, int $h, int $flags, string $chunkType = 'VP8 ', string $after = ''): string
{
    $vp8x = 'VP8X'.pack('V', 10).chr($flags)."\0\0\0".substr(pack('V', $w - 1), 0, 3).substr(pack('V', $h - 1), 0, 3);
    $body = 'WEBP'.$vp8x.$chunkType.pack('V', 4)."\0\0\0\0";

    return 'RIFF'.pack('V', strlen($body)).$body.$after;
}

T::case('머리 정보 — 디코딩 없이 형식·가로·세로를 읽는다(PNG·JPEG·WebP)', function (): void {
    foreach ([['png', G7B_PNG], ['jpg', G7B_JPG], ['webp', G7B_WEBP]] as [$type, $b64]) {
        $h = ImageHeader::read(base64_decode($b64));
        T::same([$type, 4, 3, false, false], [$h['type'] ?? null, $h['width'] ?? null, $h['height'] ?? null, $h['animated'] ?? null, $h['trailing'] ?? null], $type);
    }
    $big = ImageHeader::read(g7b_png_bytes(8000, 6000));
    T::same(['png', 8000, 6000], [$big['type'], $big['width'], $big['height']], '작은 파일에 적힌 큰 크기도 그대로 읽음');
    T::same([9000, 7000, false], array_slice(array_values(ImageHeader::read(g7b_webp_x(9000, 7000, 0))), 1, 3), 'WebP 확장 머리의 캔버스 크기');
    foreach (['', 'GIF89a', '<svg xmlns="http://www.w3.org/2000/svg"/>', "\x89PNG\r\n\x1a\n", substr(base64_decode(G7B_JPG), 0, 20), 'RIFF'.pack('V', 4).'WAVE'] as $i => $bad) {
        T::same(null, ImageHeader::read($bad), '읽을 수 없는 머리 #'.$i);
    }
});

T::case('머리 정보 — 움직이는 이미지와 이미지 뒤에 붙은 내용을 알아본다', function (): void {
    $actl = pack('N', 8).'acTL'.pack('NN', 2, 0).pack('N', crc32('acTL'.pack('NN', 2, 0)));
    T::same(true, ImageHeader::read(g7b_png_bytes(4, 3, $actl))['animated'], '움직이는 PNG');
    T::same(true, ImageHeader::read(g7b_webp_x(4, 3, 0x02))['animated'], '움직이는 WebP(표식)');
    T::same(true, ImageHeader::read(g7b_webp_x(4, 3, 0, 'ANMF'))['animated'], '움직이는 WebP(프레임 조각)');
    T::same(false, ImageHeader::read(g7b_webp_x(4, 3, 0x10))['animated'], '투명도 표식은 움직임이 아님');
    T::same(true, ImageHeader::read(g7b_png_bytes(4, 3, '', '<?php echo 1;'))['trailing'], 'PNG 뒤 덧붙임');
    T::same(true, ImageHeader::read(base64_decode(G7B_PNG).'x')['trailing'], 'PNG 뒤 한 글자');
    T::same(true, ImageHeader::read(base64_decode(G7B_JPG).'TAIL')['trailing'], 'JPEG 뒤 덧붙임');
    T::same(true, ImageHeader::read(base64_decode(G7B_WEBP).'TAIL')['trailing'], 'WebP 뒤 덧붙임');
    T::same(true, ImageHeader::read(g7b_webp_x(4, 3, 0, 'VP8 ', 'zz'))['trailing'], 'WebP 확장 머리 뒤 덧붙임');
});

/** The 4 × 3 sample JPEG with a camera orientation written into it. */
function g7b_jpg_turned(int $orientation, bool $bigEndian = false): string
{
    $jpg = base64_decode(G7B_JPG);
    $tiff = $bigEndian
        ? "MM\0*".pack('N', 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0)
        : "II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
    $app1 = "Exif\0\0".$tiff;

    return substr($jpg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpg, 2);
}

/** The sample JPEG with another size and kind of frame written into its frame header (pixels are never decoded here). */
function g7b_jpg_sized(int $w, int $h, int $marker = 0xC0): string
{
    $jpg = base64_decode(G7B_JPG);
    $at = false;
    foreach ([0xC0, 0xC1, 0xC2] as $m) {
        $at = $at === false ? strpos($jpg, "\xFF".chr($m)."\x00") : $at;
    }

    return substr($jpg, 0, $at + 1).chr($marker).substr($jpg, $at + 2, 3).pack('nn', $h, $w).substr($jpg, $at + 9);
}

T::case('머리 정보 — 줄여 읽을 수 없는 JPEG(순차식이 아닌 것)를 알아본다', function (): void {
    T::same([false, false, true, true], [
        ImageHeader::read(g7b_jpg_sized(4, 3, 0xC0))['whole'], ImageHeader::read(g7b_jpg_sized(4, 3, 0xC1))['whole'],
        ImageHeader::read(g7b_jpg_sized(4, 3, 0xC2))['whole'], ImageHeader::read(g7b_jpg_sized(4, 3, 0xC9))['whole'],
    ], '기본·확장 순차식만 줄여 읽음');
    T::same([true, true], [ImageHeader::read(base64_decode(G7B_PNG))['whole'], ImageHeader::read(base64_decode(G7B_WEBP))['whole']], 'PNG·WebP 는 늘 통째');
    T::same([6000, 5000], array_slice(array_values(ImageHeader::read(g7b_jpg_sized(6000, 5000, 0xC2))), 1, 2), '고쳐 쓴 크기 읽기');
    T::same([40000000, 20000000, 20000000], [ImageUpload::maxPixels('jpg', false), ImageUpload::maxPixels('jpg', true), ImageUpload::maxPixels('png', false)], '점진식 JPG 는 PNG 와 같은 상한');
    T::same([true, null], array_slice(array_values(ImageUpload::inspect(g7b_jpg_sized(5000, 4000, 0xC2), 'jpg')), 0, 2), '꼭 2천만 화소 점진식 JPG 는 받음');
    T::same([true, null], array_slice(array_values(ImageUpload::inspect(g7b_jpg_sized(8000, 5000, 0xC0), 'jpg')), 0, 2), '꼭 4천만 화소 순차식 JPG 도');
    T::same(16383, ImageUpload::MAX_SIDE, '한 변 상한');
    T::same([true, null], array_slice(array_values(ImageUpload::inspect(g7b_png_bytes(1000, 16383), 'png')), 0, 2), '꼭 16383 인 변은 받음');
    T::same('too_long', ImageUpload::inspect(g7b_jpg_sized(16384, 100, 0xC0), 'jpg')['reason'], '한 변 16384 JPG');

    // two frames (hierarchical), a scan of some components only, two scans: read whole even when marked sequential
    $jpg = g7b_jpg_sized(4, 3, 0xC0);
    $sof = strpos($jpg, "\xFF\xC0\x00");
    $sofLen = 2 + ((ord($jpg[$sof + 2]) << 8) | ord($jpg[$sof + 3]));
    $twoFrames = substr($jpg, 0, $sof + $sofLen).substr($jpg, $sof, $sofLen).substr($jpg, $sof + $sofLen);
    T::same(true, ImageHeader::read($twoFrames)['whole'], '프레임 둘');
    $sos = strpos($jpg, "\xFF\xDA\x00");
    $parts = ord($jpg[$sof + 9]);
    T::same([3, 3, false], [$parts, ord($jpg[$sos + 4]), ImageHeader::read($jpg)['whole']], '표본: 성분 3, 한 스캔에 모두, 순차식');
    $split = $jpg;
    $split[$sos + 4] = chr(2);
    T::same(true, ImageHeader::read($split)['whole'], '성분을 나눠 담은 스캔');
    $noParts = $jpg;
    $noParts[$sof + 9] = chr(0);
    T::same(true, ImageHeader::read(substr($noParts, 0, $sof + $sofLen).substr($jpg, $sof, $sofLen).substr($jpg, $sof + $sofLen))['whole'], '성분 수가 0 으로 적힌 프레임 뒤의 둘째 프레임');
    $sosLen = 2 + ((ord($jpg[$sos + 2]) << 8) | ord($jpg[$sos + 3]));
    $eoi = strrpos($jpg, "\xFF\xD9");
    $twoScans = substr($jpg, 0, $eoi).substr($jpg, $sos, $sosLen)."\x00".substr($jpg, $eoi);
    T::same(true, ImageHeader::read($twoScans)['whole'], '스캔 둘');
    $big = g7b_jpg_sized(8000, 5000, 0xC0);
    $bigEoi = strrpos($big, "\xFF\xD9");
    $bigTwoScans = substr($big, 0, $bigEoi).substr($big, $sos, $sosLen)."\x00".substr($big, $bigEoi);
    T::same('too_many_pixels', ImageUpload::inspect($bigTwoScans, 'jpg')['reason'], '스캔이 둘인 4천만 화소 JPG 는 통째 상한에 걸림');
});

T::case('벌 만들기 — 라이브러리 한도 고르기: 찾은 한도가 더 낮으면 그것, 「한도 없음」은 가장 높은 것으로', function (): void {
    $most = ImageEncoder::IMAGICK_MEMORY;
    T::same(536870912, $most, '올리기 1건의 상한 512MiB');
    T::same([$most, $most, $most, $most, 268435456, 0, $most], [
        ImageEncoder::limitFor(1073741824, $most), ImageEncoder::limitFor(-1, $most), ImageEncoder::limitFor(PHP_INT_MAX, $most),
        ImageEncoder::limitFor(1.8446744073709552E+19, $most), ImageEncoder::limitFor(268435456, $most), ImageEncoder::limitFor(0, $most),
        ImageEncoder::limitFor($most, $most),
    ], '고르기');
    T::same([0, 0, 0, 0], [ImageEncoder::limitFor(2147483648, 0), ImageEncoder::limitFor(-1, 0), ImageEncoder::limitFor(1.8446744073709552E+19, 0), ImageEncoder::limitFor(0, 0)], '0 으로 묶는 종류');
    T::same([1073741824, PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX, 0, 2147483648, 0], [
        ImageEncoder::limitBack(1073741824), ImageEncoder::limitBack(-1), ImageEncoder::limitBack(PHP_INT_MAX),
        ImageEncoder::limitBack(1.8446744073709552E+19), ImageEncoder::limitBack(0), ImageEncoder::limitBack(2147483648.0), ImageEncoder::limitBack(0.0),
    ], '되돌릴 값: 「한도 없음」은 받을 수 있는 가장 큰 수, 나머지는 그대로(정수로)');
    T::same([536870912, 0], [ImageEncoder::limitFor(1073741824.0, $most), ImageEncoder::limitFor(2147483648.0, 0)], '소수 꼴로 읽힌 한도');
});

T::case('벌 만들기 — GD 는 메모리 한도 안에서 될 때만, 한도 값 읽기', function (): void {
    $m = 1048576;
    T::same([0, 0, 268435456, 134217728, 2 * 1073741824, 1024, 0], [
        ImageEncoder::memoryLimit('-1'), ImageEncoder::memoryLimit(''), ImageEncoder::memoryLimit('256M'), ImageEncoder::memoryLimit('134217728'),
        ImageEncoder::memoryLimit('2g'), ImageEncoder::memoryLimit('1K'), ImageEncoder::memoryLimit('lots'),
    ], '한도 값');
    T::same(true, ImageEncoder::gdRoom(12000000, 1, 0, 0), '한도 없음: 1,200만 화소까지');
    T::same(false, ImageEncoder::gdRoom(12000001, 1, 0, 0), '1,200만 화소 초과');
    T::same([true, false], [ImageEncoder::gdRoom(6000000, 6, 0, 0), ImageEncoder::gdRoom(6000001, 6, 0, 0)], '돌려야 하는 사진은 절반까지');
    T::same(false, ImageEncoder::gdRoom(6000001, 2, 0, 0), '뒤집는 사진도');
    T::same(false, ImageEncoder::gdRoom(0, 1, 0, 0), '화소 0');
    // 10 million pixels × 2 copies × 5 bytes + 32 MiB to spare
    $need = 100000000 + 32 * $m;
    T::same([true, false], [ImageEncoder::gdRoom(10000000, 1, $need, 0), ImageEncoder::gdRoom(10000000, 1, $need - 1, 0)], '한도에 꼭 맞음·1바이트 모자람');
    T::same([true, false], [ImageEncoder::gdRoom(10000000, 1, $need + 5 * $m, 5 * $m), ImageEncoder::gdRoom(10000000, 1, $need + 5 * $m, 5 * $m + 1)], '이미 쓴 메모리를 뺌');
    // one more copy when it is turned: 5 million pixels × 3 copies × 5 bytes
    $turn = 75000000 + 32 * $m;
    T::same([true, false, true], [ImageEncoder::gdRoom(5000000, 8, $turn, 0), ImageEncoder::gdRoom(5000000, 8, $turn - 1, 0), ImageEncoder::gdRoom(5000000, 1, $turn - 1, 0)], '돌릴 때는 한 벌 더');
});

T::case('카메라 방향 — 옆으로 저장된 사진은 세운 크기로 본다', function (): void {
    foreach ([1 => [4, 3], 3 => [4, 3], 6 => [3, 4], 8 => [3, 4], 5 => [3, 4]] as $o => $size) {
        foreach ([false, true] as $be) {
            $bytes = g7b_jpg_turned($o, $be);
            T::same($o, ImageHeader::read($bytes)['orientation'], "방향 {$o} 읽기".($be ? '(큰 끝)' : ''));
            $r = ImageUpload::inspect($bytes, 'jpg');
            T::same([true, $size[0], $size[1], $o], [$r['ok'], $r['width'], $r['height'], $r['orientation']], "방향 {$o} 크기");
        }
    }
    T::same(1, ImageHeader::read(g7b_jpg_turned(9))['orientation'], '없는 방향 값 → 그대로');
    T::same(1, ImageHeader::read(base64_decode(G7B_PNG))['orientation'], 'PNG 는 늘 그대로');
});

T::case('업로드 검사 — 받는 것: PNG·WebP·JPEG(확장자와 내용이 맞을 때)', function (): void {
    foreach ([['png', G7B_PNG], ['jpg', G7B_JPG], ['jpeg', G7B_JPG], ['webp', G7B_WEBP], ['JPG', G7B_JPG]] as [$ext, $b64]) {
        $r = ImageUpload::inspect(base64_decode($b64), $ext);
        T::same([true, null, 4, 3], [$r['ok'], $r['reason'], $r['width'], $r['height']], $ext.' 받음');
    }
    T::same('jpg', ImageUpload::inspect(base64_decode(G7B_JPG), 'jpeg')['type'], 'jpeg → jpg');
    T::same([5242880, 40000000, 20000000], [ImageUpload::MAX_BYTES, ImageUpload::MAX_PIXELS, ImageUpload::MAX_PIXELS_WHOLE], '5MB · JPG 4천만 화소 · PNG·WebP 2천만 화소');
    T::same([40000000, 20000000, 20000000], [ImageUpload::maxPixels('jpg'), ImageUpload::maxPixels('png'), ImageUpload::maxPixels('webp')], '형식별 화소 상한');
});

T::case('업로드 검사 — 거부: SVG·바꾼 확장자·5MB 초과·화소 초과·움직이는 이미지·덧붙인 내용', function (): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
    $png = base64_decode(G7B_PNG);
    $cases = [
        ['svg', $svg, 'type'],
        ['png', $svg, 'content'],
        ['jpg', $png, 'mismatch'],
        ['png', base64_decode(G7B_WEBP), 'mismatch'],
        ['gif', $png, 'type'],
        ['', $png, 'type'],
        ['png', '', 'empty'],
        ['png', $png.str_repeat("\0", ImageUpload::MAX_BYTES), 'too_large'],
        ['png', g7b_png_bytes(8000, 5001), 'too_many_pixels'],
        ['png', g7b_png_bytes(5000, 4001), 'too_many_pixels'],
        ['webp', g7b_webp_x(5000, 4001, 0), 'too_many_pixels'],
        ['png', g7b_png_bytes(40001, 400), 'too_long'],
        ['png', g7b_png_bytes(1000, 16384), 'too_long'],
        ['png', g7b_png_bytes(100000, 100), 'too_long'],
        ['webp', g7b_webp_x(16384, 100, 0), 'too_long'],
        ['jpg', g7b_jpg_sized(6000, 5000, 0xC2), 'too_many_pixels'],
        ['jpg', g7b_jpg_sized(8000, 5001, 0xC0), 'too_many_pixels'],
        ['webp', g7b_webp_x(9000, 7000, 0), 'too_many_pixels'],
        ['webp', g7b_webp_x(4, 3, 0x02), 'animated'],
        ['png', $png.'<?php echo 1;', 'trailing'],
        ['jpg', base64_decode(G7B_JPG).'TAIL', 'trailing'],
        ['php', '<?php echo 1;', 'type'],
        ['png', "GIF89a\x01\x00\x01\x00", 'content'],
    ];
    foreach ($cases as $i => [$ext, $bytes, $why]) {
        $r = ImageUpload::inspect($bytes, $ext);
        T::same([false, $why], [$r['ok'], $r['reason']], "#{$i} {$ext} 거부({$why})");
    }
    T::same(true, ImageUpload::inspect(g7b_png_bytes(5000, 4000), 'png')['reason'] !== 'too_many_pixels', '꼭 2천만 화소 PNG 는 화소 수로는 거부하지 않음');
    T::same('too_many_pixels', ImageUpload::inspect(g7b_png_bytes(8000, 5000), 'png')['reason'], 'JPG 라면 받을 4천만 화소도 PNG 는 거부');
});

T::case('크기 계획 — 1280·2560·정방형, 원본보다 크게 만들지 않는다', function (): void {
    $p = ImageSizes::plan(4000, 3000);
    T::same([[1280, 960], [2560, 1920], true, [2560, 1920]], [$p['l'], $p['x'], $p['square'], $p['source']], '큰 가로 사진');
    $p = ImageSizes::plan(2000, 1000);
    T::same([[1280, 640], [2000, 1000], true], [$p['l'], $p['x'], $p['square']], '2560보다 작으면 큰 벌은 원본 크기');
    $p = ImageSizes::plan(1280, 720);
    T::same([[1280, 720], null, true], [$p['l'], $p['x'], $p['square']], '1280 이하면 큰 벌 없음');
    $p = ImageSizes::plan(600, 400);
    T::same([[600, 400], null, false], [$p['l'], $p['x'], $p['square']], '640보다 작으면 정방형 없음·원본 크기 한 벌');
    $p = ImageSizes::plan(3000, 4000);
    T::same([[1280, 1707], [2560, 3413], true], [$p['l'], $p['x'], $p['square']], '세로 사진(가로 기준)');
    $p = ImageSizes::plan(4000, 700);
    T::same([[1280, 224], [2560, 448], false], [$p['l'], $p['x'], $p['square']], '긴 띠: 가장 큰 벌의 짧은 변이 640 미만이면 정방형 없음');
    $p = ImageSizes::plan(640, 640);
    T::same([[640, 640], null, true], [$p['l'], $p['x'], $p['square']], '꼭 640');
    $p = ImageSizes::plan(30000, 1);
    T::same([[1280, 1], [2560, 1]], [$p['l'], $p['x']], '높이는 1 아래로 내려가지 않음');
    T::same([640, 1280, 2560], [ImageSizes::SQUARE, ImageSizes::BASE, ImageSizes::LARGE], '기준 크기');
});

T::case('크기 계획 — 저장하는 벌은 가장 큰 벌의 크기에서 센다(원본 크기를 몰라도 같은 답)', function (): void {
    foreach ([[4000, 3000], [5200, 3000], [3000, 4000], [8000, 5000], [2561, 1000], [16383, 2441], [2600, 16383]] as [$w, $h]) {
        $s = ImageSizes::stored($w, $h);
        T::same(ImageSizes::plan($w, $h)['source'], $s['source'], $w.'x'.$h.': 가장 큰 벌은 원본에서 센 것과 같음');
        T::same($s, ImageSizes::plan($s['source'][0], $s['source'][1]), $w.'x'.$h.': 나머지는 가장 큰 벌만으로 다시 셀 수 있음');
        T::same([$s['source'], true], [$s['x'], $s['source'][0] <= ImageSizes::LARGE], $w.'x'.$h.': 큰 벌 = 가장 큰 벌, 2560 이하');
    }
    foreach ([[2560, 1920], [2000, 1000], [1280, 720], [600, 400], [640, 640], [1, 16383]] as [$w, $h]) {
        T::same(ImageSizes::plan($w, $h), ImageSizes::stored($w, $h), $w.'x'.$h.': 2560 이하 원본은 그대로');
    }
    T::same([[1280, 739], [2560, 1477]], [ImageSizes::stored(5200, 3000)['l'], ImageSizes::stored(5200, 3000)['x']], '1280 벌의 높이도 가장 큰 벌에서 센다');
});

T::case('정방형 자르기 — 3×3 아홉 곳, 기본은 가운데', function (): void {
    T::same([1, 2, 3, 4, 5, 6, 7, 8, 9], ImageSizes::FOCI, '아홉 곳');
    T::same(5, ImageSizes::DEFAULT_FOCUS, '기본 가운데');
    $wide = array_map(static fn (int $f): array => ImageSizes::cropBox(2000, 1000, $f), ImageSizes::FOCI);
    T::same([[0, 0, 1000], [500, 0, 1000], [1000, 0, 1000], [0, 0, 1000], [500, 0, 1000], [1000, 0, 1000], [0, 0, 1000], [500, 0, 1000], [1000, 0, 1000]], $wide, '가로 사진: 왼쪽·가운데·오른쪽');
    $tall = array_map(static fn (int $f): array => ImageSizes::cropBox(1000, 2000, $f), ImageSizes::FOCI);
    T::same([[0, 0, 1000], [0, 0, 1000], [0, 0, 1000], [0, 500, 1000], [0, 500, 1000], [0, 500, 1000], [0, 1000, 1000], [0, 1000, 1000], [0, 1000, 1000]], $tall, '세로 사진: 위·가운데·아래');
    T::same([0, 0, 800], ImageSizes::cropBox(800, 800, 9), '정방형은 그대로');
    T::same(ImageSizes::cropBox(2000, 1000, 5), ImageSizes::cropBox(2000, 1000, 0), '밖 값 → 가운데');
});

T::case('참조 — 이름의 크기는 저장된 가장 큰 벌의 크기다(그런 벌이 있을 수 없는 크기는 이름이 아니다)', function (): void {
    $hex = str_repeat('c', 32);
    foreach (['2560x1920', '2560x16383', '1x1', '1280x720', '2000x1000', '9x16383'] as $size) {
        T::same(true, ImageRef::parse($hex.'-'.$size.'.webp') !== null, '저장될 수 있는 크기: '.$size);
    }
    foreach (['2561x1920', '4000x3000', '5200x3000', '8000x5000', '10000x1', '2560x16384', '2560x99999', '99999x1', '0x10', '10x0'] as $size) {
        T::same(null, ImageRef::parse($hex.'-'.$size.'.webp'), '저장된 벌이 가질 수 없는 크기: '.$size);
        T::same('', ImageRef::clean(ImageRef::PREFIX.$hex.'-'.$size.'.webp'), '참조로도 받지 않음: '.$size);
        T::same([], ImageRef::fileNames($hex.'-'.$size.'.webp'), '벌 이름도 없음: '.$size);
    }
    T::same(0, preg_match('#^'.ImageRef::ROUTE_PATTERN.'$#D', $hex.'-25600x100.webp'), '라우트 꼴: 가로는 네 자리까지');
    T::same(1, preg_match('#^'.ImageRef::ROUTE_PATTERN.'$#D', $hex.'-2560x16383-s9.webp'), '라우트 꼴: 가장 큰 이름');
    T::same(0, preg_match('#^'.ImageRef::BASE_ROUTE_PATTERN.'$#D', $hex.'-2560x1920-x.webp'), '기준 이름 라우트 꼴에는 벌 꼬리가 없음');
    T::same([0, 1], [preg_match('#^'.ImageRef::BASE_ROUTE_PATTERN.'$#D', $hex.'-25600x100.webp'), preg_match('#^'.ImageRef::BASE_ROUTE_PATTERN.'$#D', $hex.'-2560x16383.webp')], '기준 이름 라우트 꼴: 가로는 네 자리까지');
});

T::case('참조 — 서버가 지은 이름 꼴만 받는다(무작위 값 + 가장 큰 벌 크기 + 형식)', function (): void {
    $hex = str_repeat('a', 32);
    $base = ImageRef::baseName($hex, 2560, 1920, 'webp');
    T::same($hex.'-2560x1920.webp', $base, '기준 이름');
    T::same(ImageRef::PREFIX.$base, ImageRef::clean(ImageRef::PREFIX.$base), '참조 = 1280 벌 주소');
    foreach ([
        '', null, 5, ['x'], '/a.png', 'https://example.com/a.png', ImageRef::PREFIX.$hex.'.webp', ImageRef::PREFIX.$base.'?x=1',
        ImageRef::PREFIX.$hex.'-0x3000.webp', ImageRef::PREFIX.$hex.'-2560x1920.gif', ImageRef::PREFIX.$hex.'-2560x1920-x.webp',
        ImageRef::PREFIX.$hex.'-2560x1920-s5.webp', ImageRef::PREFIX.'../'.$base, ImageRef::PREFIX.strtoupper($hex).'-2560x1920.webp',
        ImageRef::PREFIX.$hex.'-400000x3000.webp', ' '.ImageRef::PREFIX.$base, ImageRef::PREFIX.$hex.'-9000x9000.webp',
    ] as $i => $bad) {
        T::same('', ImageRef::clean($bad), '참조 아님 #'.$i);
    }
    $p = ImageRef::parse($hex.'-2560x1920-s7.webp');
    T::same([$hex, 2560, 1920, 's7', 'webp', $base], [$p['hex'], $p['width'], $p['height'], $p['variant'], $p['ext'], $p['base']], '벌 이름 풀기');
    T::same(null, ImageRef::parse($hex.'-2560x1920-s0.webp'), '없는 자리');
    T::same(null, ImageRef::parse($hex.'-2560x1920-y.webp'), '없는 벌');
    T::same(null, ImageRef::parse($hex.'-600x400-x.webp'), '그 크기에는 없는 큰 벌');
    T::same(null, ImageRef::parse($hex.'-600x400-s5.webp'), '그 크기에는 없는 정방형');
});

T::case('참조 — 벌 이름·그림 재료를 순수 계산으로 낸다', function (): void {
    $hex = str_repeat('b', 32);
    $base = ImageRef::baseName($hex, 2560, 1920, 'webp');
    $names = ImageRef::fileNames($base);
    T::same(11, count($names), '1280 + 2560 + 정방형 아홉');
    T::same([$base, $hex.'-2560x1920-x.webp', $hex.'-2560x1920-s1.webp', $hex.'-2560x1920-s9.webp'], [$names[0], $names[1], $names[2], $names[10]], '이름');
    T::same([ImageRef::baseName($hex, 600, 400, 'jpg')], ImageRef::fileNames(ImageRef::baseName($hex, 600, 400, 'jpg')), '작은 이미지는 한 벌');
    T::same([], ImageRef::fileNames('nope'), '이름 꼴이 아니면 없음');

    $pic = ImageRef::picture(ImageRef::PREFIX.$base, 3);
    T::same([ImageRef::PREFIX.$base, 1280, 960], [$pic['src'], $pic['width'], $pic['height']], '기본 = 1280 벌');
    T::same(ImageRef::PREFIX.$base.' 1280w, '.ImageRef::PREFIX.$hex.'-2560x1920-x.webp 2560w', $pic['srcset'], '넓은 화면: 1280·2560');
    T::same([true, ImageRef::PREFIX.$hex.'-2560x1920-s3.webp', 640], [$pic['has_square'], $pic['square_src'], $pic['square_size']], '휴대폰: 고른 자리의 정방형');
    T::same(ImageRef::PREFIX.$hex.'-2560x1920-s5.webp', ImageRef::picture(ImageRef::PREFIX.$base, 'x')['square_src'], '밖 값 → 가운데');
    $small = ImageRef::picture(ImageRef::PREFIX.ImageRef::baseName($hex, 600, 400, 'png'), 5);
    T::same([false, '', 600, 400, ''], [$small['has_square'], $small['square_src'], $small['width'], $small['height'], $small['srcset']], '작은 이미지: 정방형·srcset 없음');
    T::same(null, ImageRef::picture('/a.png', 5), '참조가 아니면 없음');
});

T::case('참조 — 구성 어디서든 찾고, 파일이 없는 참조는 비운다', function (): void {
    $a = ImageRef::PREFIX.ImageRef::baseName(str_repeat('a', 32), 800, 600, 'webp');
    $b = ImageRef::PREFIX.ImageRef::baseName(str_repeat('b', 32), 900, 600, 'jpg');
    $config = ['sections' => [['columns' => [['blocks' => [['props' => ['upload' => $a, 'src' => '/x.png']], ['props' => ['items' => [['upload' => $b], ['upload' => $a]]]]]]]]]];
    T::same([substr($a, strlen(ImageRef::PREFIX)), substr($b, strlen(ImageRef::PREFIX))], ImageRef::collect($config), '처음 본 차례, 중복 없음');
    T::same([], ImageRef::collect(['x' => '/api/plugins/g7-builder/icons/'.str_repeat('a', 32).'.png']), '아이콘 주소는 이미지가 아님');
    $kept = ImageRef::dropMissing($config, static fn (string $name): bool => str_starts_with($name, 'a'));
    T::same([$a, '/x.png', '', $a], [
        $kept['sections'][0]['columns'][0]['blocks'][0]['props']['upload'], $kept['sections'][0]['columns'][0]['blocks'][0]['props']['src'],
        $kept['sections'][0]['columns'][0]['blocks'][1]['props']['items'][0]['upload'], $kept['sections'][0]['columns'][0]['blocks'][1]['props']['items'][1]['upload'],
    ], '없는 파일의 참조만 빈 값');
});

/** in-memory image files for the flow tests */
final class G7bFakeImageFiles implements ImageFileStore
{
    /** @var array<string, array<string, string>> base name => file name => bytes */
    public array $sets = [];

    /** @var array<string, string> content key => base name (never part of what a visitor can ask for) */
    public array $keys = [];

    /** @var list<string> every key find() was asked for */
    public array $asked = [];

    public bool $failPut = false;

    public function exists(string $base): bool
    {
        return isset($this->sets[$base]);
    }

    public function find(string $key): ?string
    {
        $this->asked[] = $key;
        $base = $this->keys[$key] ?? null;

        return $base !== null && isset($this->sets[$base]) ? $base : null;
    }

    public function put(string $base, array $files, string $key): array
    {
        if ($this->failPut) {
            throw new RuntimeException('disk');
        }
        if (isset($this->sets[$base])) {
            throw new RuntimeException('taken');
        }
        $this->sets[$base] = $files;
        $this->keys[$key] = $base;

        return ['name' => $base, 'url' => ImageRef::PREFIX.$base];
    }

    /** @var array<string, true> base names with copies a failed delete left behind (no 1280 copy) */
    public array $leftovers = [];

    /** the next delete leaves a copy behind */
    public bool $failDelete = false;

    public function any(string $base): bool
    {
        return isset($this->sets[$base]) || isset($this->leftovers[$base]);
    }

    public function delete(string $base): bool
    {
        if (! $this->any($base)) {
            return false;
        }
        unset($this->sets[$base]);
        $this->keys = array_filter($this->keys, static fn (string $b): bool => $b !== $base);
        if ($this->failDelete) {
            $this->leftovers[$base] = true;

            return false;
        }
        unset($this->leftovers[$base]);

        return true;
    }
}

/** Names handed out in turn instead of random ones (the flow asks once per try). */
function g7b_fake_tokens(string ...$hex): callable
{
    return static function () use (&$hex): string {
        return (string) array_shift($hex);
    };
}

/** A fake encoder: makes header-only PNG files of exactly the planned sizes. */
function g7b_fake_make(array &$calls = []): callable
{
    return static function (string $bytes, string $type, array $plan) use (&$calls): array {
        $calls[] = $type;
        $files = ['l' => g7b_png_bytes($plan['l'][0], $plan['l'][1])];
        if ($plan['x'] !== null) {
            $files['x'] = g7b_png_bytes($plan['x'][0], $plan['x'][1]);
        }
        if ($plan['square']) {
            foreach (ImageSizes::FOCI as $f) {
                $files['s'.$f] = g7b_png_bytes(ImageSizes::SQUARE, ImageSizes::SQUARE);
            }
        }

        return ['ext' => 'png', 'files' => $files];
    };
}

T::case('올리기 흐름 — 검사 → 벌 만들기 → 벌마다 다시 검사 → 저장(원본은 저장하지 않는다)', function (): void {
    $store = new G7bFakeImageFiles;
    $flow = new ImageUploadFlow($store);
    $calls = [];
    $src = g7b_png_bytes(4000, 3000);
    $r = $flow->upload($src, 'png', g7b_fake_make($calls));
    $base = (string) $r['data']['name'];
    $p = ImageRef::parse($base);
    T::same([201, 'image_uploaded', ImageRef::PREFIX.$base, false], [$r['status'], $r['message'], $r['data']['url'], $r['data']['reused']], '새 이미지');
    T::same([2560, 1920, '', 'png'], [$p['width'] ?? 0, $p['height'] ?? 0, $p['variant'] ?? '?', $p['ext'] ?? ''], '이름의 크기 = 저장된 가장 큰 벌');
    T::same(ImageRef::fileNames($base), array_keys($store->sets[$base]), '저장한 파일 = 계획한 벌 이름 그대로');
    T::same(false, in_array($src, $store->sets[$base], true), '원본 바이트는 저장하지 않음');
    T::same([2560, 1920, true], [$r['data']['width'], $r['data']['height'], $r['data']['has_square']], '알리는 크기도 가장 큰 벌·정방형 유무');

    $again = $flow->upload($src, 'png', g7b_fake_make($calls));
    T::same([200, 'image_reused', true, $base], [$again['status'], $again['message'], $again['data']['reused'], $again['data']['name']], '같은 내용 → 다시 씀');
    T::same(['png'], $calls, '다시 쓸 때는 벌을 다시 만들지 않음');

    $small = $flow->upload(g7b_png_bytes(600, 400), 'png', g7b_fake_make());
    T::same([201, 1, false], [$small['status'], count($store->sets[$small['data']['name']]), $small['data']['has_square']], '작은 이미지: 한 벌');
});

T::case('올리기 흐름 — 공개 이름은 무작위 값 + 저장된 가장 큰 벌의 크기 + 형식이다(올린 바이트에서 나온 값은 없다)', function (): void {
    $src = g7b_png_bytes(5200, 3000);
    $names = [];
    foreach ([1, 2, 3] as $n) {
        // the same file, uploaded first to each store: names made from the content would come out the same
        $r = (new ImageUploadFlow(new G7bFakeImageFiles))->upload($src, 'png', g7b_fake_make());
        $names[] = (string) $r['data']['name'];
    }
    T::same(3, count(array_unique($names)), '같은 파일도 올릴 때마다 다른 이름');
    $sums = [hash('sha256', $src), hash('md5', $src), hash('sha1', $src), hash('sha512', $src), hash('crc32b', $src)];
    foreach ($names as $name) {
        $hex = (string) (ImageRef::parse($name)['hex'] ?? '');
        T::same(32, strlen($hex), '이름 앞은 32자');
        foreach ($sums as $sum) {
            T::same(false, str_contains($sum, $hex) || str_contains($name, substr($sum, 0, 16)), '이름에 내용 해시가 없음');
        }
        // random hex letters may hold any digits by chance: the size is looked for in its own place (-<width>x<height>.)
        $size = substr($name, 32);
        T::same([false, false], [str_contains($size, '5200'), str_contains($size, '3000')], '2560 폭을 넘는 원본: 이름의 크기 칸은 원본이 아니라 가장 큰 벌의 크기');
        T::same(true, str_contains($name, '-2560x1477.'), '이름의 크기는 가장 큰 벌(2560×1477)');
    }

    // the name is the random value given — the content has no part in it
    $store = new G7bFakeImageFiles;
    $flow = new ImageUploadFlow($store, g7b_fake_tokens(str_repeat('1', 32), str_repeat('2', 32)));
    $a = $flow->upload($src, 'png', g7b_fake_make());
    $b = $flow->upload(g7b_png_bytes(5200, 3001), 'png', g7b_fake_make());
    T::same([str_repeat('1', 32).'-2560x1477.png', str_repeat('2', 32).'-2560x1477.png'], [$a['data']['name'], $b['data']['name']], '이름 = 무작위 값 + 가장 큰 벌 크기');
    T::same([hash('sha256', $src)], array_slice($store->asked, 0, 1), '다시 쓰기 판정은 내용 키로 저장소(비공개 색인)에 묻는다');
    T::same(false, isset($store->sets[hash('sha256', $src)]) || $store->exists(substr(hash('sha256', $src), 0, 32).'-2560x1477.png'), '내용 키는 파일 이름이 아님');
    T::same([200, $a['data']['name']], [$flow->upload($src, 'png', g7b_fake_make())['status'], $flow->upload($src, 'png', g7b_fake_make())['data']['name']], '같은 내용 → 색인이 가리키는 그 이름');

    // the stored copies have the sizes the name alone gives (counted from the 5200 × 3000 original the 1280 copy would be
    // 738 high, one off)
    $pic = ImageRef::picture(ImageRef::PREFIX.$a['data']['name'], 5);
    $files = $store->sets[$a['data']['name']];
    $stored = static fn (string $name): array => [ImageHeader::read($files[$name])['width'], ImageHeader::read($files[$name])['height']];
    T::same([[1280, 739], [$pic['width'], $pic['height']]], [$stored((string) $a['data']['name']), $stored((string) $a['data']['name'])], '1280 벌: 파일 크기 = 이름에서 센 크기');
    T::same([2560, 1477], $stored(ImageRef::fileNames((string) $a['data']['name'])[1]), '큰 벌: 파일 크기 = 이름의 크기');

    // an original up to 2560 wide: the largest copy has its size, and so has the name (that copy is public at that size)
    $small = (new ImageUploadFlow(new G7bFakeImageFiles, g7b_fake_tokens(str_repeat('4', 32))))->upload(g7b_png_bytes(800, 600), 'png', g7b_fake_make());
    T::same(str_repeat('4', 32).'-800x600.png', $small['data']['name'], '작은 원본: 이름의 크기 = 가장 큰 벌 = 원본 크기');

    // uploaded again after a delete: a new name (the old one does not come back)
    $flow2 = new ImageUploadFlow($store, g7b_fake_tokens(str_repeat('3', 32)));
    $flow2->delete((string) $a['data']['name'], RefUsage::UNUSED, false);
    $c = $flow2->upload($src, 'png', g7b_fake_make());
    T::same([201, str_repeat('3', 32).'-2560x1477.png'], [$c['status'], $c['data']['name']], '지운 뒤 같은 파일 → 새 이름으로 새로 저장');
});

T::case('올리기 흐름 — 이름이 겹치면 다른 무작위 값을 쓰고, 값 꼴이 아니면 저장하지 않는다', function (): void {
    // two files of the same size with other contents (one empty text chunk apart)
    $src = g7b_png_bytes(800, 600);
    $twin = g7b_png_bytes(800, 600, pack('N', 0).'tEXt'.pack('N', crc32('tEXt')));
    $store = new G7bFakeImageFiles;
    $one = str_repeat('1', 32);
    $first = (new ImageUploadFlow($store, g7b_fake_tokens($one)))->upload($src, 'png', g7b_fake_make());
    T::same([201, $one.'-800x600.png'], [$first['status'], $first['data']['name']], '첫 이미지');
    $kept = $store->sets[$one.'-800x600.png'];
    $other = (new ImageUploadFlow($store, g7b_fake_tokens($one, str_repeat('2', 32))))->upload($twin, 'png', g7b_fake_make());
    T::same([201, str_repeat('2', 32).'-800x600.png'], [$other['status'], $other['data']['name']], '겹치는 값은 건너뛰고 다음 값');
    T::same([2, $kept], [count($store->sets), $store->sets[$one.'-800x600.png']], '먼저 있던 이미지는 그대로');

    foreach (['', 'zz', str_repeat('A', 32), str_repeat('a', 31), str_repeat('a', 33), '../'.str_repeat('a', 29), substr(hash('sha256', 'x'), 0, 31).'/'] as $i => $bad) {
        $s = new G7bFakeImageFiles;
        $r = (new ImageUploadFlow($s, static fn (): string => $bad))->upload(g7b_png_bytes(800, 600), 'png', g7b_fake_make());
        T::same([500, 'image_save_failed', []], [$r['status'], $r['message'], $s->sets], '값 꼴이 아니면 저장하지 않음 #'.$i);
    }
    $s = new G7bFakeImageFiles;
    $taken = str_repeat('9', 32);
    (new ImageUploadFlow($s, g7b_fake_tokens($taken)))->upload($src, 'png', g7b_fake_make());
    $calls = 0;
    $always = static function () use (&$calls, $taken): string {
        $calls++;

        return $taken;
    };
    $r = (new ImageUploadFlow($s, $always))->upload($src, 'png', g7b_fake_make());
    T::same([200, 0], [$r['status'], $calls], '같은 내용은 색인으로 다시 씀(이름을 새로 짓지 않음)');
    $before = $s->sets;
    $r = (new ImageUploadFlow($s, $always))->upload($twin, 'png', g7b_fake_make());
    T::same([500, 'image_save_failed', $before, 3], [$r['status'], $r['message'], $s->sets, $calls], '끝내 겹치는 이름만 나오면 세 번 해 보고 저장하지 않음(있던 것을 덮지 않음)');
});

T::case('올리기 흐름 — 거부와 실패', function (): void {
    $store = new G7bFakeImageFiles;
    $flow = new ImageUploadFlow($store);
    $src = g7b_png_bytes(2000, 1000);
    foreach ([['svg', '<svg/>', 'type'], ['png', g7b_png_bytes(8000, 6000), 'too_many_pixels'], ['png', $src.'x', 'trailing']] as [$ext, $bytes, $why]) {
        $r = $flow->upload($bytes, $ext, g7b_fake_make());
        T::same([422, 'image_rejected_'.$why], [$r['status'], $r['message']], '검사 거부: '.$why);
    }
    T::same([422, 'image_rejected_unsupported'], array_slice(array_values($flow->upload($src, 'png', static fn (): ?array => null)), 0, 2), '만들 수 없는 서버');
    $wrongSize = static function (string $b, string $t, array $plan): array {
        $out = g7b_fake_make()($b, $t, $plan);
        $out['files']['x'] = g7b_png_bytes(3000, 1500);

        return $out;
    };
    T::same([422, 'image_rejected_content'], array_slice(array_values($flow->upload($src, 'png', $wrongSize)), 0, 2), '계획과 다른 크기의 벌');
    $missing = static function (string $b, string $t, array $plan): array {
        $out = g7b_fake_make()($b, $t, $plan);
        unset($out['files']['s4']);

        return $out;
    };
    T::same([422, 'image_rejected_content'], array_slice(array_values($flow->upload($src, 'png', $missing)), 0, 2), '빠진 벌');
    $extra = static function (string $b, string $t, array $plan): array {
        $out = g7b_fake_make()($b, $t, $plan);
        $out['files']['orig'] = $b;

        return $out;
    };
    T::same([422, 'image_rejected_content'], array_slice(array_values($flow->upload($src, 'png', $extra)), 0, 2), '계획에 없는 파일');
    $otherType = static function (string $b, string $t, array $plan): array {
        $out = g7b_fake_make()($b, $t, $plan);
        $out['ext'] = 'webp';

        return $out;
    };
    T::same([422, 'image_rejected_content'], array_slice(array_values($flow->upload($src, 'png', $otherType)), 0, 2), '형식 이름과 내용이 다른 벌');
    $badExt = static function (string $b, string $t, array $plan): array {
        $out = g7b_fake_make()($b, $t, $plan);
        $out['ext'] = 'gif';

        return $out;
    };
    T::same([422, 'image_rejected_content'], array_slice(array_values($flow->upload($src, 'png', $badExt)), 0, 2), '받지 않는 저장 형식');
    $seen = [];
    $flow->upload(g7b_jpg_turned(6), 'jpg', static function (string $b, string $t, array $plan, int $o) use (&$seen): ?array {
        $seen = [$t, $plan['l'], $o];

        return null;
    });
    T::same(['jpg', [3, 4], 6], $seen, '벌 만들기에 세운 크기와 방향을 넘김');
    T::same([], $store->sets, '거부된 것은 아무것도 저장하지 않음');
    $store->failPut = true;
    $r = $flow->upload($src, 'png', g7b_fake_make());
    T::same([500, 'image_save_failed', true], [$r['status'], $r['message'], $r['error'] instanceof Throwable], '저장 실패');
});

T::case('지우기 흐름 — 쓰는 이미지는 못 지우고, 이력에만 있으면 확인을 받는다', function (): void {
    $store = new G7bFakeImageFiles;
    $flow = new ImageUploadFlow($store);
    $name = $flow->upload(g7b_png_bytes(800, 600), 'png', g7b_fake_make())['data']['name'];
    T::same([404, 'image_not_found'], array_slice(array_values($flow->delete('nope', RefUsage::UNUSED, false)), 0, 2), '없는 이미지');
    T::same([409, 'image_in_use'], array_slice(array_values($flow->delete($name, RefUsage::CURRENT, true)), 0, 2), '쓰는 중');
    T::same([409, 'image_history_confirm'], array_slice(array_values($flow->delete($name, RefUsage::HISTORY, false)), 0, 2), '이력에만 — 확인 전');
    T::same(true, $store->exists($name), '아직 있음');
    T::same([200, 'image_deleted'], array_slice(array_values($flow->delete($name, RefUsage::HISTORY, true)), 0, 2), '이력에만 — 확인 뒤');
    T::same(false, $store->exists($name), '지워짐');
    T::same([404, 'image_not_found'], array_slice(array_values($flow->delete($name, RefUsage::UNUSED, false)), 0, 2), '지운 것을 다시 지우면 없는 이미지');
});

T::case('지우기 흐름 — 벌을 다 지우지 못하면 「없다」고 하지 않고, 다시 지우면 남은 벌을 치운다', function (): void {
    $store = new G7bFakeImageFiles;
    $flow = new ImageUploadFlow($store);
    $name = $flow->upload(g7b_png_bytes(800, 600), 'png', g7b_fake_make())['data']['name'];
    $store->failDelete = true;
    T::same([500, 'image_delete_failed'], array_slice(array_values($flow->delete($name, RefUsage::UNUSED, false)), 0, 2), '벌이 남으면 실패로 알림');
    T::same([false, true], [$store->exists($name), $store->any($name)], '참조가 가리키는 벌은 없지만 남은 벌이 있음');
    T::same([500, 'image_delete_failed'], array_slice(array_values($flow->delete($name, RefUsage::UNUSED, false)), 0, 2), '또 실패하면 또 실패로 알림(없다고 하지 않음)');
    $store->failDelete = false;
    T::same([200, 'image_deleted'], array_slice(array_values($flow->delete($name, RefUsage::UNUSED, false)), 0, 2), '다시 지우면 남은 벌을 치움');
    T::same([false, [404, 'image_not_found']], [$store->any($name), array_slice(array_values($flow->delete($name, RefUsage::UNUSED, false)), 0, 2)], '다 치운 뒤에는 없는 이미지');
    foreach (['ko', 'en'] as $lang) {
        $m = require dirname(__DIR__, 2).'/lang/'.$lang.'/messages.php';
        T::same(true, is_string($m['image_delete_failed'] ?? null) && $m['image_delete_failed'] !== '', $lang.': 실패 문구가 있음');
    }
});

/** an in-memory extension storage that records what is done to it */
final class G7bFakeStorage implements StorageInterface
{
    /** @var array<string, string> category/name => bytes */
    public array $files = [];

    /** @var list<string> put:<name> · delete:<name> in the order they happened */
    public array $log = [];

    /** name whose write answers false · name whose write throws */
    public string $refuse = '';

    public string $throwOn = '';

    public string $throwOnDelete = '';

    /** name whose delete answers false and deletes nothing */
    public string $keepOnDelete = '';

    /** @var array{0: string, 1: string, 2: string, 3: array<string, string>}|null what the last response() was asked for */
    public ?array $asked = null;

    public function put(string $category, string $path, mixed $content): bool
    {
        $this->log[] = 'put:'.$path;
        if ($path === $this->throwOn) {
            throw new RuntimeException('disk');
        }
        if ($path === $this->refuse) {
            return false;
        }
        $this->files[$category.'/'.$path] = (string) $content;

        return true;
    }

    public function exists(string $category, string $path): bool
    {
        return isset($this->files[$category.'/'.$path]);
    }

    public function delete(string $category, string $path): bool
    {
        $this->log[] = 'delete:'.$path;
        if ($path === $this->throwOnDelete) {
            throw new LogicException('delete');
        }
        if ($path === $this->keepOnDelete) {
            return false;
        }
        unset($this->files[$category.'/'.$path]);

        return true;
    }

    public function files(string $category, string $directory = ''): array
    {
        $this->log[] = 'files:'.$category;

        return array_values(array_filter(array_keys($this->files), static fn (string $k): bool => str_starts_with($k, $category.'/')));
    }

    public function getBasePath(string $category): string
    {
        return '/nowhere/'.$category;
    }

    public function response(string $category, string $path, string $filename, array $headers = []): mixed
    {
        $this->asked = [$category, $path, $filename, $headers];

        return null;
    }
}

T::case('이미지 저장소 — 계획한 이름만 쓰고, 1280 벌을 마지막에 쓴다', function (): void {
    $disk = new G7bFakeStorage;
    $store = new ImageStore($disk);
    $base = ImageRef::baseName(str_repeat('a', 32), 2560, 1920, 'webp');
    $names = ImageRef::fileNames($base);
    $files = array_combine($names, array_map(static fn (string $n): string => 'bytes of '.$n, $names));

    $key = hash('sha256', 'the uploaded bytes');
    $r = $store->put($base, $files, $key);
    T::same([$base, ImageRef::PREFIX.$base], [$r['name'], $r['url']], '새로 저장');
    $puts = array_values(array_filter($disk->log, static fn (string $l): bool => str_starts_with($l, 'put:')));
    T::same(array_map(static fn (string $n): string => 'put:'.$n, array_reverse($names)), array_slice($puts, 0, count($names)), '쓰는 차례: 1280 벌이 벌 가운데 맨 끝');
    T::same('put:'.$key.'.'.$base.'.ref', $puts[count($puts) - 1], '색인 줄은 벌을 다 쓴 뒤에');
    $images = array_filter(array_keys($disk->files), static fn (string $k): bool => str_starts_with($k, ImageStore::CATEGORY.'/'));
    T::same(count($names), count($images), '분류 images 의 파일 수 = 계획한 벌 수(색인은 거기 없음)');
    T::same('bytes of '.$names[1], $disk->files[ImageStore::CATEGORY.'/'.$names[1]], '분류 images 아래에 내용 그대로');
    T::same(true, $store->exists($base), '있음');

    $disk->log = [];
    $thrown = false;
    try {
        $store->put($base, $files, hash('sha256', 'other bytes'));
    } catch (RuntimeException) {
        $thrown = true;
    }
    T::same([true, []], [$thrown, array_values(array_filter($disk->log, static fn (string $l): bool => ! str_starts_with($l, 'files:')))], '이미 있는 이름에는 쓰지 않음(덮지 않고 거절)');
    T::same('bytes of '.$base, $disk->files[ImageStore::CATEGORY.'/'.$base], '먼저 있던 파일 그대로');

    foreach ([array_slice($files, 1), $files + ['extra.webp' => 'x'], array_reverse($files, true)] as $i => $bad) {
        $thrown = false;
        try {
            (new ImageStore(new G7bFakeStorage))->put($base, $bad, $key);
        } catch (RuntimeException) {
            $thrown = true;
        }
        T::same(true, $thrown, '계획과 다른 파일 묶음 #'.$i.' 은 쓰지 않음');
    }
    $thrown = false;
    try {
        $store->put('../x.webp', ['../x.webp' => 'x'], $key);
    } catch (RuntimeException) {
        $thrown = true;
    }
    T::same(true, $thrown, '이름 꼴이 아닌 것은 쓰지 않음');
    T::same(false, $store->exists('../x.webp'), '이름 꼴이 아닌 것은 있는지도 묻지 않음');
    foreach (['', 'nope', strtoupper($key), substr($key, 1), $key.'a', '../'.substr($key, 3)] as $i => $badKey) {
        $d = new G7bFakeStorage;
        $thrown = false;
        try {
            (new ImageStore($d))->put($base, $files, $badKey);
        } catch (RuntimeException) {
            $thrown = true;
        }
        T::same([true, []], [$thrown, $d->files], '내용 키 꼴이 아니면 아무것도 쓰지 않음 #'.$i);
    }
});

T::case('이미지 저장소 — 내용 키는 비공개 색인에만 있고, 공개 응답은 그 자리를 읽지 않는다', function (): void {
    $disk = new G7bFakeStorage;
    $store = new ImageStore($disk);
    $base = ImageRef::baseName(str_repeat('a', 32), 2560, 1920, 'webp');
    $names = ImageRef::fileNames($base);
    $key = hash('sha256', 'the uploaded bytes');
    $store->put($base, array_combine($names, $names), $key);

    T::same(true, ImageStore::INDEX !== ImageStore::CATEGORY && ! str_starts_with(ImageStore::INDEX, ImageStore::CATEGORY.'/'), '색인은 이미지와 다른 분류');
    T::same([ImageStore::INDEX.'/'.$key.'.'.$base.'.ref'], array_values(array_filter(array_keys($disk->files), static fn (string $k): bool => str_contains($k, $key))), '내용 키가 든 것은 색인 줄 하나뿐');
    foreach (array_keys($disk->files) as $path) {
        if (str_starts_with($path, ImageStore::CATEGORY.'/')) {
            T::same(false, str_contains($path, substr($key, 0, 16)), '공개 분류의 파일 이름에는 내용 키가 없음');
        }
    }
    T::same($base, $store->find($key), '내용 키로 찾음');
    T::same([null, null, null, null], [$store->find(hash('sha256', 'other')), $store->find(''), $store->find(strtoupper($key)), $store->find('../'.$key)], '모르는 키·키 꼴이 아닌 것');

    // an entry that is not shaped like a key sits in the index: a question not shaped like a key still gets no answer
    $disk->files[ImageStore::INDEX.'/.'.$base] = '';
    $disk->files[ImageStore::INDEX.'/ZZ.'.$base] = '';
    T::same([null, null], [$store->find(''), $store->find('ZZ')], '키 꼴이 아니면 찾지 않음');
    unset($disk->files[ImageStore::INDEX.'/.'.$base], $disk->files[ImageStore::INDEX.'/ZZ.'.$base]);

    // the public answer: an entry's name, a content key or a name made from the front of one never reaches the storage
    // (the answer is "not there", whether it is or not)
    $disk->asked = null;
    foreach ([$key, $key.'.'.$base.'.ref', substr($key, 0, 32).'.webp', '../'.ImageStore::INDEX.'/'.$key.'.'.$base.'.ref', ImageStore::INDEX.'/'.$key.'.'.$base.'.ref'] as $bad) {
        T::same(null, $store->response($bad), '공개 이름이 아님');
    }
    T::same(null, $disk->asked, '색인 쪽 이름으로는 저장소에 묻지 않음');
    $guess = substr($key, 0, 32).'-2560x1920.webp';
    $store->response($guess);
    T::same([ImageStore::CATEGORY, $guess], array_slice((array) $disk->asked, 0, 2), '이름 꼴이면 images 분류에서만 찾는다');
    T::same(false, $store->exists($guess), '내용 키 앞부분으로 지은 이름의 파일은 없다');

    // the list holds no index entries
    T::same([[$base, count($names)]], array_map(static fn (array $i): array => [$i['name'], $i['files']], $store->items()), '목록은 이미지뿐');

    // an entry whose copies are gone does not count as found
    unset($disk->files[ImageStore::CATEGORY.'/'.$base]);
    T::same(null, $store->find($key), '1280 벌이 없으면 없는 것');
    $disk->files[ImageStore::CATEGORY.'/'.$base] = 'x';

    // a delete takes the image's own index entry along
    $other = ImageRef::baseName(str_repeat('b', 32), 600, 400, 'png');
    $otherKey = hash('sha256', 'another upload');
    $store->put($other, [$other => 'x'], $otherKey);
    T::same(true, $store->delete($base), '지움');
    T::same([ImageStore::INDEX.'/'.$otherKey.'.'.$other.'.ref'], array_values(array_filter(array_keys($disk->files), static fn (string $k): bool => str_starts_with($k, ImageStore::INDEX.'/'))), '지운 이미지의 색인 줄만 사라짐');
    T::same([null, $other], [$store->find($key), $store->find($otherKey)], '지운 것은 못 찾고 남은 것은 찾음');

    // the entry cannot be written: the image is stored all the same (only it is not found again by its content)
    $d = new G7bFakeStorage;
    $d->refuse = $key.'.'.$base.'.ref';
    $r = (new ImageStore($d))->put($base, array_combine($names, $names), $key);
    T::same([$base, count($names), null], [$r['name'], count($d->files), (new ImageStore($d))->find($key)], '색인 쓰기 실패는 올리기 실패가 아님');
    $d = new G7bFakeStorage;
    $d->throwOn = $key.'.'.$base.'.ref';
    T::same($base, (new ImageStore($d))->put($base, array_combine($names, $names), $key)['name'], '색인 쓰기 오류도 마찬가지');
});

T::case('이미지 저장소 — 쓰다가 실패하면 쓴 것을 모두 거둔다(거절이든 오류든)', function (): void {
    $base = ImageRef::baseName(str_repeat('b', 32), 2560, 1920, 'webp');
    $names = ImageRef::fileNames($base);
    $files = array_combine($names, $names);
    foreach (['refuse', 'throwOn'] as $how) {
        $disk = new G7bFakeStorage;
        $disk->{$how} = $names[2];
        $thrown = false;
        try {
            (new ImageStore($disk))->put($base, $files, hash('sha256', 'k'));
        } catch (RuntimeException) {
            $thrown = true;
        }
        T::same(true, $thrown, $how.': 실패를 알림');
        T::same([], $disk->files, $how.': 남은 파일 없음(색인 줄도 없음)');
        T::same(false, in_array('put:'.$base, $disk->log, true), $how.': 1280 벌은 쓰지 않았음');
    }

    // one delete fails while a half-written set is taken away: the rest still goes, and the first failure is the one told
    $disk = new G7bFakeStorage;
    $disk->throwOn = $names[2];
    $disk->throwOnDelete = $names[5];
    $caught = null;
    try {
        (new ImageStore($disk))->put($base, $files, hash('sha256', 'k'));
    } catch (Throwable $e) {
        $caught = $e;
    }
    T::same([true, 'disk'], [$caught instanceof RuntimeException, $caught?->getMessage()], '처음 실패(쓰기)를 그대로 알림');
    T::same([ImageStore::CATEGORY.'/'.$names[5]], array_keys($disk->files), '지우지 못한 하나만 남고 나머지는 거둠');
    T::same(count($names), count(array_filter($disk->log, static fn (string $l): bool => str_starts_with($l, 'delete:'))), '모든 벌에 지우기를 시도');
});

T::case('이미지 저장소 — 지우기는 1280 벌부터, 목록은 1280 벌이 있는 것만', function (): void {
    $disk = new G7bFakeStorage;
    $store = new ImageStore($disk);
    $a = ImageRef::baseName(str_repeat('a', 32), 2560, 1920, 'webp');
    $b = ImageRef::baseName(str_repeat('b', 32), 600, 400, 'png');
    foreach ([$a, $b] as $base) {
        $names = ImageRef::fileNames($base);
        $store->put($base, array_combine($names, $names), hash('sha256', $base));
    }
    // copies left without their 1280 copy, and a file not named like one
    $orphan = ImageRef::fileNames(ImageRef::baseName(str_repeat('c', 32), 2560, 1920, 'webp'))[1];
    $disk->files[ImageStore::CATEGORY.'/'.$orphan] = 'x';
    $disk->files[ImageStore::CATEGORY.'/notes.txt'] = 'x';
    T::same([[$a, 11], [$b, 1]], array_map(static fn (array $i): array => [$i['name'], $i['files']], $store->items()), '목록: 이름 차례, 파일 수');

    $disk->log = [];
    T::same(true, $store->delete($a), '지움');
    $deletes = array_values(array_filter($disk->log, static fn (string $l): bool => str_starts_with($l, 'delete:')));
    T::same(['delete:'.hash('sha256', $a).'.'.$a.'.ref', 'delete:'.$a], [$deletes[0], $deletes[1]], '색인 줄을 맨 먼저, 벌은 1280 벌부터 지움');
    T::same(12, count($deletes), '그 이미지의 색인 줄 하나와 벌 11개만 지움');
    T::same([true, true, true], [$store->exists($b), isset($disk->files[ImageStore::CATEGORY.'/'.$orphan]), isset($disk->files[ImageStore::CATEGORY.'/notes.txt'])], '다른 파일은 그대로');
    T::same([false, false], [$store->delete($a), $store->delete('../'.$b)], '없는 것·이름 꼴이 아닌 것');
});

T::case('이미지 저장소 — 지우다 실패해도 나머지 벌을 끝까지 지우고, 남은 것이 있으면 지웠다고 하지 않는다', function (): void {
    $base = ImageRef::baseName(str_repeat('a', 32), 2560, 1920, 'webp');
    $names = ImageRef::fileNames($base);
    $key = hash('sha256', 'upload');
    foreach (['throwOnDelete', 'keepOnDelete'] as $how) {
        $disk = new G7bFakeStorage;
        $store = new ImageStore($disk);
        $store->put($base, array_combine($names, $names), $key);
        $disk->{$how} = $names[3];
        $disk->log = [];
        T::same(false, $store->delete($base), $how.': 벌 하나가 남으면 지웠다고 하지 않음');
        T::same([ImageStore::CATEGORY.'/'.$names[3]], array_keys($disk->files), $how.': 지우지 못한 벌 하나만 남음(나머지 벌과 색인 줄은 지움)');
        T::same(12, count(array_filter($disk->log, static fn (string $l): bool => str_starts_with($l, 'delete:'))), $how.': 색인 줄과 모든 벌에 지우기를 시도');
        T::same(null, $store->find($key), $how.': 지우다 만 이미지는 다시 쓰기로 찾지 않음');
    }

    // copies left without the 1280 one are not listed but count as there: another delete takes them away
    $disk = new G7bFakeStorage;
    $store = new ImageStore($disk);
    $store->put($base, array_combine($names, $names), $key);
    $disk->throwOnDelete = $names[3];
    $store->delete($base);
    T::same([false, true, []], [$store->exists($base), $store->any($base), $store->items()], '1280 벌은 없고 남은 벌은 있음(목록에는 없음)');
    $disk->throwOnDelete = '';
    T::same([true, [], false], [$store->delete($base), $disk->files, $store->any($base)], '다시 지우면 남은 벌까지 치움');
    T::same([false, false, false], [$store->delete($base), $store->any('../x.webp'), $store->any(ImageRef::baseName(str_repeat('f', 32), 800, 600, 'png'))], '아무것도 없으면 지울 것도 없음');

    // an entry's name does not end like a picture's (the storage would treat it as an original)
    $disk = new G7bFakeStorage;
    (new ImageStore($disk))->put($base, array_combine($names, $names), $key);
    foreach (array_keys($disk->files) as $path) {
        if (str_starts_with($path, ImageStore::INDEX.'/')) {
            T::same([0, true], [preg_match('/\.(webp|jpe?g|png|gif|avif|bmp|svg)$/i', $path), str_ends_with($path, '.ref')], '색인 줄은 .ref 로 끝남');
        }
    }
    // an entry of the older shape (without .ref) does not count as one
    $disk->files[ImageStore::INDEX.'/'.hash('sha256', 'old').'.'.$base] = '';
    T::same(null, (new ImageStore($disk))->find(hash('sha256', 'old')), '꼴이 다른 줄로는 찾지 않음');

    // the 1280 copy could not be deleted: the image is still there and is not said to be deleted
    $disk = new G7bFakeStorage;
    $store = new ImageStore($disk);
    $store->put($base, array_combine($names, $names), $key);
    $disk->throwOnDelete = $base;
    T::same([false, true], [$store->delete($base), $store->exists($base)], '1280 벌이 남으면 이미지는 아직 있음');
    $disk->throwOnDelete = '';
    T::same([true, []], [$store->delete($base), $disk->files], '다시 지우면 남김없이 지움');

    // the entry cannot be deleted: the copies go all the same; the entry left finds nothing and is cleared when looked up
    foreach (['throwOnDelete', 'keepOnDelete'] as $how) {
        $disk = new G7bFakeStorage;
        $store = new ImageStore($disk);
        $store->put($base, array_combine($names, $names), $key);
        $disk->{$how} = $key.'.'.$base.'.ref';
        T::same([true, [ImageStore::INDEX.'/'.$key.'.'.$base.'.ref']], [$store->delete($base), array_keys($disk->files)], $how.': 벌은 모두 지우고 색인 줄만 남음');
        T::same(null, $store->find($key), $how.': 남은 줄은 찾은 것이 아님');
        $disk->{$how} = '';
        T::same([null, []], [$store->find($key), $disk->files], $how.': 벌 없는 줄은 찾을 때 치움');
    }
});

T::case('이미지 저장소 — 한 내용 키에 줄이 둘이어도(같은 파일을 동시에 올린 때) 살아 있는 것을 찾는다', function (): void {
    $disk = new G7bFakeStorage;
    $store = new ImageStore($disk);
    $key = hash('sha256', 'same upload twice');
    $one = ImageRef::baseName(str_repeat('1', 32), 800, 600, 'png');
    $two = ImageRef::baseName(str_repeat('2', 32), 800, 600, 'png');
    $store->put($one, [$one => 'x'], $key);
    $store->put($two, [$two => 'x'], $key);
    T::same(2, count(array_filter(array_keys($disk->files), static fn (string $k): bool => str_starts_with($k, ImageStore::INDEX.'/'.$key.'.'))), '줄 둘');
    T::same(true, in_array($store->find($key), [$one, $two], true), '둘 가운데 하나를 찾음');
    T::same(true, $store->delete($one), '하나를 지움');
    $left = array_keys($disk->files);
    sort($left);
    T::same([$two, [ImageStore::INDEX.'/'.$key.'.'.$two.'.ref', ImageStore::CATEGORY.'/'.$two]], [$store->find($key), $left], '남은 것을 찾고, 지운 것의 줄만 사라짐');

    // only the copies of the first entry ($two) are gone: that entry is cleared and the image of the next ($one) is found
    $store->put($one, [$one => 'x'], $key);
    unset($disk->files[ImageStore::CATEGORY.'/'.$two]);
    T::same($one, $store->find($key), '죽은 줄을 지나 산 줄을 찾음');
    T::same(false, isset($disk->files[ImageStore::INDEX.'/'.$key.'.'.$two.'.ref']), '죽은 줄은 치움');
});

T::case('이미지 저장소 — 응답: 확인한 이름만, 형식은 이름에서, 페이지로 열리지 않게', function (): void {
    $disk = new G7bFakeStorage;
    $store = new ImageStore($disk);
    $name = ImageRef::fileNames(ImageRef::baseName(str_repeat('a', 32), 2560, 1920, 'webp'))[1];
    $store->response($name);
    T::same([ImageStore::CATEGORY, $name, $name], array_slice((array) $disk->asked, 0, 3), '저장소에 그 이름 그대로 물음');
    T::same(['image/webp', 'nosniff', "default-src 'none'; sandbox", 'inline; filename="'.$name.'"'], [
        $disk->asked[3]['Content-Type'], $disk->asked[3]['X-Content-Type-Options'], $disk->asked[3]['Content-Security-Policy'], $disk->asked[3]['Content-Disposition'],
    ], '머리');
    T::same(['image/jpeg', 'image/png'], [ImageStore::headers('x.jpg')['Content-Type'], ImageStore::headers('x.png')['Content-Type']], '형식별');
    $disk->asked = null;
    foreach (['../../x.webp', 'x.svg', str_repeat('a', 32).'.webp', $name.'/..'] as $bad) {
        T::same(null, $store->response($bad), '이름 꼴이 아니면 없음: '.$bad);
    }
    T::same(null, $disk->asked, '이름 꼴이 아니면 저장소에 묻지 않음');
});
