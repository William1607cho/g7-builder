<?php

/*
 * 0.8.0 wording: inside the builder screen "묶음" became "템플릿" and "게시" (publish) became "발행".
 * Screen strings must not bring the old words back; identifiers (API paths, segment type, page key prefix) stay.
 */

/** @return list<string> every string value of a decoded JSON tree, skipping translation-key references */
function g7b_terms_values(mixed $node): array
{
    if (is_string($node)) {
        return str_starts_with($node, '$t:') ? [] : [$node];
    }
    $out = [];
    if (is_array($node)) {
        foreach ($node as $v) {
            array_push($out, ...g7b_terms_values($v));
        }
    }

    return $out;
}

/** @return array{0: int, 1: int, 2: int} counts of 묶음 / 게시 (publish sense) / the internal test-server word (built from code points) */
function g7b_terms_count(array $texts): array
{
    $joined = implode("\n", $texts);
    $internal = "\u{C2A4}\u{D14C}\u{C774}\u{C9D5}";

    return [
        preg_match_all('/묶음/u', $joined),
        preg_match_all('/게시(?![판글물])/u', $joined),
        substr_count($joined, $internal),
    ];
}

T::case('0.8.0 용어 — 화면 문구(ko.json)에 묶음·게시(발행 뜻)·내부 서버 낱말 0', function (): void {
    $root = dirname(__DIR__, 2);
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true);
    T::same([1, 1, 1], g7b_terms_count(['묶음 게시 '."\u{C2A4}\u{D14C}\u{C774}\u{C9D5}".' 게시판 게시글 게시물']), '셈 표본(게시판·게시글·게시물 제외)');
    T::same([0, 0, 0], g7b_terms_count(g7b_terms_values($ko)), 'ko.json 문자열 값');
    T::same('초안을 템플릿으로 발행', $ko['admin']['publish_template'], '단추 「초안을 템플릿으로 발행」');
    T::same('초안 저장', $ko['admin']['save'], '단추 「초안 저장」');
    T::same('발행됨', $ko['admin']['bundles']['published'], '상태 「발행됨」');
    T::same('발행본 없음', $ko['admin']['bundles']['unpublished'], '상태 「발행본 없음」');
    T::same('초안 있음', $ko['admin']['bundles']['draft_pending'], '상태 「초안 있음」');
    T::same('삭제', $ko['admin']['bundles']['delete'], '박스 동작 「삭제」');
    T::same('템플릿만 지움', $ko['admin']['modal']['delete_only'], '삭제 확인 단추 「템플릿만 지움」');
});

T::case('0.8.0 용어 — 서버 안내(messages.php) 0, 본문 자리 안내도 「템플릿」·「발행」', function (): void {
    $root = dirname(__DIR__, 2);
    $msg = require $root.'/lang/ko/messages.php';
    T::same([0, 0, 0], g7b_terms_count(g7b_terms_values($msg)), 'messages.php 전부(본문 자리 안내 포함)');
    T::same('빌더 템플릿 「:name」이 없거나 발행되지 않았습니다.', $msg['embed_missing'], '본문 자리 안내(gbuilder_embed notice)');
    $en = require $root.'/lang/en/messages.php';
    T::same('The builder template ":name" does not exist or is not published.', $en['embed_missing'], '영어 본문 자리 안내');
});

T::case('0.8.0 용어 — 영어 화면 문구에 bundle 0', function (): void {
    $root = dirname(__DIR__, 2);
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true);
    T::same(0, preg_match_all('/\bbundles?\b/i', implode("\n", g7b_terms_values($en))), 'en.json 문자열 값');
});

T::case('0.8.0 용어 — 바꾸지 않는 이름 그대로', function (): void {
    $root = dirname(__DIR__, 2);
    $routes = (string) file_get_contents($root.'/src/routes/api.php');
    T::same(4, preg_match_all("/Route::(get|post|patch|delete)\\('bundles/", $routes), '관리자 응답 경로 admin/bundles 4개');
    $splitter = (string) file_get_contents($root.'/src/Embed/BodySplitter.php');
    T::true(str_contains($splitter, "'bundle'"), '조각 종류 값 bundle');
    T::true(str_contains($splitter, '빌더페이지내용'), '본문 코드 [빌더페이지내용:이름]');
    $publish = (string) file_get_contents($root.'/src/Console/Commands/PagePublishCommand.php');
    T::true(str_contains($publish, "'g7-builder:page-publish"), 'artisan 명령 이름');
    $plugin = (string) file_get_contents($root.'/plugin.php');
    T::true(str_contains($plugin, 'g7-builder.pages.manage'), '권한 식별자');
});
