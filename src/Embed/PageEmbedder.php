<?php

namespace Plugins\G7\Builder\Embed;

use Closure;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\EmbedPageService;
use Plugins\G7\Builder\View\FaqState;
use Throwable;

/**
 * 일반 페이지 공개 응답에 덧붙일 `gbuilder_embed` 를 만든다 — 응답 본문(`data`)을 받아 값만 돌려준다(응답 객체는 만지지 않는다).
 *
 * 모양(v1):
 * ```
 * { "v": 1, "degraded": false,
 *   "segments": [ {"type": "html", "html": "<원문 조각>"},
 *                 {"type": "bundle", "name": "probe", "sections": [ …홈과 같은 화면 섹션… ]}, … ] }
 * ```
 * - 코드가 없거나 `content_mode` 가 html 이 아니면 null(호출자는 응답을 바이트 그대로 둔다).
 * - 묶음은 **게시본만**({@see EmbedPageService} — 초안·프리셋 갈래 없음). 없는 이름·게시본 없음은 같은 빈 `sections`.
 *   둘을 가르는 칸은 없다. `notice`(안내 글, 두 경우 같은 문구)는 `$notice` 가 참일 때(빌더 권한자·그 페이지 수정 권한자 — 판정은
 *   호출한 서버 쪽)만 빈 자리에 붙는다.
 * - 블록 데이터는 묶음 공개 API(`pages/embed-<이름>`)와 같은 채우기({@see BlockDataService::fill()} — 같은 캐시 키)로 채운다.
 * - 채우기 전체에 시간 예산({@see BUDGET_SECONDS})을 둔다. 예산을 넘긴 뒤의 묶음·예외가 난 묶음은 빈 `sections` 로 두고,
 *   블록 채우기가 예외로 빈 블록을 낸 묶음은 그 블록만 빈 채로 둔다. 어느 쪽이든 `degraded: true` 로 표시한다(무엇이 왜 실패했는지는
 *   싣지 않는다). 예산은 묶음을 채우기 **전에** 본다 — 이미 시작한 채우기는 끊지 않는다. 같은 이름이 여러 번 나오면 한 번만 채운다.
 */
final class PageEmbedder
{
    public const VERSION = 1;

    /** 봇 데이터 소스 시간 제한(기본 2초) 안에 들도록 */
    public const BUDGET_SECONDS = 1.2;

    /** @var Closure(): float */
    private Closure $clock;

    /** @var Closure(array<string, mixed>, string, Audience): array{0: array<string, mixed>, 1: bool} */
    private Closure $fill;

    /**
     * @param  (Closure(): float)|null  $clock  초 단위 시각(기본 hrtime — 시험에서 바꾼다)
     * @param  (Closure(array<string, mixed>, string, Audience): array{0: array<string, mixed>, 1: bool})|null  $fill  채우기(기본 BlockDataService — [화면, 블록 실패 여부])
     */
    public function __construct(
        private readonly EmbedPageService $embeds,
        ?BlockDataService $data = null,
        ?Closure $clock = null,
        ?Closure $fill = null,
    ) {
        $this->clock = $clock ?? static fn (): float => hrtime(true) / 1e9;
        $this->fill = $fill ?? static function (array $view, string $key, Audience $audience) use ($data): array {
            $service = $data ?? app(BlockDataService::class);
            $filled = $service->fill($view, $key, (int) ($view['revision'] ?? 0), false, $audience);

            return [$filled, $service->blocksFailed()];
        };
    }

    /**
     * @param  array<string, mixed>  $data  페이지 공개 응답의 `data`
     * @return array{v: int, degraded: bool, segments: list<array<string, mixed>>}|null
     */
    public function embed(array $data, Audience $audience, bool $notice = false, bool $bot = false): ?array
    {
        if (($data['content_mode'] ?? 'html') !== 'html' || ! is_string($data['content'] ?? null)) {
            return null;
        }

        $parts = BodySplitter::split($data['content']);
        if ($parts === null) {
            return null;
        }

        $started = ($this->clock)();
        $degraded = false;
        $done = [];
        $segments = [];

        foreach ($parts as $part) {
            if ($part['type'] === 'html') {
                $segments[] = $part;

                continue;
            }

            $name = $part['name'];
            if (! array_key_exists($name, $done)) {
                $over = ($this->clock)() - $started > self::BUDGET_SECONDS;
                $done[$name] = $over ? [[], true] : $this->sections($name, $audience);
            }
            [$sections, $failed] = $done[$name];
            $degraded = $degraded || $failed;

            // FAQ state keys get the page id and the piece number (1-based order in the body) — the same template twice
            // keeps two states, and moving to another page does not carry them over; the bot self-call opens every answer
            $id = $data['id'] ?? null;
            $page = is_int($id) || (is_string($id) && ctype_digit($id)) ? 'p'.$id : '';
            $sections = FaqState::prefix($sections, $page.'e'.(count($segments) + 1));
            if ($bot) {
                $sections = FaqState::openSections($sections);
            }
            $segment = ['type' => 'bundle', 'name' => $name, 'sections' => $sections];
            // 실패로 빈 자리가 된 것은 안내하지 않는다(없는 이름·게시본 없음만 — 안내 문구가 실패를 알리지 않게)
            if ($notice && $sections === [] && ! $failed) {
                $segment['notice'] = (string) __('g7-builder::messages.embed_missing', ['name' => $name]);
            }
            $segments[] = $segment;
        }

        return ['v' => self::VERSION, 'degraded' => $degraded, 'segments' => $segments];
    }

    /**
     * 안내를 붙일 사람인가 — 빌더 권한자, 또는 페이지 응답이 「이 페이지를 고칠 수 있음」이라고 한 사람. 순수 함수.
     *
     * @param  array<string, mixed>  $data  페이지 공개 응답의 `data`(`abilities.can_update` 는 페이지 모듈이 요청 사용자로 정한다)
     */
    public static function noticeAllowed(bool $builderManager, array $data): bool
    {
        return $builderManager || (($data['abilities']['can_update'] ?? false) === true);
    }

    /**
     * 묶음 하나의 화면 섹션 — [섹션 목록(없으면 []), 실패 여부].
     *
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private function sections(string $name, Audience $audience): array
    {
        $key = PageKeys::embedKey($name);
        if ($key === null) {
            return [[], false];
        }

        try {
            $view = $this->embeds->view($key);
            if (empty($view['has_sections'])) {
                return [[], false];
            }
            [$filled, $failed] = ($this->fill)($view, $key, $audience);
            $sections = is_array($filled['sections'] ?? null) ? array_values($filled['sections']) : [];

            // 블록 하나가 예외로 빈 블록이 됐으면 나머지는 그대로 그리고 표시만 한다(봇 쪽은 이 표시로 캐시에 남기지 않는다)
            return [$sections, $failed];
        } catch (Throwable $e) {
            SafeLog::warning('page embed fill failed', $e);

            return [[], true];
        }
    }
}
