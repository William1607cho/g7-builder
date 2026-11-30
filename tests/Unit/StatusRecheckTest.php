<?php

use Plugins\G7\Builder\Store\PageStore;

/*
 * Status pill with a base revision (helpers from StatusLightTest): the same revision and the same stored string →
 * same, no sanitizing; another revision → not the same, no sanitizing; the same revision but another stored string
 * (sanitizer change, key order) → sanitize both and compare, like old drafts.
 */

function g7b_sr_draft(PageStore $store, int $revision, string $config): void
{
    foreach (G7bDb::$tables['builder_pages'] as $i => $r) {
        if ($r['status'] === 'draft') {
            unset(G7bDb::$tables['builder_pages'][$i]);
        }
    }
    G7bDb::insert('builder_pages', ['page_key' => 'embed-a', 'status' => 'draft', 'schema_version' => 1, 'revision' => $revision, 'config' => $config, 'updated_by' => 1, 'updated_at' => 'x', 'created_at' => 'x']);
}

T::case('판 같고 저장 문자열이 다를 때만 정제 비교 — 정제 뒤 같으면 같음, 다르면 다름', function (): void {
    [$store, $e] = g7b_sl_kit();
    $store->publish('embed-a', g7b_sl_cfg('같은'), 1, 1);
    $rev = (int) ($store->find('embed-a', 'published')['revision'] ?? 0);
    g7b_sr_draft($store, $rev, json_encode(g7b_sl_cfg('같은'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    T::same(false, g7b_sl_pending($e), '판 같음·문자열 다름·정제 뒤 같음 → 같음');
    g7b_sr_draft($store, $rev, json_encode(g7b_sl_cfg('다른'), JSON_UNESCAPED_UNICODE));
    T::same(true, g7b_sl_pending($e), '판 같음·정제 뒤도 다름 → 초안 있음');
    g7b_sr_draft($store, $rev + 1, json_encode(g7b_sl_cfg('같은'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    T::same(true, g7b_sl_pending($e), '판 다름 → 정제 없이 초안 있음');
});
