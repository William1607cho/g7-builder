/*
 * g7-builder 화면 스크립트 — 확장 컴포넌트 `g7-builder.Icon`(아이콘)·`g7-builder.Picture`(올린 이미지의 picture 요소)와 관리자 핸들러 `g7-builder.copyCode`(코드 복사)·
 * `g7-builder.reveal`(새 블록·새 탭으로 초점·스크롤)·`g7-builder.setIcon`(올린 아이콘 주소를 항목에 넣기)을 등록하고, 섹션 폭 계산용 스크롤바 폭 변수(0.9.0)를 둔다.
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

    /*
     * 0.11.0: `g7-builder.Picture` — a real `<picture>` around the image node given as its child. For an uploaded image
     * it adds one `<source>`: below the narrow-screen width the square copy replaces the other copies (the browser
     * then asks for that one file only). `square` must be the address of a stored square copy, `media` a plain
     * max-width query; anything else adds no source and the child image shows as it is. No network of its own, no
     * inline style. Bots do not know this component: they get a div with the child image (the 1280 copy and its alt).
     */
    var PICTURE = ID + '.Picture';
    var SQUARE_URL = /^\/api\/plugins\/g7-builder\/images\/[a-f0-9]{32}-[1-9][0-9]{0,4}x[1-9][0-9]{0,4}-s[1-9]\.(?:webp|jpg|png)$/;
    var MEDIA_RULE = /^\(max-width: [1-9][0-9]{2,3}px\)$/;

    function Picture(props) {
        var React = window.React;

        if (!React || !props) {
            return null;
        }

        var size = Number(props.squareSize);
        var source = typeof props.square === 'string' && SQUARE_URL.test(props.square)
            && typeof props.media === 'string' && MEDIA_RULE.test(props.media)
            ? React.createElement('source', {
                key: 'square',
                media: props.media,
                srcSet: props.square,
                width: size > 0 ? size : undefined,
                height: size > 0 ? size : undefined
            })
            : null;

        return React.createElement(
            'picture',
            {
                id: props.id,
                className: typeof props.className === 'string' ? props.className : undefined,
                'data-testid': typeof props['data-testid'] === 'string' ? props['data-testid'] : undefined
            },
            source,
            props.children
        );
    }

    /*
     * 0.11.0: `g7-builder.Embed` — the frame of a YouTube or Google Maps block. The layout cannot make an iframe, so
     * this component does, and only for an address of exactly the shape the server puts together:
     *   kind `youtube`: the no-cookie YouTube host, `/embed/<id>[?start=N]` or `/embed/videoseries?list=<id>`
     *   kind `map`:     the Google host, `/maps/embed?pb=<letters>`
     * (the three patterns below, https only). Any other address draws nothing.
     * - YouTube: first a button with the thumbnail (`i.ytimg.com`, no referrer) and a play mark — nothing else is
     *   requested. Pressing it replaces the button with the player frame, which then gets keyboard focus.
     * - Map: the frame at once, with `loading="lazy"`.
     * - Class names come from the server (`className`, `buttonClass`, `thumbClass`, `badgeClass`, `iconClass`,
     *   `playerClass`); the only inline style is the map height as a CSS variable.
     * - The layout's child nodes (a plain link, for bots that do not know this component) are not drawn here.
     */
    var EMBED = ID + '.Embed';
    var YT_SRC = /^https:\/\/www\.youtube-nocookie\.com\/embed\/(?:[A-Za-z0-9_-]{11}(?:\?start=[1-9][0-9]{0,4})?|videoseries\?list=[A-Za-z0-9_-]{2,64})$/;
    var YT_THUMB = /^https:\/\/i\.ytimg\.com\/vi\/[A-Za-z0-9_-]{11}\/hqdefault\.jpg$/;
    var MAP_SRC = /^https:\/\/www\.google\.com\/maps\/embed\?pb=(?:[A-Za-z0-9!._~:+-]|%[0-9A-Fa-f]{2})+$/;
    var MAP_SRC_MAX = 1837;
    var MAP_HEIGHT = /^(?:[2-7][0-9]{2}|800)px$/;
    var YT_ALLOW = 'autoplay; encrypted-media; picture-in-picture; fullscreen';

    function embedText(value, fallback, last) {
        if (typeof value === 'string' && value !== '') {
            return value;
        }

        // a language key that was not resolved is not shown: the last resort is a plain word, never no name at all
        return typeof fallback === 'string' && fallback !== '' && fallback.indexOf('$t:') !== 0 ? fallback : last;
    }

    function embedClass(value) {
        return typeof value === 'string' && value !== '' ? value : undefined;
    }

    function Embed(props) {
        var React = window.React;

        if (!React || !props) {
            return null;
        }

        // what was pressed and which thumbnail failed are kept as the addresses themselves: when this node is given
        // another video, it starts again as a button with its own thumbnail
        var played = React.useState('');
        var broken = React.useState('');
        var frame = React.useRef(null);
        // `address`, not `src`: a bot that draws this node as a plain box must not get it as an attribute
        var src = typeof props.address === 'string' ? props.address : '';
        var playing = props.kind === 'youtube' && src !== '' && played[0] === src;

        React.useEffect(function () {
            if (playing && frame.current) {
                try {
                    frame.current.focus();
                } catch (e) {
                    /* focus is a convenience */
                }
            }
        }, [playing]);

        var h = React.createElement;
        var title = embedText(props.title, props.fallbackTitle, props.kind === 'map' ? 'Map' : 'Video');
        var box = {
            id: props.id,
            className: embedClass(props.className),
            'data-testid': typeof props['data-testid'] === 'string' ? props['data-testid'] : undefined
        };

        if (props.kind === 'map') {
            if (src.length > MAP_SRC_MAX || !MAP_SRC.test(src)) {
                return null;
            }

            // `mapHeight`, not `height`: a bot would carry `height` over as an attribute of its plain box
            if (typeof props.mapHeight === 'string' && MAP_HEIGHT.test(props.mapHeight)) {
                box.style = { '--gbuilder-map-h': props.mapHeight };
            }

            return h('div', box, h('iframe', {
                src: src,
                title: title,
                loading: 'lazy',
                referrerPolicy: 'no-referrer-when-downgrade',
                allowFullScreen: true,
                className: embedClass(props.playerClass)
            }));
        }

        if (props.kind !== 'youtube' || !YT_SRC.test(src)) {
            return null;
        }

        if (playing) {
            box['data-gbuilder-playing'] = '1';

            return h('div', box, h('iframe', {
                ref: frame,
                src: src + (src.indexOf('?') === -1 ? '?' : '&') + 'autoplay=1',
                title: title,
                allow: YT_ALLOW,
                referrerPolicy: 'strict-origin-when-cross-origin',
                allowFullScreen: true,
                className: embedClass(props.playerClass)
            }));
        }

        var play = embedText('', props.playLabel, 'Play');
        var thumb = typeof props.thumb === 'string' && YT_THUMB.test(props.thumb) && broken[0] !== props.thumb ? props.thumb : '';

        return h('div', box, h(
            'button',
            {
                type: 'button',
                className: embedClass(props.buttonClass),
                'aria-label': play + ': ' + title,
                'data-testid': 'gbuilder-youtube-play',
                onClick: function () {
                    played[1](src);
                }
            },
            thumb !== '' ? h('img', {
                key: 'thumb',
                src: thumb,
                alt: '',
                loading: 'lazy',
                decoding: 'async',
                referrerPolicy: 'no-referrer',
                className: embedClass(props.thumbClass),
                onError: function () {
                    broken[1](thumb);
                }
            }) : null,
            h('span', { key: 'mark', className: embedClass(props.badgeClass), 'aria-hidden': 'true' }, h(
                'svg',
                { viewBox: '0 0 24 24', className: embedClass(props.iconClass), focusable: 'false' },
                h('path', { fill: 'currentColor', d: 'M8 5v14l11-7z' })
            ))
        ));
    }

    function register() {
        var core = window.G7Core;
        var registry = core && core.getComponentRegistry ? core.getComponentRegistry() : null;

        if (!registry || !registry.registerExtensionComponent) {
            return false;
        }

        registry.registerExtensionComponent(NAME, Icon, { name: NAME, type: 'composite' });
        registry.registerExtensionComponent(PICTURE, Picture, { name: PICTURE, type: 'composite' });
        registry.registerExtensionComponent(EMBED, Embed, { name: EMBED, type: 'composite' });

        return true;
    }

    /*
     * 관리자 묶음 목록의 「코드 복사」 핸들러 `g7-builder.copyCode` — `params.text` 가 묶음 코드 꼴일 때만 클립보드에 넣는다.
     * 보안 컨텍스트(HTTPS)의 클립보드 API 만 쓴다. 못 쓰거나 실패하면 거부해 화면이 오류 안내(onError)를 띄운다 — 조용히 성공한 척하지 않는다.
     */
    var CODE_RULE = /^\[빌더페이지내용:[a-z0-9]+(?:-[a-z0-9]+)*\]$/;

    function copyCode(action) {
        var text = action && action.params ? action.params.text : null;

        if (typeof text !== 'string' || text.length > 64 || !CODE_RULE.test(text)) {
            return Promise.reject(new Error('g7-builder: not a bundle code'));
        }

        if (!window.isSecureContext || !navigator.clipboard || !navigator.clipboard.writeText) {
            return Promise.reject(new Error('g7-builder: clipboard unavailable'));
        }

        return navigator.clipboard.writeText(text).then(function () {
            return true;
        });
    }

    /*
     * 0.8.0: admin "show this" handler `g7-builder.reveal` — scrolls the element with `params.testid` into view
     * and, when `params.focus` is true, moves keyboard focus to it (a non-focusable card gets tabindex -1 first).
     * Only builder admin test ids are accepted. The element may appear a few frames later (state → render), so it waits
     * up to MAX_FRAMES frames; not found resolves false (nothing else happens). No network, no state writes.
     * With focus it also waits until no dialog is open: the engine Modal gives focus back to its opener when it
     * unmounts, which would undo a focus set while the dialog is still closing.
     * With `params.idle` it acts only while keyboard focus is nowhere (the icon box of a social link item is redrawn
     * after an upload and loses focus): focus goes back to it without centring the page.
     */
    var REVEAL_RULE = /^gbuilder-admin-[a-z0-9-]{1,80}$/;
    var MAX_FRAMES = 60;
    var SETTLE_MS = 50;

    function reveal(action) {
        var params = action && action.params ? action.params : {};
        var id = params.testid;

        if (typeof id !== 'string' || !REVEAL_RULE.test(id)) {
            return Promise.resolve(false);
        }

        return new Promise(function (resolve) {
            var frames = 0;

            function attempt() {
                var el = document.querySelector('[data-testid="' + id + '"]');
                var dialogOpen = params.focus === true && document.querySelector('[aria-modal="true"]') !== null;

                if (!el || dialogOpen) {
                    if (++frames > MAX_FRAMES) {
                        resolve(false);
                    } else {
                        window.requestAnimationFrame(attempt);
                    }

                    return;
                }

                // one more frame and a short tick, then look the element up again: the dialog's focus hand-back runs
                // in a deferred effect after it unmounts, and an address update (tab move) can redraw the tab bar
                window.requestAnimationFrame(function () {
                    window.setTimeout(function () {
                        var target = document.querySelector('[data-testid="' + id + '"]') || el;
                        var active = document.activeElement;

                        // `idle`: only when keyboard focus is nowhere (a control that was redrawn lost it) — someone who has
                        // moved on to another field keeps their place, and the page does not jump
                        if (params.idle === true && active && active !== document.body && active !== document.documentElement) {
                            resolve(false);

                            return;
                        }

                        target.scrollIntoView({ block: params.focus === true && params.idle !== true ? 'center' : 'nearest', inline: 'nearest' });

                        if (params.focus === true) {
                            if (target.tabIndex < 0 && !target.hasAttribute('tabindex')) {
                                target.setAttribute('tabindex', '-1');
                            }
                            target.focus({ preventScroll: true });
                        }

                        resolve(true);
                    }, SETTLE_MS);
                });
            }

            attempt();
        });
    }

    /*
     * 0.10.0: admin handler `g7-builder.setIcon` — after an icon upload, puts the returned address on one social link
     * item of the layout **as it is being edited now**. The upload takes a moment and the page state an action sees is
     * the one from when the file was picked, so writing the whole layout back from there would undo what was typed
     * meanwhile. Params: `block` (block id), `at` (item place), `url` (uploaded icon address — that shape only),
     * `sections` (the layout as loaded, used only while nothing has been edited yet). Acts only while the page still
     * carries this item's upload mark (`gbIconBusy`, cleared whenever another layout is loaded). Touches nothing but
     * that one item's `image` and the unsaved mark; no network. A block or item that is no longer there resolves false.
     */
    var ICON_URL = /^\/api\/plugins\/g7-builder\/icons\/[a-f0-9]{32}\.(?:png|webp|jpg)$/;

    function setIcon(action) {
        var p = action && action.params ? action.params : {};
        var state = window.G7Core && window.G7Core.state ? window.G7Core.state : null;
        var at = Number(p.at);

        if (!state || !state.getLocal || !state.setLocal || typeof p.block !== 'string' || p.block === ''
            || typeof p.url !== 'string' || !ICON_URL.test(p.url) || at !== Math.floor(at) || at < 0) {
            return false;
        }

        var local = state.getLocal() || {};

        // the upload mark is this item's while its upload runs; loading another layout (mode, template, discard, restore,
        // preset, publish) clears it — then the address belongs to a layout that is no longer on screen
        if (local.gbIconBusy !== p.block + ':' + at) {
            return false;
        }

        var sections = Array.isArray(local.sections) ? local.sections : (Array.isArray(p.sections) ? p.sections : null);
        var done = false;

        if (!sections) {
            return false;
        }

        var next = sections.map(function (s) {
            if (done || !s || !Array.isArray(s.columns)) {
                return s;
            }

            return Object.assign({}, s, { columns: s.columns.map(function (c) {
                if (done || !c || !Array.isArray(c.blocks)) {
                    return c;
                }

                return Object.assign({}, c, { blocks: c.blocks.map(function (b) {
                    var items = b && b.props ? b.props.items : null;

                    if (done || !b || b.id !== p.block || b.type !== 'social' || !Array.isArray(items) || !items[at]) {
                        return b;
                    }
                    done = true;

                    return Object.assign({}, b, { props: Object.assign({}, b.props, { items: items.map(function (x, k) {
                        return k === at ? Object.assign({}, x, { image: p.url }) : x;
                    }) }) });
                }) });
            }) });
        });

        if (!done) {
            return false;
        }
        state.setLocal({ sections: next, dirty: true });

        return true;
    }

    /*
     * 0.11.0: admin handler `g7-builder.setImage` — after an image upload, puts the returned reference on one block of
     * the layout **as it is being edited now** (the same reason as `setIcon`: the upload takes a moment). Params: `block`
     * (block id), `field` (the block's image reference field — a plain field name), `url` (reference to an uploaded
     * image — that shape only), `sections` (the layout as loaded, used only while nothing has been edited yet). Acts only
     * while the page still carries this field's upload mark (`gbImgBusy`). Touches nothing but that one field and the
     * unsaved mark; no network. A block that is no longer there resolves false.
     */
    var IMAGE_REF = /^\/api\/plugins\/g7-builder\/images\/[a-f0-9]{32}-[1-9][0-9]{0,4}x[1-9][0-9]{0,4}\.(?:webp|jpg|png)$/;
    var FIELD_RULE = /^(?:[a-z]{1,12}_)?upload$/;

    function setImage(action) {
        var p = action && action.params ? action.params : {};
        var state = window.G7Core && window.G7Core.state ? window.G7Core.state : null;

        if (!state || !state.getLocal || !state.setLocal || typeof p.block !== 'string' || p.block === ''
            || typeof p.field !== 'string' || !FIELD_RULE.test(p.field) || typeof p.url !== 'string' || !IMAGE_REF.test(p.url)) {
            return false;
        }

        var local = state.getLocal() || {};

        if (local.gbImgBusy !== p.block + ':' + p.field) {
            return false;
        }

        var sections = Array.isArray(local.sections) ? local.sections : (Array.isArray(p.sections) ? p.sections : null);
        var done = false;

        if (!sections) {
            return false;
        }

        var next = sections.map(function (s) {
            if (done || !s || !Array.isArray(s.columns)) {
                return s;
            }

            return Object.assign({}, s, { columns: s.columns.map(function (c) {
                if (done || !c || !Array.isArray(c.blocks)) {
                    return c;
                }

                return Object.assign({}, c, { blocks: c.blocks.map(function (b) {
                    if (done || !b || b.id !== p.block) {
                        return b;
                    }
                    done = true;

                    var props = Object.assign({}, b.props || {});
                    props[p.field] = p.url;

                    return Object.assign({}, b, { props: props });
                }) });
            }) });
        });

        if (!done) {
            return false;
        }
        state.setLocal({ sections: next, dirty: true });

        return true;
    }

    function registerHandler() {
        var core = window.G7Core;
        var dispatcher = core && core.getActionDispatcher ? core.getActionDispatcher() : null;

        if (!dispatcher || !dispatcher.registerHandler) {
            return false;
        }

        dispatcher.registerHandler(ID + '.copyCode', copyCode, { category: 'plugin', source: ID });
        dispatcher.registerHandler(ID + '.reveal', reveal, { category: 'plugin', source: ID });
        dispatcher.registerHandler(ID + '.setIcon', setIcon, { category: 'plugin', source: ID });
        dispatcher.registerHandler(ID + '.setImage', setImage, { category: 'plugin', source: ID });

        return true;
    }

    /*
     * 0.9.0: scrollbar width for the section widths — `--gbuilder-sbw` on the document root (the CSS takes it off
     * 100vw, which includes a classic scrollbar). Measured as window width minus the root's client width; recalculated
     * when the window is resized and when the root box changes size (a scrollbar appears or goes as the page grows).
     * One custom property, written only when the value changes. No network, no other state.
     */
    var sbw = -1;

    function measureScrollbar() {
        var root = document.documentElement;

        if (!root) {
            return;
        }

        var w = Math.max(0, window.innerWidth - root.clientWidth);

        if (w !== sbw) {
            sbw = w;
            root.style.setProperty('--gbuilder-sbw', w + 'px');
        }
    }

    var sbwQueued = false;

    function queueScrollbar() {
        if (!sbwQueued) {
            sbwQueued = true;
            window.requestAnimationFrame(function () {
                sbwQueued = false;
                measureScrollbar();
            });
        }
    }

    measureScrollbar();
    window.addEventListener('resize', queueScrollbar, { passive: true });

    if (typeof window.ResizeObserver === 'function') {
        new window.ResizeObserver(queueScrollbar).observe(document.documentElement);
    }

    var componentDone = false;
    var handlerDone = false;

    function registerAll() {
        componentDone = componentDone || register();
        handlerDone = handlerDone || registerHandler();

        return componentDone && handlerDone;
    }

    if (!registerAll()) {
        var tries = 0;
        var timer = window.setInterval(function () {
            if (registerAll() || ++tries >= 50) {
                window.clearInterval(timer);
            }
        }, 100);
    }
})();
