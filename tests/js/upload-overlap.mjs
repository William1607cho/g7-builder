// Admin upload handlers of resources/js/main.js, run in a node vm with a stand-in G7Core: two uploads into one field
// that overlap (the layout is read again while the first is on its way, and the same field gets a second file). The
// file picked last is the one that stays, whichever answer comes first. Usage: node upload-overlap.mjs <main.js>
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const src = readFileSync(process.argv[2], 'utf8');
let failed = 0;
let passed = 0;

function check(ok, label) {
    if (ok) {
        passed++;
    } else {
        failed++;
        console.log('FAIL ' + label);
    }
}

function setup() {
    let local = {};
    const handlers = {};
    const state = {
        getLocal: () => local,
        setLocal: (patch) => { local = Object.assign({}, local, patch); },
    };
    const window = {
        G7Core: {
            state,
            getActionDispatcher: () => ({ registerHandler: (name, fn) => { handlers[name] = fn; } }),
            getComponentRegistry: () => ({ registerExtensionComponent: () => {} }),
        },
        React: {},
        innerWidth: 1000,
        addEventListener: () => {},
        setInterval: () => 0,
        clearInterval: () => {},
        requestAnimationFrame: () => 0,
    };
    const document = { documentElement: { clientWidth: 1000, style: { setProperty: () => {} } } };
    vm.runInNewContext(src, { window, document, console });

    return { handlers, state, get: () => local };
}

const IMG = (n) => '/api/plugins/g7-builder/images/' + String(n).repeat(32).slice(0, 32) + '-1280x720.webp';
const ICON = (n) => '/api/plugins/g7-builder/icons/' + String(n).repeat(32).slice(0, 32) + '.png';
const layout = () => [{ id: 's1', columns: [{ blocks: [
    { id: 'b1', type: 'image', props: {} },
    { id: 'b2', type: 'social', props: { items: [{ name: 'x' }] } },
] }] }];
const blockOf = (env, id) => env.get().sections[0].columns[0].blocks.find((b) => b.id === id);

// one image upload: start (the layout's setState + uploadStart), then its answer (setImage + uploadDone)
function start(env, kind, key, file) {
    env.state.setLocal({ ['gb' + kind + 'Busy']: key, ['gb' + kind + 'Err']: null });
    if (env.handlers['g7-builder.uploadStart']) {
        env.handlers['g7-builder.uploadStart']({ params: { kind, file } });
    }
}
function imageDone(env, file, url) {
    env.handlers['g7-builder.setImage']({ params: { block: 'b1', field: 'upload', url, file, sections: layout() } });
    env.handlers['g7-builder.uploadDone']({ params: { kind: 'Img', key: 'b1:upload', file } });
}
function iconDone(env, file, url) {
    env.handlers['g7-builder.setIcon']({ params: { block: 'b2', at: 0, url, file, sections: layout() } });
    env.handlers['g7-builder.uploadDone']({ params: { kind: 'Icon', key: 'b2:0', file } });
}

for (const order of ['first answers first', 'second answers first']) {
    const env = setup();
    env.state.setLocal({ sections: layout() });
    const a = { name: 'a.png' };
    const b = { name: 'b.png' };
    start(env, 'Img', 'b1:upload', a);
    env.state.setLocal({ sections: layout(), gbImgBusy: null }); // the layout is read again
    start(env, 'Img', 'b1:upload', b);
    if (order === 'first answers first') {
        imageDone(env, a, IMG(1));
        imageDone(env, b, IMG(2));
    } else {
        imageDone(env, b, IMG(2));
        imageDone(env, a, IMG(1));
    }
    check(blockOf(env, 'b1').props.upload === IMG(2), 'image: the file picked last stays (' + order + ')');
    check(env.get().gbImgBusy === null, 'image: the mark is off at the end (' + order + ')');
}

{
    const env = setup();
    env.state.setLocal({ sections: layout() });
    const a = { name: 'a.png' };
    start(env, 'Img', 'b1:upload', a);
    imageDone(env, a, IMG(3));
    check(blockOf(env, 'b1').props.upload === IMG(3), 'image: one upload goes in');
    check(env.get().gbImgBusy === null, 'image: one upload, the mark is off');
}

{
    const env = setup();
    env.state.setLocal({ sections: layout() });
    const a = { name: 'a.png' };
    start(env, 'Img', 'b1:upload', a);
    env.state.setLocal({ sections: layout(), gbImgBusy: null }); // read again, nothing new started
    imageDone(env, a, IMG(4));
    check(blockOf(env, 'b1').props.upload === undefined, 'image: an answer after the layout was read again does not go in');
}

{
    const env = setup();
    env.state.setLocal({ sections: layout() });
    const a = { name: 'a.png' };
    const b = { name: 'b.png' };
    start(env, 'Img', 'b1:upload', a);
    env.state.setLocal({ sections: layout(), gbImgBusy: null });
    start(env, 'Img', 'b1:upload', b);
    env.handlers['g7-builder.uploadDone']({ params: { kind: 'Img', key: 'b1:upload', file: a, msg: 'refused' } });
    check(env.get().gbImgBusy === 'b1:upload' && !env.get().gbImgErr, 'image: the first one refused does not end the second');
    imageDone(env, b, IMG(5));
    check(blockOf(env, 'b1').props.upload === IMG(5) && env.get().gbImgBusy === null, 'image: the second one goes in');
}

for (const order of ['first answers first', 'second answers first']) {
    const env = setup();
    env.state.setLocal({ sections: layout() });
    const a = { name: 'a.png' };
    const b = { name: 'b.png' };
    start(env, 'Icon', 'b2:0', a);
    env.state.setLocal({ sections: layout(), gbIconBusy: null });
    start(env, 'Icon', 'b2:0', b);
    if (order === 'first answers first') {
        iconDone(env, a, ICON(1));
        iconDone(env, b, ICON(2));
    } else {
        iconDone(env, b, ICON(2));
        iconDone(env, a, ICON(1));
    }
    check(blockOf(env, 'b2').props.items[0].image === ICON(2), 'icon: the file picked last stays (' + order + ')');
    check(env.get().gbIconBusy === null, 'icon: the mark is off at the end (' + order + ')');
}

console.log(failed === 0 ? 'UPLOAD_OVERLAP_OK ' + passed : 'UPLOAD_OVERLAP_FAIL ' + failed + ' / ' + (passed + failed));
process.exit(failed === 0 ? 0 : 1);
