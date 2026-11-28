// g7-builder 접두 빌드 — tailwindcss 4.1.18 본체의 compile() 로 resources/css/main.css 를 컴파일한다.
//
// 네트워크를 끊은 일회용 컨테이너 안에서만 돈다(패키지를 받지 않는다). 파일 검색(oxide) 대신
// 저장소의 src/ · resources/extensions/ · resources/layouts/(1b-2 관리자 화면)에서 `gbuilder:` 로 시작하는
// 클래스 후보를 직접 모아 넘긴다.
// 같은 입력이면 같은 출력이 나와야 한다(후보는 정렬·중복 제거, 파일은 이름순으로 읽는다).
//
// 인자: <저장소 루트> <출력 CSS 경로> [<후보 목록 출력 경로>]
// 패키지 위치는 /w/pkg/node_modules 로 고정한다.
import { compile } from '/w/pkg/node_modules/tailwindcss/dist/lib.mjs';
import { readFile, writeFile, readdir } from 'node:fs/promises';
import path from 'node:path';

const [repo, outPath, candidatesOut] = process.argv.slice(2);
if (!repo || !outPath) {
  console.error('사용법: node build-css.mjs <저장소 루트> <출력 CSS> [<후보 목록 출력>]');
  process.exit(2);
}

const pkgRoot = '/w/pkg/node_modules';
const SCAN_DIRS = ['src', 'resources/extensions', 'resources/layouts'];
const SCAN_EXT = new Set(['.php', '.json']);
// 클래스 후보: gbuilder: 로 시작하고 공백·따옴표·중괄호에서 끝난다.
const CANDIDATE = /gbuilder:[^\s"'{}`]+/g;

async function walk(dir) {
  const entries = (await readdir(dir, { withFileTypes: true })).sort((a, b) => (a.name < b.name ? -1 : a.name > b.name ? 1 : 0));
  const files = [];
  for (const e of entries) {
    const full = path.join(dir, e.name);
    if (e.isDirectory()) files.push(...(await walk(full)));
    else if (SCAN_EXT.has(path.extname(e.name))) files.push(full);
  }
  return files;
}

const found = new Set();
for (const d of SCAN_DIRS) {
  for (const f of await walk(path.join(repo, d))) {
    const text = await readFile(f, 'utf8');
    for (const m of text.matchAll(CANDIDATE)) found.add(m[0]);
  }
}
const candidates = [...found].sort();

const inPath = path.join(repo, 'resources/css/main.css');
const input = await readFile(inPath, 'utf8');
const compiler = await compile(input, {
  base: path.dirname(inPath),
  async loadStylesheet(id, base) {
    let file;
    if (id === 'tailwindcss') file = path.join(pkgRoot, 'tailwindcss', 'index.css');
    else if (id.startsWith('tailwindcss/')) file = path.join(pkgRoot, 'tailwindcss', id.slice('tailwindcss/'.length));
    else file = path.resolve(base, id);
    return { path: file, base: path.dirname(file), content: await readFile(file, 'utf8') };
  },
});

const css = compiler.build(candidates);
await writeFile(outPath, css, { mode: 0o644 });
if (candidatesOut) await writeFile(candidatesOut, candidates.join('\n') + '\n', { mode: 0o644 });
console.log('후보=' + candidates.length + ' 출력 바이트=' + Buffer.byteLength(css));
