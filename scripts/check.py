"""g7-builder convention checks (before every commit) — reads the repository only.

    python3 -I scripts/check.py <repo root> [<build 1 sha256> <build 2 sha256>]

Checks:
  1. Tailwind width prefixes (sm: md: lg: xl: 2xl:) — none in layout JSON, PHP or CSS sources
  2. inline <style> and style=" strings — none (whole repository, this file excepted)
  3. .dark selectors — none in CSS (comments excepted)
  4. assets.css.namespace — exactly one gbuilder declaration
  5. handler names — every handler of an overlay, however deep, is either the builder's own (g7-builder. prefix) or on
     the allow list (post links navigate, popular tabs setState — core handlers are never rebuilt)
  6. extension structure depth — under 10 (components counted from 0, as the core ValidLayoutExtensionStructure does)
  7. ids — no duplicates
  8. reproducible build — the two sha256 values are equal (only when given)
  9. class names — every builder class in the sources has a rule in dist/css/plugin.css (the CSS build leaves out a name
     it cannot read without a word)
Last line: CHECK_OK or CHECK_FAIL: <items…>
"""

import json
import re
import sys
from pathlib import Path

SELF = Path(__file__).resolve()
# written in two parts: the pattern strings themselves would trip check 2 if they stood whole in this file
STYLE_TAG = '<' + 'style'
STYLE_ATTR = 'style' + '="'
BREAKPOINT = re.compile(r'(?:^|[\s"\'`:])(?:sm|md|lg|xl|2xl):[A-Za-z0-9\[\-!(]')
CSS_COMMENT = re.compile(r'/\*.*?\*/', re.S)
DARK_SELECTOR = re.compile(r'\.dark(?![\w-])')
SKIP_DIRS = {'.git', 'node_modules', 'vendor'}
# handlers the overlays use that are not the builder's: core ones (built into the engine ActionDispatcher), and the
# editor extension's own, which the page-show overlay repeats for the page body
CORE_HANDLERS = {'navigate', 'setState', 'sirsoft-ckeditor5.injectContentCss'}
# what scripts/build-css.mjs reads, and how it finds a class name there
CLASS_DIRS = ['src', 'resources/extensions', 'resources/layouts']
CLASS_NAME = re.compile(r'gbuilder:[^\s"\'{}`]+')
# cache keys, not classes
NOT_CLASSES = ('gbuilder:data:', 'gbuilder:page:', 'gbuilder:preset:')
# classes that only mark a node for another class to look at (`group-hover:…`, `peer-hover/up:…`): no rule of their own
MARKERS = {'gbuilder:group', 'gbuilder:peer/up', 'gbuilder:peer/rm'}


def files(root: Path, exts: set[str]) -> list[Path]:
    out = []
    for p in sorted(root.rglob('*')):
        if any(part in SKIP_DIRS for part in p.relative_to(root).parts):
            continue
        if p.is_file() and p.suffix in exts and p.resolve() != SELF:
            out.append(p)
    return out


def all_handlers(value, out):
    """Every handler named anywhere in a layout: node actions, steps of a sequence, answers of a call, lifecycle …"""
    if isinstance(value, dict):
        if isinstance(value.get('handler'), str):
            out.append(value['handler'])
        for child in value.values():
            all_handlers(child, out)
    elif isinstance(value, list):
        for child in value:
            all_handlers(child, out)


def missing_classes(root: Path) -> list[str]:
    """Builder class names in the sources the CSS build reads that have no rule in the built style sheet."""
    css = (root / 'dist' / 'css' / 'plugin.css').read_text(encoding='utf-8')
    found = set()
    for folder in CLASS_DIRS:
        for p in files(root / folder, {'.php', '.json'}):
            found.update(CLASS_NAME.findall(p.read_text(encoding='utf-8')))
    out = []
    for name in sorted(found):
        if name.startswith(NOT_CLASSES) or name in MARKERS:
            continue
        rule = '.' + re.sub(r'([^A-Za-z0-9_-])', r'\\\1', name)
        at = css.find(rule)
        while at != -1 and re.match(r'[\\A-Za-z0-9_-]', css[at + len(rule):at + len(rule) + 1]):
            at = css.find(rule, at + 1)
        if at == -1:
            out.append(name)
    return out


def walk(nodes, depth, stats, ids):
    for node in nodes or []:
        if not isinstance(node, dict):
            continue
        stats['max'] = max(stats['max'], depth)
        if isinstance(node.get('id'), str):
            ids.append(node['id'])
        walk(node.get('children'), depth + 1, stats, ids)


def main() -> int:
    if len(sys.argv) not in (2, 4):
        print('사용법: check.py <저장소 루트> [<빌드1 sha256> <빌드2 sha256>]')
        return 2
    root = Path(sys.argv[1]).resolve()
    fails = []

    # 1. width prefixes
    hits = []
    for p in files(root, {'.json', '.php', '.css', '.mjs', '.js'}):
        text = p.read_text(encoding='utf-8')
        if p.suffix == '.css':
            text = CSS_COMMENT.sub('', text)
        for n, line in enumerate(text.splitlines(), 1):
            if BREAKPOINT.search(line):
                hits.append(f'{p.relative_to(root)}:{n}')
    print(f'[1 폭 접두] {len(hits)}건', *hits[:10])
    if hits:
        fails.append('폭접두')

    # 2. inline style strings
    hits = []
    for p in files(root, {'.json', '.php', '.css', '.mjs', '.js', '.md', '.html'}):
        text = p.read_text(encoding='utf-8')
        c = text.count(STYLE_TAG) + text.count(STYLE_ATTR)
        if c:
            hits.append(f'{p.relative_to(root)}={c}')
    print(f'[2 인라인 스타일] {len(hits)}개 파일', *hits)
    if hits:
        fails.append('인라인스타일')

    # 3. .dark selectors (CSS, comments excepted)
    total = 0
    for p in files(root, {'.css'}):
        total += len(DARK_SELECTOR.findall(CSS_COMMENT.sub('', p.read_text(encoding='utf-8'))))
    print(f'[3 .dark 선택자] {total}건')
    if total:
        fails.append('dark')

    # 4. namespace
    manifest = json.loads((root / 'plugin.json').read_text(encoding='utf-8'))
    ns = ((manifest.get('assets') or {}).get('css') or {}).get('namespace')
    ns_count = sum(p.read_text(encoding='utf-8').count('"namespace"') for p in files(root, {'.json'}))
    print(f'[4 namespace] 값={ns!r} 선언 건수={ns_count}')
    if ns != 'gbuilder' or ns_count != 1:
        fails.append('namespace')

    # 5-7. layout structure
    stats = {'max': -1}
    ids: list[str] = []
    handlers: list[str] = []
    for p in sorted((root / 'resources' / 'extensions').glob('*.json')):
        doc = json.loads(p.read_text(encoding='utf-8'))
        all_handlers(doc, handlers)
        for inj in doc.get('injections') or []:
            walk(inj.get('components'), 0, stats, ids)
    bad = [h for h in handlers if not h.startswith('g7-builder.') and h not in CORE_HANDLERS]
    core = sum(1 for h in handlers if h in CORE_HANDLERS)
    print(f'[5 핸들러] {len(handlers)}건(코어 기본 {core}), 접두 어긋남 {len(bad)}건', *bad)
    if bad:
        fails.append('핸들러')
    print(f'[6 깊이] 최대 {stats["max"]}(0부터, 상한 10 미만)')
    if stats['max'] >= 10:
        fails.append('깊이')
    dup = sorted({i for i in ids if ids.count(i) > 1})
    print(f'[7 id] {len(ids)}개, 중복 {len(dup)}건', *dup)
    if dup:
        fails.append('id')

    # 8. reproducible build
    if len(sys.argv) == 4:
        same = sys.argv[2] == sys.argv[3]
        print(f'[8 빌드 재현] {"같음" if same else "다름"}')
        if not same:
            fails.append('빌드재현')
    else:
        print('[8 빌드 재현] 건너뜀(sha256 인자 없음)')

    # 9. class names without a rule
    lost = missing_classes(root)
    print(f'[9 규칙 없는 클래스] {len(lost)}건', *lost[:20])
    if lost:
        fails.append('클래스')

    print('CHECK_OK' if not fails else 'CHECK_FAIL: ' + ' '.join(fails))
    return 0 if not fails else 1


if __name__ == '__main__':
    sys.exit(main())
