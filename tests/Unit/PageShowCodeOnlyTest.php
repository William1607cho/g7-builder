<?php

use Plugins\G7\Builder\Embed\CodeGuard;
use Plugins\G7\Builder\Listeners\PageShowCacheListener;

/*
 * A general page change clears the bot page cache (`page/show`) only when the body held a template code before
 * or holds one now. A version restore does not pass the body from before, so it always clears (safe side).
 * Recorder helpers g7b_seo_rec / g7b_seo_done / G7bSeoRecorder come from files read before this one.
 */

T::case('page change without any template code: the bot page cache is left alone', function (): void {
    $rec = new G7bSeoRecorder;
    g7b_seo_rec($rec);
    $l = new PageShowCacheListener;
    $plain = (object) ['content' => ['ko' => '<p>plain text</p>', 'en' => '<p>plain</p>']];
    $l->onPageChanged($plain, ['content' => ['ko' => '<p>plain text</p>']]);                     // after_create
    $l->onPageChanged($plain, ['title' => ['ko' => 't']], ['content' => ['ko' => '<p>old</p>']]); // after_update
    $l->onPageChanged($plain);                                                                      // after_delete
    $l->onPageChanged($plain, true);                                                                // after_publish
    T::same([], $rec->calls, 'no clear for pages without codes');
    g7b_seo_done();
});

T::case('a template code before or after the page change clears the bot page cache once', function (): void {
    $rec = new G7bSeoRecorder;
    g7b_seo_rec($rec);
    $l = new PageShowCacheListener;
    $plain = (object) ['content' => ['ko' => '<p>plain</p>']];
    $coded = (object) ['content' => ['ko' => '<p>[빌더페이지내용:probe]</p>']];
    $l->onPageChanged($plain, [], ['content' => ['ko' => '<p>[g7-builder:probe]</p>']]);
    T::same(1, count($rec->calls), 'code taken out (snapshot had it)');
    $l->onPageChanged($coded, [], ['content' => ['ko' => '<p>plain</p>']]);
    T::same(2, count($rec->calls), 'code put in (page has it)');
    $l->onPageChanged((object) ['content' => '{"ko":"<p>[빌더페이지내용:a]</p>"}']);
    T::same(3, count($rec->calls), 'content as a JSON string with escaped letters');
    $l->onPageChanged($plain, ['content' => ['en' => '[g7-builder:x]']]);
    T::same(4, count($rec->calls), 'code in the saved data only');
    $escaped = (string) json_encode(['ko' => '<p>[빌더페이지내용:a]</p>']);
    T::same(false, str_contains($escaped, '빌더'), 'sample: the letters are escaped');
    $l->onPageChanged((object) ['content' => " \n".$escaped]);
    T::same(5, count($rec->calls), 'a JSON string after blanks, letters escaped');
    g7b_seo_done();
});

T::case('page version restore and unreadable pages clear (safe side)', function (): void {
    $rec = new G7bSeoRecorder;
    g7b_seo_rec($rec);
    $l = new PageShowCacheListener;
    $hooks = PageShowCacheListener::getSubscribedHooks();
    $l->{$hooks['sirsoft-page.page.after_restore']['method']}((object) ['content' => ['ko' => '<p>plain</p>']], (object) []);
    T::same(1, count($rec->calls), 'restore: always');
    $l->onPageChanged(new stdClass);
    T::same(2, count($rec->calls), 'no content readable: clear');
    T::same(['z'], CodeGuard::names([['a' => '[g7-builder:z]']]), 'nested arrays are read');
    T::same([], CodeGuard::names(['<p>g7-builder</p>', null, 3]), 'the word alone is not a code');
    g7b_seo_done();
});
