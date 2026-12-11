<?php

use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * Template keys on the public data API: the published layout only for the builder permission,
 * everyone else gets the empty view (the same as an unknown name). Pages still carry templates
 * through the page response (PageEmbedder uses view(), unchanged).
 * Helpers g7b_embed_env / g7b_embed_doc / g7b_embed_body come from EmbedPublicTest.php (loaded first).
 */

T::case('public data API — template key: builder permission gets the published layout, others the empty view', function (): void {
    [$embeds, $editor, $bundles, $pub] = g7b_embed_env();
    $bundles->create('embed-a', 'A', 1);
    $editor->saveDraft('embed-a', g7b_embed_doc('published text'), 1);
    $editor->publish('embed-a', 1);
    $empty = g7b_embed_body(PageViewBuilder::empty());
    T::same($empty, g7b_embed_body($embeds->publicView('embed-a', false)), 'no permission: empty view');
    T::same($empty, g7b_embed_body($embeds->publicView('embed-nope', false)), 'unknown name: the same empty view');
    T::same($pub->view('embed-a'), $embeds->publicView('embed-a', true), 'builder permission: the published layout');
    T::same($empty, g7b_embed_body($embeds->publicView('embed-nope', true)), 'builder permission, unknown name: empty view');
    T::same($empty, g7b_embed_body($embeds->publicView('home', true)), 'not a template key: empty view');
    T::same('published text', $embeds->view('embed-a')['sections'][0]['cols'][0]['blocks'][0]['title'] ?? null, 'page path (view) unchanged');
});

T::case('public data API — the controller template branch goes through publicView with the permission check', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/PageController.php');
    $start = strpos($src, 'if ($page !== PageKeys::HOME) {');
    $end = strpos($src, '$choice = PreviewGate::decide(');
    T::true($start !== false && $end !== false && $start < $end, 'template branch before the preview decision');
    $branch = substr($src, (int) $start, (int) $end - (int) $start);
    T::true(str_contains($branch, '$this->embeds->publicView($page, BuilderPermission::heldBy($request->user()))'), 'publicView with the builder permission');
    T::same(0, substr_count($branch, '$this->embeds->view('), 'no direct view() in the public branch');
});

T::case('page path keeps the published template for everyone (PageEmbedder uses view)', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Embed/PageEmbedder.php');
    T::same(1, substr_count($src, '$this->embeds->view($key'), 'PageEmbedder reads view()');
    T::same(0, substr_count($src, 'publicView('), 'PageEmbedder does not use publicView');
});
