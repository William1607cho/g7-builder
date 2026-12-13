<?php

namespace Plugins\G7\Builder\Support;

/**
 * The core page module as the template linking sees it ({@see CorePageGateway}; a fake in unit tests).
 *
 * Page shape: `id` (int), `slug`, `title` (current locale), `locales` (the locales the title is written in), `mode`
 * (`html` | `text`), `content` (locale => HTML, or one string for old rows), `can_update` (the caller may edit this
 * page: core permission and scope).
 */
interface PageGateway
{
    /** The page module is installed and active */
    public function available(): bool;

    /**
     * Pages for the link screens, id order: at most `$limit` pages with an id above `$afterId` (callers page through).
     *
     * @return list<array{id: int, slug: string, title: string, locales: list<string>, mode: string, content: array<string, string>|string, can_update: bool}>
     */
    public function pages(int $limit, int $afterId = 0): array;

    /**
     * @return array{id: int, slug: string, title: string, locales: list<string>, mode: string, content: array<string, string>|string, can_update: bool}|null
     */
    public function find(int $id): ?array;

    /**
     * Saved versions of a page body, newest first, at most `$limit` after skipping `$offset`: `at` is when that
     * version was saved (Unix seconds, 0 when unknown). Read only — used to tell which page a template was linked
     * to first. It hands out old bodies and checks no right itself: call it only for a page the caller may edit.
     *
     * @return list<array{at: int, content: array<string, string>|string}>
     */
    public function versions(int $id, int $limit, int $offset = 0): array;

    /**
     * Saves only the body through the core page service (version history, hooks, SEO cache clearing as a core save).
     *
     * @param  array<string, string>|string  $content
     * @return int the page's new version number
     */
    public function saveContent(int $id, array|string $content): int;
}
