<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use Illuminate\Http\Request;
use App\Seo\SeoRenderRequest;
use Plugins\G7\Builder\Embed\PageEmbedder;
use Plugins\G7\Builder\Http\Middleware\PageEmbedExtension;

/*
 * Body placeholder notices: only for the builder permission and those who may edit that page; none for guests,
 * operators or bots. Decided on the server. Uses g7b_embedder() and g7b_page_response() of PageEmbedTest (loaded first
 * by file name order).
 */

/** Fake user for permission checks */
final class G7bNoticeUser
{
    public function __construct(private readonly bool $builder) {}

    public function hasPermission(string $identifier, mixed $type = null): bool
    {
        return $this->builder && $identifier === 'g7-builder.pages.manage';
    }
}

/** Notices carried in the answer (in piece order) */
function g7b_notices(mixed $response): array
{
    $segments = $response->getData(true)['data']['gbuilder_embed']['segments'] ?? [];

    return array_values(array_map(static fn ($s) => $s['notice'] ?? null, array_filter($segments, static fn ($s) => $s['type'] === 'bundle')));
}

const G7B_NOTICE_BODY = '<p>[빌더페이지내용:nope]</p><p>[빌더페이지내용:drafty]</p><p>[빌더페이지내용:probe]</p>';

T::case('2b 5-5 안내 — 비회원·operator(페이지 수정 권한 없음)·봇에게 0', function (): void {
    $calls = [];
    foreach ([['비회원', new Request], ['operator', new Request([], new G7bNoticeUser(false))]] as [$who, $req]) {
        $out = PageEmbedExtension::apply($req, g7b_page_response(G7B_NOTICE_BODY), g7b_embedder($calls));
        T::same([null, null, null], g7b_notices($out), $who.' — 안내 0');
        T::true(! str_contains($out->getContent(), 'embed_missing'), $who.' — 안내 글자 0');
    }
    $bot = new Request([SeoRenderRequest::HEADER => SeoRenderRequest::TEST_SIGNATURE], new G7bNoticeUser(true));
    $out = PageEmbedExtension::apply($bot, g7b_page_response(G7B_NOTICE_BODY), g7b_embedder($calls));
    T::same([null, null, null], g7b_notices($out), '봇 자기 호출 — 권한자 표식이 있어도 0');
});

T::case('2b 5-5 안내 — 빌더 권한자에게 없는 이름·게시본 없음 자리에만 1개씩(같은 문구), 응답은 private no-store', function (): void {
    $calls = [];
    $out = PageEmbedExtension::apply(new Request([], new G7bNoticeUser(true)), g7b_page_response(G7B_NOTICE_BODY), g7b_embedder($calls));
    $key = 'g7-builder::messages.embed_missing';
    T::same([$key, $key, null], g7b_notices($out), '없는 이름·게시본 없음 → 안내, 게시된 묶음 → 없음');
    T::same('private, no-store', $out->headers->get('Cache-Control'), '안내 든 응답 캐시 금지');
});

T::case('2b 5-5 관리자 화면 — 미리보기 안내·복원 안내, 표시 이름 바꾸기는 서버 목록 key 로만(PATCH)', function (): void {
    $layout = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/layouts/admin/builder_page.json'), true);
    $json = (string) json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::same(1, substr_count($json, 'g7-builder.admin.bundles.preview_note'), '미리보기 안내 1');
    T::same(1, substr_count($json, 'g7-builder.admin.bundles.restore_note'), '복원 안내 1(2a 그대로)');
    // 0.8.0: the rename button sits in the edit header; the key is the server list row matching the checked address key
    T::same(1, substr_count($json, '"renameKey":"{{(bundles?.data ?? []).find((x) => x.key === '.G7BuilderDev\AdminLayoutGenerator::KEY.")?.key ?? ''}}\""), '바꿀 대상은 서버 목록 줄의 key 로만');
    T::same(1, substr_count($json, '"target":"/api/plugins/g7-builder/admin/bundles/{{_local.renameKey ?? \'\'}}","params":{"method":"PATCH","body":{"label":"{{_local.renameLabel ?? \'\'}}"}}'), 'PATCH 주소·본문');
    $ko = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/ko.json'), true);
    $en = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/en.json'), true);
    foreach (['preview_note', 'rename', 'rename_title', 'rename_save', 'rename_cancel'] as $k) {
        T::true(($ko['admin']['bundles'][$k] ?? '') !== '' && ($en['admin']['bundles'][$k] ?? '') !== '', '문구 ko·en: '.$k);
    }
    T::true(($ko['admin']['messages']['label_saved'] ?? '') !== '', '저장 안내 문구');
    T::true(! str_contains((string) json_encode($ko['admin']['bundles'], JSON_UNESCAPED_UNICODE), '스테이징'), '묶음 문구에 내부 문구 없음');
    $msg = require dirname(__DIR__, 2).'/lang/ko/messages.php';
    T::true(str_contains($msg['embed_missing'] ?? '', ':name'), '서버 안내 문구에 이름 자리');
});

T::case('2b 5-5 안내 — 그 페이지 수정 권한자(abilities.can_update)에게도, 실패로 빈 자리는 안내 안 함', function (): void {
    $calls = [];
    $res = g7b_page_response(G7B_NOTICE_BODY);
    $payload = $res->getData(true);
    $payload['data']['abilities']['can_update'] = true;
    $res->setData($payload);
    $out = PageEmbedExtension::apply(new Request([], new G7bNoticeUser(false)), $res, g7b_embedder($calls));
    T::same(2, count(array_filter(g7b_notices($out))), '수정 권한자 — 안내 2');
    T::same(true, PageEmbedder::noticeAllowed(false, ['abilities' => ['can_update' => true]]), '판정: 수정 권한');
    T::same(false, PageEmbedder::noticeAllowed(false, ['abilities' => ['can_update' => 'true']]), '판정: 참 값만(문자열 아님)');
    T::same(false, PageEmbedder::noticeAllowed(false, []), '판정: 칸 없음 → 거짓');
    $boom = static function (): array {
        throw new RuntimeException('가짜');
    };
    $failed = PageEmbedExtension::apply(new Request([], new G7bNoticeUser(true)), g7b_page_response('<p>[빌더페이지내용:probe]</p>'), g7b_embedder($calls, null, $boom));
    T::same([null], g7b_notices($failed), '실패 자리 — 안내 없음');
});
