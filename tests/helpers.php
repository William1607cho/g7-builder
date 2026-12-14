<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;

/*
 * The core HTML cleaner (App\Seo\HtmlSanitizer) — loaded only when mounted read-only into the test container as
 * /core/HtmlSanitizer.php. Without it the HTML cleaning tests are skipped (the skip count is printed — never counted as
 * passes).
 */
const G7B_CORE_SANITIZER = '/core/HtmlSanitizer.php';

if (is_file(G7B_CORE_SANITIZER)) {
    require_once __DIR__.'/stubs/CoreSeoStubs.php';
    require_once G7B_CORE_SANITIZER;
}

/*
 * The core bot page expression evaluator (App\Seo\ExpressionEvaluator) — loaded only when /core/ExpressionEvaluator.php
 * and PipeRegistry.php in the same folder are mounted read-only. Without them the overlay expression tests are skipped
 * (the skip is printed — never counted as a pass).
 */
const G7B_CORE_EVALUATOR = '/core/ExpressionEvaluator.php';

if (is_file(G7B_CORE_EVALUATOR) && is_file(dirname(G7B_CORE_EVALUATOR).'/PipeRegistry.php')) {
    require_once __DIR__.'/stubs/SeoEvaluatorStubs.php';
    require_once dirname(G7B_CORE_EVALUATOR).'/PipeRegistry.php';
    require_once G7B_CORE_EVALUATOR;
}

/**
 * Cleans a layout holding a single block and returns that block (shared by the block tests).
 *
 * @param  array<string, mixed>  $block
 * @return array<string, mixed>
 */
function g7b_one_block(array $block): array
{
    $doc = ['_meta' => ['version' => 1], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [$block]]]]]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($r->ok, '정제 성공');

    return $r->config['sections'][0]['columns'][0]['blocks'][0] ?? [];
}

/**
 * A block form node's condition as the admin generator writes it: the given condition plus "this block is open" — only
 * one block card is open at a time, the forms of the others are not drawn. Written out letter for letter here (not read
 * from the generator), so a change of the added part shows in the tests.
 */
function g7b_open_if(string $if): string
{
    return '{{('.substr($if, 2, -2).") && (_local.gbOpen ?? '') === blk.id}}";
}

/**
 * The built CSS has its whitespace taken out — CSS text is compared without any whitespace (source and build
 * alike), so a rule written over several lines in `resources/css/main.css` is found in `dist/css/plugin.css` too.
 */
function g7b_css_has(string $css, string $needle): bool
{
    return str_contains((string) preg_replace('/\s+/', '', $css), (string) preg_replace('/\s+/', '', $needle));
}

/**
 * The built script has comments, indentation and blank lines taken out (scripts/JsMinify.php) — a piece of
 * `resources/js/main.js` is looked for as it is, or as that pass leaves it.
 */
function g7b_js_has(string $js, string $needle): bool
{
    require_once dirname(__DIR__).'/scripts/JsMinify.php';

    return str_contains($js, $needle) || str_contains($js, \G7BuilderDev\JsMinify::strip($needle));
}

/** Where a piece of the script is (as it is, or as the build leaves it) — false when it is not there */
function g7b_js_pos(string $js, string $needle): int|false
{
    require_once dirname(__DIR__).'/scripts/JsMinify.php';
    $at = strpos($js, $needle);

    return $at !== false ? $at : strpos($js, \G7BuilderDev\JsMinify::strip($needle));
}

/**
 * First picture tests:sanitised and built screen data of sections given as [settings, [blocks]] pairs.
 *
 * @param  list<array{0: array<string, mixed>, 1: list<array<string, mixed>>}>  $sections
 * @return array<string, mixed>
 */
function g7b_lead_view(array $sections, int $columns = 1): array
{
    $doc = ['_meta' => ['version' => 2], 'sections' => []];
    foreach ($sections as $i => [$settings, $blocks]) {
        $cols = [];
        foreach (array_chunk($blocks, max(1, (int) ceil(count($blocks) / $columns))) as $c => $chunk) {
            $cols[] = ['id' => "s{$i}c{$c}", 'blocks' => array_map(static fn (array $b, int $n): array => ['id' => "s{$i}c{$c}b{$n}"] + $b, $chunk, array_keys($chunk))];
        }
        $doc['sections'][] = ['id' => "s{$i}", 'settings' => $settings + ['padding' => 'md', 'width' => 'content', 'background' => '', 'hide_mobile' => false], 'columns' => $cols];
    }
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($r->ok, 'test layout sanitises');

    return (new \Plugins\G7\Builder\View\PageViewBuilder(BlockRegistry::defaults()))->build($r->config, 1);
}

/**
 * The block views of built screen data, in order.
 *
 * @param  array<string, mixed>  $view
 * @return list<array<string, mixed>>
 */
function g7b_lead_blocks(array $view): array
{
    $out = [];
    foreach ($view['sections'] as $s) {
        foreach ($s['cols'] as $c) {
            foreach ($c['blocks'] as $b) {
                $out[] = $b;
            }
        }
    }

    return $out;
}

/**
 * A request stand-in whose matched route has the given name (null: a route without a name) — for the response
 * header listener checks of icon and image files.
 */
function g7b_fake_route_request(?string $route): object
{
    return new class ($route)
    {
        public function __construct(private ?string $n) {}

        public function route(): object
        {
            return new class ($this->n)
            {
                public function __construct(private ?string $n) {}

                public function getName(): ?string
                {
                    return $this->n;
                }
            };
        }
    };
}

/** A response stand-in with only a status code */
function g7b_fake_status_response(int $status): object
{
    return new class ($status)
    {
        public function __construct(private int $s) {}

        public function getStatusCode(): int
        {
            return $this->s;
        }
    };
}
