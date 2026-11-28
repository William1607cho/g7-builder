<?php

use Plugins\G7\Builder\Schema\PlainText;

T::case('일반 텍스트 — 태그 제거, 부등호 유지', function (): void {
    T::same('굵게 글자', PlainText::singleLine('<b>굵게</b> 글자', 200), '태그 제거');
    T::same('alert(1)', PlainText::singleLine('<script>alert(1)</script>', 200), '스크립트 태그 제거');
    T::same('1<2 이고 3>2', PlainText::singleLine('1<2 이고 3>2', 200), '태그가 아닌 부등호 유지');
    T::same('앞뒤', PlainText::singleLine('앞<!-- 주석 -->뒤', 200), '주석 제거');
    T::same('a b', PlainText::singleLine('<img src=x onerror=alert(1)>a b', 200), '속성 든 태그 제거');
});

T::case('일반 텍스트 — 줄바꿈·제어 문자', function (): void {
    T::same('한 줄 두 줄', PlainText::singleLine("한 줄\r\n두 줄", 200), '한 줄 칸은 줄바꿈을 공백으로');
    T::same("첫 줄\n둘째 줄", PlainText::multiLine("첫 줄\r\n둘째 줄", 5000), '여러 줄 칸은 줄바꿈 유지(CRLF → LF)');
    T::same("가\n\n나", PlainText::multiLine("가\n\n\n\n나", 5000), '빈 줄은 두 줄까지');
    T::same('가나', PlainText::singleLine("가\x00\x07나", 200), '제어 문자 제거');
    T::same('가 나', PlainText::singleLine("가\t나", 200), '탭은 공백');
});

T::case('일반 텍스트 — 타입·길이', function (): void {
    T::same('', PlainText::singleLine(['배열'], 200), '배열은 빈 문자열');
    T::same('', PlainText::singleLine(null, 200), 'null 은 빈 문자열');
    T::same('', PlainText::singleLine(true, 200), '참/거짓은 빈 문자열');
    T::same('12', PlainText::singleLine(12, 200), '정수는 문자열로');
    T::same(200, mb_strlen(PlainText::singleLine(str_repeat('가', 300), 200)), '제목 200자 상한');
    T::same(5000, mb_strlen(PlainText::multiLine(str_repeat('나', 6000), 5000)), '본문 5000자 상한');
    T::same('a?b', PlainText::singleLine("a\xFFb", 200), '깨진 UTF-8 바이트는 ? 로 바꿈(mb_scrub)');
});
