/*
 * g7-builder screen script. Registers the extension components `g7-builder.Icon` (icon), `g7-builder.Picture` (the
 * picture element of an uploaded image), `g7-builder.Embed` (YouTube and map frames) and `g7-builder.Slider` (image
 * slider), and the admin handlers `g7-builder.copyCode` (copy a code), `g7-builder.reveal` (focus and scroll to a new
 * block or tab), `g7-builder.setIcon` and `g7-builder.setImage` (put an uploaded icon or image into the item),
 * `g7-builder.uploadStart` and `g7-builder.uploadDone` (the start and the end of an upload). It also
 * keeps the scrollbar width variable used by the section widths.
 *
 * - The components register themselves with the 7.2.0 engine
 *   (`G7Core.getComponentRegistry().registerExtensionComponent`, as the core bundled hello_module does). Registration
 *   finishes before the first render (the core waits for extension bundles before handling the first route).
 * - Each component's output is described above its function. The Icon draws one inline SVG node
 *   (`<svg viewBox …><path d …/></svg>`, fill=currentColor, aria-hidden) with no inline style.
 * - Icon shapes live only in the set below (ICONS) — no network request at run time. A name outside the set draws
 *   nothing.
 * - Bot pages (the PHP renderer) do not know these components and fall back to the layout's child nodes or an empty
 *   div (the icons are decorative, so nothing is lost).
 *
 * scripts/build-icons.php fills the set from resources/icons/icons.json (the single source) and
 * resources/icons/fa-solid/*.svg (Font Awesome Free 6.4.0 Solid source copies, CC BY 4.0 — resources/icons/NOTICE.md)
 * and writes dist/js/plugin.iife.js. The set is empty in this source file. Never edit the generated file by hand.
 */
(function () {
    'use strict';

    if (window.__g7BuilderLoaded) {
        return;
    }
    window.__g7BuilderLoaded = true;

    var ID = 'g7-builder';
    var NAME = ID + '.Icon';
    /* name → [width, height, path d] */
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
    var SQUARE_URL = /^\/api\/plugins\/g7-builder\/images\/[a-f0-9]{32}-[1-9][0-9]{0,3}x[1-9][0-9]{0,4}-s[1-9]\.(?:webp|jpg|png)$/;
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
     *   `playerClass`); the only inline style is a height as a CSS variable (the map's, or the one set for a
     *   YouTube block).
     * - The layout's child nodes (a plain link, for bots that do not know this component) are not drawn here.
     */
    var EMBED = ID + '.Embed';
    // start: 1–43200 seconds, the server's YoutubeUrl::START_MAX (the server filters first; the same bound here)
    var YT_SRC = /^https:\/\/www\.youtube-nocookie\.com\/embed\/(?:[A-Za-z0-9_-]{11}(?:\?start=(?:[1-9][0-9]{0,3}|[1-3][0-9]{4}|4[0-2][0-9]{3}|43[01][0-9]{2}|43200))?|videoseries\?list=[A-Za-z0-9_-]{2,64})$/;
    var YT_THUMB = /^https:\/\/i\.ytimg\.com\/vi\/[A-Za-z0-9_-]{11}\/hqdefault\.jpg$/;
    var MAP_SRC = /^https:\/\/www\.google\.com\/maps\/embed\?pb=(?:[A-Za-z0-9!._~:+-]|%[0-9A-Fa-f]{2})+$/;
    var MAP_SRC_MAX = 1837;
    var MAP_HEIGHT = /^(?:[2-7][0-9]{2}|800)px$/;
    // 160–1200 px, the range of the block's height field
    var YT_HEIGHT = /^(?:1[6-9][0-9]|[2-9][0-9]{2}|1[01][0-9]{2}|1200)px$/;
    var YT_ALLOW = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
    // Both frames are sandboxed: scripts and links that open a new window, nothing that moves this window.
    // Both keep their own origin: without it the player does not start and the map may stay blank until it is zoomed.
    var MAP_SANDBOX = 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox';
    var YT_SANDBOX = 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation';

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
                sandbox: MAP_SANDBOX,
                referrerPolicy: 'no-referrer-when-downgrade',
                allowFullScreen: true,
                className: embedClass(props.playerClass)
            }));
        }

        if (props.kind !== 'youtube' || !YT_SRC.test(src)) {
            return null;
        }

        // a height set for the block: the box gets it as a CSS variable, the same before and after play
        // (`boxHeight`, not `height`: a bot would carry `height` over as an attribute of its plain box)
        if (typeof props.boxHeight === 'string' && YT_HEIGHT.test(props.boxHeight)) {
            box.style = { '--gbuilder-yt-h': props.boxHeight };
        }

        if (playing) {
            box['data-gbuilder-playing'] = '1';

            return h('div', box, h('iframe', {
                ref: frame,
                src: src + (src.indexOf('?') === -1 ? '?' : '&') + 'autoplay=1',
                title: title,
                allow: YT_ALLOW,
                sandbox: YT_SANDBOX,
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

    /*
     * 0.11.0: `g7-builder.Slider` — the controls of an image slider. The slides are the layout's child nodes, side by
     * side on a scroll-snap track: they can be swiped, scrolled and reached with the keyboard without this component,
     * and a bot that does not know it gets them all in order. This component only adds:
     * - previous / next buttons and one dot per slide, drawn on the picture (the dot of the slide in view is marked
     *   `aria-current`),
     * - left / right arrow keys anywhere inside the slider,
     * - going round: with two slides or more a copy of the last slide is put before the first and a copy of the
     *   first after the last, here in the browser only. A move past an end slides on in the same direction onto the
     *   copy, and once it has stopped the track changes place — without any motion — to the real slide that shows
     *   the same picture. The copies are out of the reading order and take no focus (`aria-hidden`, `inert`), carry
     *   no `id`, and ask for no picture the slides have not already asked for (the same addresses).
     *   A press while the slides are moving counts from the slide they are heading to; a press that would go past a
     *   copy waits and is done, one slide at a time, after the change of place.
     * - automatic advance, only when `autoplay` is true. There is no pause button: any move the reader makes (a
     *   button, a dot, an arrow key, a touch or a pen on the slides, scrolling them with a wheel or a trackpad)
     *   stops it for good, and so does Escape inside the slider; it waits while a mouse is over the slider and
     *   while focus is inside it, and it does not run while the page is hidden — its timer starts anew when the
     *   page is shown again, so slides never pile up. A reader who asked for reduced motion gets no automatic
     *   advance at all, and moves between slides are not animated.
     * - a line that says the place ("2 / 5") after a move the reader made (a scrolling box changes no text, so it
     *   would not be read out otherwise).
     * Which slide is in view is read from the track's scroll position, so swiping and the buttons agree.
     * Class names and labels come from the server and the language file; no network, no inline style.
     */
    var SLIDER = ID + '.Slider';
    // the same numbers as the block on the server (most slides, seconds between automatic moves)
    var SLIDER_MAX = 12;
    var SLIDER_SECONDS = [4, 6, 8];
    // how long the track must lie still before a move counts as over (browsers without the `scrollend` event)
    var SLIDER_SETTLE_MS = 140;
    // scroll events this soon after a move or a change of place of ours are its tail, not the reader's doing
    var SLIDER_OWN_MS = 400;
    var GLYPH = {
        prev: 'M15.4 7.4L14 6l-6 6 6 6 1.4-1.4L10.8 12z',
        next: 'M8.6 16.6L10 18l6-6-6-6-1.4 1.4L13.2 12z'
    };

    function sliderText(value, last) {
        return typeof value === 'string' && value !== '' && value.indexOf('$t:') !== 0 ? value : last;
    }

    function sliderGlyph(React, name) {
        return React.createElement(
            'svg',
            { viewBox: '0 0 24 24', width: 20, height: 20, 'aria-hidden': 'true', focusable: 'false' },
            React.createElement('path', { fill: 'currentColor', d: GLYPH[name] })
        );
    }

    function Slider(props) {
        var React = window.React;

        if (!React || !props) {
            return null;
        }

        var h = React.createElement;
        var count = Math.max(0, Math.min(SLIDER_MAX, Math.floor(Number(props.count) || 0)));
        var seconds = SLIDER_SECONDS.indexOf(Number(props.interval)) !== -1 ? Number(props.interval) : 6;
        var auto = props.autoplay === true && count > 1;
        var track = React.useRef(null);
        // the two boxes that hold the copies (before the first slide, after the last), and whether they are filled
        var before = React.useRef(null);
        var after = React.useRef(null);
        var copies = React.useRef(false);
        // pointer over the slider or focus inside it: automatic advance waits
        var held = React.useRef({ pointer: false, focus: false });
        // the move under way: `aim` is the place on the track the slides are heading to (-1 = lying still),
        // `pending` the presses still to be done after it, `timer` the wait for the track to lie still
        // (`tries`: how often the end of a move was called too early; `own`: when we last scrolled the track ourselves)
        // (`last`: where the track was at the scroll event before)
        var move = React.useRef({ aim: -1, pending: 0, timer: 0, own: 0, put: -1, tries: 0, last: 0 });
        // a finger is on the slides
        var touching = React.useRef(false);
        // the track's width when the slide in view was last put in place, and what the copies were made from
        var width = React.useRef(0);
        var made = React.useRef('');
        // the slide in view when the track last lay still: what a change of the slider's width goes back to
        var rest = React.useRef(0);
        var live = React.useRef({});
        var index = React.useState(0);
        // the reader moved the slides: automatic advance is over
        var stopped = React.useState(false);
        // read at once, so a reader who asked for reduced motion never gets a first frame with automatic advance
        var reduced = React.useState(function () {
            return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
        });
        // the page is shown (not a hidden tab): automatic advance only runs then
        var shown = React.useState(function () {
            return document.visibilityState !== 'hidden';
        });
        // what a move made by the reader is told as ("2 / 5"); automatic advance tells nothing
        var said = React.useState('');

        // Places on the track: with the copies in, 0 is the copy of the last slide, 1 … count are the slides and
        // count + 1 is the copy of the first; without them the slides are 0 … count - 1.
        function lead() {
            return copies.current ? 1 : 0;
        }

        // the slide (0 … count - 1) a place on the track shows
        function slideAt(place) {
            var n = place - lead();

            return count > 0 ? ((n % count) + count) % count : 0;
        }

        function placeNow() {
            var el = track.current;

            return el && el.clientWidth > 0 ? Math.round(el.scrollLeft / el.clientWidth) : lead();
        }

        // the slide the dots show: where a move is heading (with the presses that wait), else the one in view
        function heading() {
            var m = move.current;

            return slideAt((m.aim >= 0 ? m.aim : placeNow()) + m.pending);
        }

        function scrollToPlace(place, animated) {
            var el = track.current;

            el.scrollTo({ left: place * el.clientWidth, behavior: animated && !reduced[0] ? 'smooth' : 'auto' });
        }

        // On a copy: change place to the slide that shows the same picture, keeping how far the track had been
        // pushed (so nothing is seen to move).
        function relocate() {
            var el = track.current;

            if (!el || !copies.current || el.clientWidth <= 0) {
                return;
            }

            var w = el.clientWidth;
            var place = Math.round(el.scrollLeft / w);

            if (place <= 0) {
                jump(el.scrollLeft + count * w);
            } else if (place >= count + 1) {
                jump(el.scrollLeft - count * w);
            }
        }

        // A change of place in one go, made here. Where it goes is remembered: the scroll event that follows is ours
        // however late it comes (a busy page), so it is never taken for the reader's.
        function jump(left) {
            var el = track.current;
            var m = move.current;

            m.own = Date.now();
            if (Math.abs(el.scrollLeft - left) >= 1) {
                // (already there: no scroll event will follow, and one still on its way keeps its mark)
                m.put = left;
            }
            el.scrollTo({ left: left, behavior: 'auto' });
        }

        // The track has stopped: off a copy first (see above), then the next press that waited, if any.
        function settle() {
            var el = track.current;
            var m = move.current;

            if (m.timer) {
                window.clearTimeout(m.timer);
                m.timer = 0;
            }
            if (!el || el.clientWidth <= 0 || count < 1) {
                // no width (hidden in the middle of a move): the move is over where it was heading
                if (m.aim >= 0) {
                    rest.current = slideAt(m.aim);
                }
                m.aim = -1;
                m.pending = 0;

                return;
            }
            // a finger is still on the slides: the change of place waits until it is lifted
            if (touching.current) {
                arm();

                return;
            }
            // called before the move got anywhere near where it is heading (a late event of the move before it, a
            // busy page): the move is not over — wait again, a few times at most
            if (m.aim >= 0 && Math.abs(el.scrollLeft - m.aim * el.clientWidth) >= el.clientWidth / 2 && m.tries < 3) {
                m.tries++;
                arm();

                return;
            }

            relocate();

            var place = Math.round(el.scrollLeft / el.clientWidth);

            m.own = Date.now();
            m.aim = -1;
            if (m.pending !== 0) {
                var next = m.pending > 0 ? 1 : -1;

                m.pending -= next;
                step(next);

                return;
            }
            rest.current = slideAt(place);
            index[1](rest.current);
        }

        // The slider changed its width (or came back from being hidden): browsers may leave the track at its very
        // start, which is the copy of the last slide. Put the slide that was in view back in view.
        function keep() {
            var el = track.current;

            if (!el || count < 1) {
                return;
            }
            if (el.clientWidth <= 0) {
                // no width now (hidden, or a window squeezed to nothing): remembered, so the way back counts as a change
                width.current = 0;

                return;
            }
            // only when the width really changed (not while the reader is moving the slides at the same width)
            if (move.current.aim >= 0 || el.clientWidth === width.current) {
                return;
            }
            width.current = el.clientWidth;
            back();
        }

        // the slide that was in view when the track last lay still, back in view (no motion)
        function back() {
            var el = track.current;

            if (!el || el.clientWidth <= 0 || count < 1) {
                return;
            }
            jump((Math.min(rest.current, count - 1) + lead()) * el.clientWidth);
        }

        // The slides between the track's two boxes for the copies
        function slidesNow() {
            var el = track.current;
            var out = [];

            for (var i = 0; el && i < el.children.length; i++) {
                if (el.children[i] !== before.current && el.children[i] !== after.current) {
                    out.push(el.children[i]);
                }
            }

            return out;
        }

        // The slides are about to slide onto a copy: the slide it stands for gets its picture now, so the change of
        // place does not show an empty box for a moment.
        function eager(n) {
            var slide = slidesNow()[n];
            var pictures = slide ? slide.querySelectorAll('img') : [];

            for (var i = 0; i < pictures.length; i++) {
                pictures[i].setAttribute('loading', 'eager');
            }
        }

        // wait for the track to lie still (each scroll event starts the wait again)
        function arm() {
            var m = move.current;

            if (m.timer) {
                window.clearTimeout(m.timer);
            }
            m.timer = window.setTimeout(function () {
                live.current.settle();
            }, SLIDER_SETTLE_MS);
        }

        // one slide on (delta 1) or back (delta -1); returns the slide the slider is now heading to, or -1
        function step(delta) {
            var el = track.current;
            var m = move.current;

            if (!el || el.clientWidth <= 0 || count < 2) {
                return -1;
            }

            if (m.aim < 0) {
                // not a move of ours under way, but the reader may have just swiped onto a copy: off it first, so
                // this press goes one slide on from the slide that shows, in the same direction
                relocate();
            }

            var last = copies.current ? count + 1 : count - 1;
            var to = (m.aim >= 0 ? m.aim : placeNow()) + delta;
            var wrapped = false;

            if (to < 0 || to > last) {
                if (m.aim >= 0) {
                    // heading to a copy already: this press is done after the change of place
                    m.pending = (m.pending + delta) % count;
                    index[1](heading());

                    return heading();
                }
                if (copies.current) {
                    return -1;
                }
                // no copies (the slides could not be copied): straight to the other end, in one go — never a
                // run back through all the slides
                to = to < 0 ? last : 0;
                wrapped = true;
            }

            m.aim = to;
            m.tries = 0;
            if (copies.current && (to === 0 || to === count + 1)) {
                eager(to === 0 ? count - 1 : 0);
            }
            scrollToPlace(to, !wrapped);
            arm();
            index[1](heading());

            return heading();
        }

        // straight to a slide (a dot): what waited is dropped
        function goTo(n) {
            var el = track.current;
            var m = move.current;

            if (!el || el.clientWidth <= 0 || n < 0 || n >= count) {
                return -1;
            }

            if (m.aim < 0) {
                relocate();
            }
            m.pending = 0;
            m.aim = n + lead();
            m.tries = 0;
            scrollToPlace(m.aim, true);
            arm();
            index[1](n);

            return n;
        }

        // what the listeners and timers set up once call: always the functions of the latest drawing
        live.current.settle = settle;
        live.current.arm = arm;
        live.current.heading = heading;
        live.current.keep = keep;
        live.current.back = back;
        live.current.copied = function () {
            return copies.current;
        };

        // the reader moved the slides in some way: automatic advance is over
        function reader() {
            if (auto && !stopped[0]) {
                stopped[1](true);
            }
        }

        live.current.reader = reader;

        // a move the reader made with a button, a dot or a key: automatic advance is over and the move is told
        function byReader(n) {
            reader();
            if (n >= 0) {
                said[1]((n + 1) + ' / ' + count);
            }
        }

        // The copies. Made after the slides are in the page and before the first picture of them is shown, so the
        // track never shows the copy of the last slide in the first slide's place. Looked at after every drawing:
        // they are made again when the first or the last slide is no longer what they were made from (another
        // number of slides, another picture or caption — a page drawn again in place).
        React.useLayoutEffect(function () {
            var el = track.current;
            var boxes = [before.current, after.current];

            function empty(box) {
                if (!box) {
                    return;
                }
                while (box.firstChild) {
                    box.removeChild(box.firstChild);
                }
                box.className = '';
            }

            function fill(box, source) {
                var copy = source.cloneNode(true);
                var marked = copy.querySelectorAll('[id]');
                var pictures = copy.querySelectorAll('img');
                var originals = source.querySelectorAll('img');
                var i;

                // no id twice in the page, and no picture asked for before its slide's own (a picture the slide has
                // already got is simply shown: the same address is not fetched again)
                copy.removeAttribute('id');
                for (i = 0; i < marked.length; i++) {
                    marked[i].removeAttribute('id');
                }
                for (i = 0; i < pictures.length; i++) {
                    if (!originals[i] || originals[i].complete !== true) {
                        pictures[i].setAttribute('loading', 'lazy');
                    }
                    pictures[i].removeAttribute('fetchpriority');
                }
                // browsers that do not know `inert` must not stop at a link inside a copy either
                var stops = copy.querySelectorAll('a, button, input, select, textarea, iframe, [tabindex]');

                for (i = 0; i < stops.length; i++) {
                    stops[i].setAttribute('tabindex', '-1');
                }
                copy.setAttribute('data-gbuilder-copy', '1');
                box.setAttribute('inert', '');
                box.className = typeof props.cloneClass === 'string' ? props.cloneClass : '';
                box.appendChild(copy);
            }

            var slides = slidesNow();
            // copies only with two slides or more, and only when the slides are the track's own children
            var wanted = !!el && !!boxes[0] && !!boxes[1] && count >= 2 && slides.length === count;
            // what a slide shows: its words, pictures and links (not how far a picture has got with loading)
            var shows = function (slide) {
                var parts = [slide.className, slide.textContent || ''];
                var nodes = slide.querySelectorAll('img, source, a');

                for (var i = 0; i < nodes.length; i++) {
                    parts.push(nodes[i].getAttribute('src') || '', nodes[i].getAttribute('srcset') || '', nodes[i].getAttribute('alt') || '', nodes[i].getAttribute('href') || '', nodes[i].className || '');
                }

                return parts.join('\n');
            };
            var from = wanted ? count + '\n' + String(props.cloneClass) + '\n' + shows(slides[0]) + '\n\n' + shows(slides[count - 1]) : '';

            if (from === made.current || move.current.aim >= 0) {
                // nothing changed — or a move is under way: the next drawing looks again
                return;
            }

            empty(boxes[0]);
            empty(boxes[1]);
            copies.current = false;
            made.current = from;
            if (!wanted) {
                // one slide (or none): nothing to go back to later
                rest.current = 0;

                return;
            }

            fill(boxes[0], slides[count - 1]);
            fill(boxes[1], slides[0]);
            copies.current = true;
            move.current.pending = 0;
            // the slide that was in view stays in view (the first one at the start)
            rest.current = Math.min(rest.current, count - 1);
            width.current = el.clientWidth;
            jump((rest.current + 1) * el.clientWidth);
        });

        React.useEffect(function () {
            return function () {
                copies.current = false;
                made.current = '';
            };
        }, []);

        React.useEffect(function () {
            var query = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

            if (!query) {
                return undefined;
            }

            var read = function () {
                reduced[1](query.matches === true);
            };

            read();
            if (query.addEventListener) {
                query.addEventListener('change', read);

                return function () {
                    query.removeEventListener('change', read);
                };
            }

            return undefined;
        }, []);

        React.useEffect(function () {
            var el = track.current;
            var frame = 0;

            if (!el) {
                return undefined;
            }

            // every scroll (a move of ours, a swipe, the scroll bar) starts the wait for the track to lie still again
            var onScroll = function () {
                var m = move.current;
                var was = m.last;
                // the scroll of a change of place made here (see jump): told by where it went, not by when it came
                var ours = m.put >= 0 && Math.abs(el.scrollLeft - m.put) < 2;

                // the mark holds for one scroll event only, so it never waits for a scroll of the reader's
                m.put = -1;
                if (ours) {
                    m.own = Date.now();
                }
                m.last = el.scrollLeft;
                // The track sprang to its very start in one go while no move of ours was under way: a browser put it
                // there (it may when it lays the page out anew). With the copies in, the start is the copy of the
                // last slide, and nothing here ever scrolls to it in one go — back to the slide that was in view.
                if (m.aim < 0 && !touching.current && live.current.copied() && el.clientWidth > 0 && el.scrollLeft < 1 && was - el.scrollLeft >= el.clientWidth * 0.9) {
                    live.current.back();

                    return;
                }
                // any other scroll that is not a move of ours (and not the tail of one): the reader scrolled the
                // slides — a swipe on a trackpad, the wheel, a pen, the keyboard. Automatic advance is over, as for
                // a button.
                if (m.aim < 0 && !ours && Date.now() - m.own > SLIDER_OWN_MS) {
                    live.current.reader();
                }
                live.current.arm();
                if (frame) {
                    return;
                }
                frame = window.requestAnimationFrame(function () {
                    frame = 0;
                    // while a move is running the dot stays on where it is heading
                    index[1](live.current.heading());
                });
            };
            // the browser says when a scroll is over (where it does; the wait above covers the others)
            var onEnd = function () {
                live.current.settle();
            };
            // the slider changed its width: the slide in view stays in view
            var watch = window.ResizeObserver ? new window.ResizeObserver(function () {
                // whatever scroll the browser makes of this is not the reader's doing
                move.current.own = Date.now();
                live.current.keep();
            }) : null;

            el.addEventListener('scroll', onScroll, { passive: true });
            el.addEventListener('scrollend', onEnd);
            if (watch) {
                watch.observe(el);
            }

            return function () {
                el.removeEventListener('scroll', onScroll);
                el.removeEventListener('scrollend', onEnd);
                if (watch) {
                    watch.disconnect();
                }
                if (frame) {
                    window.cancelAnimationFrame(frame);
                }
                if (move.current.timer) {
                    window.clearTimeout(move.current.timer);
                    move.current.timer = 0;
                }
            };
        }, [count]);

        React.useEffect(function () {
            var onShown = function () {
                shown[1](document.visibilityState !== 'hidden');
            };

            document.addEventListener('visibilitychange', onShown);

            return function () {
                document.removeEventListener('visibilitychange', onShown);
            };
        }, []);

        React.useEffect(function () {
            // no timer while the page is hidden: it starts anew when the page is shown, so the next slide comes one
            // full wait later and slides never pile up
            if (!auto || stopped[0] || reduced[0] || !shown[0]) {
                return undefined;
            }

            var timer = window.setInterval(function () {
                if (held.current.pointer || held.current.focus || document.hidden || move.current.aim >= 0) {
                    return;
                }
                // the place said for the reader's last move is cleared, so the same place can be said again later
                said[1]('');
                step(1);
            }, seconds * 1000);

            return function () {
                window.clearInterval(timer);
            };
        }, [auto, stopped[0], reduced[0], shown[0], seconds, count]);

        if (count < 1) {
            return null;
        }

        var current = Math.min(index[0], count - 1);
        var button = typeof props.buttonClass === 'string' ? props.buttonClass : '';
        var mark = embedClass(props.buttonMarkClass);
        // the controls, drawn on the picture: previous and next at the middle of its sides, the dots at its bottom
        var controls = [];

        function arrow(name, side, label, delta) {
            return h('button', {
                key: name,
                type: 'button',
                className: embedClass((button + ' ' + (typeof side === 'string' ? side : '')).trim()),
                'aria-label': label,
                'data-testid': 'gbuilder-slider-' + name,
                onClick: function () {
                    byReader(step(delta));
                }
            }, h('span', { className: mark, 'aria-hidden': 'true' }, sliderGlyph(React, name)));
        }

        if (count > 1 && props.arrows === true) {
            controls.push(arrow('prev', props.prevClass, sliderText(props.prevLabel, 'Previous slide'), -1));
            controls.push(arrow('next', props.nextClass, sliderText(props.nextLabel, 'Next slide'), 1));
        }
        if (count > 1 && props.dots === true) {
            // "%n" in the label is the slide's number ("Slide 3")
            var nth = sliderText(props.nthLabel, 'Slide %n');
            var dots = [];

            for (var i = 0; i < count; i++) {
                dots.push(h('button', {
                    key: 'dot' + i,
                    type: 'button',
                    className: embedClass(props.dotClass),
                    'aria-label': nth.replace('%n', String(i + 1)),
                    'aria-current': i === current ? 'true' : undefined,
                    'data-testid': 'gbuilder-slider-dot',
                    onClick: (function (n) {
                        return function () {
                            byReader(goTo(n));
                        };
                    })(i)
                }, h('span', { className: embedClass(i === current ? props.dotOnClass : props.dotMarkClass), 'aria-hidden': 'true' })));
            }
            controls.push(h('div', { key: 'dots', className: embedClass(props.dotsClass), role: 'group', 'aria-label': sliderText(props.goToLabel, 'Go to slide'), 'data-testid': 'gbuilder-slider-dots' }, dots));
        }
        // the boxes of the two copies: empty here, filled once the slides are in the page (see the effect above)
        var copyBox = function (key, ref) {
            return count > 1 ? h('div', { key: key, ref: ref, 'aria-hidden': 'true', 'data-testid': 'gbuilder-slider-copy' }) : null;
        };

        return h(
            'section',
            {
                id: props.id,
                className: embedClass(props.className),
                'aria-roledescription': 'carousel',
                'aria-label': sliderText(props.label, 'Image slider'),
                'data-testid': typeof props['data-testid'] === 'string' ? props['data-testid'] : undefined,
                'data-gbuilder-auto': auto && !reduced[0] && !stopped[0] ? '1' : '0',
                // a mouse over the slider holds automatic advance while it is there; a finger has no "leaving", so a
                // touch stops it like any other move made by the reader
                onPointerEnter: function (event) {
                    if (event.pointerType === 'mouse') {
                        held.current.pointer = true;
                    }
                },
                // a mouse that was over the slider already when the page came up sends no "enter"
                onPointerMove: function (event) {
                    if (event.pointerType === 'mouse') {
                        held.current.pointer = true;
                    }
                },
                // a pen has no "leaving" either: on the slides it ends automatic advance like a finger
                onPointerDown: function (event) {
                    if (event.pointerType === 'pen' && auto && !stopped[0] && track.current && track.current.contains(event.target)) {
                        stopped[1](true);
                    }
                },
                onPointerLeave: function () {
                    held.current.pointer = false;
                },
                onTouchStart: function (event) {
                    // on the slides only: a touch on a button is that button's own business
                    if (track.current && track.current.contains(event.target)) {
                        touching.current = true;
                        // the reader has the slides now: a move of ours and the presses that waited are dropped
                        move.current.aim = -1;
                        move.current.pending = 0;
                        reader();
                    }
                },
                onTouchEnd: function () {
                    touching.current = false;
                    arm();
                },
                onTouchCancel: function () {
                    touching.current = false;
                    arm();
                },
                onFocus: function (event) {
                    held.current.focus = true;
                    // focus went to something on a slide (the browser scrolls it into view): presses that waited are dropped
                    if (track.current && event.target !== track.current && track.current.contains(event.target)) {
                        move.current.pending = 0;
                    }
                },
                onBlur: function (event) {
                    // (the window losing focus tells no next element: what still has focus in the page counts)
                    held.current.focus = !!(event.relatedTarget ? event.currentTarget.contains(event.relatedTarget) : (document.activeElement && event.currentTarget.contains(document.activeElement)));
                },
                onKeyDown: function (event) {
                    // plain arrow keys only: with Alt, Ctrl, Meta or Shift they keep what the browser does with them
                    if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
                        return;
                    }
                    if (event.key === 'Escape') {
                        // Escape inside the slider ends automatic advance without moving a slide
                        if (auto && !stopped[0]) {
                            stopped[1](true);
                        }

                        return;
                    }
                    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                        event.preventDefault();
                        // focus on a link of a slide would stay behind on a slide that is no longer in view (and Enter
                        // would open it): it goes to the track, which stays where it is
                        if (track.current && document.activeElement && document.activeElement !== track.current && track.current.contains(document.activeElement)) {
                            track.current.focus({ preventScroll: true });
                        }
                        byReader(step(event.key === 'ArrowLeft' ? -1 : 1));
                    }
                }
            },
            h('div', { key: 'view', className: embedClass(props.viewClass) }, h('div', {
                key: 'track',
                ref: track,
                className: embedClass(props.trackClass),
                // a scrolling box must be reachable by keyboard, and what has focus needs a role and a name
                tabIndex: 0,
                role: 'group',
                'aria-label': sliderText(props.trackLabel, 'Slides'),
                'data-testid': 'gbuilder-slider-track'
            }, copyBox('copy-last', before), props.children, copyBox('copy-first', after)),
            controls.length > 0 ? h('div', { key: 'ctl', className: embedClass(props.ctlClass), 'data-testid': 'gbuilder-slider-ctl' }, controls) : null),
            // scrolling changes no text, so a move would not be read out: the place is said here, for the reader's own moves
            h('div', { key: 'said', className: embedClass(props.liveClass), 'aria-live': 'polite', 'aria-atomic': 'true', 'data-testid': 'gbuilder-slider-said' }, said[0])
        );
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
        registry.registerExtensionComponent(SLIDER, Slider, { name: SLIDER, type: 'composite' });

        return true;
    }

    /*
     * "Copy code" handler `g7-builder.copyCode` of the admin template list — puts `params.text` on the clipboard only
     * when it has the shape of a template code. Only the clipboard API of a secure context (HTTPS) is used; when it is
     * missing or fails the promise is rejected so the screen shows its error notice (onError) — never a silent success.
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
     * Admin "show this" handler `g7-builder.reveal` — scrolls the element with `params.testid` into view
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

                        // `scroll: false`: focus only — nothing scrolls (a section tab being renamed is already in view)
                        if (params.scroll !== false) {
                            target.scrollIntoView({ block: params.focus === true && params.idle !== true ? 'center' : 'nearest', inline: 'nearest' });
                        }

                        if (params.focus === true) {
                            if (target.tabIndex < 0 && !target.hasAttribute('tabindex')) {
                                target.setAttribute('tabindex', '-1');
                            }
                            target.focus({ preventScroll: true });

                            // `select: true`: a text box opens with its whole text selected (typing replaces it)
                            if (params.select === true && typeof target.select === 'function') {
                                target.select();
                            }
                        }

                        resolve(true);
                    }, SETTLE_MS);
                });
            }

            attempt();
        });
    }

    /*
     * Admin handler `g7-builder.leave` — takes keyboard focus off the element with `params.testid` (a builder admin test
     * id) when it has it, a frame and a short tick later (the same wait as `reveal`), so a state change made just before
     * is drawn first and the element's own leave (blur) action reads it. Nothing scrolls and no other element gets focus.
     * No network, no state writes.
     */
    function leave(action) {
        var params = action && action.params ? action.params : {};
        var id = params.testid;

        if (typeof id !== 'string' || !REVEAL_RULE.test(id)) {
            return Promise.resolve(false);
        }

        return new Promise(function (resolve) {
            window.requestAnimationFrame(function () {
                window.setTimeout(function () {
                    var el = document.querySelector('[data-testid="' + id + '"]');

                    if (el && document.activeElement === el && typeof el.blur === 'function') {
                        el.blur();
                        resolve(true);

                        return;
                    }

                    resolve(false);
                }, SETTLE_MS);
            });
        });
    }

    /*
     * Admin handler `g7-builder.setIcon` — after an icon upload, puts the returned address on one social link
     * item of the layout **as it is being edited now**. The upload takes a moment and the page state an action sees is
     * the one from when the file was picked, so writing the whole layout back from there would undo what was typed
     * meanwhile. Params: `block` (block id), `at` (item place), `url` (uploaded icon address — that shape only),
     * `sections` (the layout as loaded, used only while nothing has been edited yet). Acts only while the page still
     * carries this item's upload mark (`gbIconBusy`, cleared whenever another layout is loaded). Touches nothing but
     * that one item's `image` and the unsaved mark; no network. A block or item that is no longer there resolves false.
     */
    var ICON_URL = /^\/api\/plugins\/g7-builder\/icons\/[a-f0-9]{32}\.(?:png|webp|jpg)$/;

    /*
     * The file picked last, per kind (`Icon`, `Img`) — set by `g7-builder.uploadStart` when a file is picked. One field
     * can get a second file while the first is still on its way (the layout was read again in between, which clears the
     * mark, and the same field was used again): both carry the same mark, so the mark alone cannot tell the two answers
     * apart. The file object can — the action that started an upload hands the same object to its answer.
     */
    var picked = {};

    /* Is this answer the upload of the file picked last? An answer with no file is taken as before (one at a time). */
    function latest(kind, file) {
        return file === undefined || file === null || picked[kind] === undefined || picked[kind] === file;
    }

    /*
     * Admin handler `g7-builder.uploadStart` — notes the file picked for an upload. Params: `kind` (`Icon`, `Img`),
     * `file` (the picked file). No state, no network.
     */
    function uploadStart(action) {
        var p = action && action.params ? action.params : {};

        if ((p.kind !== 'Icon' && p.kind !== 'Img') || p.file === undefined || p.file === null) {
            return false;
        }
        picked[p.kind] = p.file;

        return true;
    }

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
        // a second upload of the same item may have started since: then only its answer goes in
        if (!latest('Icon', p.file)) {
            return false;
        }

        var sections = Array.isArray(local.sections) ? local.sections : (Array.isArray(p.sections) ? p.sections : null);

        if (!sections) {
            return false;
        }

        var next = mapBlock(sections, function (b) {
            var items = b.props ? b.props.items : null;

            if (b.id !== p.block || b.type !== 'social' || !Array.isArray(items) || !items[at]) {
                return null;
            }

            return Object.assign({}, b, { props: Object.assign({}, b.props, { items: items.map(function (x, k) {
                return k === at ? Object.assign({}, x, { image: p.url }) : x;
            }) }) });
        });

        if (!next) {
            return false;
        }
        state.setLocal({ sections: next, dirty: true });

        return true;
    }

    /*
     * Walks sections → columns → blocks of a layout being edited and replaces the first block for which `change` gives a
     * new block (`null`: not this one). Returns the new sections (copied along the way to that block), or null when no
     * block changed. Shared by setIcon and setImage.
     */
    function mapBlock(sections, change) {
        var done = false;
        var next = sections.map(function (s) {
            if (done || !s || !Array.isArray(s.columns)) {
                return s;
            }

            return Object.assign({}, s, { columns: s.columns.map(function (c) {
                if (done || !c || !Array.isArray(c.blocks)) {
                    return c;
                }

                return Object.assign({}, c, { blocks: c.blocks.map(function (b) {
                    if (done || !b) {
                        return b;
                    }
                    var out = change(b);

                    if (out === null) {
                        return b;
                    }
                    done = true;

                    return out;
                }) });
            }) });
        });

        return done ? next : null;
    }

    /*
     * Admin handler `g7-builder.setImage` — after an image upload, puts the returned reference on one block of
     * the layout **as it is being edited now** (the same reason as `setIcon`: the upload takes a moment). Params: `block`
     * (block id), `field` (the block's image reference field — a plain field name), `url` (reference to an uploaded
     * image — that shape only), `sections` (the layout as loaded, used only while nothing has been edited yet). Acts only
     * while the page still carries this field's upload mark (`gbImgBusy`). Touches nothing but that one field and the
     * unsaved mark; no network. A block that is no longer there resolves false.
     */
    var IMAGE_REF = /^\/api\/plugins\/g7-builder\/images\/[a-f0-9]{32}-[1-9][0-9]{0,3}x[1-9][0-9]{0,4}\.(?:webp|jpg|png)$/;
    var FIELD_RULE = /^(?:[a-z]{1,12}_)?upload$/;

    function setImage(action) {
        var p = action && action.params ? action.params : {};
        var state = window.G7Core && window.G7Core.state ? window.G7Core.state : null;

        if (!state || !state.getLocal || !state.setLocal || typeof p.block !== 'string' || p.block === ''
            || typeof p.field !== 'string' || !FIELD_RULE.test(p.field) || typeof p.url !== 'string' || !IMAGE_REF.test(p.url)) {
            return false;
        }

        // `at`: the place of an item in the block's `items` list (slider slides); left out for a field of the block itself
        var inItem = p.at !== undefined && p.at !== null && p.at !== '';
        var at = inItem ? Number(p.at) : -1;

        if (inItem && (at !== Math.floor(at) || at < 0)) {
            return false;
        }

        var local = state.getLocal() || {};

        if (local.gbImgBusy !== p.block + ':' + p.field + (inItem ? ':' + at : '')) {
            return false;
        }
        if (!latest('Img', p.file)) {
            return false;
        }

        var sections = Array.isArray(local.sections) ? local.sections : (Array.isArray(p.sections) ? p.sections : null);

        if (!sections) {
            return false;
        }

        var next = mapBlock(sections, function (b) {
            if (b.id !== p.block) {
                return null;
            }

            var props = Object.assign({}, b.props || {});

            if (inItem) {
                if (!Array.isArray(props.items) || !props.items[at]) {
                    return null;
                }
                props.items = props.items.map(function (x, k) {
                    var item = Object.assign({}, x);

                    if (k === at) {
                        item[p.field] = p.url;
                    }

                    return item;
                });
            } else {
                props[p.field] = p.url;
            }

            return Object.assign({}, b, { props: props });
        });

        if (!next) {
            return false;
        }
        state.setLocal({ sections: next, dirty: true });

        return true;
    }

    /*
     * Admin handler `g7-builder.uploadDone` — the end of an icon or image upload: takes the upload mark off, and after a
     * refused file sets the error line. Params: `kind` (`Icon`, `Img`), `key` (the mark this upload set), `msg` (the
     * server's reason, refused files only), `file` (the picked file). Acts only while the mark is still this upload's:
     * loading another layout clears the mark, and a second upload started there has set its own, which must stay until
     * that one ends — also when it is the same field (then the file tells them apart).
     */
    function uploadDone(action) {
        var p = action && action.params ? action.params : {};
        var state = window.G7Core && window.G7Core.state ? window.G7Core.state : null;

        if (!state || !state.getLocal || !state.setLocal || (p.kind !== 'Icon' && p.kind !== 'Img') || typeof p.key !== 'string') {
            return false;
        }

        if ((state.getLocal() || {})['gb' + p.kind + 'Busy'] !== p.key) {
            return false;
        }
        if (!latest(p.kind, p.file)) {
            return false;
        }

        var next = {};

        next['gb' + p.kind + 'Busy'] = null;
        // the file picked last has ended: let it go
        delete picked[p.kind];
        if (typeof p.msg === 'string') {
            next['gb' + p.kind + 'Err'] = { at: p.key, msg: p.msg };
        }
        state.setLocal(next);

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
        dispatcher.registerHandler(ID + '.leave', leave, { category: 'plugin', source: ID });
        dispatcher.registerHandler(ID + '.setIcon', setIcon, { category: 'plugin', source: ID });
        dispatcher.registerHandler(ID + '.setImage', setImage, { category: 'plugin', source: ID });
        dispatcher.registerHandler(ID + '.uploadStart', uploadStart, { category: 'plugin', source: ID });
        dispatcher.registerHandler(ID + '.uploadDone', uploadDone, { category: 'plugin', source: ID });

        return true;
    }

    /*
     * Scrollbar width for the section widths — `--gbuilder-sbw` on the document root (the CSS takes it off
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
