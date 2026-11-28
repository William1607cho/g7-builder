/*
 * g7-builder 화면 스크립트(1c) — 아이콘 확장 컴포넌트 `g7-builder.Icon` 하나만 등록한다.
 *
 * - 엔진 7.2.0 확장 컴포넌트 자가 등록(`G7Core.getComponentRegistry().registerExtensionComponent`, 코어 번들 hello_module 선례).
 *   등록은 첫 렌더보다 먼저 끝난다(코어가 확장 번들 로드를 초기 라우트 처리 전에 기다린다).
 * - 출력: 인라인 SVG 노드 하나(`<svg viewBox …><path d …/></svg>`, fill=currentColor, aria-hidden). 인라인 style 없음.
 * - 아이콘 모양은 아래 묶음(ICONS)에만 있다 — 실행 중 네트워크 요청 0. 묶음 밖 이름이면 아무것도 그리지 않는다.
 * - 봇 화면(PHP 렌더러)은 이 컴포넌트를 모르므로 빈 div 로 떨어진다(장식 아이콘이라 내용 손실 없음).
 *
 * 묶음은 scripts/build-icons.php 가 resources/icons/icons.json(단일 원본)과 resources/icons/fa-solid/*.svg
 * (Font Awesome Free 6.4.0 Solid 원본 사본, CC BY 4.0 — resources/icons/NOTICE.md)에서 채워
 * dist/js/plugin.iife.js 로 쓴다. 이 파일(원본)의 묶음 자리는 비어 있다. 생성물을 직접 고치지 않는다.
 */
(function () {
    'use strict';

    if (window.__g7BuilderLoaded) {
        return;
    }
    window.__g7BuilderLoaded = true;

    var ID = 'g7-builder';
    var NAME = ID + '.Icon';
    /* 이름 → [가로, 세로, path d] */
    var ICONS = {/*__G7BUILDER_ICONS__*/};

    function Icon(props) {
        var React = window.React;
        var name = props && typeof props.name === 'string' ? props.name : '';
        var def = Object.prototype.hasOwnProperty.call(ICONS, name) ? ICONS[name] : null;

        if (!React || !def) {
            return null;
        }

        return React.createElement(
            'svg',
            {
                id: props.id,
                className: typeof props.className === 'string' ? props.className : '',
                xmlns: 'http://www.w3.org/2000/svg',
                viewBox: '0 0 ' + def[0] + ' ' + def[1],
                'aria-hidden': 'true',
                focusable: 'false',
                'data-gbuilder-icon': name
            },
            React.createElement('path', { fill: 'currentColor', d: def[2] })
        );
    }

    function register() {
        var core = window.G7Core;
        var registry = core && core.getComponentRegistry ? core.getComponentRegistry() : null;

        if (!registry || !registry.registerExtensionComponent) {
            return false;
        }

        registry.registerExtensionComponent(NAME, Icon, { name: NAME, type: 'composite' });

        return true;
    }

    if (!register()) {
        var tries = 0;
        var timer = window.setInterval(function () {
            if (register() || ++tries >= 50) {
                window.clearInterval(timer);
            }
        }, 100);
    }
})();
