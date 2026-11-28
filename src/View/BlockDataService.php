<?php

namespace Plugins\G7\Builder\View;

use Closure;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Data\Blocks\BlockData;
use Plugins\G7\Builder\Data\BoardScope;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Data\ThumbnailVariants;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\DataBlock;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * 화면 뼈대({@see PageViewBuilder}) 의 데이터 블록에 요청별 데이터를 채운다(1c).
 *
 * 사람 화면(공개 API)과 봇 화면(컨텍스트 필터)이 같은 이 메서드를 부른다.
 *
 * - 1d-1: 누구 기준인지({@see Audience})를 인자로 받는다. 사람 화면은 호출자 기준, 봇 화면은 비회원 기준이다
 *   (요청에 로그인 세션이 실려 있어도 — 봇 결과는 사용자와 무관한 공용 캐시에 담긴다). 요청의 인증 상태는 바꾸지 않는다.
 * - 열람 가능 게시판은 요청마다 코어가 정한다(문맥 기준). 블록마다 게시판 선택({@see BoardScope})을 적용한다.
 * - 웹진 애드온이 없으면 웹진 블록은 같은 칸 값(제목·아이콘·게시판·개수)으로 최근 게시물을 그린다(`type` 이 `recent` 가 되고
 *   `fallback_from: webzine` 이 붙는다).
 * - 갤러리·웹진 썸네일은 모든 블록을 모아 image-delivery 계약을 한 번만 부른다(캐시 뒤).
 * - 정렬·자르기는 여기서 끝낸다(봇 화면이 그대로 그린다).
 * - 실패해도 화면 전체를 깨뜨리지 않는다 — 그 블록만 빈 목록으로 두고, `_data`(입력)는 언제나 지운다.
 */
final class BlockDataService
{
    /** @var Closure(string): BlockData */
    private Closure $resolve;

    /** 1e-2(4-4 #5): 마지막 {@see fill()} 에서 예외로 빈 블록이 된 것이 있었는가 */
    private bool $blocksFailed = false;

    /**
     * 데이터 제공자는 블록 선언의 `dataClass()` 로 찾는다(블록 등록부 한 곳 — 새 블록은 파일 하나 + 등록 한 줄).
     *
     * @param  (Closure(string): BlockData)|null  $resolve  제공자 클래스 → 객체(기본은 컨테이너)
     */
    public function __construct(
        private readonly BlockRegistry $blocks,
        private readonly BoardSource $source,
        private readonly ExtensionContract $contracts,
        private readonly BlockDataCache $cache,
        ?Closure $resolve = null,
    ) {
        $this->resolve = $resolve ?? static fn (string $class): BlockData => app($class);
    }

    /**
     * @param  array<string, mixed>  $view  화면 뼈대
     * @param  Audience  $audience  누구 기준인가 — 사람 화면 {@see Audience::caller()}, 봇 화면 {@see Audience::guest()}
     * @param  string  $preset  공개 미리보기 프리셋 캐시 칸(1d-2 — `<id>@<내용 해시>`, 없으면 `-`)
     * @return array<string, mixed>
     */
    public function fill(array $view, string $pageKey, int $revision, bool $draft, Audience $audience, string $preset = BlockDataCache::NO_PRESET): array
    {
        $this->blocksFailed = false;

        if (empty($view['has_sections']) || ! is_array($view['sections'] ?? null)) {
            return self::strip($view);
        }

        // 1d-2(4-1): 문맥도 캐시에 알린다 — 로그인 + 비회원 기준(봇 경로)이면 비회원 요청이 만든 캐시만 읽고 쓰지 않는다.
        $this->cache->scope($pageKey, $revision, $draft, $preset, $audience);
        $scope = null;
        $filled = [];

        foreach ($view['sections'] as $s => $section) {
            foreach ($section['cols'] ?? [] as $c => $col) {
                foreach ($col['blocks'] ?? [] as $b => $block) {
                    if (! is_array($block['_data'] ?? null)) {
                        continue;
                    }

                    try {
                        $scope ??= $this->boardScope($audience);
                        $block = $this->fillBlock($block, $scope, $audience);
                    } catch (Throwable $e) {
                        SafeLog::warning('block data failed', $e, ['type' => (string) ($block['type'] ?? '')]);
                        $block = self::emptyBlock($block);
                        $this->blocksFailed = true;
                    }

                    unset($block['_data']);
                    $view['sections'][$s]['cols'][$c]['blocks'][$b] = $block;
                    $filled["{$s}.{$c}.{$b}"] = $block;
                }
            }
        }

        return $this->applyThumbnails($view, $filled);
    }

    /** 마지막 {@see fill()} 에서 블록 채우기가 예외로 끝나 빈 블록으로 그린 것이 있었는가(1e-2, 봇 리스너가 SEO 캐시 표시에 쓴다) */
    public function blocksFailed(): bool
    {
        return $this->blocksFailed;
    }

    /**
     * 열람 가능 게시판(문맥 기준, 요청마다 코어) — 캐시에도 알린다(1d-3: 로그인 사용자 권한 범위 지문의 입력).
     */
    private function boardScope(Audience $audience): BoardScope
    {
        $readable = $this->source->readableBoards($audience);
        $this->cache->readable($readable);

        return new BoardScope($readable);
    }

    /**
     * 실패 경로·빈 화면용 — 모든 블록에서 `_data` 를 지운다.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    public static function strip(array $view): array
    {
        foreach ($view['sections'] ?? [] as $s => $section) {
            foreach ($section['cols'] ?? [] as $c => $col) {
                foreach ($col['blocks'] ?? [] as $b => $block) {
                    if (is_array($block) && array_key_exists('_data', $block)) {
                        unset($view['sections'][$s]['cols'][$c]['blocks'][$b]['_data']);
                    }
                }
            }
        }

        return $view;
    }

    /**
     * 실제로 그릴 종류 — 웹진은 애드온이 없으면 최근 게시물. 순수 함수.
     */
    public static function effectiveType(string $type, bool $webzineAvailable): string
    {
        return $type === 'webzine' && ! $webzineAvailable ? 'recent' : $type;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function fillBlock(array $block, BoardScope $scope, Audience $audience): array
    {
        $type = (string) ($block['type'] ?? '');
        $effective = self::effectiveType($type, $type === 'webzine' ? $this->contracts->webzineAvailable() : true);
        $declared = $this->blocks->has($effective) ? $this->blocks->get($effective) : null;

        if (! $declared instanceof DataBlock) {
            return self::emptyBlock($block);
        }

        if ($effective !== $type) {
            $block['type'] = $effective;
            $block['fallback_from'] = $type;
        }

        $provider = ($this->resolve)($declared->dataClass());
        $input = $block['_data'];
        $boards = $provider->usesBoards() ? $scope->resolve(is_array($input['boards'] ?? null) ? $input['boards'] : []) : [];

        return self::labels($block, $effective) + $provider->data($input, $boards, $audience);
    }

    /**
     * 제목(비면 종류 기본 제목)·빈 목록 문구.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function labels(array $block, string $type): array
    {
        if (($block['title'] ?? '') === '') {
            $block['title'] = (string) __('g7-builder::messages.blocks.titles.'.$type);
        }

        $block['empty_text'] = (string) __('g7-builder::messages.blocks.empty.'.$type);

        return $block;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function emptyBlock(array $block): array
    {
        unset($block['_data']);

        return $block + ['items' => [], 'periods' => [], 'html' => '', 'empty_text' => ''];
    }

    /**
     * @param  array<string, mixed>  $view
     * @param  array<string, array<string, mixed>>  $filled  자리 => 채운 블록
     * @return array<string, mixed>
     */
    private function applyThumbnails(array $view, array $filled): array
    {
        $urls = ThumbnailVariants::urls($filled);

        if ($urls === []) {
            return $view;
        }

        try {
            $applied = ThumbnailVariants::apply($filled, $this->contracts->lookupThumbnails($urls));
        } catch (Throwable $e) {
            SafeLog::warning('thumbnail variants failed', $e);

            return $view;
        }

        foreach ($applied as $pos => $block) {
            [$s, $c, $b] = array_map('intval', explode('.', $pos));
            $view['sections'][$s]['cols'][$c]['blocks'][$b] = $block;
        }

        return $view;
    }
}
