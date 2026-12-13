<?php

require_once __DIR__.'/../stubs/FrameworkStubs.php';
require_once __DIR__.'/../stubs/HttpStubs.php';
require_once __DIR__.'/../stubs/HookListenerInterface.php';
require_once __DIR__.'/../stubs/PageMediaStub.php';

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Plugins\G7\Builder\Embed\BodySplitter;
use Plugins\G7\Builder\Embed\CodeGuard;
use Plugins\G7\Builder\Listeners\TemplateCodeGuardListener;

/*
 * Page save filters: a template code that is new in a page body is saved only for someone with the builder permission.
 * Codes already in the body are kept; nobody signed in (console) is not refused.
 */

/** A signed-in person: holds the builder permission or not (null: hasPermission throws) */
function g7b_guard_user(?bool $builder): object
{
    return new class($builder)
    {
        public function __construct(private readonly ?bool $builder) {}

        public function hasPermission(string $id, mixed $type): bool
        {
            if ($this->builder === null) {
                throw new RuntimeException('permission lookup failed');
            }

            return $this->builder && $id === 'g7-builder.pages.manage';
        }
    };
}

/** Runs a filter call and returns the refused field message, or null when the save goes through */
function g7b_guard_run(Closure $call): ?string
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors()['content'][0] ?? '';
    }

    return null;
}

T::case('code guard: names of template codes in a body (both spellings, locales, JSON string, valid names only)', function (): void {
    T::same(['a', 'b-2'], CodeGuard::names('<p>[빌더페이지내용:b-2]</p><p>[g7-builder:a]</p>[빌더페이지내용:a]'), 'both spellings, sorted, once');
    T::same(['k', 'm'], CodeGuard::names(['ko' => '<p>[빌더페이지내용:k]</p>', 'en' => '<p>[g7-builder:m]</p>']), 'array of locales');
    T::same(['k'], CodeGuard::names(json_encode(['ko' => '<p>[빌더페이지내용:k]</p>'])), 'JSON string with escaped letters');
    T::same(['k'], CodeGuard::names('  '.json_encode(['ko' => '<p>[빌더페이지내용:k]</p>'])), 'JSON string with leading blanks');
    T::same([], CodeGuard::names('<p>[빌더페이지내용:Bad_Name]</p>[빌더페이지내용:]'), 'invalid names are not template names');
    T::same([], CodeGuard::names(null), 'no body');
    T::same(['x'], CodeGuard::added('<p>[빌더페이지내용:a]</p>', '<p>[빌더페이지내용:a]</p><p>[g7-builder:x]</p>'), 'added: only the new name');
    T::same([], CodeGuard::added('<p>[빌더페이지내용:a]</p>', '<p>text</p><p>[g7-builder:a]</p>'), 'the same name in the other spelling is not new');
});

T::case('code guard: the body is read as a page shows it', function (): void {
    T::same(['name'], CodeGuard::names('<p>[g7-builder:n&#97;me]</p>'), 'a character reference inside the name');
    T::same(['name'], CodeGuard::names('<p>&#91;g7-builder:name&#93;</p>'), 'character references for the brackets');
    T::same(['name'], CodeGuard::names('<p>&amp;#91;빌더페이지내용:name]</p>'), 'a reference written twice over');
    T::same(['name'], CodeGuard::names('<p>[g7-builder:na<!-- x -->me]</p>'), 'a comment splitting the name');
    T::same(['name'], CodeGuard::names('<p>[g7-builder:na<span></span>me]</p>'), 'an empty element splitting the name');
    T::same(['name'], CodeGuard::names(json_encode(['ko' => '<p>[g7-builder:n&#x61;me]</p>'])), 'inside a JSON string of locales');
    T::same(['name'], CodeGuard::refused('<p>text</p>', '<p>[g7-builder:na<!-- -->me]</p>', false), 'refused like a plain code');
    T::same([], CodeGuard::refused('<p>[g7-builder:name]</p>', '<p>[g7-builder:n&#97;me]</p>', false), 'the same name already in the body is not new');
    T::same([], CodeGuard::names('<p>1 &lt; 2 [not a code]</p>'), 'ordinary text and references: nothing');
    T::same(['name'], CodeGuard::names('<p>[g7-builder:n&#97me]</p>'), 'a decimal reference without its semicolon');
    T::same(['name'], CodeGuard::names('<p>&#x5Bg7-builder:name&#x5D</p>'), 'hex references without semicolons');
    T::same(['name'], CodeGuard::names('<p>&#91g7-builder:name&#93</p>'), 'decimal brackets without semicolons');
});

T::case('code guard: a broken byte, a long comment or a short comment form hides no code', function (): void {
    T::same(['name'], CodeGuard::names("<p>\xFF</p><p>[g7-builder:name]</p>"), 'a byte that is not UTF-8 elsewhere in the body');
    T::same(['name'], CodeGuard::names("<p>\xFF</p><p>[빌더페이지내용:name]</p>"), 'the main spelling next to such a byte');
    T::same(['name'], CodeGuard::names("<p>\xFF</p><p>[g7-builder:n&#97;me]</p>"), 'a character reference next to such a byte');
    T::same(['name'], CodeGuard::names("{\"ko\":\"\xFF<p>[\\ube4c\\ub354\\ud398\\uc774\\uc9c0\\ub0b4\\uc6a9:name]</p>\"}"), 'escaped letters in a JSON string with such a byte');
    T::same(['name'], CodeGuard::refused('<p>text</p>', "<p>\xFF</p><p>[g7-builder:name]</p>", false), 'refused like a plain code');
    T::same([], CodeGuard::names("<p>\xFF [not a code]</p>"), 'the byte alone is no code');
    T::same(['name'], CodeGuard::names('<!--'.str_repeat('a-', 1500000).'--><p>[g7-builder:n&#97;me]</p>'), 'after a comment of 3 MB');
    T::same(['name'], CodeGuard::names('<!--><p>[g7-builder:n&#97;me]</p>'), 'after an empty comment in its short form');
    T::same(['name'], CodeGuard::names('<!-- x --!><p>[g7-builder:n&#97;me]</p>'), 'after a comment closed with `--!>`');
    T::same(['name'], CodeGuard::names('<p>[g7-builder:na<!-- a > b - c --->me]</p>'), 'a comment with `>` and dashes splitting the name');
    T::same(['name'], CodeGuard::names('<p>1 < 2 [g7-builder:n&#97;me]'), 'after a `<` that nothing closes');
    T::same([], CodeGuard::names('<p>1 < 2 <!-- [g7-builder:n&#97;me]'), 'a comment left open: what is in it is not read');
});

T::case('code guard: an unfinished code in front hides no code', function (): void {
    T::same(['name'], CodeGuard::names('<p>[g7-builder:</p><p>[g7-builder:name]</p>'), 'an unfinished code in the paragraph before');
    T::same(['name'], CodeGuard::names('<p>[빌더페이지내용:</p><p>[빌더페이지내용:name]</p>'), 'the same in the main spelling');
    T::same(['name'], CodeGuard::names('[g7-builder:[g7-builder:name]'), 'right in front of the code');
    T::same(['name'], CodeGuard::names('<p>[g7-builder:</p><p>[g7-builder:n&#97;me]</p>'), 'a code spelled through a reference');
    T::same(['name'], CodeGuard::refused('<p>text</p>', '<p>[g7-builder:</p><p>[g7-builder:name]</p>', false), 'refused like a plain code');
    T::same([], CodeGuard::names('<p>[g7-builder:</p><p>text</p>[g7-builder:'.str_repeat('a', 33).']'), 'unfinished or too long: no code');
});

T::case('code guard: tags are read as HTML reads them too', function (): void {
    T::same(['name'], CodeGuard::names('<p>[g7-builder:na<i title=">"></i>me]</p>'), 'a tag with `>` inside an attribute value');
    T::same(['name'], CodeGuard::names("<p>[g7-builder:na<i title = '>'></i>me]</p>"), 'single quotes, blanks around `=`');
    T::same(['name'], CodeGuard::names('<p>[g7-builder:na<i a"b></i>me]</p>'), 'a quote that starts no value');
    T::same(['name'], CodeGuard::names('<p>[g7-builder:na<i title=">"></i><i a"b></i>me]</p>'), 'both in one code');
    T::same(['name'], CodeGuard::names('<p>1 <b [g7-builder:n&#97;me]'), 'a tag left open in front of the code');
    T::same(['name', 'nazme'], CodeGuard::names('<p>[g7-builder:na<script>z</script>me]</p>'), 'an element whose content is not page text: seen without it and with it');
    T::same(['name'], CodeGuard::names('<p>[g7-builder:na<SCRIPT a=">">z</Script >me]</p>'), 'the same in capitals, with a value and a blank');
    T::same(['name'], CodeGuard::names('<p>1 < 2 [g7-builder:n&#97;me]</p>'), 'a `<` that starts no tag, before the code');
    T::same([], CodeGuard::names('<p title="a > b">1 < 2</p><script>x</script>'), 'no code in it');
});

T::case('code guard: every code the splitter takes is seen', function (): void {
    $code = '<p>[g7-builder:name]</p>';
    $before = ['', '<p>[g7-builder:</p>', '<p>[빌더페이지내용:</p>', '<p>[g7-builder:'.str_repeat('a', 40).'</p>', "<p>\xFF</p>", '<!-- [g7-builder: -->', '<p title=">[g7-builder:">x</p>',
        '<script>[g7-builder:</script>', '<p>[g7-builder:Bad]</p>', '<p>1 < 2</p>', '<div><p>[g7-builder:</p></div>'];
    foreach ($before as $i => $x) {
        foreach ([$code, '<p><br>[빌더페이지내용:name]&nbsp;</p>'] as $y) {
            T::same(['name'], array_values(array_unique(array_column(BodySplitter::split($x.$y) ?? [], 'name'))), "splitter takes the code (body {$i})");
            T::true(in_array('name', CodeGuard::names($x.$y), true), "the guard sees it (body {$i})");
        }
    }
});

T::case('code guard: who is refused', function (): void {
    $old = '<p>[빌더페이지내용:a]</p>';
    $new = '<p>[빌더페이지내용:a]</p><p>[빌더페이지내용:b]</p>';
    T::same(['b'], CodeGuard::refused($old, $new, false), 'no builder permission: the new code is refused');
    T::same([], CodeGuard::refused($old, $new, true), 'builder permission: saved');
    T::same([], CodeGuard::refused($old, $new, null), 'nobody signed in (console): saved');
    T::same([], CodeGuard::refused($old, '<p>edited</p>'.$old, false), 'no builder permission, existing codes only: saved');
    T::same([], CodeGuard::refused($old, '<p>no code</p>', false), 'no builder permission, code taken out: saved');
});

T::case('code guard: who is refused (more cases)', function (): void {
    $said = '<p>Write [g7-builder:name] like this</p>';
    $drawn = '<p>[g7-builder:name]</p>';
    T::same(['name'], CodeGuard::refused($said, $drawn, false), 'case 1');
    T::same(['name'], CodeGuard::refused(['ko' => $said], ['ko' => $drawn], false), 'case 2 (locale)');
    T::same(['name'], CodeGuard::refused(json_encode(['ko' => $said]), json_encode(['ko' => $drawn]), false), 'case 3 (JSON string of locales)');
    T::same([], CodeGuard::refused(['ko' => $drawn, 'en' => $said], ['ko' => $drawn, 'en' => $drawn], false), 'case 4 (several locales)');
    T::same(['name'], CodeGuard::refused('<div>'.$drawn, '<div></div>'.$drawn, false), 'case 5');
    T::same([], CodeGuard::refused($said, $drawn, true), 'builder permission: saved');
    T::same([], CodeGuard::refused($said, $drawn, null), 'nobody signed in (console): saved');
    T::same([], CodeGuard::refused($drawn, '<p>edited</p>'.$drawn, false), 'case 6: saved');
    T::same([], CodeGuard::refused($drawn, $said, false), 'case 7: saved');
    T::same(['name'], CodeGuard::refused($drawn, $drawn, false, 'text', 'html'), 'case 8');
    T::same([], CodeGuard::refused($drawn, $drawn, false, 'html', 'text'), 'case 9: saved');
    T::same([], CodeGuard::refused($drawn, $drawn, false, 'text', 'text'), 'case 10: saved');
    T::same([], CodeGuard::refused($said, $drawn, false, 'html', 'text'), 'case 11: saved');
});

T::case('save filters: refused or passed through (more cases)', function (): void {
    $l = new TemplateCodeGuardListener;
    $text = (object) ['content' => ['ko' => '<p>[g7-builder:name]</p>'], 'content_mode' => 'text'];
    $html = (object) ['content' => ['ko' => '<p>[g7-builder:name]</p>'], 'content_mode' => 'html'];
    $said = (object) ['content' => ['ko' => '<p>Write [g7-builder:name] like this</p>']];

    Auth::$user = g7b_guard_user(false);
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onUpdate(['content_mode' => 'html'], $text)), 'case 1: refused');
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onUpdate(['content_mode' => null], $text)), 'case 2: refused');
    T::same(['content_mode' => 'text'], $l->onUpdate(['content_mode' => 'text'], $html), 'case 3: the data unchanged');
    T::same(['content_mode' => 'html'], $l->onUpdate(['content_mode' => 'html'], $html), 'case 4: the data unchanged');
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onUpdate(['content' => ['ko' => '<p>[g7-builder:name]</p>']], $said)), 'case 5: refused');
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onCreate(['content' => '<p>[g7-builder:name]</p>', 'content_mode' => 'text'])), 'case 6 (create): refused');

    Auth::$user = g7b_guard_user(true);
    T::same(['content_mode' => 'html'], $l->onUpdate(['content_mode' => 'html'], $text), 'builder manager: saved');

    Auth::$user = null;
    T::same(['content_mode' => 'html'], $l->onUpdate(['content_mode' => 'html'], $text), 'nobody signed in (console): saved');
});

T::case('save filters: refused or passed through (more cases, 2)', function (): void {
    $l = new TemplateCodeGuardListener;
    $said = (object) ['content' => ['ko' => '<p>Write [g7-builder:name] like this</p>']];
    $media = '"/api/modules/sirsoft-page/pages/content-media/abcdefghijkl?q=-->"';
    $body = '<!--'.$media.'<div>--><p>[g7-builder:name]</p>';
    $stored = (new \Modules\Sirsoft\Page\Services\PageContentMediaService)->normalizeContent($body);
    T::same([], CodeGuard::drawn($body), 'case 1');
    T::same(['name'], CodeGuard::drawn($stored), 'case 2');
    T::same(['name'], CodeGuard::refused($said->content, $body, false, 'html', 'html', $stored), 'case 3');
    T::same([], CodeGuard::refused($said->content, $body, false, 'html', 'html'), 'case 4');

    Auth::$user = g7b_guard_user(false);
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onUpdate(['content' => ['ko' => $body]], $said)), 'case 5: refused');
    $plain = ['content' => ['ko' => '<p><img src="/api/modules/sirsoft-page/pages/content-media/abcdefghijkl?q=1"></p>'.'<p>Write [g7-builder:name] like this</p>']];
    T::same($plain, $l->onUpdate($plain, $said), 'case 6: the data unchanged');

    Auth::$user = g7b_guard_user(true);
    T::same(['content' => ['ko' => $body]], $l->onUpdate(['content' => ['ko' => $body]], $said), 'builder manager: saved');
    Auth::$user = null;
});

T::case('save filters: refused with a field message, passed through otherwise (create and update)', function (): void {
    $l = new TemplateCodeGuardListener;
    $page = (object) ['content' => ['ko' => '<p>[빌더페이지내용:a]</p>']];
    $add = ['content' => ['ko' => '<p>[빌더페이지내용:a]</p><p>[빌더페이지내용:secret]</p>'], 'title' => 't'];

    Auth::$user = g7b_guard_user(false);
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onUpdate($add, $page)), 'update: a page editor adding a code is refused');
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onCreate(['content' => '<p>[g7-builder:secret]</p>'])), 'create: a page editor putting a code in is refused');
    $keep = ['content' => ['ko' => '<p>new text</p><p>[빌더페이지내용:a]</p>']];
    T::same($keep, $l->onUpdate($keep, $page), 'update keeping the existing code: the data unchanged');
    T::same(['published' => true], $l->onUpdate(['published' => true], $page), 'update without a body: the data unchanged');
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onUpdate($keep, null)), 'unreadable page before: every code counts as new (safe side)');

    Auth::$user = g7b_guard_user(true);
    T::same($add, $l->onUpdate($add, $page), 'builder manager: saved as it is');
    T::same(null, g7b_guard_run(fn () => $l->onCreate(['content' => '<p>[g7-builder:secret]</p>'])), 'builder manager: create saved');

    Auth::$user = g7b_guard_user(null);
    T::same('g7-builder::messages.embed_code_needs_builder', g7b_guard_run(fn () => $l->onUpdate($add, $page)), 'permission lookup fails: refused (safe side)');

    Auth::$user = null;
    T::same($add, $l->onUpdate($add, $page), 'nobody signed in (console): saved');
});

T::case('save filters: subscribed to both page module filters and listed in plugin.php', function (): void {
    $hooks = TemplateCodeGuardListener::getSubscribedHooks();
    T::same(['sirsoft-page.page.filter_create_data', 'sirsoft-page.page.filter_update_data'], array_keys($hooks), 'both filters');
    T::same(['filter', 'filter'], array_column($hooks, 'type'), 'filter type (runs before the save, in the request)');
    T::same(['onCreate', 'onUpdate'], array_column($hooks, 'method'), 'methods');
    $plugin = (string) file_get_contents(dirname(__DIR__, 2).'/plugin.php');
    T::same(1, substr_count($plugin, "'Plugins\\\\G7\\\\Builder\\\\Listeners\\\\TemplateCodeGuardListener'"), 'listener in getHookListeners');
});
