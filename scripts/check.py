"""g7-builder 규약 검사(커밋 전마다) — 저장소를 읽기만 한다.

    python3 -I scripts/check.py <저장소 루트> [<빌드1 sha256> <빌드2 sha256>]

검사 항목(명령서 1b-1 단계 C):
  1. Tailwind 폭 접두(sm: md: lg: xl: 2xl:) — 레이아웃 JSON·PHP·CSS 소스 0건
  2. 인라인 <style>·style=" 문자열 — 0건(저장소 전체, 이 파일 제외)
  3. .dark 선택자 — CSS(주석 제외) 0건
  4. assets.css.namespace — gbuilder 선언 1건
  5. 핸들러 이름 — 레이아웃의 handler 는 확장 핸들러면 g7-builder. 접두, 아니면 코어 기본 핸들러 허용 목록
     (1c: 글 링크 navigate·인기글 탭 setState — 코어 핸들러를 다시 만들지 않는다)
  6. 확장 구조 깊이 — 10 미만(코어 ValidLayoutExtensionStructure 와 같이 components 를 0부터 셈)
  7. id — 중복 0
  8. 빌드 재현 — 두 sha256 이 같음(인자로 받았을 때만)
끝 줄: CHECK_OK 또는 CHECK_FAIL: <항목…>
"""

import json
import re
import sys
from pathlib import Path

SELF = Path(__file__).resolve()
# 패턴 문자열 자체가 이 파일에 그대로 있으면 2번 검사에 걸리므로 나눠 적는다.
STYLE_TAG = '<' + 'style'
STYLE_ATTR = 'style' + '="'
BREAKPOINT = re.compile(r'(?:^|[\s"\'`:])(?:sm|md|lg|xl|2xl):[A-Za-z0-9\[\-!(]')
CSS_COMMENT = re.compile(r'/\*.*?\*/', re.S)
DARK_SELECTOR = re.compile(r'\.dark(?![\w-])')
SKIP_DIRS = {'.git', 'node_modules', 'vendor'}
# overlay 에서 쓰는 코어 기본 핸들러(엔진 ActionDispatcher 내장) — 이 밖의 핸들러는 g7-builder. 접두여야 한다
CORE_HANDLERS = {'navigate', 'setState'}


def files(root: Path, exts: set[str]) -> list[Path]:
    out = []
    for p in sorted(root.rglob('*')):
        if any(part in SKIP_DIRS for part in p.relative_to(root).parts):
            continue
        if p.is_file() and p.suffix in exts and p.resolve() != SELF:
            out.append(p)
    return out


def walk(nodes, depth, stats, ids, handlers):
    for node in nodes or []:
        if not isinstance(node, dict):
            continue
        stats['max'] = max(stats['max'], depth)
        if isinstance(node.get('id'), str):
            ids.append(node['id'])
        for action in node.get('actions') or []:
            if isinstance(action, dict) and 'handler' in action:
                handlers.append(str(action['handler']))
        walk(node.get('children'), depth + 1, stats, ids, handlers)


def main() -> int:
    if len(sys.argv) not in (2, 4):
        print('사용법: check.py <저장소 루트> [<빌드1 sha256> <빌드2 sha256>]')
        return 2
    root = Path(sys.argv[1]).resolve()
    fails = []

    # 1. 폭 접두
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

    # 2. 인라인 스타일 문자열
    hits = []
    for p in files(root, {'.json', '.php', '.css', '.mjs', '.js', '.md', '.html'}):
        text = p.read_text(encoding='utf-8')
        c = text.count(STYLE_TAG) + text.count(STYLE_ATTR)
        if c:
            hits.append(f'{p.relative_to(root)}={c}')
    print(f'[2 인라인 스타일] {len(hits)}개 파일', *hits)
    if hits:
        fails.append('인라인스타일')

    # 3. .dark 선택자(CSS, 주석 제외)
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

    # 5~7. 레이아웃 구조
    stats = {'max': -1}
    ids: list[str] = []
    handlers: list[str] = []
    for p in sorted((root / 'resources' / 'extensions').glob('*.json')):
        doc = json.loads(p.read_text(encoding='utf-8'))
        for inj in doc.get('injections') or []:
            walk(inj.get('components'), 0, stats, ids, handlers)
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

    # 8. 빌드 재현
    if len(sys.argv) == 4:
        same = sys.argv[2] == sys.argv[3]
        print(f'[8 빌드 재현] {"같음" if same else "다름"}')
        if not same:
            fails.append('빌드재현')
    else:
        print('[8 빌드 재현] 건너뜀(sha256 인자 없음)')

    print('CHECK_OK' if not fails else 'CHECK_FAIL: ' + ' '.join(fails))
    return 0 if not fails else 1


if __name__ == '__main__':
    sys.exit(main())
