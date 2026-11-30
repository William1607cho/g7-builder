<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Embed\PageLinker;
use Throwable;

/**
 * Linking a template to general pages: put its code into the page body (every non-empty locale) or take it out.
 *
 * - The builder permission is checked by the admin route; this class checks the page side: the page module is
 *   there, the page exists, the caller may edit it (core permission and scope), it is an HTML page.
 * - Every locale is checked before anything is written; one locale that would not be recognised (or, on unlink,
 *   whose code changed shape) stops the whole save. Writes go through the core page service only.
 * - Home has no code (it is drawn on the home screen); only `embed-` templates link.
 */
final class PageLinks
{
    /** Pages read for the link screens */
    public const LIST_LIMIT = 500;

    public function __construct(private readonly PageGateway $pages) {}

    /**
     * Pages for the link screens with the template codes in their bodies.
     *
     * @return array{available: bool, pages: list<array{id: int, slug: string, title: string, linkable: bool, reason: string|null, can_update: bool, codes: list<string>}>}
     */
    public function overview(): array
    {
        if (! $this->pages->available()) {
            return ['available' => false, 'pages' => []];
        }

        $out = [];
        foreach ($this->pages->pages(self::LIST_LIMIT) as $p) {
            $codes = [];
            foreach (self::bodies($p['content']) as $html) {
                foreach (PageLinker::names($html) ?? [] as $name) {
                    $codes[$name] = true;
                }
            }
            $reason = self::refusal($p);
            $out[] = [
                'id' => $p['id'],
                'slug' => $p['slug'],
                'title' => $p['title'],
                'linkable' => $reason === null,
                'reason' => $reason,
                'can_update' => $p['can_update'],
                'codes' => array_keys($codes),
            ];
        }

        return ['available' => true, 'pages' => $out];
    }

    /**
     * @return array{ok: bool, error: string|null, version: int, skipped: list<string>}
     *   skipped: locales left alone (empty body, or already linked there)
     */
    public function link(string $templateKey, int $pageId, string $where): array
    {
        $name = PageKeys::name($templateKey);
        [$page, $error] = $this->target($name, $pageId);
        if ($page === null) {
            return self::fail($error);
        }
        $error = self::refusal($page);
        if ($error !== null) {
            return self::fail($error);
        }

        $new = [];
        $skipped = [];
        $already = false;
        $changed = false;
        foreach (self::bodies($page['content']) as $lang => $html) {
            $linked = in_array($name, PageLinker::names($html) ?? [], true);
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
            return self::fail($already ? 'already_linked' : 'no_body');
        }

        return $this->save($page, $new, $skipped);
    }

    /**
     * @return array{ok: bool, error: string|null, version: int, skipped: list<string>}
     *   error `code_changed`: the code text is in the body but its shape changed — nothing removed
     */
    public function unlink(string $templateKey, int $pageId): array
    {
        $name = PageKeys::name($templateKey);
        [$page, $error] = $this->target($name, $pageId);
        if ($page === null) {
            return self::fail($error);
        }
        if (! $page['can_update']) {
            return self::fail('forbidden');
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

        return $changed ? $this->save($page, $new, $skipped) : self::fail('not_linked');
    }

    /**
     * Template delete with "remove the codes too": unlink every page whose body has this template's code
     * (recognised or not). Pages that could not be unlinked are returned by title — the template is deleted anyway
     * by the caller, and their leftover code shows nothing on the visitor page.
     *
     * @return array{removed: int, failed: list<array{id: int, title: string, error: string}>}
     */
    public function unlinkAll(string $templateKey): array
    {
        $name = PageKeys::name($templateKey);
        if ($name === null || ! $this->pages->available()) {
            return ['removed' => 0, 'failed' => []];
        }

        $removed = 0;
        $failed = [];
        foreach ($this->pages->pages(self::LIST_LIMIT) as $p) {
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

        return ['removed' => $removed, 'failed' => $failed];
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
     * @return array{ok: bool, error: string|null, version: int, skipped: list<string>}
     */
    private function save(array $page, array $new, array $skipped): array
    {
        // only the changed locales are replaced; other values (empty, null) stay exactly as stored
        $content = is_array($page['content']) ? array_replace($page['content'], array_diff_key($new, array_flip($skipped))) : (string) ($new['_'] ?? '');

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
