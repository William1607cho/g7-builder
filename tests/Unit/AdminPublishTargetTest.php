<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;

/**
 * Publish flow on the admin screen: after a successful publish the bundle list is fetched again
 * (so its published badge is current), and the confirm dialog names the page that will be published.
 */
function g7b_pub_layout(): array
{
    return (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
}

/** @return array<string, mixed>|null */
function g7b_pub_modal(array $layout, string $id): ?array
{
    foreach ($layout['modals'] ?? [] as $m) {
        if (($m['id'] ?? null) === $id) {
            return $m;
        }
    }

    return null;
}

/** @return array<string, mixed>|null the confirm button's apiCall action */
function g7b_pub_call(array $modal): ?array
{
    $found = null;
    $walk = static function (array $node) use (&$walk, &$found, $modal): void {
        if (($node['props']['data-testid'] ?? null) === ($modal['id'] ?? '').'-confirm') {
            $found = $node['actions'][0] ?? null;

            return;
        }
        foreach ($node['children'] ?? [] as $child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
    };
    foreach ($modal['children'] ?? [] as $child) {
        $walk($child);
    }

    return $found;
}

/** @return list<string> data source ids refetched on success */
function g7b_pub_refetched(?array $call): array
{
    $ids = [];
    foreach ($call['onSuccess'][0]['actions'] ?? [] as $a) {
        if (($a['handler'] ?? null) === 'refetchDataSource') {
            $ids[] = (string) ($a['params']['dataSourceId'] ?? '');
        }
    }

    return $ids;
}

/** @return list<string> problems with the publish flow (empty = good) */
function g7b_pub_problems(array $layout): array
{
    $problems = [];
    $modal = g7b_pub_modal($layout, 'gbuilder_publish_modal');
    if ($modal === null) {
        return ['no publish modal'];
    }
    $call = g7b_pub_call($modal);
    if ($call === null) {
        return ['no confirm call'];
    }
    if (($call['target'] ?? null) !== AdminLayoutGenerator::API.'/publish') {
        $problems[] = 'publish target changed';
    }
    if (($call['params']['method'] ?? null) !== 'POST') {
        $problems[] = 'publish method changed';
    }
    if (! in_array('bundles', g7b_pub_refetched($call), true)) {
        $problems[] = 'bundle list not refetched';
    }
    foreach (['pageDraft', 'pageHistory'] as $id) {
        if (! in_array($id, g7b_pub_refetched($call), true)) {
            $problems[] = "{$id} not refetched";
        }
    }
    // 0.8.0: the confirm sentence names the template ("‘<name>’ 템플릿을 발행합니다…"); the server list gives home its name
    $json = (string) json_encode($modal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (substr_count($json, '"text":"$t:g7-builder.admin.modal.publish_named|name={{'.AdminLayoutGenerator::NAME.'}}"') !== 1) {
        $problems[] = 'publish target not shown';
    }

    return $problems;
}

T::case('admin publish — bundle list is refetched and the dialog names the target', function (): void {
    T::same([], g7b_pub_problems(g7b_pub_layout()), 'no problems');
});

T::case('admin publish — the request goes to the shape-checked address key (home when absent or malformed)', function (): void {
    $call = g7b_pub_call(g7b_pub_modal(g7b_pub_layout(), 'gbuilder_publish_modal') ?? []);
    T::same('/api/plugins/g7-builder/admin/pages/{{'.AdminLayoutGenerator::KEY.'}}/publish', $call['target'] ?? null, 'publish URL = checked key');
    T::same(['pageDraft', 'pageHistory', 'bundles'], g7b_pub_refetched($call), 'refetch order: draft, history, bundles');
});

T::case('admin publish — other confirm dialogs (preset also refreshes the list status)', function (): void {
    $layout = g7b_pub_layout();
    // 0.8.0 step 2: discard and restore change the draft, so the list status pills are refreshed too
    $want = ['gbuilder_discard_modal' => ['pageDraft', 'pageHistory', 'bundles'], 'gbuilder_restore_modal' => ['pageDraft', 'pageHistory', 'bundles'], 'gbuilder_preset_modal' => ['pageDraft', 'pageHistory', 'bundles']];
    foreach ($want as $id => $sources) {
        $m = g7b_pub_modal($layout, $id);
        T::true($m !== null, "{$id} exists");
        T::same($sources, g7b_pub_refetched(g7b_pub_call($m ?? [])), "{$id} refetches");
        $json = (string) json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        T::same(0, substr_count($json, '-target"'), "{$id} has no target line");
    }
});

T::case('admin publish — mutation copies are caught', function (): void {
    $base = g7b_pub_layout();
    $idx = null;
    foreach ($base['modals'] as $i => $m) {
        if ($m['id'] === 'gbuilder_publish_modal') {
            $idx = $i;
        }
    }
    T::true($idx !== null, 'publish modal index');

    // 1) drop the bundles refetch
    $m1 = $base;
    $json = json_encode($m1['modals'][$idx]);
    $m1['modals'][$idx] = json_decode(str_replace('{"handler":"refetchDataSource","params":{"dataSourceId":"bundles"}}', '{"handler":"toast","params":{"type":"info","message":"x"}}', (string) $json), true);
    T::true(in_array('bundle list not refetched', g7b_pub_problems($m1), true), 'missing refetch caught');

    // 2) unnamed confirm sentence
    $m2 = $base;
    $m2['modals'][$idx] = json_decode(str_replace('modal.publish_named|', 'modal.publish_confirm|', (string) json_encode($m2['modals'][$idx], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), true);
    T::true(in_array('publish target not shown', g7b_pub_problems($m2), true), 'missing target caught');

    // 3) publish always to home
    $m3 = $base;
    $m3['modals'][$idx] = json_decode(str_replace('{{'.AdminLayoutGenerator::KEY.'}}/publish', 'home/publish', (string) json_encode($m3['modals'][$idx], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), true);
    T::true(in_array('publish target changed', g7b_pub_problems($m3), true), 'fixed home target caught');
});
