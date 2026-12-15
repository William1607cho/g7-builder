// Section moves of the admin edit screen (section tab drag, "◀ 앞으로" / "뒤로 ▶"), run step by step on the built layout
// with the core screen expression evaluator — the way the engine runs a `sequence`: each step's `if` and values are
// evaluated against the state the earlier steps set, the computed tab is worked out again after each `setState` while the
// address stays the one the sequence started with, and the address a `navigate` writes counts only afterwards.
// Usage: node --experimental-transform-types section-move.mjs <builder_page.json> <SafeExpressionEvaluator.ts>
import { readFileSync } from 'node:fs';

const layout = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const { evaluateSafeExpression } = await import(process.argv[3]);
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

function same(want, got, label) {
    const a = JSON.stringify(want);
    const b = JSON.stringify(got);
    check(a === b, label + (a === b ? '' : ' — want ' + a + ' got ' + b));
}

function find(node, testid) {
    if (Array.isArray(node)) {
        for (const n of node) {
            const r = find(n, testid);
            if (r) return r;
        }
    } else if (node && typeof node === 'object') {
        if (node.props && node.props['data-testid'] === testid) return node;
        for (const v of Object.values(node)) {
            const r = find(v, testid);
            if (r) return r;
        }
    }
    return null;
}

const ONE = /^\{\{([\s\S]*)\}\}$/;

/** A value as the engine binds it: one whole binding keeps its type, text with bindings becomes text */
function bind(v, ctx) {
    if (typeof v !== 'string' || !v.includes('{{')) return v;
    const m = v.match(ONE);
    if (m && !m[1].includes('}}')) return evaluateSafeExpression(m[1], ctx);
    return v.replace(/\{\{([\s\S]*?)\}\}/g, (_, e) => String(evaluateSafeExpression(e, ctx)));
}

const TAB_COMPUTED = layout.computed.gbTab;

function tabOf(query, local) {
    return bind(TAB_COMPUTED, { query, _local: local, pageDraft: null });
}

/** Runs the steps of one sequence; returns the state after it, the address written and what was focused or shown */
function run(steps, start, extra = {}) {
    let local = { ...start.local };
    const query = { ...start.query };
    let computed = { gbTab: tabOf(query, local) };
    const out = { navigations: [], reveals: [] };
    for (const step of steps) {
        const ctx = { ...extra, query, _local: local, _computed: computed, pageDraft: null };
        if (step.if !== undefined && !bind(step.if, ctx)) continue;
        if (step.handler === 'setState') {
            const patch = {};
            for (const [k, v] of Object.entries(step.params)) {
                if (k !== 'target') patch[k] = bind(v, ctx);
            }
            local = { ...local, ...patch };
            computed = { gbTab: tabOf(query, local) };
        } else if (step.handler === 'navigate') {
            const q = {};
            for (const [k, v] of Object.entries(step.params.query)) q[k] = bind(v, ctx);
            out.navigations.push({ query: q, scroll: step.params.scroll, replace: step.params.replace });
        } else if (step.handler === 'g7-builder.reveal') {
            out.reveals.push({ testid: bind(step.params.testid, ctx), focus: step.params.focus, scroll: step.params.scroll });
        } else {
            out.other = (out.other ?? 0) + 1;
        }
    }
    out.local = local;
    const lastQuery = out.navigations.length > 0 ? { ...query, ...out.navigations[out.navigations.length - 1].query } : query;
    out.query = lastQuery;
    out.tab = tabOf(lastQuery, local);
    return out;
}

const sec = (id, name) => ({ id, ...(name ? { name } : {}), columns: [{ id: 'c' + id, blocks: [{ id: 'b' + id, type: 'text', props: { title: '제목' + id } }] }] });
const FOUR = [sec('a'), sec('b'), sec('c', '공지'), sec('d')];
const ids = (list) => list.map((x) => x.id);
const startAt = (tab, local = {}) => ({ query: { template: 'embed-x', view: 'edit', tab: String(tab + 1), mode: 'draft' }, local: { sections: FOUR, dirty: false, gbTabSec: '', gbRen: '', gbRenText: '', gbMoved: '', gbMoveFrom: '', gbMoveTo: '', ...local } });

// ---- buttons
const prev = find(layout, 'gbuilder-admin-sec-move-prev');
const next = find(layout, 'gbuilder-admin-sec-move-next');
check(prev !== null && next !== null, '◀ 앞으로 · 뒤로 ▶ 단추가 있음');
const stepsOf = (b) => (b?.actions?.[0]?.actions ?? []);

if (prev && next) {
    // end places: nothing happens (count, order, ids, unsaved mark, address, open section)
    for (const [b, at, what] of [[prev, 0, '첫 섹션 ◀ 앞으로'], [next, 3, '마지막 섹션 뒤로 ▶']]) {
        for (const stale of ['', 'c', 'zz']) {
            const r = run(stepsOf(b), startAt(at, { gbMoved: stale, gbTabSec: FOUR[at].id }));
            same(ids(FOUR), ids(r.local.sections), what + ` — 섹션 수·차례·id 그대로(지난 옮김 '${stale}')`);
            same(false, r.local.dirty, what + ' — 미저장 표시 켜지지 않음');
            same(0, r.navigations.length, what + ' — 주소 그대로');
            same(0, r.reveals.length, what + ' — 초점 이동 없음');
            same(FOUR[at].id, r.local.gbTabSec, what + ' — 연 섹션 그대로');
            same(at, r.tab, what + ' — 고른 탭 그대로');
        }
        const ctx = { query: startAt(at).query, _local: startAt(at).local, _computed: { gbTab: at }, pageDraft: null };
        same('true', String(bind(b.props['aria-disabled'], ctx)), what + ' — aria-disabled');
        check(String(bind(b.props.className, ctx)).includes('gbuilder:opacity-40'), what + ' — 흐림');
    }
    // one section: both ends
    for (const b of [prev, next]) {
        const one = { query: { template: 'embed-x', view: 'edit', tab: '1', mode: 'draft' }, local: { sections: [sec('a')], dirty: false, gbTabSec: '', gbMoved: '' } };
        const r = run(stepsOf(b), one);
        same(['a'], ids(r.local.sections), '섹션 하나 — 그대로');
        same(0, r.navigations.length, '섹션 하나 — 주소 그대로');
    }
    // on the section layout tab the card is not drawn; pressed anyway, nothing happens
    for (const b of [prev, next]) {
        const r = run(stepsOf(b), { query: { template: 'embed-x', view: 'edit', tab: 'layout', mode: 'draft' }, local: startAt(0).local });
        same(ids(FOUR), ids(r.local.sections), '섹션 레이아웃 탭 — 그대로');
        same(0, r.navigations.length, '섹션 레이아웃 탭 — 주소 그대로');
    }
    // middle places
    const cases = [
        [prev, 2, ['a', 'c', 'b', 'd'], 1, '3 → 2', null],
        [prev, 1, ['b', 'a', 'c', 'd'], 0, '2 → 1', 'gbuilder-admin-sec-move-next'],
        [prev, 3, ['a', 'b', 'd', 'c'], 2, '4 → 3', null],
        [next, 0, ['b', 'a', 'c', 'd'], 1, '1 → 2', null],
        [next, 1, ['a', 'c', 'b', 'd'], 2, '2 → 3', null],
        [next, 2, ['a', 'b', 'd', 'c'], 3, '3 → 4', 'gbuilder-admin-sec-move-prev'],
    ];
    for (const [b, at, order, to, what, focus] of cases) {
        for (const opened of ['', FOUR[at].id]) {
            const r = run(stepsOf(b), startAt(at, { gbTabSec: opened, gbRen: opened === '' ? '' : FOUR[at].id, gbRenText: 'x' }));
            const tag = what + (opened === '' ? '(주소로 연 탭)' : '(누른 탭)');
            same(order, ids(r.local.sections), tag + ' — 차례');
            same(true, r.local.dirty, tag + ' — 미저장 표시');
            same(1, r.navigations.length, tag + ' — 주소 한 번');
            same(String(to + 1), r.navigations[0]?.query.tab, tag + ' — 주소 탭 = 새 번호');
            same('preserve', r.navigations[0]?.scroll, tag + ' — 화면 스크롤 그대로');
            same(FOUR[at].id, r.local.gbTabSec, tag + ' — 연 섹션 = 옮긴 섹션');
            same(to, r.tab, tag + ' — 옮긴 뒤 고른 탭 = 옮긴 섹션(같은 번호의 다른 섹션 아님)');
            same(['', ''], [r.local.gbRen, r.local.gbRenText], tag + ' — 이름 칸 닫힘');
            same([String(at + 1), String(to + 1)], [r.local.gbMoveFrom, r.local.gbMoveTo], tag + ' — 알림 번호');
            same(focus === null ? [] : [{ testid: focus, focus: true, scroll: false }], r.reveals, tag + ' — 끝자리에 닿으면 반대쪽 단추로 초점(스크롤 없음)');
            const names = r.local.sections.map((x) => x.name ?? '');
            same(order.map((id) => (id === 'c' ? '공지' : '')), names, tag + ' — 이름은 섹션을 따라감');
        }
    }
    // the middle buttons are not marked
    const mid = { query: startAt(1).query, _local: startAt(1).local, _computed: { gbTab: 1 }, pageDraft: null };
    for (const b of [prev, next]) {
        same('false', String(bind(b.props['aria-disabled'], mid)), '가운데 — 막힘 아님');
        check(!String(bind(b.props.className, mid)).includes('gbuilder:opacity-40'), '가운데 — 흐리지 않음');
    }
}

// ---- tab drag (the engine calls the drop steps only when the place changed)
const sort = find(layout, 'gbuilder-admin-tab-sort');
const drop = (sort?.actions ?? []).find((a) => a.event === 'onSortEnd');
check(drop !== undefined, '탭 끌기 놓을 때 동작');
if (drop) {
    const move = (list, from, to) => { const c = [...list]; const [x] = c.splice(from, 1); c.splice(to, 0, x); return c; };
    for (const [from, to, chosen] of [[3, 0, 3], [0, 3, 0], [1, 2, 0], [2, 1, -1], [0, 1, 2]]) {
        const st = chosen === -1
            ? { query: { template: 'embed-x', view: 'edit', tab: 'layout', mode: 'draft' }, local: startAt(0, { gbMoved: 'b' }).local }
            : startAt(chosen, { gbTabSec: FOUR[chosen].id, gbMoved: 'zz' });
        const sorted = move(FOUR, from, to);
        const r = run(drop.actions, st, { $sortedItems: sorted, $sortEvent: { oldIndex: from, newIndex: to } });
        const tag = `끌기 ${from + 1} → ${to + 1}(고른 탭 ${chosen === -1 ? '섹션 레이아웃' : chosen + 1})`;
        same(ids(sorted), ids(r.local.sections), tag + ' — 차례');
        same(true, r.local.dirty, tag + ' — 미저장 표시');
        same(String(to + 1), r.navigations[0]?.query.tab, tag + ' — 주소 탭 = 새 번호');
        same(FOUR[from].id, r.local.gbTabSec, tag + ' — 연 섹션 = 옮긴 섹션(고르지 않은 탭이었으면 이제 고름)');
        same(to, r.tab, tag + ' — 옮긴 뒤 고른 탭 = 옮긴 섹션');
        same([{ testid: 'gbuilder-admin-tab-' + (to + 1), focus: false, scroll: undefined }], r.reveals, tag + ' — 옮긴 탭 보이게');
    }
    // dropped where it was (if the engine called it anyway): nothing changes
    const r = run(drop.actions, startAt(1, { gbTabSec: 'b', gbMoved: 'c' }), { $sortedItems: FOUR, $sortEvent: { oldIndex: 1, newIndex: 1 } });
    same([ids(FOUR), false, 0, 'b', 1], [ids(r.local.sections), r.local.dirty, r.navigations.length, r.local.gbTabSec, r.tab], '제자리 — 차례·미저장·주소·연 섹션 그대로');
}

// ---- the screen reader line's particle
const live = find(layout, 'gbuilder-admin-move-live');
const text = live?.children?.[0]?.text ?? '';
const obj = (text.match(/\|obj=\{\{([\s\S]*?)\}\}\|/) ?? [])[1];
check(obj !== undefined, '알림 조사 식');
if (obj) {
    const want = ['을', '을', '를', '을', '를', '를', '을', '을', '을', '를'];
    for (let n = 1; n <= 20; n++) {
        same(want[n % 10], evaluateSafeExpression(obj, { _local: { gbMoveFrom: String(n) } }), '조사 ' + n);
    }
}

console.log('통과 ' + passed + ' / 실패 ' + failed);
process.exit(failed === 0 ? 0 : 1);
