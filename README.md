# 윌리엄 페이지 빌더 (g7-builder)

그누보드7 홈 화면 본문을 **섹션 → 열 → 블록** 구성(JSON)으로 그리는 플러그인입니다.
발행한 구성만 방문자 화면과 검색 봇 화면에 나옵니다.
빌더가 그리는 것은 **홈 본문**과 **일반 페이지 본문에 넣은 빌더 템플릿**뿐입니다. 머리말·메뉴·바닥글은 사이트 템플릿 몫이라 다루지 않습니다.

> 지금 판은 **1.0.3**입니다. 같은 블록 구성을 **빌더 템플릿**으로 만들어 일반 페이지 본문에 코드 한 줄로 넣을 수 있습니다(아래 「일반 페이지 본문에 넣기」). 블록은 19종입니다 — 텍스트(`text`), 게시판·HTML 블록
> 최근 게시물(`recent`)·인기글(`popular`)·뉴스 티커(`ticker`)·HTML 직접 입력(`html`)·갤러리 최근글(`gallery`)·웹진 최근글(`webzine`),
> 랜딩 블록 간격·구분선(`spacer`)·버튼(`button`)·이미지(`image`)·기능 소개 격자(`grid`)·히어로(`hero`)·행동 유도 띠(`cta`)·숫자 강조(`stats`)·자주 묻는 질문(`faq`)·SNS 링크(`social`),
> 미디어 블록 유튜브(`youtube`)·구글 지도(`map`)·이미지 슬라이더(`slider`). 이미지·배너·슬라이더에는 이미지를 올릴 수 있습니다(아래 「이미지 올리기」).

## 용어
| 이 문서 | 뜻 | 코드·API 이름 |
|---|---|---|
| 템플릿(빌더 템플릿) | 일반 페이지 본문에 코드 한 줄로 넣는 블록 구성 | `bundle`(`BundleStore`·`admin/bundles`), 페이지 키 `embed-<이름>` |
| 벌 | 올린 이미지 하나를 크기별로 다시 만든 사본(1280 폭·2560 폭까지·640 정방형) | 파일 이름 꼬리 없음·`-x`·`-s1`~`-s9` |
| 묶음 | 문맥마다 다름 — 블록 추가 격자의 블록 분류(글·게시판·미디어·배치), 아이콘 묶음(`build-icons.php` 가 만드는 SVG 모음), 권한 관리 화면의 권한 묶음 | — |

## 요구 사항
- 그누보드7 코어 7.2.0 이상, 게시판 모듈 sirsoft-board 1.1.2 이상(게시판 블록)
- 일반 페이지 본문에 넣기: 페이지 모듈 sirsoft-page(일반 페이지), 선택 sirsoft-ckeditor5(켜져 있으면 본문을 같은 서식으로 그린다)
- 선택: g7-image-delivery(썸네일 변환본, 공개 계약 `ThumbnailVariants::lookup`), g7-webzine-addon(웹진 카드, 공개 계약 `WebzineCards` — 없으면 웹진 블록은 최근 게시물로 그린다), g7-light-wiki(위키 게시판 글은 분류를 뺀다)

## 설치
1. [Releases](https://github.com/William1607cho/g7-builder/releases)에서 `v1.0.3` 소스 zip(`https://github.com/William1607cho/g7-builder/archive/refs/tags/v1.0.3.zip`)을 받습니다.
2. 압축을 풀면 최상위 폴더가 `g7-builder-1.0.3/` 입니다. 그 안의 내용을 그누보드7 앱 루트의 `plugins/_pending/g7-builder/` 에 둡니다.
3. 앱 루트에서 설치하고 켭니다.
   ```bash
   php artisan plugin:install g7-builder
   php artisan plugin:activate g7-builder
   ```
4. 설치만으로는 홈 화면이 바뀌지 않습니다(발행본이 없으면 빌더는 아무것도 그리지 않습니다). 관리자 메뉴 「페이지 빌더」에서 초안을 만들고 발행합니다.

설치 방법은 그누보드7 판·운영 환경에 따라 다를 수 있습니다. 대부분은 위 순서로 되지만, 먼저 시험 사이트에서 확인하세요.

## 올리기(업데이트)
코어 7.2.0 이상에서, 받은 zip 으로 아래 명령을 실행합니다. **1.0.1·1.0.2 에서 올릴 때는 한 번**이면 되고, **1.0.0 이하에서 올릴 때는 같은 zip 으로 두 번** 실행합니다(그 사이 판에서 바뀐 리스너·명령·관리자 스크립트 묶음은 두 번째 실행에서 들어갑니다). 마이그레이션은 따로 할 것이 없습니다.
```bash
php artisan plugin:update g7-builder --zip=/path/to/g7-builder-1.0.3.zip --force --allow-unsigned
```
- 올리기 전에 DB 와 `storage/app/plugins/g7-builder/` 를 백업하세요. 올린 뒤 화면이 이상하면 그 템플릿을 다시 발행하세요.
- 아래 각 항목은 그 판 바로 다음 판에서 바뀐 것입니다. 더 옛 판에서 지금 판까지 올리면 그 위의 항목도 차례로 모두 해당합니다.
- **1.0.2 에서 올릴 때:** 저장된 구성은 그대로이고, 마이그레이션도 없습니다. 1.0.3 에서 바뀐 것은 템플릿으로 시작하는 일반 페이지 맨 위의 빈 간격뿐입니다(아래 「연결된 페이지의 제목 숨기기」의 「맨 위 간격」, [CHANGELOG](CHANGELOG.md)의 1.0.3 항목).
- **1.0.1 에서 올릴 때:** 저장된 구성은 그대로이고, 마이그레이션도 없습니다. 1.0.2 에서 바뀐 것은 일반 페이지 「연결」 동작입니다(아래 「관리자 화면」의 「연결」, [CHANGELOG](CHANGELOG.md)의 1.0.2 항목). 이전 판의 「연결」로 코드가 두 번 들어간 페이지가 있으면 그 안내대로 고치세요.
- **1.0.0 에서 올릴 때:** 저장된 구성은 그대로이고, 마이그레이션도 없습니다. 1.0.1 에서 바뀐 것은 [CHANGELOG](CHANGELOG.md)의 1.0.1 항목에 있습니다(관리자 기능 보안 강화가 들어 있어 올리기를 권합니다).
- **0.11.0 에서 올릴 때:** 발행된 구성은 그대로입니다. 일반 페이지 본문에 템플릿 코드를 **새로** 넣는 저장에는 빌더 권한이 필요합니다(아래 「일반 페이지 본문에 넣기」). 명령 `g7-builder:import-home-widgets` 가 없어졌습니다(아래 「home-widgets 에서 옮기기」). 공개 데이터 API 나 템플릿이 든 일반 페이지 응답의 `data.gbuilder_embed` 를 직접 읽는 코드를 만들어 쓴다면 CHANGELOG 의 「Removed」와 아래 「일반 페이지 본문에 넣기」의 응답 설명을 확인하세요.
- **0.10.0 이하에서 바로 올릴 때:** 판마다 바뀐 것은 [CHANGELOG](CHANGELOG.md)에 있습니다. 업데이트만으로 화면이 바뀌는 것은 다음과 같습니다.
  - 0.9.0 이하: 동봉 프리셋 「상업 랜딩형」·「포트폴리오형」에 새 블록이 들어갑니다(공개 미리보기와, 덮어쓰지 않은 프리셋 칸).
  - 0.8.0 이하: 「전체 폭」 섹션이 창 끝까지 넓어지고 그 안 블록의 바깥 모서리가 사각형이 됩니다. 템플릿을 넣은 일반 페이지는 「본문 폭」 섹션이 최대 896px 로 넓어지고, 글 카드의 흰 배경이 없어지며, 맨 위 제목이 화면에서 숨겨집니다(제목 숨김만 템플릿 설정으로 끌 수 있음). 새 판에서 저장한 구성은 0.8.0 이 읽지 못합니다.
  - 0.7.x 이하: 이력은 템플릿마다 종류와 관계없이 합쳐 최근 5개까지만 둡니다(다음 이력 줄이 생길 때 줄어듦).
  - 0.7.0: 코드 앞뒤에 빈 줄바꿈(`<br>`)이나 `&#160;`·`&#xA0;` 만 있는 문단도 템플릿 코드로 인식합니다.

## home-widgets 에서 옮기기
- g7-home-widgets 0.5.0 홈 섹션을 빌더 구성으로 옮기는 명령 `g7-builder:import-home-widgets` 는 1.0.0 에서 뺐습니다(일회용 명령). 아직 옮기지 않은 사이트는 **0.11.0 을 먼저 설치**해 그 판 README 의 「home-widgets 에서 옮기기」 순서대로 옮긴 뒤 지금 판으로 올립니다. 옮긴 구성·이력(「가져오기 전 백업」 포함)은 그대로 읽힙니다.

## 블록
| 종류 | 칸(`text` 말고는 공통으로 제목 60자·아이콘) | 동작 |
|---|---|---|
| `text` | 제목 200자·본문 5000자·크기·정렬(아이콘 없음) | 일반 텍스트 |
| `recent` | 게시판(전체·포함·제외 + id 최대 500)·개수 1~20(기본 10) | 최신순 합치기, 비밀글은 자물쇠 + 제목, 위키는 분류 뺌 |
| `popular` | 게시판·개수(기본 10)·처음 기간(이번주·이번달·1년) | 코어 인기글 캐시, 기간 탭(브라우저 상태만) |
| `ticker` | 게시판(기본 slug `notice` 게시판 1개)·개수(기본 5) | 비밀글 뺌, 한 줄 4초 CSS 움직임(올리면 멈춤, 움직임 줄이기 존중) |
| `html` | HTML(20000자) | 코어 `App\Seo\HtmlSanitizer` 로 저장·읽기·출력 때 정제, 화면은 `HtmlContent` |
| `gallery` | 게시판·개수(기본 8) | 썸네일 카드, 비밀글 자물쇠, 변환본(240·960) |
| `webzine` | 게시판·개수(기본 5) | 썸네일·요약(애드온 계약), 애드온이 없으면 최근 게시물(같은 칸 값) |

## 랜딩 블록
| 종류 | 칸 | 동작 |
|---|---|---|
| `spacer` | 높이 0~240px(기본 48, 모바일도 같음)·구분선(없음·실선·점선·파선)·굵기 1~2px·톤(회색·강조)·폭(전체·가운데 절반) | 꾸밈 요소(화면 읽기 프로그램에 숨김). 높이를 단계로 저장한 옛 블록은 높이를 다시 정할 때까지 그대로 그림 |
| `button` | 버튼 1~3개(글자 40자·링크·새 창·모양 채움/외곽선/글자만·크기·아이콘 앞/뒤)·정렬·모바일 세로 쌓기 | 링크나 글자가 비면 그 버튼을 그리지 않음, 새 창은 `rel="noopener noreferrer"` |
| `image` | 올린 이미지(있으면 주소 대신 씀)·휴대폰 정방형 자르기 기준 9곳·이미지 주소(사이트 경로·`https://` 만)·대체 글 120자(장식 이미지면 빈 값 — 링크가 있으면 남음)·캡션 제목 60자·캡션 120자·캡션 위치(이미지 아래·이미지 위 겹침, 겹침이면 세로 위치와 덮개 55~85%)·링크·맞춤(원본 비율·채우기)·둥근 모서리·정렬·최대 폭 | `loading="lazy"`(페이지의 첫 그림이면 바로)·`decoding="async"`, 올린 이미지도 주소도 없으면 그리지 않음(관리자 폼에 자리표시). 주소 이미지는 「원본 비율」이면 불러오기 전까지 16:9 자리를 잡고 불러온 뒤 제 비율이 됨(주소의 그림을 못 불러오면 그 16:9 빈 자리가 남음). 올린 이미지는 `<picture>`(아래 「이미지 올리기」) |
| `grid` | 항목 1~12개(아이콘·제목 40자·설명 200자·링크)·열 수(데스크톱 2~4·모바일 1~2)·모양(카드·평면) | 제목·설명이 모두 빈 항목은 그리지 않음, 링크는 제목에 |
| `hero` | 작은 머리글 40자·제목 80자·부제 240자·버튼 0~2개(버튼 블록과 같은 칸)·제목 단계 h1/h2(기본 h1)·정렬·높이(내용만큼·중간·크게)·배경(없음·빌더 색·이미지)·덮개 55~85% | 이미지 배경은 주소 또는 올린 이미지(자르기 기준 9곳, 올린 배경은 `<picture>` — 정방형 벌(크기별 사본, 위 「용어」)이 있으면 휴대폰에서 1:1). `<img>` 노드(object-cover, 빈 대체 글) + 검정 덮개, 글자 흰색 고정(55% 가 흰 사진 위 대비 4.5 하한) |
| `cta` | 띠 색(아무 색, 기본 짙은 파랑)·제목 80자·본문 300자(줄바꿈 유지)·버튼 0~2개(버튼 블록과 같은 칸)·정렬(왼쪽·가운데)·글 폭(본문·와이드·전체)·안쪽 여백(작게·중간·크게) | 자기 색 상자. 글자·버튼은 띠 색과 대비가 큰 흰색·검정 중 자동. 제목은 늘 `h2`. 섹션 배경은 건드리지 않음 |
| `stats` | 항목 1~6개(정수 0~999,999,999·앞뒤 글자 8자·설명 80자·아이콘)·열 수(데스크톱 2~4·모바일 1~2)·모양(평면·카드)·숫자 올라가는 움직임 | 실제 숫자(천 단위 쉼표)는 늘 문서에 있음. 움직임은 CSS 만 — 움직임 줄이기·봇·스크립트 없는 화면은 끝 숫자. **알려진 한계:** 움직이는 동안 세는 숫자에는 천 단위 쉼표가 없음 |
| `faq` | 질문·답 1~30쌍(일반 텍스트, 질문 200자·답 2000자·줄바꿈)·펼침(여럿·하나)·처음에 첫 답 펼침·모양(줄·카드) | 코어 레이아웃 상태로 열고 닫음(플러그인 스크립트 없음). 답은 모두 문서에 있고 클래스로 숨김, 봇 화면은 모두 펼침. 질문은 `aria-expanded`·`aria-controls` 가 있는 단추 |
| `social` | 항목 1~12개(이름 40자·링크 `https://`·`mailto:` 만·올린 아이콘)·표시 방식(아이콘만·아이콘+이름)·새 창·크기·테두리(원·사각·없음)·정렬 | 올린 아이콘이 있으면 아이콘, 없으면 이름 글자로 그림. 링크마다 `aria-label` = 이름(아이콘만일 때는 `title`·그림 `alt` 도 이름), 새 창은 `rel="noopener noreferrer"`, 메일 링크는 늘 같은 창. 상표 로고는 동봉하지 않음(아래 「SNS 아이콘 올리기」) |
| `youtube` | 주소(영상·쇼츠·라이브·재생목록 — `youtube.com`·`youtu.be`·`youtube-nocookie.com` 만)·모양(16:9·4:3·세로 9:16)·높이(「영상에 맞춤」 기본 / 「직접 입력」 160~1200px, 기본 400)·시작 시각(초)·제목 100자·캡션 120자 | 처음에는 썸네일(`i.ytimg.com`, 재생목록은 없음)과 재생 단추만. 방문자가 누른 뒤에만 재생 프레임(`www.youtube-nocookie.com/embed/…`)을 만듦. 가로 영상(16:9·4:3)의 폭은 섹션·칸을 그대로 따름(전체 폭 섹션이면 창 끝에서 끝까지, 사각 모서리). 「영상에 맞춤」은 그 폭에서 모양대로의 높이, 「직접 입력」은 어느 화면에서나 적은 높이 — 창이 넓어 높이가 모자라면 위아래가 잘리고(재생 막대가 가려질 수 있음), 남으면 검은 띠가 생김. 썸네일도 같은 상자라 재생을 눌러도 자리가 바뀌지 않음. 세로 모양은 최대 폭 360px, 쇼츠는 늘 세로(둘 다 높이 칸 없음). 프레임은 sandbox 안(스크립트·새 창 링크·자기 출처·다른 화면으로 보내기). 자동 재생 칸 없음. 봇 화면은 썸네일이 든 영상 링크 |
| `map` | 지도 코드(구글 지도 「공유 → 지도 퍼가기 → HTML 복사」)·높이 200~800px(기본 400)·둥근 모서리·제목 100자·캡션 120자 | 코드에서 지도 주소만 읽어 `https://www.google.com/maps/embed?pb=…` 꼴로 다시 만들어 저장(다른 프레임 주소·덧붙은 마크업은 거부, 코드의 다른 속성(폭·높이·모양 등)은 저장하지 않음, 짧은 주소·지도 화면 주소·API 키 주소는 코드 받는 방법 안내). 프레임은 처음부터 있음(`loading="lazy"`, sandbox 안 — 스크립트·새 창 링크·자기 출처만). 봇 화면은 지도 링크 |
| `slider` | 슬라이드 1~12장(올린 이미지 또는 주소·대체 글 120자·캡션 제목 60자·캡션 120자·링크)·비율(16:9·4:3·1:1·21:9)·맞춤(채우기·전체 보이기)·캡션 위치(아래·그림 위 겹침, 겹침이면 세로 위치와 덮개 55~85%)·자동 넘김(기본 끔, 간격 4·6·8초 — 기본 6)·앞뒤 단추·점 | 가로 스크롤 스냅 줄이라 슬라이더 스크립트 없이도 손가락·스크롤로 넘어감. 단추·점·화살표 키는 작은 스크립트. 앞뒤 단추는 그림 안 왼쪽·오른쪽 가장자리의 세로 가운데(반투명 어두운 원에 흰 화살표, 누르는 넓이 44px), 점은 그림 안 아래 가운데. 그림 위 캡션은 단추·점을 피해 놓이고, 휴대폰에서 긴 캡션은 몇 줄로 줄임. 끝없이 돎 — 마지막 장에서 「다음」이면 같은 방향으로 첫 장, 첫 장에서 「이전」이면 마지막 장(단추·키·손가락·자동 넘김 모두). 한 장이면 단추·점 없음. 휴대폰에서는 늘 1:1. 자동 넘김을 켜도 멈춤 단추는 없다: 마우스를 올린 동안·초점이 안에 있는 동안·화면이 가려진 동안은 기다리고, 방문자가 직접 넘기면(단추·점·키·손가락·휠·Esc) 끝남. 「움직임 줄이기」 방문자에게는 넘기지 않음. 슬라이드는 늦게 불러오고, 슬라이더가 첫 섹션의 첫 그림일 때만 첫 장을 바로 불러옴. 화면에 보이지 않는 장은 그림 상자를 그리지 않아(크기는 그대로) 넘겨서 보일 때 그림을 받음 |

- **이미지와 배너(히어로) 바꾸기**: 이미지 블록과 히어로 블록은 편집 화면의 「모양」 단추로 서로 바꿉니다. 겹치는 칸(이미지·제목·본문·정렬·덮개)은 옮겨 담고, 옮기지 못하는 칸은 확인 창에 이름이 나옵니다.
- **링크 주소 검사기**(`Schema/LinkUrl`, 하나뿐인 구현): 사이트 경로(`/…`, `//` 거부)·`#` 앵커·`https://`·`http://`·`mailto:`·`tel:` 만.
  그 밖의 체계·제어 문자·역슬래시·HTML 엔티티·2048자 초과·빈 값은 거부해 빈 값으로 저장하고, 출력 때 한 번 더 검사한다.
  관리자 화면은 입력 즉시 「허용되지 않는 주소」 안내를 내고, 저장 결과의 「저장하면서 바꾼 것」에 위치를 보인다.
- **이미지 올리기**(빌더 권한 — 이미지 블록·배너(히어로) 배경·슬라이더 슬라이드):
  - 이미지 칸은 미리보기 칸(누르면 파일 고르기 창, 고르면 바로 올림)·주소 입력·「올린 이미지에서 고르기」·휴대폰 정방형 자르기 기준(3×3)입니다. 올린 이미지가 있으면 주소 대신 그것을 씁니다. 블록에서 빼도 파일은 남습니다. 코어 첨부 업로드는 권한(`core.attachments.create`)이 빌더 권한보다 넓어 쓰지 않습니다.
  - 받는 형식: PNG·WebP·JPG, 5MB 이하. 파일 이름 확장자·파일 머리 정보·내용 형식이 모두 같아야 합니다. 디코딩 전에 거부하는 것: SVG 등 다른 형식, 움직이는 이미지(APNG·움직이는 WebP), 이미지 뒤에 덧붙은 내용, 한 변 16,383px 초과, 줄여 읽을 수 있는 JPG 는 4천만 화소 초과, PNG·WebP·통째로 읽어야 하는 JPG(점진식 등)는 2천만 화소 초과. GD 만 있는 서버는 PHP 메모리 한도 안에서 1,200만 화소까지(카메라가 돌리거나 뒤집어 저장한 사진은 600만 화소까지) 받습니다.
  - 원본 파일은 저장하지 않습니다. 다시 인코딩한 벌만 저장합니다(서버가 WebP 를 쓸 수 있으면 WebP, 아니면 올린 형식): **1280 폭 벌**(원본이 더 작으면 원본 폭), 원본이 1280 보다 넓을 때 **2560 폭까지의 큰 벌**, 가장 큰 벌의 짧은 변이 640px 이상이면 **640 정방형 9장**(자르기 기준 9곳). 메타데이터는 지워지고, 카메라가 눕혀 저장한 사진은 세워서 저장합니다. 같은 파일을 다시 올리면 이미 있는 벌을 다시 씁니다. 저장 파일 이름은 무작위 값 + 저장된 가장 큰 벌의 크기(원본이 2560 폭 이하면 원본 크기와 같음) + 형식입니다 — 올린 파일의 내용에서 계산한 값(해시 등)은 이름에 넣지 않습니다.
  - 방문자 화면은 `<picture>` 입니다. 창 폭 768px 이상에서는 섹션·열 폭에 맞춰 1280·2560 벌 중 하나를, 그보다 좁으면 정방형 벌이 있을 때 640 정방형을 받습니다 — **정방형 벌이 있는 올린 이미지·배너 배경은 휴대폰에서 1:1** 이고(배너는 내용이 길면 더 커짐), 정방형이 없는 작은 그림은 넓은 화면과 같은 모양입니다. 슬라이드는 휴대폰에서 늘 1:1 입니다. 첫 섹션의 첫 그림 블록(올린 그림이나 주소 그림·배너 배경·슬라이더 첫 장, 또는 갤러리 첫 줄 4장·웹진 첫 줄 썸네일)만 바로(첫 장은 높은 우선순위) 불러오고, 다른 그림은 배너 배경도 늦게 불러옵니다. 휴대폰에서 숨긴 첫 섹션은 이 자리에 들지 않고, 템플릿을 여럿 넣은 일반 페이지에서도 첫 그림은 많아야 하나입니다. 가로·세로 값이 늘 있어 자리가 흔들리지 않습니다. 봇 화면은 1280 벌 `img` 하나입니다.
  - 저장 자리: 코어 플러그인 저장소 `storage/app/plugins/g7-builder/images/`. 업데이트·끄기·제거(기본)에는 남고, 제거 때 「데이터도 함께 삭제」를 고르면 플러그인 저장소와 함께 지워집니다. **자동으로 지우는 일은 없습니다.** 백업할 때 이 폴더를 넣으세요. 옆의 `storage/app/plugins/g7-builder/image-index/` 는 이미지가 어느 올리기에서 만들어졌는지 기억하는 색인입니다(이름이 `<올린 파일의 내용 해시>.<이미지 이름>.ref` 인 빈 파일, 어떤 주소로도 내보내지 않음) — 없어도 모두 동작하고, 같은 파일을 다시 올릴 때 한 번 더 저장될 뿐입니다.
  - 코어 썸네일은 만들어지지 않습니다: 코어가 플러그인 저장소에 그림 파일을 쓸 때 썸네일 미리 만들기를 예약하지만, 빌더 저장소 경로를 알아보는 원본 제공자가 없어 파생본을 만들지 않습니다(지울 때 코어가 같은 경로의 썸네일 폴더를 비우므로 남는 것도 없습니다). 빌더 그림의 크기별 사본은 빌더가 올릴 때 직접 만든 벌입니다.
  - 남은 파일 찾기: `php artisan g7-builder:upload-orphans` 가 ① 1280 벌 없이 남은 벌(지우다 만 것) ② 지금 규칙과 맞지 않는 옛 이름 꼴 이미지 ③ 옛 꼴 색인 줄(`.ref` 로 끝나지 않는 줄) ④ 어느 구성(발행본·초안·프리셋 칸·이력)에서도 쓰지 않는 올린 이미지·아이콘을 보여 줍니다(기본은 보고만 — 아무것도 쓰지 않음). `--apply` 를 주면 ①~③만 지웁니다 — 한 묶음씩 지우기 바로 전에 쓰임을 다시 보고, 구성이 이름을 쓰는 묶음·보고 뒤 상태가 바뀐 묶음·최근 10분 안에 바뀐 ① 묶음(올리는 중일 수 있음)은 건너뜁니다. ④는 지우지 않으니 관리자 「올린 파일」 화면에서 지우세요. 색인 줄은 개수만 적습니다(이름이 내용 해시로 시작). 플러그인 저장소 폴더(`images`·`image-index`·`icons`) 밖은 건드리지 않습니다.
  - 요청 한도: 올리기 사용자당 분당 30, 공개 읽기 IP 당 분당 1200.
  - 방문자는 `GET /api/plugins/g7-builder/images/<이름>`(이름 꼴 고정)으로 받습니다 — 응답 머리는 아이콘과 같습니다(`nosniff`, `Content-Security-Policy: default-src 'none'; sandbox`, 찾은 파일만 1년 공개 캐시). 지운 이미지도 브라우저·엣지 캐시에는 기한까지 남을 수 있습니다.
  - 머리 줄 「올린 파일」 카드의 「이미지」 탭: 이미지마다 가장 큰 벌의 크기, 저장된 벌의 수·용량, 쓰임(지금 쓰는 중·이력에만·안 씀). 발행본·초안·프리셋 칸이 쓰는 이미지는 지울 수 없고(단추 흐림 + 이유), 이력에만 있으면 확인 창을 거칩니다. 지운 이미지를 쓰던 이력을 되돌리면 그 참조는 비워지고 주소가 있으면 주소를 씁니다. HTML 블록 본문에 직접 적은 이미지 주소, 주소 칸에 손으로 적은 큰 벌·정방형 벌의 주소나 도메인까지 붙인 주소는 쓰임으로 세지 않습니다.
- **다른 사이트로 가는 요청**: 빌더가 만드는 다른 사이트 요청은 아래뿐입니다(HTML 블록에 직접 적은 마크업이 부르는 것은 따로).
  - 유튜브 블록: 블록이 화면에 가까워지면 썸네일을 `i.ytimg.com` 에서 받습니다. 재생 프레임(`www.youtube-nocookie.com`)과 그 프레임이 부르는 것은 방문자가 재생 단추를 누른 뒤에만 불러옵니다.
  - 구글 지도 블록: 지도가 화면에 가까워지면 `www.google.com` 의 지도 프레임과 그 프레임이 부르는 것을 불러옵니다.
  - 이미지·배너 배경·슬라이드를 다른 사이트 주소로 넣으면 그 사이트에서 받습니다(이미지·배너는 전과 같음).
  - 이 블록들을 쓰는 사이트의 운영자는 개인정보처리방침이 다른 사이트의 동영상·지도 퍼가기를 다루는지 확인하세요.
- **SNS 아이콘 올리기**(빌더 권한):
  - SNS 항목은 한 줄입니다: 왼쪽 아이콘 칸(누르면 파일 고르기 창, 올린 뒤에는 그 아이콘), 오른쪽에 이름과 링크, 끝에 위·아래·삭제. 아이콘 칸에 마우스를 올리거나 키보드 초점이 가면 「바꾸기」·「지우기」가 보입니다(「지우기」는 그 항목에서만 빼고 파일은 남깁니다). 받지 않는 파일은 줄 아래에 사유가 한 줄로 나옵니다. 한 번에 한 파일만 올립니다 — 올리는 동안 다른 아이콘 칸은 파일을 받지 않고 위·아래·삭제·「항목 추가」는 흐려지며(이유 표시), 그 사이에 친 글자는 그대로 남습니다. 터치 화면에서는 「지우기」가 늘 보입니다.
  - PNG·WebP·JPG 만, 256KB·가로세로 512px 이하, 파일 이름 확장자·내용 형식·그림 머리 형식이 모두 같아야 함(SVG 거부). 같은 그림을 다시 올리면 이미 있는 파일을 다시 씁니다.
  - 받은 파일은 늘 다시 인코딩합니다(Imagick, 없으면 GD) — 메타데이터·그림 뒤 덧붙은 내용이 사라집니다. 여러 장면이 든 그림(움직이는 WebP 등)과 서버가 다시 인코딩할 수 없는 형식은 받지 않고, 다시 인코딩한 결과도 같은 한도 안이어야 합니다.
  - 저장 자리: 코어 플러그인 저장소 `storage/app/plugins/g7-builder/icons/`, 이름 = 다시 인코딩한 내용의 해시 32자 + 형식(같은 파일을 다시 올리면 같은 파일을 다시 씀). 업데이트·끄기·제거(기본)에는 남고, 제거 때 「데이터도 함께 삭제」를 고르면 플러그인 저장소와 함께 지워집니다(기본 로컬 저장소일 때). 백업할 때 이 폴더를 넣으세요.
  - 요청 한도: 올리기 사용자당 분당 30, 공개 읽기 IP 당 분당 600.
  - 방문자는 `GET /api/plugins/g7-builder/icons/<이름>`(이름 꼴 고정)으로 받습니다 — `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; sandbox`, 찾은 파일만 1년 공개 캐시(`immutable`). 지운 아이콘도 브라우저·엣지 캐시에는 기한까지 남을 수 있습니다(부적절한 그림을 지울 때는 엣지 캐시도 비우세요).
  - 「올린 파일」 카드(머리 줄 단추)의 「아이콘」 탭: 아이콘마다 쓰임(지금 쓰는 중·이력에만·안 씀). 발행본·초안·프리셋 칸이 쓰는 아이콘은 지울 수 없고(단추 흐림 + 이유), 이력에만 있으면 확인 창을 거칩니다. 자동으로 지우는 일은 없습니다. 지운 아이콘을 쓰던 이력을 되돌리면 그 항목은 이름 글자로 보입니다. HTML 블록 본문에 직접 적은 아이콘 주소는 쓰임으로 세지 않습니다.
- 글자 칸은 모두 일반 텍스트(태그 지움). 색은 템플릿 강조색 변수나 서버가 고르는 배경 대비 톤만 쓴다(수동 글자색 칸 없음).
- 반복 칸(버튼·격자 항목)은 관리자 화면에서 추가·삭제·순서 바꾸기가 되고, 개수 상한·하한은 서버 칸 선언과 같다.

- 게시판 블록의 권한·비밀글 판정은 코어 게시판 서비스 결과만 쓴다(데이터 조립은 `src/Data/`, 다른 위젯 플러그인에 기대지 않는다).
- **티커의 기본 게시판**: 새 티커 블록은 slug 가 `notice` 인 게시판 1개로 시작한다. 그런 게시판이 없거나 볼 수 없으면 티커를 그리지 않는다.
- 구성 뼈대는 판 단위로 캐시하고(사용자 무관), 글 목록은 요청마다 문맥 기준으로 채운다 — 사람 화면은 호출자 기준, **봇 화면은 언제나
  비회원 기준**(요청에 로그인 세션이 실려 있어도 비회원이 볼 수 있는 게시판·글만. 요청의 인증 상태는 바꾸지 않는다). 게시판별 안전집합 캐시 키 = `gbuilder:data:<세대>:<페이지>:<판>:<preset>:<draft>:<만든 쪽>:<접미사>`(세대는 글·게시판 훅, 웹진 애드온 활성·비활성에 올린다).
  만든 쪽은 비회원 요청 `g`(봇 경로는 이것만 읽는다), 로그인 사람 화면 `s:<권한 범위 지문>`(권한 범위가 같은 사용자끼리만 공유.
  지문은 코어에서 얻은 목록·읽기 게시판·읽기 범위·역할 id·비밀글 열람 범위·관리자 게시판의 sha256 앞 32자, 사용자 id 없음).
  사용자 맥락 훅 `sirsoft-board.post.list_query_extensions` 에 리스너가 있거나, 읽기 범위가 「본인」인 게시판이거나, 지문을 못 만들면
  로그인 사용자 캐시를 쓰지 않는다(매번 코어).
- 아이콘: Font Awesome Free 6.4.0 Solid 65종을 `resources/icons/fa-solid/` 에 동봉(CC BY 4.0, `resources/icons/NOTICE.md`). 목록 원본 `resources/icons/icons.json` — 블록 제목 아이콘 허용 목록과 관리자 블록 추가 격자가 같은 목록을 쓴다. 화면은 확장 컴포넌트 `g7-builder.Icon`(인라인 SVG, 실행 중 외부 요청 없음). 봇 화면은 아이콘을 그리지 않는다.

## 관리자 화면
- 메뉴 「페이지 빌더」 → `/admin/plugins/g7-builder/pages`(플러그인 목록의 표시 이름은 「윌리엄 페이지 빌더」)
- 권한 `g7-builder.pages.manage` 하나(편집·발행·초안 미리보기 공통). 기본 부여 역할은 **admin 하나**입니다. 다른 역할에 주려면 역할 관리 화면에서 직접 줍니다.
- 머리 줄은 모든 화면에서 같습니다: 제목 「페이지 빌더」 · 작은 글씨 「by William」 · 「빌더 홈」 · 「프리셋」(누르면 프리셋 카드가 펼쳐지고 다시 누르면 접힘) · 「올린 파일」(누르면 올린 파일 카드가 펼쳐짐 — 탭 「아이콘」·「이미지」). 「빌더 홈」은 보던 템플릿을 고른 채 목록으로 돌아가고 펼친 프리셋 칸을 접습니다. 편집 중 저장하지 않은 변경이 있으면 막힙니다.
- 화면은 두 단계입니다.
  - **목록**: 머리 줄 아래 빌더 템플릿 박스(홈이 맨 앞, 끝에 「+」 박스 — 새 템플릿 만들기). 박스를 누르면 그 템플릿이 골라지고 테두리만 바뀝니다. 모든 박스 아래쪽 같은 자리에 「미리보기 · 편집 · 삭제」가 늘 있고, 그 자리에서 쓸 수 없는 단추는 흐리게 두며 마우스를 올리면 이유가 나옵니다(홈은 삭제 불가, 미리보기는 지금 홈만 `/?draft=1`). 박스에는 이름과 상태 알약(「발행됨」 초록·「초안 있음」 노랑·「발행본 없음」 회색, 발행본과 다른 초안이 있으면 「발행됨 · 초안 있음」·「발행본 없음 · 초안 있음」처럼 둘 다)이 보입니다. 목록을 불러오지 못하면 홈 박스만 남기고 안내 한 줄을 냅니다. 박스 아래(푸터 위)에는 글로만 된 「사용 안내」 7줄이 늘 펼쳐져 있습니다.
  - **편집**: 템플릿 이름과 같은 상태 알약(템플릿이면 코드·「코드 복사」·「표시 이름 바꾸기」), 오른쪽 끝에 「초안을 템플릿으로 발행」(좁은 화면에서는 다음 줄). 맨 아래 고정 줄은 오른쪽 정렬로 「더보기」(위로 펼침 — 「초안 버리기」·「이력」)·「미리보기」(지금은 홈만, 템플릿에서는 흐림)·「초안 저장」. 오른쪽 80px은 코어 레이아웃 편집 단추 자리로 비워 둡니다. 「더보기」에는 저장된 구성을 프리셋 칸에 넣는 「이 구성을 프리셋 N번에 덮어쓰기」도 있습니다.
- 주소: 목록은 `/admin/plugins/g7-builder/pages`(또는 `?template=<키>` — 고른 박스), 편집은 `?template=<키>&view=edit`. 새로 고쳐도 고른 템플릿과 화면이 유지됩니다. 주소의 키는 화면에서 모양(`home` 또는 `embed-` + 영문 소문자·숫자·하이픈 1~32자)을 먼저 확인하고, 모양이 틀리거나 서버 목록에 없는 키면 홈으로 돌아가며 안내 한 줄을 냅니다. 편집 화면(쓰기 단추)은 서버 목록에 있는 키일 때만 열립니다.
- 편집 화면은 탭으로 나뉩니다. 첫 탭 「섹션 레이아웃」, 그다음 섹션마다 탭 하나(이름은 「섹션 N」과 첫 블록 제목 — 길면 뒤를 줄임, 탭이 넘치면 가로로 스크롤).
  - 「섹션 레이아웃」: 섹션 추가·삭제·순서 바꾸기(끌어서, 또는 위·아래 버튼 — 키보드로도 됩니다). 줄을 누르면 그 섹션 탭으로, 섹션을 추가하면 새 섹션 탭으로 옮겨 갑니다.
  - 섹션 탭: 섹션 설정(배경색 — 색 고르기·「색 없음」은 점선 빈 칸으로 보임, 상하 여백, 폭(전체 폭·와이드·본문 폭 — 전체 폭은 섹션 안 블록도 창 끝까지), 블록 테두리 — 색·굵기·선 종류·모서리 둥글기, 모바일 숨김, 열 수 1~4)과 열마다 블록 추가·삭제·순서 바꾸기, 블록 입력 폼. 블록 추가는 아이콘 격자입니다 — 묶음(글·게시판·미디어·배치)마다 아이콘 아래 블록 이름이 붙은 단추이고, 키보드로도 고릅니다(Tab 으로 옮기고 Enter).
  - 연 탭은 주소에 실립니다(`&tab=layout` 또는 `&tab=<섹션 번호>`). 새로 고쳐도 그 탭이 열립니다. 모양이 틀린 값·섹션 수보다 큰 번호, 그 사이 섹션이 지워지거나 순서가 바뀌어 다른 섹션을 가리키게 된 번호는 「섹션 레이아웃」 탭으로 돌아갑니다. 탭을 옮겨도 저장하지 않은 편집은 그대로입니다.
- 발행·초안 버리기·이력 되돌리기·프리셋 적용·템플릿 지우기는 확인 창(엔진 모달)을 거칩니다. 발행·프리셋·지우기 확인 창에는 템플릿 이름이 나옵니다. 되돌리기는 이력을 **초안**으로만 가져오고 발행하지 않습니다. 프리셋은 목록에서는 고른 템플릿, 편집 화면에서는 편집 중인 템플릿의 초안에 적용합니다.
- 저장하지 않은 변경이 있으면 발행 버튼·「빌더 홈」·편집 방식 단추가 막힙니다(발행은 저장된 초안을 올립니다). 저장(바로 편집 「저장」·「초안 저장」)하거나, 저장해 둔 초안이 있으면 「초안 버리기」(그 초안도 지움)를 한 뒤 다시 켜집니다.
- 편집 화면 「연결할 페이지」의 연결된 페이지 주소(`/page/<슬러그>`)는 새 창 링크입니다(비공개 페이지면 404 가 날 수 있습니다).
- 「연결할 페이지」 고르기 칸은 연결할 수 있는 페이지를 모두 보여 주고, 처음부터 연결된 페이지가 골라져 있습니다(여러 개면 먼저 연결된 것, 없으면 「―」). 보이는 페이지가 이미 연결돼 있으면 「연결」 단추가 흐리고 「이미 연결됨」이 보이며, 다른 페이지를 고르면 누를 수 있습니다.
- 「연결」은 고른 페이지 본문의 맨 앞이나 맨 끝에 템플릿 코드 한 줄(서식 없는 문단)을 넣습니다.
  - 본문이 모든 언어에서 빈 새 페이지도 연결됩니다. 제목이 적힌 언어마다 코드 한 줄만 들어갑니다. 어느 한 언어에라도 글이 있는 페이지는 빈 언어를 그대로 둡니다.
  - 본문에 템플릿으로 그려지는 그 코드가 이미 있으면 다시 넣지 않습니다. 화면에서는 위처럼 단추가 흐리고 「이미 연결됨」이 보이며, 그래도 요청이 오면(목록이 오래됐을 때 등) 저장하지 않고 「본문에 이 템플릿 코드가 이미 들어 있어 연결된 것으로 표시합니다」를 보입니다.
  - 같은 코드가 템플릿으로 바뀌지 않는 꼴(서식이 붙은 줄, 다른 글·목록 안 등 — 방문자에게 글자로 보임)로 들어 있으면 아무것도 넣지 않고, 페이지 편집에서 그 줄을 코드만 있는 서식 없는 줄로 고치거나 지우라고 안내합니다. 자동으로 고치지는 않습니다. 그런 페이지는 「연결할 페이지」 카드에도 경고 줄로 나옵니다.
  - 본문 글 속에 그 코드를 예시로 적은 페이지도 같은 까닭으로 단추로는 연결되지 않습니다. 그런 페이지에는 페이지 편집에서 코드만 든 문단을 직접 넣으세요.
  - 이전 판의 「연결」로 코드가 두 번 들어간 페이지: 페이지 편집에서 서식이 붙었거나(정렬·글꼴 등이 붙어 다른 줄과 달리 보이는 줄) 다른 글·목록 안에 있는 코드 줄만 지우고, 코드만 든 서식 없는 줄은 그대로 둡니다. 어느 페이지인지는 「연결할 페이지」 카드의 경고 줄에서 볼 수 있습니다. 그 뒤 로그인하지 않은 창으로 그 페이지를 열어 템플릿이 그려지고 코드 글자가 보이지 않는지 확인하세요.
- 입력 폼은 블록 등록부의 칸 선언(`fields()`)과 섹션 설정 칸 선언에서 생성기가 만듭니다(`scripts/build-admin.php`).

## 프리셋
프리셋은 칸 4개입니다. 처음에는 동봉 프리셋 4종이 들어 있고, 편집 화면 「더보기」의 「이 구성을 프리셋 N번에 덮어쓰기」로 저장된 구성을 칸에 넣을 수 있습니다. 덮어쓴 칸의 카드에는 「기본값으로 되돌리기」가 생깁니다(덮어쓴 구성은 지워지고, 이미 적용한 템플릿은 바뀌지 않음).

| id | 이름 | 구성 |
|---|---|---|
| `community` | 커뮤니티형 | 짧은 히어로(h1) + 공지 티커(slug `notice`) → 최근 게시물·인기글 2열 → 갤러리 → 웹진 |
| `magazine` | 매거진형 | 색 히어로(h1) → 웹진 최근글 큰 칸 → 인기글(기간 탭)·최근 게시물 → 갤러리 |
| `landing` | 상업 랜딩형 | 이미지 히어로(h1, SVG + 덮개 60%, 버튼 2) → 기능 소개 격자 6 → 이미지·제목·텍스트 → 숫자 강조 3(카드) → 자주 묻는 질문 3 → 행동 유도 띠(버튼 2) → 최근 게시물(slug `notice`) |
| `portfolio` | 포트폴리오형 | 색 히어로(h1, 왼쪽) → 갤러리 → 이미지 3열(SVG) → 제목·텍스트 → 버튼 → SNS 링크 3(이름 글자 — 아이콘은 올려서 넣음) |

- 프리셋 하나 = 파일 하나 `resources/presets/<id>.json`(`id`·`name`·`description`·`page`). 허용 목록은 코드 상수 하나(`Presets/PresetRegistry::IDS`), 파일은 그 상수의 고정 경로로만 읽습니다(폴더 열거·요청값 경로 없음).
- 게시판은 숫자 id 없이 「전체」 또는 slug 표식(`{"mode":"only","ids":[],"slug":"notice"}`)으로 가리킵니다. 표시 때는 열람 가능 게시판 안에서 풀고, 없으면 그 블록은 빈 목록입니다. 「초안에 적용」 때는 관리자 기준 게시판 id 로 풉니다.
- 예시 문구는 일반 문구뿐입니다(실존 회사·인물·상표·연락처·후기 없음). 숫자 강조의 수치는 설명에 「예시 숫자」를 붙인 자리표시입니다. 링크는 `#…` 앵커·`/`·`/boards/notice` 만, SNS 링크는 예시 도메인(`example.com`)만, 올린 아이콘은 쓰지 않습니다.
- 프리셋 이미지(SVG 5개)는 `resources/presets/img/` 에 있고, 코어의 플러그인 자산 경로 `/api/plugins/assets/g7-builder/resources/presets/img/<이름>.svg` 로 나갑니다(빌더 라우트 없음, `image/svg+xml`).
- 검사: `php scripts/check-presets.php <저장소 루트> --check` — 등록부=파일, 정제 통과·전후 같음, 링크·이미지·SNS 링크 주소, 올린 아이콘 없음, 배경(섹션·히어로·행동 유도 띠) 글자 대비 4.5 이상, h1 하나, SVG 금지 요소(스크립트·이벤트 속성·외부 참조 등)·크기.

## 공개 미리보기 `?preset=<id>`
- `/?preset=landing` 처럼 열면 설정 없이 누구에게나(비회원·회원·봇) 그 프리셋을 그립니다. 발행본이 없어도 같은 자리에 그립니다. DB 에는 아무것도 쓰지 않습니다.
- 값은 위 id 4개나 칸 번호 `1`~`4` 와 **정확히** 같아야 합니다(대소문자 구분, 앞뒤 공백·32자 초과·배열 `?preset[]=` 거부). 맞지 않으면 `?preset` 이 없는 것과 같습니다.
- 칸 번호로 열면 빌더 권한이 있는 사람에게만 덮어쓴 구성이 보이고, 그 밖에는 그 칸의 동봉 프리셋이 보입니다.
- `?preset` 과 `?draft` 가 함께 오면 프리셋만 그리고 초안은 무시합니다(초안은 어떤 조합으로도 공개 경로에 나오지 않습니다).
- 봇 응답에는 `robots: noindex, nofollow` 를 붙입니다(`draft` 와 같은 방식). 사람 화면(SPA)은 코어 훅이 없어 붙이지 않습니다.
- 동봉 프리셋의 화면 데이터는 5분 동안 캐시합니다. 캐시 키에 파일 내용 해시가 있어 프리셋 파일이 바뀌면 옛 캐시를 쓰지 않습니다. 덮어쓴 칸은 캐시하지 않습니다.

## 프리셋 적용과 적용 전 백업
- 관리자 화면 「프리셋」 → 카드(이름·설명·약식 그림)의 「미리보기」(새 창) 또는 「초안에 적용」(확인 창).
- 「초안에 적용」은 한 트랜잭션입니다: ① 지금 구성(초안, 없으면 발행본, 둘 다 없으면 백업 없음)을 이력에 **「프리셋 적용 전 백업」**으로 남기고 ② 프리셋을 **초안**에 씁니다. 발행본은 바뀌지 않습니다. ① 이 실패하면 ② 도 하지 않습니다.
- 저장하지 않은 변경이 있으면 「초안에 적용」이 막힙니다(먼저 저장).
- **되돌리기**: 「이력」에서 「프리셋 적용 전 백업」 배지가 붙은 줄의 「초안으로 가져오기」를 누르면 적용 전 구성이 초안으로 돌아옵니다(발행하지 않음). 명령으로 보려면 `php artisan g7-builder:page-export --history=last-backup`.
- 이력은 템플릿마다 종류와 관계없이 합쳐 최근 5개입니다(발행·바로 편집 저장 전·프리셋 적용 전). 새 줄이 들어갈 때 가장 오래된 것부터 지워집니다. 「가져오기 전」 이력은 0.11.0 이하에서 home-widgets 를 옮긴 사이트에만 있습니다.

## 동작
- **사람 화면**: 홈 레이아웃(`home`)의 `main_content` 앞쪽에 overlay 로 들어갑니다(priority 90 — 홈 화면 위젯 모음보다 먼저 적용되어 그 아래에 놓입니다).
  데이터 소스가 `GET /api/plugins/g7-builder/pages/home` 를 한 번 부릅니다. 발행본이 없으면 아무 노드도 그리지 않습니다.
  응답이 오기 전에는 빈 자리 잡기 상자(`gbuilder-wait`, 화면 높이)가 첫 화면을 잡고, 그동안(최대 3초) 바닥글(`footer`)을 가립니다 — 섹션이 들어올 때 바닥글이 밀려 화면이 흔들리지 않게 하고, 발행본이 없거나 요청이 실패한 홈에서도 바닥글이 움직이지 않게 합니다. 빌더 뒤에 놓인 다른 홈 내용(템플릿·다른 확장)도 그동안 함께 가립니다.
- **초안 미리보기**: `/?draft=1` — 빌더 권한이 있는 로그인 사용자에게만 초안을 보여 줍니다. 그 밖(비회원·권한 없는 회원·봇)은 발행본입니다(403 없음). 초안 응답은 데이터 캐시에 넣지 않습니다.
- **봇 화면**: `core.seo.filter_context` 필터가 같은 발행본 데이터를 같은 키(`gbuilder_page`)로 넣습니다. `draft` 쿼리가 있는 봇 요청에는 `robots: noindex, nofollow` 를 붙입니다. 봇 화면에는 내용(제목·본문)만 나오고, 열 수·배경색 같은 모양 값은 나오지 않습니다.
  - 빈 칸으로 그린 렌더(블록 채우기 예외, 로그인 봇의 비회원 칸 없음)는 코어 요청 속성 `seo_render_degraded` 에 표시해 공용 SEO 캐시에 넣지 않습니다(그 응답만, 다음 미스가 다시 그림).
    이 표시는 발행본 읽기·프리셋 판정이 예외로 끝나 빌더 칸 없이 그린 경우에도 붙습니다 — 일부러 그렇게 둡니다. 어느 쪽이든 「빌더 칸 없이 그린 렌더」라 캐시에 남기지 않는 쪽이 안전하고, 잃는 것은 그 응답 하나의 캐시 저장뿐입니다.
- **반응형**: 엔진 `responsive` 만 씁니다. 모바일 구간은 1열입니다. Tailwind 폭 접두는 쓰지 않습니다.
- **CSS**: Tailwind v4 접두 빌드(`gbuilder:*`), 변수는 `--gbuilder-*`. 다크는 `<html data-g7-color-scheme>` 중립 표식만 봅니다. 관리자 화면도 같은 CSS 를 씁니다.

## 캐시 헤더
- 빌더 API 응답(공개 데이터 API·`?draft`·관리자 API, 401·403·429 오류 응답 포함)은 `Cache-Control: private, no-store` 와
  `Vary: Authorization` 을 보낸다(요청 처리 끝 이벤트 `RequestHandled` 에서 판정 — 라우트
  미들웨어는 프레임워크 정렬로 인증 미들웨어 뒤로 밀려 401 에 붙지 않았다). 봇 HTML(코어 SEO 렌더)은 손대지 않는다.
- 판정은 **디코딩된 경로**(연속 슬래시 하나로·앞뒤 슬래시 제거 뒤 `api/plugins/g7-builder` 와 같거나 그 아래) **또는 매칭된 라우트**
  (이름 접두 `api.plugins.g7-builder.`)입니다. `g7%2Dbuilder` 같은 인코딩 변형 주소에도 붙습니다.
- 예외: 공개 아이콘·이미지 라우트가 **찾은 파일**(200)을 보낼 때만 `Cache-Control: public, max-age=31536000, immutable` 입니다(아이콘 이름은 저장한 내용에서 나오고 이미지 이름은 무작위 값이며 덮어쓰지 않아, 같은 주소는 늘 같은 바이트). 없는 파일(404)·한도 초과(429)는 위 캐시 금지 그대로입니다.

## 관리자 API(권한 `auth:sanctum` + `permission:admin,g7-builder.pages.manage`)
`{키}` 는 페이지 키(`home` 또는 `embed-<이름>`)입니다. 아래에서 `/api/…` 로 시작하지 않는 경로는 `/api/plugins/g7-builder/admin/pages/{키}/` 뒤에 붙습니다.

| 메서드 | 경로 | 동작 |
|---|---|---|
| GET | `draft` | 편집 데이터. `?mode=draft`(또는 기본값이 초안 편집) — 초안, 없으면 발행본 사본을 초안 모양으로(저장하지 않음). `?mode=direct` — 발행본. 초안·발행본 유무, 초안이 기댄 판, `stale` 함께 |
| PUT | `draft` | 초안 저장(본문 `{"config": …}`). 정제에 실패하면 쓰지 않고 422 + 오류 위치 |
| PUT | `published` | 바로 편집 저장(본문 `{"config": …}`, 초안 저장과 같은 검사). 저장 직전 발행본은 이력(`direct_backup`), 초안은 그대로 |
| POST | `draft/copy` | 발행본을 초안으로 복사(초안이 기댄 판 = 발행 판). 발행본이 없으면 422 |
| DELETE | `draft` | 초안 버리기(초안 행만) |
| POST | `publish` | 저장된 초안 발행. 이전 발행본은 이력으로(템플릿당 합 5개), 데이터·봇 캐시 무효화 |
| GET | `history` | 이력 목록(판 번호·사이트 시간대 시각·수정자 id·표시 이름, 종류 `kind`·`is_backup`·프리셋 id) |
| POST | `history/{id}/restore` | 이력 → 초안(발행하지 않음). 프리셋 적용 전 백업도 같은 방법으로 되살린다 |
| POST | `preset` | 프리셋을 초안에 적용(본문 `{"preset": "<id>"}`). 적용 전 구성은 이력에 백업. 허용 목록 밖이면 422 |
| POST | `links` | 일반 페이지 본문에 템플릿 코드 넣기(본문 `page_id`, `where` = `start`·`end`). 템플릿만, 그 페이지의 수정 권한도 필요. 이미 템플릿으로 그려지는 코드가 있으면 200 `already: true`(저장 없음), 그렇지 않은 꼴로 있으면 409 `code_unrecognized`(저장 없음). 빼기 `DELETE links/{페이지 id}` |
| GET | `/api/plugins/g7-builder/admin/links` | 템플릿 코드가 든 일반 페이지 목록(페이지마다 알아보지 못한 코드 줄의 템플릿 이름 `unrecognized`) |
| GET | `/api/plugins/g7-builder/admin/presets` | 프리셋 칸 4개. 덮어쓰기 `PUT …/presets/{1~4}`(본문 `page`, `mode` = `draft`·`direct` — 저장된 구성을 넣음), 기본값으로 `DELETE …/presets/{1~4}` |
| GET | `/api/plugins/g7-builder/admin/boards` | 게시판 선택 칩 목록(활성 게시판 id·slug·이름) |
| GET | `/api/plugins/g7-builder/admin/icons` | 올린 아이콘 목록(이름·주소·쓰임 `current`·`history`·`unused`). 올리기 `POST`(multipart `icon`, 분당 30) — 새 파일 201·같은 파일 200(`reused`)·거부 422(사유별 문구). 지우기 `DELETE …/icons/{이름}` — 쓰는 중 409, 이력에만 있으면 `?confirm=history` 없이는 409 |
| GET | `/api/plugins/g7-builder/admin/images` | 올린 이미지 목록(이름·주소·가장 큰 벌의 크기·저장된 벌 수와 용량·쓰임). 올리기 `POST`(multipart `image`, 분당 30) — 새 파일 201·같은 파일 200(`reused`)·거부 422(사유별 문구). 지우기 `DELETE …/images/{이름}` — 쓰는 중 409, 이력에만 있으면 `?confirm=history` 없이는 409, 벌을 다 지우지 못하면 500(다시 지우면 남은 벌을 치움) |
| POST | `/api/plugins/g7-builder/admin/media-check` | 유튜브 주소·지도 코드를 빌더가 어떻게 읽는지(글자만 읽고 다른 사이트에 접속하지 않음, 분당 120) |
| GET | `/api/plugins/g7-builder/admin/bundles` | 빌더 템플릿 목록(홈 맨 앞 — 키·이름·표시 이름(홈은 언어 문구)·발행 여부·`draft_pending`(초안이 발행본과 다름)·코드). 만들기 `POST`, 표시 이름 `PATCH …/{키}`, 지우기 `DELETE …/{키}`(`?codes=1` 이면 일반 페이지에 넣은 코드도 뺌 — 빼지 못한 페이지는 `codes_left`) |

- 초안 응답의 `same_as_published` 가 참이면(발행 직후) 편집 머리의 상태 알약이 「발행됨」 하나다.
- 블록 추가는 블록 분류별 아이콘 격자, 블록 제목 아이콘은 「바꾸기」로 여는 고르기 창, 게시판은 칩(전체 선택·선택 해제). 텍스트 칸에는 「글자만 저장됩니다(HTML 태그는 지워짐)」 안내가 붙는다.

## 저장 구조
| 테이블 | 내용 |
|---|---|
| `builder_pages` | 페이지 키 + 상태(`draft`·`published`) 한 줄씩. 스키마 판, 판 번호(발행본은 발행 판, 초안은 기댄 발행 판), 정제된 구성 JSON, 수정자, 시각. 같은 표에 템플릿 이름 기록(`meta`)·덮어쓴 프리셋 칸(`preset`, 키 `preset-1`~`4`)·지운 발행본의 판 번호(`revmark`)도 한 줄씩 |
| `builder_page_history` | 템플릿당 합 최근 5개: 발행할 때 그 전 발행본(`kind = publish`), 바로 편집 저장 전 발행본(`kind = direct_backup`), 프리셋 적용 전 백업(`kind = preset_backup`·`preset`), 0.11.0 이하에서 home-widgets 를 옮길 때의 백업(`kind = import_backup`) |

- 제거(`plugin:uninstall`)는 데이터를 지우지 않습니다. 「데이터도 함께 삭제」(`--delete-data`)를 고르면 코어가 마이그레이션을 되돌려 두 표를 지우고, 플러그인 저장소(올린 SNS 아이콘·이미지 `storage/app/plugins/g7-builder/` 포함)도 지웁니다.

## 구성 스키마(판 2)
```json
{
  "_meta": { "version": 2 },
  "sections": [
    {
      "id": "hero",
      "settings": { "background": "#cf5730", "padding": "md", "width": "outer", "hide_mobile": false },
      "columns": [
        { "id": "c1", "width": 1, "blocks": [
          { "id": "b1", "type": "text", "props": { "title": "제목", "body": "본문", "size": "lg", "align": "center" } }
        ] }
      ]
    }
  ]
}
```
- 상한: 섹션 50개, 블록 합계 200개, 섹션마다 열 1~4개. 넘으면 아무것도 쓰지 않습니다.
- 모르는 키는 버리고, 허용 목록 밖 값은 기본값으로 바꿉니다. 문자열은 일반 텍스트로만 다룹니다(태그 모양은 지움).
- 섹션 설정: `background`(`#rrggbb` 또는 빈 값 — 형식 밖이면 빈 값), `padding`(`none`·`sm`·`md`·`lg`), `width`(`full`·`outer`·`content`), `hide_mobile`(참·거짓), 선택 칸 `border_color`(`#rrggbb`, 비면 테두리 없음)·`border_width`(`1`·`2`·`4`)·`border_style`(`solid`·`dotted`·`dashed`)·`border_radius`(`0`·`4`·`8`·`16`).
  - 옛 폭 값(`narrow`·`normal`·`wide`)은 `content` 가 됩니다.
  - 스키마 판 2(0.9.0). 판 1 구성은 읽을 때 바뀝니다 — 홈의 `content`(와 폭 없음)는 `outer`(옛 홈 본문 폭 1216 그대로), 그 밖은 그대로. 다시 저장하면 판 2 로 기록됩니다. 가져오기(`page-import`)는 넣을 페이지를 기준으로 바꿉니다.
- 최상위 `options`(템플릿 설정, 선택): `hide_page_title`(기본 참) — 이 템플릿을 넣은 일반 페이지의 맨 위 제목을 숨깁니다.
- 배경이 있는 섹션의 글자색은 배경 대비로 자동으로 고릅니다(수동 지정 칸 없음).
- 열 `width`(1~4)는 저장만 하고 아직 화면에 쓰지 않습니다(열은 같은 너비).
- `text` 블록: `title`(한 줄 200자), `body`(여러 줄 5000자), `size`(`sm`·`md`·`lg`), `align`(`left`·`center`·`right`)

## 명령(개발·이전용)
```bash
php artisan g7-builder:page-import /path/to/home.json --page=home --publish
php artisan g7-builder:page-export --page=home --status=published
php artisan g7-builder:page-export --page=home --history=list
php artisan g7-builder:page-clear --page=home --status=draft
php artisan g7-builder:page-publish --page=home
php artisan g7-builder:page-clear --page=home --published-only
php artisan g7-builder:page-import /path/to/about.json --page=embed-about --label="소개"
php artisan g7-builder:page-delete --page=embed-about
php artisan g7-builder:page-delete --page=embed-about --apply
php artisan g7-builder:upload-orphans
php artisan g7-builder:upload-orphans --apply
```
- 공통: `--page` 는 `home`(기본) 또는 `embed-<이름>` 입니다.
- `page-import`: 구성 파일(절대경로, 1MiB 까지)을 검증·정제해 초안으로 넣습니다. **지금 초안은 백업 없이 덮어씁니다** — 필요하면 먼저 `page-export --status=draft` 로 받아 두세요. `--publish` 면 발행까지 합니다. 없는 `embed-<이름>` 이면 템플릿을 새로 만들고 `--label` 을 표시 이름으로 씁니다. 실패하면 아무것도 쓰지 않습니다. 이 사이트에 없는 올린 이미지·아이콘 참조(다른 사이트에서 내보낸 파일)는 비우고 몇 개인지 알립니다 — 그 자리에 이미지 주소가 있으면 주소를 씁니다. 올린 파일 자체는 옮겨 주지 않습니다.
- `page-export`: 저장된(정제된) 구성을 표준출력으로 냅니다. `--history=list|last-backup|<이력 id>` — 이력 목록(본문 없음) 또는 이력 한 줄의 구성. `last-import-backup` — 가장 최근 「가져오기 전 백업」.
- `page-clear`: 그 상태의 한 줄만 지웁니다. 이력은 남깁니다. `--published-only` — 발행본만(초안·이력 그대로, `--status=draft` 와 함께 쓰면 거부).
- `page-publish`: 저장된 초안을 발행합니다 — 관리자 「발행」과 같은 서비스(다시 정제, 실패하면 발행하지 않음, 그 전 발행본은 이력으로, 캐시 무효화).
- `page-delete`: 빌더 템플릿과 그 초안·발행본·이력을 지웁니다(홈은 거부). 기본은 무엇을 지울지 보고만, `--apply` 일 때 지웁니다.
- `upload-orphans`: 올린 파일 중 남은 파일을 찾습니다(위 「이미지 올리기」의 「남은 파일 찾기」). 기본은 보고만, `--apply` 는 ①~③만 지움.

## 일반 페이지 본문에 넣기
- 일반 페이지(페이지 모듈) 본문에 `[빌더페이지내용:이름]`(별칭 `[g7-builder:이름]`)만 든 문단을 두면, 그 자리에 빌더 템플릿 `embed-<이름>` 의 **발행본**을 그립니다.
- 본문에 템플릿 코드를 **새로** 넣는 저장은 페이지 빌더 권한(`g7-builder.pages.manage`)이 있는 사람만 할 수 있습니다. 페이지 편집 권한만 있는 사람이 새 코드를 넣어 저장하면 저장이 거부되고 본문 칸에 이유가 나옵니다(이미 든 코드는 그대로 두고 다른 곳을 고치거나 코드를 빼는 저장은 됩니다). 빌더 관리 화면의 「연결할 페이지」는 빌더 권한자가 하므로 그대로 됩니다.
- 인식: 본문 최상위의 속성 없는 `<p>` 하나에 코드 하나만 들었을 때만입니다. 코드 앞뒤에는 공백류(공백·탭·줄바꿈·U+00A0 글자·`&nbsp;`·`&#160;`·`&#xA0;` — 16진 숫자는 대소문자 무관이라 `&#xa0;` 도 받고, `x`·`nbsp` 는 소문자만 받습니다)와 속성 없는 빈 줄바꿈(`<br>`·`<br/>`·`<br />`, 대소문자 무관, 개수 제한 없음)만 올 수 있습니다. 문장 속·표·목록·인용 안, 다른 글자가 섞인 문단, 정렬 등 속성이 붙은 문단, 굵게 등 서식 안, 속성 있는 `<br>`, 코드 글자 사이의 줄바꿈·보이지 않는 글자(U+200B·U+FEFF, 앞뒤 포함), 전각 괄호·쌍점, 한 문단에 코드 두 개, 대문자·형식이 틀린 이름은 글자 그대로 남습니다. 한 페이지에 코드 20개까지.
- 데이터: 플러그인 라우트 미들웨어가 페이지 공개 조회 응답(`api.modules.sirsoft-page.pages.show`)에 `data.gbuilder_embed` 한 칸만 덧붙입니다(`data.content` 는 그대로). 코드가 없는 페이지·200 이 아닌 응답은 바이트 그대로입니다.
  ```json
  { "v": 1, "degraded": false,
    "segments": [ { "type": "html", "html": "<원문 조각>" },
                  { "type": "bundle", "name": "probe", "sections": [ "…홈 공개 API 와 같은 화면 섹션…" ] } ] }
  ```
  - `html` 조각은 원문 바이트 위치로 자른 것입니다(다시 직렬화하지 않음 — 이으면 코드 문단을 뺀 원문). 그리는 쪽에서 원래 본문과 같은 정제를 거칩니다.
  - `bundle` 조각: 없는 이름·발행본 없음은 같은 빈 `sections` 입니다. `draft`·`preset` 쿼리는 보지 않습니다. 방문자에게는 템플릿을 넣은 페이지의 응답에 실려 나갑니다. 공개 API `GET /api/plugins/g7-builder/pages/embed-<이름>` 은 빌더 권한이 있는 사람에게 그 템플릿의 발행본을 주고, 그 밖에는 없는 이름과 같은 빈 `sections` 로 답합니다.
  - `degraded`: 채우기 시간 예산(1.2초)을 넘겼거나 예외가 나 빈 자리로 둔 것이 있으면 참입니다. 무엇이 왜 실패했는지는 싣지 않습니다.
  - 덧붙인 응답만 `Cache-Control: private, no-store` 와 `Vary` 에 `Authorization` 을 더합니다(보는 사람 기준 블록).
- 봇 화면: 봇 렌더의 데이터 소스 자기 호출(코어 서명 머리글)은 비회원 기준으로 채웁니다. 그 호출에서 `degraded` 이거나 덧붙이기로 정한 응답의 본문 바꾸기가 실패하면 503 을 돌려 코어가 그 화면을 공용 SEO 캐시에 넣지 않게 합니다.
- 봇 캐시 비우기(`invalidateByLayout('page/show')`, 늘 커밋 뒤·실패는 경고 로그만): 빌더 템플릿 발행·발행본 지우기·빌더 템플릿 지우기(관리자·artisan 공통), 본문에 템플릿 코드가 있거나 있던 일반 페이지의 만들기·수정·지우기·공개 전환과 모든 일반 페이지의 버전 복원, 빌더 템플릿이 있을 때의 글 변경·웹진 애드온 켜기/끄기, 빌더 켜기/끄기.
- 그리기: overlay `resources/extensions/page-show.json`(생성기 `scripts/build-page-show.php` — 홈 overlay 의 섹션 트리를 그대로 가져옴)이 `page/show` 의 본문 확장점 노드 `page_html_content` 를 `replace` 로 두 노드로 바꿉니다.
  1. 원래와 같은 확장점 노드 — 조각이 **없을 때만** 원래 본문을 그립니다(ckeditor5 가 켜져 있으면 그 조각과 같은 `ck-content` 모양, 꺼져 있으면 레이아웃 기본 `HtmlContent`). 켜짐 판정은 코어가 확장점 조각을 붙일 때 보는 것과 같은 활성 플러그인 목록(`_global.activePlugins`)이고, 목록을 모르면 켜짐으로 읽습니다.
  2. 조각 반복 노드 — `html` 조각은 원래 본문과 같은 `HtmlContent`(사람 화면 DOMPurify·봇 화면 코어 정제기 그대로), `bundle` 조각은 홈과 같은 섹션 트리.
  - 이 노드가 대신하므로 다른 확장이 `page/show` 본문 확장점(`html_content`)에 붙인 조각은 이 화면에서 빠집니다.
- 표시 맥락: 템플릿은 일반 페이지 본문 안에 들어가므로 히어로 블록 제목은 늘 `h2` 로 그립니다(페이지 제목이 `h1`). 홈은 지금처럼 고른 단계(기본 `h1`).
- 섹션 폭: 홈·일반 페이지 모두 세 폭을 씁니다 — 「전체 폭」(창 너비), 「와이드」(최대 1216px), 「본문 폭」(최대 896px). 실제 폭은 min(최대, 창 − 스크롤바 − 바깥 틀 양옆 여백)이고, 섹션은 부모(가운데 정렬)의 가운데에 놓여 일반 페이지에서는 본문 칸(688px) 밖으로 나옵니다. 코드 앞뒤 글은 본문 칸 그대로입니다.
  - 전제: 템플릿의 홈 바깥 틀·본문 칸이 화면 가운데 정렬이고, 그 위에 내용을 자르는 상자(overflow·contain)가 없어야 합니다(코어 기본 템플릿 sirsoft-basic 충족). 다른 템플릿에서는 확인하세요.
- 전체 폭 섹션의 블록 모서리: 블록 바깥 상자(게시판·HTML 카드, 뉴스 티커 띠, 배경 있는 히어로, 이미지 그림, 카드 격자의 카드)는 사각형입니다. 블록 안 단추·썸네일은 그대로입니다. 섹션 설정 「모서리 둥글기」는 전체 폭에서 흐려지고(이유 표시) 저장 값은 남아, 와이드·본문 폭으로 바꾸면 다시 적용됩니다.
- 연결된 페이지의 제목 숨기기(템플릿 설정 — 기본 켬): 켜진 템플릿이 든 일반 페이지는 맨 위 제목·판 번호·발행일을 화면에서 숨깁니다. 제목(`h1`)은 화면 낭독기·검색엔진이 읽도록 문서에 남고(시각적 숨김), 관리자 편집 단추는 글 카드 오른쪽 위에 남습니다. 섹션 줄 표식(`gbuilder-ht`)과 빌더 CSS `:has()` 로 판정하므로 빌더 코드가 없는 페이지·끈 템플릿만 든 페이지는 그대로입니다. 홈에는 연결된 페이지가 없어 칸이 흐립니다. 설정이 없는 기존 구성은 켬으로 읽습니다.
  - 전제: 글 카드(`rounded-lg`·`shadow`) 바로 아래 제목 줄(`div > div > h1`)과 그 뒤 발행일 `p`(코어 기본 템플릿 sirsoft-basic 의 `page/show` 모양).
  - 맨 위 간격: 제목을 숨긴 페이지가 템플릿(발행된 섹션이 있는 것)으로 시작하면 그 위의 빈 간격을 없애, 첫 섹션이 사이트 위 막대 바로 아래에서 시작합니다(홈과 같은 자리). 글로 시작하는 페이지와 제목이 보이는 페이지는 그대로이고, 편집 단추가 보이는 관리자 화면에는 단추 자리만큼 작은 간격이 남습니다. 첫 섹션 안의 위아래 여백은 섹션 설정 그대로이므로, 홈과 같은 간격으로 맞추려면 그 템플릿 첫 섹션의 「상하 여백」을 홈 첫 섹션과 같은 값(예: 「좁게」(`sm`))으로 고르세요.
  - 맨 위 간격의 전제: 이 처리는 글 카드를 감싼 본문 칸(카드의 두 단계 위 상자)의 위 여백도 0으로 만들므로, 그 상자가 본문 칸인 구조(sirsoft-basic 의 `page/show` 모양)여야 합니다. 다른 템플릿에서는 확인하세요.
- **판올림 확인 항목**: 템플릿의 노드 id `page_html_content`(와 그 props)·ckeditor5 의 본문 조각 모양이 바뀌면 overlay 를 다시 맞춰야 합니다. 노드를 못 찾으면 overlay 가 빠지고 원래 본문(코드 글자째)이 그대로 나옵니다.
  - 편집 화면의 탭 이동은 「다시 받기 없음」을 엔진이 모르는 데이터 소스 id 를 무시하는 동작에 기댑니다. 엔진을 올린 뒤 탭을 옮길 때 관리자 요청이 0건인지 확인합니다.
  - 화면 데이터 캐시 키에는 화면 데이터 모양 표식이 있어(`PageCache::VIEW_SCHEME`), 모양이 바뀐 판으로 올리면 옛 화면 데이터를 다시 쓰지 않습니다.

## 블록 더하기
아래에 나오는 `scripts/`·`tests/` 는 저장소에만 있고 소스 zip 에는 없습니다. 저장소를 내려받아 작업하세요.

1. `src/Schema/Blocks/` 에 `BlockType` 을 구현한 파일 하나를 만들고 `BlockRegistry::defaults()` 에 한 줄 등록합니다. 칸 선언(`fields()`)은 정제 규칙이자 관리자 폼 생성 재료입니다.
2. `resources/extensions/home.json` 에 그 종류를 그리는 노드를 넣고 `scripts/build-page-show.php` 로 일반 페이지 overlay 를 다시 만듭니다.
3. `scripts/AdminBlockGrid.php` 에 블록 추가 격자의 아이콘과 분류를 넣습니다.
4. `resources/lang/{ko,en}.json` 에 블록·칸 이름과 선택지 번역을 넣고 `scripts/build-admin.php` 로 관리자 화면을 다시 만듭니다(빠진 키는 생성기가 알려 줍니다).
5. 새 클래스를 썼으면 CSS 를 다시 빌드하고, 아래 단위 테스트와 규약 검사를 돌립니다.

## 개발
- 단위 테스트(DB 불필요, 망 없는 일회용 컨테이너): `php tests/run.php` — HTML 정제 시험은 코어 `app/Seo/HtmlSanitizer.php` 를 `/core/HtmlSanitizer.php` 로 읽기 전용 마운트했을 때만 돈다(없으면 건너뜀을 출력)
- 관리자 화면 생성·대조: `php scripts/build-admin.php <저장소 루트> [--check]`
- 아이콘 묶음 생성·대조: `php scripts/build-icons.php <저장소 루트> [--check]`
- CSS 빌드: `scripts/build-css.mjs`(tailwindcss 4.1.18, 망 없는 일회용 컨테이너)
- 규약 검사: `python3 -I scripts/check.py <저장소 루트>`

## 라이선스
MIT. 동봉 아이콘은 Font Awesome Free 6.4.0(CC BY 4.0) — `resources/icons/NOTICE.md`.
프리셋 SVG(`resources/presets/img/`): 직접 제작, 플러그인 라이선스와 같음(MIT). 도형·그라데이션·자리표시 문구만 쓰고 외부 이미지·사진·로고·폰트·아이콘을 옮겨 오지 않았습니다.

---

## English summary
William Page Builder draws the Gnuboard7 home page body from a published section/column/block layout (JSON).
Only the published layout reaches visitors and search bots. The same blocks can also be built as **builder templates** and
placed into the body of an ordinary page with one line of code (`[빌더페이지내용:<name>]`). The home body and page bodies are
all it draws: the header, menus and footer stay with the site template. This is version **1.0.3**.

**Install:** put the contents of the source zip into `plugins/_pending/g7-builder/`, then run `php artisan plugin:install g7-builder`
and `php artisan plugin:activate g7-builder`. Nothing changes on the home page until you publish a layout.

**Update** (core 7.2.0 or later): run `php artisan plugin:update g7-builder --zip=<zip> --force --allow-unsigned` **once from 1.0.1 or 1.0.2**, or **twice with the
same zip from 1.0.0 or older** (listeners, commands and the admin script bundle changed in between are picked up on the second run). No separate migration step is needed. Back up the database
and `storage/app/plugins/g7-builder/` first, and publish a template again if its page looks wrong. Putting a template
code that was not there before into a page body needs the builder permission. If code of your own reads the public page data API,
see the answers described under 「일반 페이지 본문에 넣기」 above and "Removed" in the CHANGELOG. Updating from 0.8.0 or older also
changes how full-width sections and pages holding a template look; see [CHANGELOG](CHANGELOG.md) for every version.

**Uploads:** images (PNG, WebP, JPG up to 5 MB) are stored only as resized copies in `storage/app/plugins/g7-builder/images/`,
social icons (up to 256 KB and 512 px) encoded again in `storage/app/plugins/g7-builder/icons/`. Nothing is deleted automatically.
`php artisan g7-builder:upload-orphans` lists leftover files (report only; `--apply` removes broken copies, files named by an
older rule and old index entries, never an unused whole image or icon).

**Requests to other sites:** only for a YouTube block (a thumbnail; the `youtube-nocookie.com` player after the visitor presses
play), a Google map block, and pictures given by an address on another site (what an HTML block's own markup loads is apart).

- 19 block types: text, recent, popular (period tabs), news ticker, gallery, webzine, HTML (core sanitiser), hero,
  buttons, image (uploaded or by address), feature grid, spacer/divider, call-to-action band, number highlights (CSS
  count-up; the counting figure has no thousands separators), FAQ, social links, YouTube, Google map and image slider.
- Admin editor (menu "Page Builder", permission `g7-builder.pages.manage`, admin role by default): sections, columns and
  blocks with drag or up/down reordering, section settings, draft save, publish, discard and history restore (into the
  draft only). Draft preview at `/?draft=1` for permitted users; everyone else gets the published layout.
- Four preset slots (community, magazine, landing and portfolio to begin with; each can be overwritten with a layout of yours
  and put back) with a public preview at `/?preset=<id>` and "Apply to draft", which first backs up the current layout into
  the history.
- "Link" in a template's edit screen puts one plain code paragraph at the start or end of an ordinary page's body. A page
  whose body is empty in every language can be linked; a code already shown as the template is not added again; a code line
  that does not turn into the template (formatting on it, other text or a list around it) stops the link with a note to fix
  or delete that line in the page editor. If "Link" in an earlier version put the code into a page twice, delete the code
  line that has formatting or stands among other text or in a list, and keep the plain line holding only the code.
- An ordinary page whose title is hidden and which starts with a template has no empty band above the template's first
  section: the section starts right under the site's top bar, as on the home page. Pages that start with text, and pages
  whose title shows, keep their spacing; admins who see the edit button keep a small gap for it. The first section's own
  top and bottom padding is its section setting: to match the home page, give it the same padding as the home page's first
  section (for example `sm`).
- Search-bot pages are filled for a guest audience. Builder API responses send `Cache-Control: private, no-store` and
  `Vary: Authorization`, except found uploaded icon and image files (public, one year, `immutable`).
- Moving from g7-home-widgets 0.5.0: the one-off command `g7-builder:import-home-widgets` has not been in the plugin since 1.0.0. Install
  0.11.0 first, move the home sections with it (its README, 「home-widgets 에서 옮기기」), then update.
- Known limitations: an uploaded image large enough for a square copy is always 1:1 on phones, header and footer are not
  edited, search-bot HTML carries the content only, secret posts show a lock and the title only, the count-up figure has
  no thousands separators while it counts.

Requires core 7.2.0+ and sirsoft-board 1.1.2+. MIT licensed (preset SVGs are original work under the same licence);
bundled icons are Font Awesome Free 6.4.0 (CC BY 4.0, `resources/icons/NOTICE.md`).
