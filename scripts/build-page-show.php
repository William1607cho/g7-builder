<?php

/**
 * 일반 페이지(`page/show`) overlay 생성기·대조기(2b).
 *
 *   php scripts/build-page-show.php <저장소 루트>           overlay 를 다시 쓴다
 *   php scripts/build-page-show.php <저장소 루트> --check   쓰지 않고 대조만 한다
 *
 * 원본: `resources/extensions/home.json`(홈 overlay — 섹션·열·블록 트리를 그대로 가져온다).
 * 생성물: `resources/extensions/page-show.json`.
 *
 * 모양 — 템플릿 노드 `page_html_content`(본문 확장점)를 `replace` 로 두 노드로 바꾼다:
 *  1. 원래와 같은 확장점 노드(같은 id·종류·이름·props·default). 자식은 덧붙인 조각이 **없을 때만** 원래 본문을 그린다 —
 *     ckeditor5 가 켜져 있으면 그 조각과 같은 모양(`ck-content` + 본문 CSS 주입 노드), 꺼져 있으면 레이아웃 기본 `HtmlContent`.
 *     켜짐 판정은 활성 플러그인 목록(`_global.activePlugins`)에 그 플러그인이 있는가다(목록을 모르면 켜짐).
 *  2. 조각 반복 노드 — `page.data.gbuilder_embed.segments` 를 차례로 돈다. `html` 조각은 원래 본문과 같은 `HtmlContent`
 *     (같은 정제 경로), `bundle` 조각은 홈과 같은 섹션 트리.
 * 덧붙인 조각이 없으면 2 는 아무것도 그리지 않고, 1 은 원래 노드와 같은 결과를 낸다. 템플릿에 노드가 없으면 overlay 가 빠지고 원래 본문이 남는다.
 * 확장 구조 깊이(10 미만) 때문에 2 를 1 의 자식이 아니라 바로 뒤 형제로 둔다.
 *
 * 끝 줄: BUILD_PAGE_SHOW_OK / BUILD_PAGE_SHOW_FAIL
 */

declare(strict_types=1);

$root = $argv[1] ?? '';
$check = in_array('--check', array_slice($argv, 2), true);

if ($root === '' || ! is_file($root.'/resources/extensions/home.json')) {
    fwrite(STDERR, "사용법: php scripts/build-page-show.php <저장소 루트> [--check]\n");
    exit(2);
}

// ckeditor5 켜짐 판정 — 코어가 확장점 조각을 붙일지 정하는 근거(출처 플러그인이 활성 목록에 있는가)와 같은 목록을 본다.
// 사람 화면·봇 화면 모두 `_global.activePlugins` 에 같은 목록의 식별자를 싣고, 목록을 못 구하면 키를 싣지 않는다 —
// 그때는 코어 레이아웃 가드와 같은 뜻(`?? true`, 켜짐)으로 읽는다. 플러그인 설정 칸은 쓰지 않는다(설정 읽기 실패와 무관하게).
const CK_ON = "(_global.activePlugins?.includes('sirsoft-ckeditor5') ?? true)";
const CK_OFF = '!'.CK_ON;
const NO_EMBED = '(page?.data?.gbuilder_embed?.segments?.length ?? 0) === 0';
const HAS_EMBED = '(page?.data?.gbuilder_embed?.segments?.length ?? 0) > 0';
const BODY_CLASS = 'text-gray-700 dark:text-gray-300';

$home = json_decode((string) file_get_contents($root.'/resources/extensions/home.json'), true, 512, JSON_THROW_ON_ERROR);
$sectionNode = $home['injections'][0]['components'][0]['children'][0] ?? null;

if (! is_array($sectionNode) || ($sectionNode['iteration']['source'] ?? '') !== '{{gbuilder_page?.data?.sections ?? []}}') {
    fwrite(STDOUT, "BUILD_PAGE_SHOW_FAIL — 홈 overlay 의 섹션 반복 노드를 찾지 못함\n");
    exit(1);
}

// 홈 섹션 트리를 묶음 조각의 섹션 목록으로 돌린다(그 밖은 한 글자도 바꾸지 않는다)
// (`html` 조각에는 `sections` 가 없어 빈 목록이 된다 — 조건을 따로 두지 않는다)
$sectionNode['iteration']['source'] = '{{seg.sections ?? []}}';

// 원래 확장점 노드의 props(템플릿 page/show 와 같아야 한다 — 시험이 대조한다)
$hostProps = [
    'content' => "{{page?.data?.content ?? ''}}",
    'isHtml' => "{{(page?.data?.content_mode ?? 'html') === 'html'}}",
    'className' => BODY_CLASS,
];

$host = [
    'id' => 'page_html_content',
    'type' => 'extension_point',
    'name' => 'html_content',
    'props' => $hostProps,
    'default' => [
        ['type' => 'composite', 'name' => 'HtmlContent', 'props' => $hostProps],
    ],
    'children' => [
        // ckeditor5 의 html_content 조각과 같은 모양(조각 원본: sirsoft-ckeditor5 resources/extensions/html-content.json)
        [
            'type' => 'composite',
            'name' => 'HtmlContent',
            'if' => '{{'.NO_EMBED.' && '.CK_ON.'}}',
            'props' => [
                'content' => "{{extensionPointProps.content ?? ''}}",
                'isHtml' => '{{extensionPointProps.isHtml ?? true}}',
                'className' => "{{(extensionPointProps.className ?? '') + ' ck-content'}}",
                'purifyConfig' => '{{extensionPointProps.purifyConfig ?? undefined}}',
                'imageSizes' => '{{extensionPointProps.imageSizes ?? undefined}}',
            ],
            'extensionPointProps' => $hostProps,
        ],
        // ckeditor5 가 꺼졌을 때 — 레이아웃 기본값과 같다
        [
            'type' => 'composite',
            'name' => 'HtmlContent',
            'if' => '{{'.NO_EMBED.' && '.CK_OFF.'}}',
            'props' => $hostProps,
        ],
        [
            'id' => 'ckeditor5_content_css_injector',
            'type' => 'basic',
            'name' => 'Div',
            'if' => '{{'.CK_ON.'}}',
            'lifecycle' => ['onMount' => [['handler' => 'sirsoft-ckeditor5.injectContentCss']]],
            'props' => ['className' => 'ckeditor:hidden ckeditor-hidden'],
            'extensionPointProps' => $hostProps,
        ],
    ],
];

$segments = [
    'type' => 'basic',
    'name' => 'Div',
    'if' => '{{'.HAS_EMBED.'}}',
    'iteration' => [
        'source' => '{{page?.data?.gbuilder_embed?.segments ?? []}}',
        'item_var' => 'seg',
    ],
    'props' => [
        'data-testid' => "{{'gbuilder-embed-' + seg.type}}",
    ],
    'children' => [
        [
            'type' => 'composite',
            'name' => 'HtmlContent',
            'if' => "{{seg.type === 'html' && ".CK_ON.'}}',
            'props' => ['content' => "{{seg.html ?? ''}}", 'isHtml' => true, 'className' => BODY_CLASS.' ck-content'],
        ],
        [
            'type' => 'composite',
            'name' => 'HtmlContent',
            'if' => "{{seg.type === 'html' && ".CK_OFF.'}}',
            'props' => ['content' => "{{seg.html ?? ''}}", 'isHtml' => true, 'className' => BODY_CLASS],
        ],
        // 권한자 안내 — 서버가 권한자 응답에만 `notice` 를 싣는다(글자 바인딩 — 이스케이프)
        [
            'type' => 'basic',
            'name' => 'P',
            'if' => "{{seg.type === 'bundle' && (seg.notice ?? '') !== ''}}",
            'props' => ['className' => 'gbuilder:text-sm gbuilder:text-amber-700 gbuilder:dark:text-amber-300', 'data-testid' => 'gbuilder-embed-notice'],
            'text' => "{{seg.notice ?? ''}}",
        ],
        $sectionNode,
    ],
];

$overlay = [
    'target_layout' => 'page/show',
    'priority' => 90,
    'injections' => [
        [
            'target_id' => 'page_html_content',
            'position' => 'replace',
            'components' => [$host, $segments],
        ],
    ],
];

$out = json_encode($overlay, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$path = $root.'/resources/extensions/page-show.json';

if ($check) {
    $ok = is_file($path) && file_get_contents($path) === $out;
    fwrite(STDOUT, $ok ? "BUILD_PAGE_SHOW_OK\n" : "BUILD_PAGE_SHOW_FAIL — 생성 결과와 커밋된 overlay 가 다름\n");
    exit($ok ? 0 : 1);
}

file_put_contents($path, $out);
fwrite(STDOUT, "BUILD_PAGE_SHOW_OK (written)\n");
