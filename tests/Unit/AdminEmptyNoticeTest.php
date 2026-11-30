<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;

/*
 * The "no configuration yet" notice follows the sections being edited
 * (local edits, else the loaded draft, else the published config), not whether a saved row exists.
 */

const G7B_EMPTY_SECTIONS = '(_local.sections ?? pageDraft?.data?.config?.sections ?? [])';
const G7B_EMPTY_COND = '{{('.G7B_EMPTY_SECTIONS.'?.length ?? 0) === 0}}';

/** @return list<array<string, mixed>> nodes whose text is the given translation key */
function g7b_empty_nodes(array $node, string $text): array
{
    $out = [];
    if (($node['text'] ?? null) === $text) {
        $out[] = $node;
    }
    foreach ($node['children'] ?? [] as $child) {
        if (is_array($child)) {
            array_push($out, ...g7b_empty_nodes($child, $text));
        }
    }

    return $out;
}

/** @return list<string> problems with the notice condition */
function g7b_empty_problems(array $layout): array
{
    $root = $layout['slots']['content'][0] ?? [];
    $nodes = g7b_empty_nodes($root, '$t:g7-builder.admin.source.empty');
    if (count($nodes) !== 1) {
        return ['notice count '.count($nodes)];
    }
    $problems = [];
    if (($nodes[0]['if'] ?? null) !== G7B_EMPTY_COND) {
        $problems[] = 'notice condition: '.json_encode($nodes[0]['if'] ?? null);
    }
    // 0.8.0 step 2: "same as published" is the status pill in the edit header, not a source line
    foreach (['draft', 'published'] as $source) {
        if (count(g7b_empty_nodes($root, '$t:g7-builder.admin.source.'.$source)) !== 1) {
            $problems[] = "source line {$source} missing";
        }
    }

    return $problems;
}

/**
 * Model of the condition for plain PHP values (null = key missing). Mirrors G7B_EMPTY_COND.
 *
 * @param  mixed  $local  `_local.sections` (null when not edited)
 * @param  mixed  $loaded  `pageDraft.data.config.sections`
 */
function g7b_empty_model(mixed $local, mixed $loaded): bool
{
    $s = $local ?? $loaded ?? [];
    $len = is_array($s) ? count($s) : (is_string($s) ? strlen($s) : 0);

    return $len === 0;
}

T::case('empty notice — shown only when the edited sections are zero', function (): void {
    T::same([], g7b_empty_problems((new AdminLayoutGenerator(BlockRegistry::defaults()))->build()), 'no problems');
});

T::case('empty notice — state table (draft only / published only / both / none, home and bundle)', function (): void {
    $one = [['id' => 's1']];
    // [what, local edits, loaded sections, expect notice]
    $rows = [
        ['draft only, saved sections', null, $one, false],
        ['published only, published sections', null, $one, false],
        ['both, draft sections', null, $one, false],
        ['none (loaded empty)', null, [], true],
        ['none, sections added locally', $one, [], false],
        ['draft with zero sections', null, [], true],
        ['local edits removed every section', [], $one, true],
        ['sections key missing', null, null, true],
        ['sections null in both', null, null, true],
    ];
    foreach ($rows as [$what, $local, $loaded, $expect]) {
        T::same($expect, g7b_empty_model($local, $loaded), $what);
    }
});

T::case('empty notice — mutation copies are caught', function (): void {
    $base = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $json = (string) json_encode($base, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $mutants = [
        'old source rule' => [G7B_EMPTY_COND, "{{(pageDraft?.data?.source ?? 'empty') === 'empty'}}"],
        'ignores local edits' => [G7B_EMPTY_COND, '{{(pageDraft?.data?.config?.sections?.length ?? 0) === 0}}'],
        'always shown' => [G7B_EMPTY_COND, '{{true}}'],
    ];
    foreach ($mutants as $what => [$from, $to]) {
        $copy = str_replace($from, $to, $json, $count);
        T::same(1, $count, "{$what}: mutation point found");
        T::true(g7b_empty_problems(json_decode($copy, true)) !== [], "{$what}: caught");
    }
});
