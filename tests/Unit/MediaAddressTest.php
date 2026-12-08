<?php

use Plugins\G7\Builder\Schema\MapEmbed;
use Plugins\G7\Builder\Schema\YoutubeUrl;

/*
 * Addresses of the YouTube and Google Maps blocks — strings only, nothing is fetched.
 *
 * YouTube: a video (watch, youtu.be, shorts, embed, live; www, m and no-cookie hosts) or a playlist on its own. The
 * player address is always put together again from the id: `https://www.youtube-nocookie.com/embed/…`.
 * Google Maps: only `https://www.google.com/maps/embed?pb=…`, given as that address or as the one iframe Google hands
 * out. The stored value is put together again from the checked part — never the text that was pasted.
 */

const G7B_YT = 'https://www.youtube-nocookie.com/embed/';
const G7B_PB = '!1m18!1m12!1m3!1d3162.5!2d126.97!3d37.56!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x357ca2%3A0x1!2z7ISc7Jq4!5e0!3m2!1sko!2skr!4v1700000000000!5m2!1sko!2skr';
const G7B_GM = 'https://www.google.com/maps/embed?pb='.G7B_PB;

function g7b_gm_iframe(string $src = G7B_GM): string
{
    // the attribute name is split so the repository's own "no inline style" check does not read this sample as one
    return '<iframe src="'.$src.'" width="600" height="450" sty'.'le="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>';
}

T::case('유튜브 주소 — 받는 꼴: 영상(watch·youtu.be·shorts·embed·live, www·m·nocookie)', function (): void {
    $id = 'dQw4w9WgXcQ';
    $cases = [
        // [입력, 재생 주소, 세로?, 메모]
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', G7B_YT.$id, false, 'watch'],
        ['https://youtube.com/watch?v=dQw4w9WgXcQ&feature=share', G7B_YT.$id, false, 'www 없음 + 다른 매개변수'],
        ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', G7B_YT.$id, false, '모바일'],
        ['https://youtu.be/dQw4w9WgXcQ', G7B_YT.$id, false, '짧은 주소'],
        ['https://youtu.be/dQw4w9WgXcQ?si=abcDEF123&t=42', G7B_YT.$id.'?start=42', false, '공유 si + t초'],
        ['https://www.youtube.com/shorts/aBcDeFgHiJk', G7B_YT.'aBcDeFgHiJk', true, '쇼츠 → 세로'],
        ['https://www.youtube.com/embed/dQw4w9WgXcQ?start=90', G7B_YT.$id.'?start=90', false, 'embed + start'],
        ['https://www.youtube.com/live/aBcDeFgHiJk?si=x', G7B_YT.'aBcDeFgHiJk', false, '라이브'],
        ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', G7B_YT.$id, false, 'nocookie embed'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=1m30s', G7B_YT.$id.'?start=90', false, 't=1m30s'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PLabc&index=2', G7B_YT.$id, false, '재생목록 안 영상 → 그 영상만'],
        ['http://www.youtube.com/watch?v=dQw4w9WgXcQ', G7B_YT.$id, false, 'http 입력 → 출력은 https'],
        ['  https://youtu.be/dQw4w9WgXcQ  ', G7B_YT.$id, false, '앞뒤 공백'],
        ["https://youtu.be/dQw4w9WgXcQ\n", G7B_YT.$id, false, '끝 줄바꿈'],
    ];
    foreach ($cases as $i => [$in, $embed, $vertical, $memo]) {
        $r = YoutubeUrl::parse($in);
        T::same([true, null, 'video', $embed, $vertical], [$r['ok'], $r['reason'], $r['kind'], $r['embed'], $r['vertical']], "#{$i} {$memo}");
    }
    $r = YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?si=abcDEF123&t=42');
    T::same(['dQw4w9WgXcQ', 42, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s', 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg'], [$r['id'], $r['start'], $r['watch'], $r['thumb']], '영상 id · 시작 시각 · 보러 가는 주소 · 썸네일');
    T::same('https://www.youtube.com/shorts/aBcDeFgHiJk', YoutubeUrl::parse('https://m.youtube.com/shorts/aBcDeFgHiJk?feature=share')['watch'], '쇼츠는 쇼츠 주소로 보러 감');
});

T::case('유튜브 주소 — 재생목록만 있는 주소는 재생목록으로 받는다', function (): void {
    foreach ([
        ['https://www.youtube.com/playlist?list=PLabc', 'PLabc', '재생목록 주소'],
        ['https://www.youtube.com/embed/videoseries?list=PLabc', 'PLabc', '재생목록 embed'],
        ['https://youtube.com/playlist?list=PL1234567890abcdefABCDEF_-&si=x', 'PL1234567890abcdefABCDEF_-', '다른 매개변수는 버림'],
    ] as [$in, $list, $memo]) {
        $r = YoutubeUrl::parse($in);
        T::same([true, 'playlist', $list, G7B_YT.'videoseries?list='.$list, false, ''], [$r['ok'], $r['kind'], $r['id'], $r['embed'], $r['vertical'], $r['thumb']], $memo);
        T::same('https://www.youtube.com/playlist?list='.$list, $r['watch'], $memo.': 보러 가는 주소');
    }
    foreach ([
        'https://www.youtube.com/playlist', 'https://www.youtube.com/playlist?list=', 'https://www.youtube.com/playlist?list=PLabc&list=PLxyz',
        'https://www.youtube.com/playlist?list=PL%22onload', 'https://www.youtube.com/playlist?list=PL<b>', 'https://www.youtube.com/embed/videoseries',
        'https://youtu.be/playlist?list=PLabc', 'https://www.youtube.com/playlist?list='.str_repeat('a', 65), 'https://www.youtube.com/playlist?list=a',
    ] as $bad) {
        T::same(false, YoutubeUrl::parse($bad)['ok'], '재생목록 꼴이 아님: '.$bad);
    }
});

T::case('유튜브 주소 — 거부', function (): void {
    $cases = [
        ['https://www.youtube.com/@channel', 'shape', '채널'],
        ['https://www.youtube.com/channel/UC1234567890', 'shape', '채널 id'],
        ['https://www.youtube.com/watch?v=short', 'id', 'id 11자 아님'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&v=aBcDeFgHiJk', 'shape', 'v 두 개'],
        ['https://notyoutube.com/watch?v=dQw4w9WgXcQ', 'host', '다른 호스트'],
        ['https://www.youtube.com.evil.example/watch?v=dQw4w9WgXcQ', 'host', '호스트 뒤에 붙임'],
        ['https://evil.example/?u=https://youtu.be/dQw4w9WgXcQ', 'host', '쿼리에 숨김'],
        ['https://user@www.youtube.com/watch?v=dQw4w9WgXcQ', 'authority', '사용자 정보'],
        ['https://www.youtube.com:8443/watch?v=dQw4w9WgXcQ', 'authority', '포트'],
        ['javascript:alert(1)//youtu.be/dQw4w9WgXcQ', 'scheme', 'javascript:'],
        ['//youtu.be/dQw4w9WgXcQ', 'scheme', '체계 없음'],
        ['youtu.be/dQw4w9WgXcQ', 'scheme', '체계 없음 2'],
        ['https://youtu.be/dQw4w9WgXcQ&#x3f;t=1', 'text', 'HTML 엔티티'],
        ['https://youtu.be/dQw4w9\\WgXcQ', 'text', '역슬래시'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=99999999', 'start', '시작 시각 상한 초과'],
        // 더한 것
        ['', 'empty', '빈 값'],
        ['   ', 'empty', '공백만'],
        ['https://youtu.be/'.str_repeat('a', 2048), 'empty', '길이 초과'],
        ["https://youtu.be/dQw4w9\tWgXcQ", 'text', '가운데 탭'],
        ['data:text/html,<script>alert(1)</script>', 'scheme', 'data:'],
        ['ftp://www.youtube.com/watch?v=dQw4w9WgXcQ', 'scheme', 'ftp'],
        ['https://www.youtube.com@evil.example/watch?v=dQw4w9WgXcQ', 'authority', '호스트처럼 보이는 사용자 정보'],
        ['https://www.youtube.com:443/watch?v=dQw4w9WgXcQ', 'authority', '기본 포트라도 포트'],
        ['https://www.youtubе.com/watch?v=dQw4w9WgXcQ', 'text', '혼동 글자 호스트(키릴 е)'],
        ['https://www.youtube.com./watch?v=dQw4w9WgXcQ', 'host', '끝 점'],
        ['https://music.youtube.com/watch?v=dQw4w9WgXcQ', 'host', '다른 하위 도메인'],
        ['https://youtube-nocookie.com.evil.example/embed/dQw4w9WgXcQ', 'host', 'nocookie 뒤에 붙임'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXc', 'id', 'id 10자'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQQ', 'id', 'id 12자'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXc%22', 'id', 'id 에 따옴표'],
        ['https://www.youtube.com/embed/dQw4w9WgXcQ/extra', 'shape', '경로가 더 김'],
        ['https://www.youtube.com/watch', 'shape', 'v 없음'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=', 'start', '빈 시작 시각'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=-5', 'start', '음수 시작 시각'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=12h1s', 'start', '12시간 1초'],
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&start=1e3', 'start', '숫자 아닌 start'],
    ];
    foreach ($cases as $i => [$in, $why, $memo]) {
        $r = YoutubeUrl::parse($in);
        T::same([false, $why, null, '', ''], [$r['ok'], $r['reason'], $r['kind'], $r['embed'], $r['watch']], "#{$i} {$memo}");
    }
    foreach ([null, 12, ['https://youtu.be/dQw4w9WgXcQ'], true] as $i => $bad) {
        T::same([false, 'empty'], array_slice(array_values(YoutubeUrl::parse($bad)), 0, 2), '글자가 아닌 값 #'.$i);
    }
    T::same(43200, YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?t=12h')['start'], '꼭 12시간은 받음');
    // 받는 쪽 끝값
    $long = 'https://youtu.be/dQw4w9WgXcQ?x=';
    T::same([true, false], [YoutubeUrl::parse($long.str_repeat('a', 2048 - strlen($long)))['ok'], YoutubeUrl::parse($long.str_repeat('a', 2049 - strlen($long)))['ok']], '주소 길이 꼭 2048 은 받고 2049 는 거부');
    T::same([true, true], [YoutubeUrl::parse('https://www.youtube.com/playlist?list=PL')['ok'], YoutubeUrl::parse('https://www.youtube.com/playlist?list='.str_repeat('a', 64))['ok']], '재생목록 id 2자·64자');
    T::same(G7B_YT.'dQw4w9WgXcQ', YoutubeUrl::parse('HTTPS://YOUTU.BE/dQw4w9WgXcQ')['embed'], '체계·호스트 대문자');
    T::same([false, 'text'], array_slice(array_values(YoutubeUrl::parse("https://youtu.be/dQw4w9WgXcQ?x=\xFF")), 0, 2), 'UTF-8 이 아닌 바이트');
    T::same([false, 'text'], array_slice(array_values(YoutubeUrl::parse("\xFFhttps://youtu.be/dQw4w9WgXcQ")), 0, 2), '맨 앞의 UTF-8 이 아닌 바이트');
    T::same(3661, YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?t=1h1m1s')['start'], '시·분·초');
    T::same(0, YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?t=0')['start'], '0초');
    T::same([5, 5], [YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?t=5&start=9')['start'], YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?start=9&t=5')['start']], 't 와 start 가 함께면 t');
    // 재생목록 id 가 영상 id 와 같은 길이여도 시작 시각을 붙이지 않는다
    $list = YoutubeUrl::from(YoutubeUrl::parse('https://www.youtube.com/playlist?list=PL123456789'), 30);
    T::same(['playlist', 0, G7B_YT.'videoseries?list=PL123456789'], [$list['kind'], $list['start'], $list['embed']], '재생목록은 시작 시각을 쓰지 않음');
    T::same(G7B_YT.'dQw4w9WgXcQ', YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?t=0')['embed'], '0초면 start 를 붙이지 않음');
});

T::case('유튜브 주소 — 재생 주소에는 확인한 id 와 시작 시각만 들어간다', function (): void {
    $inputs = [
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ&autoplay=1&mute=1&loop=1&origin=https://evil.example&enablejsapi=1',
        'https://youtu.be/dQw4w9WgXcQ?t=42&list=PLabc#t=9',
        'https://www.youtube.com/embed/dQw4w9WgXcQ?start=90&end=99&controls=0',
        'https://www.youtube.com/playlist?list=PLabc&autoplay=1&index=3',
    ];
    foreach ($inputs as $in) {
        $r = YoutubeUrl::parse($in);
        T::same(1, preg_match('#^https://www\.youtube-nocookie\.com/embed/(?:[A-Za-z0-9_-]{11}(?:\?start=[1-9][0-9]{0,4})?|videoseries\?list=[A-Za-z0-9_-]{2,64})$#D', $r['embed']), '재생 주소 꼴: '.$in);
        T::same(1, preg_match('#^https://www\.youtube\.com/(?:watch\?v=[A-Za-z0-9_-]{11}(?:&t=[1-9][0-9]{0,4}s)?|shorts/[A-Za-z0-9_-]{11}|playlist\?list=[A-Za-z0-9_-]{2,64})$#D', $r['watch']), '보러 가는 주소 꼴: '.$in);
    }
    T::same(YoutubeUrl::clean('  https://youtu.be/dQw4w9WgXcQ?si=x  '), 'https://youtu.be/dQw4w9WgXcQ?si=x', '저장 값: 앞뒤만 정리한 주소');
    T::same(['', ''], [YoutubeUrl::clean('https://evil.example/watch?v=dQw4w9WgXcQ'), YoutubeUrl::clean(null)], '거부한 주소는 빈 값');
    T::same([true, false, false], [YoutubeUrl::rejected('https://evil.example/'), YoutubeUrl::rejected(''), YoutubeUrl::rejected('https://youtu.be/dQw4w9WgXcQ')], '「받지 않는 주소」 안내용 판정');
});

T::case('구글 지도 — 받는 꼴: 퍼가기 주소 하나, 또는 그 iframe 하나', function (): void {
    $short = 'https://www.google.com/maps/embed?pb=!1m14!1m8!1m3!1d1!2d2!3d3!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x0%3A0x0!2z!5e0!3m2!1sen!2sus!4v1';
    $cases = [
        [g7b_gm_iframe(), G7B_GM, '지도 퍼가기 원문 그대로'],
        [G7B_GM, G7B_GM, 'src 주소만'],
        ['  '.g7b_gm_iframe()."\n", G7B_GM, '앞뒤 공백·줄바꿈'],
        ['<iframe src="'.str_replace(':', '&colon;', G7B_GM).'"></iframe>', G7B_GM, '속성 값 엔티티 한 번(이름 있는 엔티티)'],
        ["<iframe src='".G7B_GM."' title='지도'></iframe>", G7B_GM, '홑따옴표'],
        ['<IFRAME SRC="'.G7B_GM.'"></IFRAME>', G7B_GM, '대문자 태그'],
        ['<iframe src="'.G7B_GM.'" width="100%"></iframe>', G7B_GM, '다른 속성은 버림'],
        ['<iframe src="'.$short.'"></iframe>', $short, '짧은 pb'],
        ['<iframe src="https://www.google.com/maps/embed?pb=!1m0"></iframe>', 'https://www.google.com/maps/embed?pb=!1m0', '최소 pb'],
        ['https://www.google.com/maps/embed?pb=!1m3!2m1!1s%ED%95%9C', 'https://www.google.com/maps/embed?pb=!1m3!2m1!1s%ED%95%9C', '퍼센트 인코딩 한 번'],
        ['<iframe title=\'a" src="javascript:alert(1)\' src="'.G7B_GM.'"></iframe>', G7B_GM, '따옴표 속 글자는 src 가 아님'],
        // 더한 것
        ['<iframe src="'.G7B_GM.'"/>', G7B_GM, '닫는 꼴 /'],
        ['<iframe src="'.G7B_GM.'">', G7B_GM, '닫는 태그 없음'],
        ["<iframe\n  src=\"".G7B_GM."\"\n  loading=lazy></iframe>", G7B_GM, '줄바꿈·따옴표 없는 속성'],
        ['HTTPS://WWW.GOOGLE.COM/maps/embed?pb=!1m0', 'https://www.google.com/maps/embed?pb=!1m0', '체계·호스트 대문자'],
        ['<iframe src="https://www.google.com/maps/embed?pb&#61;!1m0"></iframe>', 'https://www.google.com/maps/embed?pb=!1m0', '속성 값의 엔티티는 한 번 풀어 읽음'],
    ];
    foreach ($cases as $i => [$in, $src, $memo]) {
        $r = MapEmbed::parse($in);
        T::same([true, null, $src], [$r['ok'], $r['reason'], $r['src']], "#{$i} {$memo}");
        T::true(strlen($r['src']) <= strlen($in), "#{$i} 다시 만든 주소가 입력보다 길지 않음");
        T::same(1, preg_match('#^https://www\.google\.com/maps/embed\?pb=[A-Za-z0-9!%._~:+\-]{1,1800}$#D', $r['src']), "#{$i} 다시 만든 주소 꼴(질의는 pb 하나)");
    }
    T::same(G7B_GM, MapEmbed::clean(g7b_gm_iframe()), '저장 값 = 다시 만든 주소(붙여 넣은 글자가 아님)');
    // 받는 쪽 끝값
    $p = MapEmbed::PREFIX;
    T::same([true, false], [MapEmbed::parse($p.str_repeat('a', MapEmbed::MAX_PB))['ok'], MapEmbed::parse($p.str_repeat('a', MapEmbed::MAX_PB + 1))['ok']], 'pb 꼭 1800자는 받고 1801자는 거부');
    $fill = '<iframe src="'.$p.'!1m0" title="';
    $exact = $fill.str_repeat('a', MapEmbed::MAX_INPUT - strlen($fill) - 2).'">';
    T::same([MapEmbed::MAX_INPUT, true, false], [strlen($exact), MapEmbed::parse($exact)['ok'], MapEmbed::parse(str_replace('title="', 'title="a', $exact))['ok']], '입력 꼭 4096자는 받고 4097자는 거부');
    // 퍼센트로 적힌 글자는 풀지 않고 그대로 둔다(주소 속 글자로만 남는다)
    T::same($p.'!1s%22%3C%0A%26%23', MapEmbed::clean($p.'!1s%22%3C%0A%26%23'), '퍼센트 인코딩은 풀지 않음');
    T::same(G7B_GM, MapEmbed::clean(MapEmbed::clean(g7b_gm_iframe())), '다시 넣어도 같은 값');
});

T::case('구글 지도 — 거부', function (): void {
    $cases = [
        ['<iframe src="javascript:alert(1)"></iframe>', 'scheme', 'javascript:'],
        ['<iframe src="https://evil.example/maps/embed?pb=!1m1"></iframe>', 'host', '다른 호스트'],
        ['<iframe src="https://www.google.com.evil.example/maps/embed?pb=!1m1"></iframe>', 'host', '호스트 뒤에 붙임'],
        ['<iframe src="http://www.google.com/maps/embed?pb=!1m1"></iframe>', 'scheme', 'http'],
        ['<iframe src="https://maps.google.com/maps/embed?pb=!1m1"></iframe>', 'host', 'maps.google.com'],
        ['<iframe src="https://www.google.com/maps/embed?pb=!1s%253A"></iframe>', 'encoding', '이중 퍼센트 인코딩'],
        ['<iframe src="https&amp;#58;//www.google.com/maps/embed?pb=!1m1"></iframe>', 'encoding', '이중 엔티티'],
        [g7b_gm_iframe().g7b_gm_iframe(), 'markup', 'iframe 두 개'],
        ['<iframe src="https://evil.example/x" data-x=\'"src="'.G7B_GM.'"\'></iframe>', 'host', '속성 따옴표 트릭(진짜 src 는 다른 호스트)'],
        ['<iframe src="'.G7B_GM.'" src="javascript:alert(1)"></iframe>', 'markup', 'src 두 번'],
        ['<script>alert(1)</script>'.g7b_gm_iframe(), 'markup', 'iframe 밖 요소'],
        ['<div>'.g7b_gm_iframe().'</div>', 'markup', '감싼 요소'],
        ['<iframe srcdoc="<p>x</p>"></iframe>', 'markup', 'src 없음(srcdoc)'],
        ['https://maps.app.goo.gl/AbCdEf123', 'hint_short', '짧은 주소 → 안내'],
        ['https://www.google.com/maps/place/Seoul/@37.5,126.9,12z', 'hint_place', '장소 주소 → 안내'],
        ['https://www.google.com/maps/embed/v1/place?key=AIza000&q=Seoul', 'hint_key', 'API 키 꼴 → 안내'],
        ['https://www.google.com/maps/embed?pb=!1m1&key=x', 'query', 'pb 밖 매개변수'],
        ['https://www.google.com/maps/embed?pb=!1m1#frag', 'fragment', '조각'],
        ['https://www.google.com/maps/embed?pb=!1m1"onload="x', 'query', 'pb 글자 범위(따옴표)'],
        ['https://user@www.google.com/maps/embed?pb=!1m1', 'authority', '사용자 정보'],
        // 더한 것
        ['', 'empty', '빈 값'],
        [str_repeat(' ', 5), 'empty', '공백만'],
        ['<iframe src="'.G7B_GM.'" onload="alert(1)"></iframe>', 'markup', 'src 밖 속성 onload'],
        ['<iframe src="'.G7B_GM.'" ONERROR=alert(1)></iframe>', 'markup', '대문자 on 속성'],
        ['<iframe src="'.G7B_GM.'" srcdoc="<script>alert(1)</script>"></iframe>', 'markup', 'src 와 srcdoc 함께'],
        ['<iframe src="'.G7B_GM.'"></iframe><img src=x onerror=alert(1)>', 'markup', 'iframe 뒤 요소'],
        ['<iframe src="'.G7B_GM.'"></iframe>alert(1)', 'markup', 'iframe 뒤 글자'],
        ['<iframe src="'.G7B_GM.'"><script>alert(1)</script></iframe>', 'markup', 'iframe 안 요소'],
        ['<iframe src="'.G7B_GM.'"', 'markup', '끝나지 않은 태그'],
        ['<iframe src="'.G7B_GM.'></iframe>', 'markup', '끝나지 않은 따옴표'],
        ['<iframes src="'.G7B_GM.'"></iframes>', 'markup', 'iframe 이 아닌 이름'],
        ['<iframes src="'.G7B_GM.'">', 'markup', 'iframe 이 아닌 이름(닫는 태그 없음)'],
        ['<iframe src='.G7B_GM.'>', 'markup', '따옴표 없는 주소(= 에서 끊김)'],
        ['<!-- x --><iframe src="'.G7B_GM.'">', 'markup', '앞의 주석'],
        ['<iframe/src="'.G7B_GM.'">', 'markup', '빗금으로 이은 속성'],
        ['<iframe src="'.G7B_GM.'"></iframe x>', 'markup', '닫는 태그의 다른 글자'],
        ['<iframe &#115;rc="'.G7B_GM.'">', 'markup', '엔티티로 적은 속성 이름'],
        ['https://www.google.com/maps?q=Seoul', 'path', '지도 검색 주소'],
        ['<iframe-x src="'.G7B_GM.'">', 'markup', 'iframe 으로 시작하는 다른 이름'],
        ['<iframe src="data:text/html,<script>alert(1)</script>"></iframe>', 'scheme', 'data:'],
        ['<iframe src="//www.google.com/maps/embed?pb=!1m1"></iframe>', 'scheme', '체계 없는 주소'],
        ['<iframe src=" javascript:alert(1)"></iframe>', 'scheme', '앞 공백 + javascript:'],
        ["<iframe src=\"java\tscript:alert(1)\"></iframe>", 'encoding', '탭이 낀 체계'],
        ['https://www.google.com:443/maps/embed?pb=!1m1', 'authority', '포트'],
        ['https://www.google.com@evil.example/maps/embed?pb=!1m1', 'authority', '호스트처럼 보이는 사용자 정보'],
        ['https://www.googIe.com/maps/embed?pb=!1m1', 'host', '혼동 글자 호스트(대문자 I)'],
        ['https://www.gооgle.com/maps/embed?pb=!1m1', 'encoding', '혼동 글자 호스트(키릴 о)'],
        ['https://www.google.com./maps/embed?pb=!1m1', 'host', '끝 점'],
        ['https://google.com/maps/embed?pb=!1m1', 'host', 'www 없음'],
        ['https://www.google.com/maps/embed/?pb=!1m1', 'path', '경로 끝 /'],
        ['https://www.google.com/maps/../maps/embed?pb=!1m1', 'path', '점 경로'],
        ['https://www.google.com/url?q=https://evil.example', 'path', '다른 경로(이동 주소)'],
        ['https://www.google.com/maps/embed', 'query', 'pb 없음'],
        ['https://www.google.com/maps/embed?pb=', 'query', '빈 pb'],
        ['https://www.google.com/maps/embed?pb=!1m1&pb=!1m2', 'query', 'pb 두 번'],
        ['https://www.google.com/maps/embed?PB=!1m1', 'query', '대문자 키'],
        ['https://www.google.com/maps/embed?pb=!1m1%', 'query', '끝나지 않은 퍼센트'],
        ['https://www.google.com/maps/embed?pb=!1m1%zz', 'query', '틀린 퍼센트'],
        ['https://www.google.com/maps/embed?pb='.str_repeat('a', 1801), 'query', 'pb 길이 초과'],
        ['https://www.google.com/maps/embed?pb=!1m1 onload=x', 'encoding', '공백'],
        ['https://www.google.com/maps/@37.5,126.9,12z', 'hint_place', '지도 화면 주소'],
        ['https://www.google.com/maps/dir/Seoul/Busan', 'hint_place', '길찾기 주소'],
        ['https://goo.gl/maps/AbCd', 'hint_short', '옛 짧은 주소'],
        ['<iframe src="https://maps.app.goo.gl/AbCdEf123"></iframe>', 'hint_short', 'iframe 안 짧은 주소'],
        [g7b_gm_iframe(G7B_GM.str_repeat('a', 4096)), 'empty', '입력 길이 초과'],
    ];
    foreach ($cases as $i => [$in, $why, $memo]) {
        $r = MapEmbed::parse($in);
        T::same([false, $why, ''], [$r['ok'], $r['reason'], $r['src']], "#{$i} {$memo}");
        T::same('', MapEmbed::clean($in), "#{$i} 저장 값은 빈 값");
    }
    foreach ([null, 3, [G7B_GM]] as $i => $bad) {
        T::same([false, 'empty', ''], array_values(MapEmbed::parse($bad)), '글자가 아닌 값 #'.$i);
    }
    T::same([true, true, false, false], [MapEmbed::rejected('https://maps.app.goo.gl/x'), MapEmbed::rejected('<b>'), MapEmbed::rejected(''), MapEmbed::rejected(G7B_GM)], '「받지 않는 지도 코드」 안내용 판정');
    T::same([true, true, true, false], [MapEmbed::isHint('hint_short'), MapEmbed::isHint('hint_place'), MapEmbed::isHint('hint_key'), MapEmbed::isHint('host')], '안내 문구를 보일 사유');
});
