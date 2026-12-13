<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Embed\PageLinker;
use Throwable;

/**
 * Linking a template to general pages: put its code into the page body or take it out. Linking puts the code into
 * every locale that has a body; a page with no body in any locale gets the code paragraph alone in every locale with a
 * title. A code that is already there is never put in a second time ({@see PageLinker::state()}).
 *
 * - The builder permission is checked by the admin route; this class checks the page side: the page module is
 *   there, the page exists, the caller may edit it (core permission and scope), it is an HTML page.
 * - Every locale is checked before anything is written; one locale that would not be recognised (or, on unlink,
 *   whose code changed shape) stops the whole save. Writes go through the core page service only.
 * - Home has no code (it is drawn on the home screen); only `embed-` templates link.
 */
final class PageLinks
{
    /** Pages read per query when walking all pages */
    public const BATCH = 200;

    /** Safety stop when walking all pages (`truncated` is reported past it) */
    public const MAX_PAGES = 5000;

    /** Saved versions read per linked page, at most, to tell when it was linked (an older link counts as before them) */
    public const VERSIONS = 50;

    /** Versions read per query; reading stops at the version where the code was not in the body yet */
    public const VERSION_BATCH = 10;

    /** A link whose time is not known (no history, or the history does not agree with the body): after every known time */
    private const UNKNOWN = PHP_INT_MAX;

    /** For how many pages the saved versions are read to make one list (the rest count as "time not known") */
    public const HISTORY_PAGES = 24;

    /** Of one template, for how many of its pages (the first ones in list order) the saved versions are read */
    public const TEMPLATE_PAGES = 4;

    public function __construct(private readonly PageGateway $pages) {}

    /**
     * Pages for the link screens with the template codes in their bodies — only the pages the caller could link
     * (edit right and an HTML page), so titles and addresses of other pages are not handed out.
     * `first`: the templates this page was the first to be linked to ({@see markFirst}).
     *
     * `unrecognized`: the templates whose code text is in the body on a line not shown as the template.
     *
     * @return array{available: bool, truncated: bool, pages: list<array{id: int, slug: string, title: string, linkable: bool, can_update: bool, codes: list<string>, first: list<string>, unrecognized: list<string>}>}
     */
    public function overview(): array
    {
        if (! $this->pages->available()) {
            return ['available' => false, 'truncated' => false, 'pages' => []];
        }

        $out = [];
        $truncated = false;
        foreach ($this->walk($truncated) as $p) {
            if (self::refusal($p) !== null) {
                continue;
            }
            $codes = [];
            $unrecognized = [];
            foreach (self::bodies($p['content']) as $html) {
                foreach (PageLinker::names($html) ?? [] as $name) {
                    $codes[$name] = true;
                }
                foreach (PageLinker::unrecognizedNames($html) as $name) {
                    $unrecognized[$name] = true;
                }
            }
            $out[] = [
                'id' => $p['id'],
                'slug' => $p['slug'],
                'title' => $p['title'],
                'linkable' => true,
                'can_update' => true,
                'codes' => array_map('strval', array_keys($codes)),
                'first' => [],
                // the code text of these templates is on a line not shown as the template (visitors see it as text)
                'unrecognized' => array_map('strval', array_keys($unrecognized)),
            ];
        }

        return ['available' => true, 'truncated' => $truncated, 'pages' => $this->markFirst($out)];
    }

    /**
     * Marks, per template, the page it was linked to first: that page gets the template name in `first`.
     * A link has no record of its own (it is the code in the page body), so the time is read from the page's saved
     * versions: when the code came into the body and stayed since. The earliest time wins, a link older than the
     * versions read comes before every known time and a link whose time is not known after them; equal ones fall
     * back to the lower page number. The history is read only for a template linked to two pages or more, and
     * for a limited number of pages ({@see TEMPLATE_PAGES} per template, {@see HISTORY_PAGES} per list); past
     * those the answer falls back to the lower page number.
     *
     * @param  list<array<string, mixed>>  $pages
     * @return list<array<string, mixed>>
     */
    private function markFirst(array $pages): array
    {
        $holders = [];
        foreach ($pages as $i => $p) {
            foreach ($p['codes'] as $name) {
                $holders[$name][] = $i;
            }
        }
        // a template linked to one page only needs no history: that page is the answer
        $many = [];
        foreach ($holders as $name => $at) {
            if (count($at) === 1) {
                $pages[$at[0]]['first'][] = (string) $name;

                continue;
            }
            $many[(string) $name] = $at;
        }

        // The history is read for a limited number of pages: per template its first few pages in list order, and
        // for the whole list a number of pages — templates on fewer pages are served first, so one template on very
        // many pages does not use up the share of the others. A link that is not read counts as one whose time is
        // not known.
        uasort($many, static fn (array $a, array $b): int => count($a) <=> count($b));
        $read = [];
        $ask = [];
        foreach ($many as $name => $at) {
            foreach ($at as $n => $i) {
                $ask[$i]['all'][] = $name;
                if ($n < self::TEMPLATE_PAGES && (isset($read[$i]) || count($read) < self::HISTORY_PAGES)) {
                    $read[$i] = true;
                    $ask[$i]['read'][] = $name;
                }
            }
        }
        ksort($ask);

        $best = [];
        foreach ($ask as $i => $names) {
            $p = $pages[$i];
            $since = array_fill_keys($names['all'], self::UNKNOWN);
            if (($names['read'] ?? []) !== []) {
                $since = $this->linkedSince((int) $p['id'], $names['read']) + $since;
            }
            foreach ($since as $name => $at) {
                $mine = [$at, (int) $p['id'], $i];
                if (! isset($best[$name]) || [$mine[0], $mine[1]] < [$best[$name][0], $best[$name][1]]) {
                    $best[$name] = $mine;
                }
            }
        }
        foreach ($best as $name => [, , $i]) {
            $pages[$i]['first'][] = (string) $name;
        }

        return $pages;
    }

    /**
     * Since when each of these codes has been in the page body without a break (Unix seconds; 0 = before the
     * versions that were read; {@see UNKNOWN} = no history, or the newest version does not hold the code).
     *
     * @param  list<string>  $names
     * @return array<string, int>
     */
    private function linkedSince(int $pageId, array $names): array
    {
        $since = array_fill_keys($names, self::UNKNOWN);
        $open = array_fill_keys($names, true);
        $read = 0;
        while ($open !== [] && $read < self::VERSIONS) {
            $want = min(self::VERSION_BATCH, self::VERSIONS - $read);
            $batch = $this->pages->versions($pageId, $want, $read);
            foreach ($batch as $version) {
                $read++;
                $has = self::codesIn($version['content'], array_keys($open));
                foreach (array_keys($open) as $name) {
                    if (! isset($has[$name])) {
                        // the code was not there in this older version: the link starts at the version after it
                        unset($open[$name]);
                    } else {
                        // the oldest version that holds the code gives the time; a version without a time gives none
                        $since[$name] = (int) $version['at'] > 0 ? (int) $version['at'] : self::UNKNOWN;
                    }
                }
                if ($open === []) {
                    break;
                }
            }
            if (count($batch) < $want) {
                break;
            }
        }
        if ($open !== [] && $read >= self::VERSIONS && $this->pages->versions($pageId, 1, $read) !== []) {
            // in every version that was read, and there are older ones: linked before all that were read.
            // (When the oldest one read is the page's first version, its time stands.)
            foreach (array_keys($open) as $name) {
                $since[$name] = 0;
            }
        }

        return $since;
    }

    /**
     * Which of these codes are in a saved body. The code text is looked for first (cheap), and the body is taken
     * apart only when it is there; a body that cannot be taken apart counts by the code text alone.
     *
     * @param  array<string, string>|string  $content
     * @param  list<int|string>  $names
     * @return array<int|string, true>
     */
    private static function codesIn(array|string $content, array $names): array
    {
        $has = [];
        foreach (self::bodies($content) as $html) {
            $raw = array_values(array_filter($names, static fn (int|string $n): bool => PageLinker::hasRawCode($html, (string) $n)));
            if ($raw === []) {
                continue;
            }
            foreach (PageLinker::names($html) ?? $raw as $name) {
                $has[$name] = true;
            }
        }

        return $has;
    }

    /**
     * @return array{ok: bool, error: string|null, version: int, skipped: list<string>, already?: bool}
     *   skipped: locales left alone (empty body, or already linked there). `already`: nothing to add — the code is
     *   already shown as the template in every locale that has a body (ok, nothing saved).
     *   error `code_unrecognized`: the code text is in a body in a shape not shown as the template — nothing saved,
     *   the line is to be fixed in the page editor (a second code is never put in).
     */
    public function link(string $templateKey, int $pageId, string $where): array
    {
        $name = PageKeys::name($templateKey);
        [$page, $error] = $this->editable($name, $pageId);
        if ($page === null) {
            return self::fail($error);
        }

        [$bodies, $asArray] = self::targets($page);
        $locales = self::locales($page);
        // looked at in every locale first: one locale with the code in another shape stops the whole link
        foreach ($bodies as $html) {
            if (PageLinker::state($html, (string) $name) === PageLinker::STATE_UNRECOGNIZED) {
                return self::fail('code_unrecognized');
            }
        }

        $new = [];
        $skipped = [];
        $already = false;
        $changed = false;
        // a page with no body in any locale: each locale it has (a title in it) gets the code paragraph alone. A page with
        // text in some locale leaves its empty locales as they are (the page module may show another locale's text there)
        $emptyPage = array_filter($bodies, static fn (string $h): bool => trim($h) !== '') === [];
        foreach ($bodies as $lang => $html) {
            if ($emptyPage && $asArray && in_array((string) $lang, $locales, true)) {
                $new[$lang] = PageLinker::paragraph((string) $name);
                $changed = true;

                continue;
            }
            $linked = PageLinker::state($html, (string) $name) === PageLinker::STATE_LINKED;
            if (trim($html) === '' || $linked) {
                $skipped[] = (string) $lang;
                $new[$lang] = $html;
                $already = $already || $linked;

                continue;
            }
            $out = PageLinker::insert($html, (string) $name, $where);
            if ($out === null) {
                return self::fail('unrecognized');
            }
            $new[$lang] = $out;
            $changed = true;
        }

        if (! $changed) {
            return $already ? ['ok' => true, 'error' => null, 'version' => 0, 'skipped' => $skipped, 'already' => true] : self::fail('no_body');
        }

        return $this->save($page, $new, $skipped, $asArray);
    }

    /**
     * The bodies a link looks at, and whether the saved body is a locale object. When no locale has a body, every
     * locale with a title is looked at as an empty body (a page with no body at all gets one per such locale). An old
     * one-string body with text stays one string.
     *
     * @param  array<string, mixed>  $page
     * @return array{0: array<string, string>, 1: bool}
     */
    private static function targets(array $page): array
    {
        $content = $page['content'];
        $locales = self::locales($page);
        if (is_array($content)) {
            $bodies = self::bodies($content);
            if (array_filter($bodies, static fn (string $h): bool => trim($h) !== '') === []) {
                foreach ($locales as $lang) {
                    $bodies[$lang] ??= '';
                }
            }

            return [$bodies, true];
        }
        if (trim((string) $content) === '' && $locales !== []) {
            return [array_fill_keys($locales, ''), true];
        }

        return [['_' => (string) $content], false];
    }

    /**
     * The page's locales: the ones its title is written in.
     *
     * @param  array<string, mixed>  $page
     * @return list<string>
     */
    private static function locales(array $page): array
    {
        $locales = is_array($page['locales'] ?? null) ? $page['locales'] : [];

        return array_values(array_filter(array_map('strval', $locales), static fn (string $l): bool => $l !== '' && $l !== '_'));
    }

    /**
     * @return array{ok: bool, error: string|null, version: int, skipped: list<string>}
     *   error `code_changed`: the code text is in the body but its shape changed — nothing removed
     */
    public function unlink(string $templateKey, int $pageId): array
    {
        $name = PageKeys::name($templateKey);
        // the same rule as linking: edit right, HTML page
        [$page, $error] = $this->editable($name, $pageId);
        if ($page === null) {
            return self::fail($error);
        }

        $new = [];
        $skipped = [];
        $changed = false;
        foreach (self::bodies($page['content']) as $lang => $html) {
            $r = PageLinker::remove($html, (string) $name);
            if ($r['status'] === 'changed') {
                return self::fail('code_changed');
            }
            if ($r['status'] === 'not_linked') {
                $skipped[] = (string) $lang;
                $new[$lang] = $html;

                continue;
            }
            $new[$lang] = (string) $r['html'];
            $changed = true;
        }

        return $changed ? $this->save($page, $new, $skipped, is_array($page['content'])) : self::fail('not_linked');
    }

    /**
     * Template delete with "remove the codes too": unlink every page whose body has this template's code
     * (recognised or not). Pages that could not be unlinked are returned by title; the caller deletes the template
     * first, and leftover code shows nothing on the visitor page. Every page is read (in batches) up to MAX_PAGES; when
     * reading them fails on the way, the rest counts as not done (`truncated`) — the template is deleted already.
     *
     * @return array{removed: int, failed: list<array{id: int, title: string, error: string}>, module_missing: bool, truncated: bool}
     */
    public function unlinkAll(string $templateKey): array
    {
        $name = PageKeys::name($templateKey);
        if ($name === null) {
            return ['removed' => 0, 'failed' => [], 'module_missing' => false, 'truncated' => false];
        }
        if (! $this->pages->available()) {
            return ['removed' => 0, 'failed' => [], 'module_missing' => true, 'truncated' => false];
        }

        $removed = 0;
        $failed = [];
        $truncated = false;
        try {
            foreach ($this->walk($truncated) as $p) {
                $has = false;
                foreach (self::bodies($p['content']) as $html) {
                    $has = $has || PageLinker::hasRawCode($html, $name);
                }
                if (! $has) {
                    continue;
                }
                $r = $this->unlink($templateKey, $p['id']);
                if ($r['ok']) {
                    $removed++;
                } else {
                    $failed[] = ['id' => $p['id'], 'title' => $p['title'], 'error' => (string) $r['error']];
                }
            }
        } catch (Throwable $e) {
            SafeLog::error('page unlink failed', $e);
            $truncated = true;
        }

        return ['removed' => $removed, 'failed' => $failed, 'module_missing' => false, 'truncated' => $truncated];
    }

    /**
     * All pages in id order, BATCH at a time; stops after MAX_PAGES and sets `$truncated` when more were left.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function walk(bool &$truncated): \Generator
    {
        $truncated = false;
        $after = 0;
        $seen = 0;
        while (true) {
            $before = $after;
            $batch = $this->pages->pages(self::BATCH, $after);
            foreach ($batch as $p) {
                if ($seen >= self::MAX_PAGES) {
                    $truncated = true;

                    return;
                }
                $seen++;
                $after = max($after, (int) $p['id']);
                yield $p;
            }
            // a short batch is the end; ids that do not move forward would loop forever
            if (count($batch) < self::BATCH || $after <= $before) {
                return;
            }
        }
    }

    /**
     * The page to link or unlink when it exists and may be changed here ({@see target()}, then {@see refusal()}).
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function editable(?string $name, int $pageId): array
    {
        [$page, $error] = $this->target($name, $pageId);
        if ($page === null) {
            return [null, $error];
        }
        $error = self::refusal($page);

        return $error === null ? [$page, null] : [null, $error];
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function target(?string $name, int $pageId): array
    {
        if ($name === null) {
            return [null, 'home_not_linkable'];
        }
        if (! $this->pages->available()) {
            return [null, 'page_module_missing'];
        }
        $page = $this->pages->find($pageId);

        return $page === null ? [null, 'page_not_found'] : [$page, null];
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  array<string, string>  $new
     * @param  list<string>  $skipped
     * @param  bool  $asArray  the body is saved as a locale object (an old one-string body stays one string)
     * @return array{ok: bool, error: string|null, version: int, skipped: list<string>}
     */
    private function save(array $page, array $new, array $skipped, bool $asArray): array
    {
        // only the changed locales are replaced; other values (empty, null) stay exactly as stored
        $stored = is_array($page['content']) ? $page['content'] : [];
        $content = $asArray ? array_replace($stored, array_diff_key($new, array_flip($skipped))) : (string) ($new['_'] ?? '');

        try {
            $version = $this->pages->saveContent((int) $page['id'], $content);
        } catch (Throwable $e) {
            SafeLog::warning('page link save failed', $e);

            return self::fail('save_failed');
        }

        return ['ok' => true, 'error' => null, 'version' => $version, 'skipped' => $skipped];
    }

    /** Why this page cannot be linked (null = it can) — no edit right, or a text page */
    private static function refusal(array $page): ?string
    {
        if (! $page['can_update']) {
            return 'forbidden';
        }

        return $page['mode'] === 'html' ? null : 'text_page';
    }

    /**
     * @param  array<string, string>|string  $content
     * @return array<string, string>
     */
    private static function bodies(array|string $content): array
    {
        if (! is_array($content)) {
            return ['_' => $content];
        }

        $out = [];
        foreach ($content as $lang => $html) {
            $out[(string) $lang] = is_string($html) ? $html : '';
        }

        return $out;
    }

    /** @return array{ok: bool, error: string|null, version: int, skipped: list<string>} */
    private static function fail(?string $error): array
    {
        return ['ok' => false, 'error' => $error ?? 'failed', 'version' => 0, 'skipped' => []];
    }
}
