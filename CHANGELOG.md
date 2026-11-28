# Changelog

## [0.7.0] - Unreleased (2a)

Groundwork for placing builder blocks inside regular pages. Bundles are not placed into page bodies yet — that comes in the next step of 0.7.0.

### Added
- Block bundles: page keys `embed-<name>` next to `home`. A name is 1–32 lowercase letters and digits joined by single hyphens (no leading, trailing or double hyphens); other forms are rejected, not rewritten. Up to 50 bundles. Each bundle has its own draft, published layout and history (latest 10).
- Admin screen: a "Block bundles" panel with the bundle list (home first, then bundles by name — display name, published state, last publish time), create (name and display name), delete (engine confirmation dialog), "Copy code" for the page code `[빌더페이지내용:<name>]`, and "Edit", which opens the bundle in the same editor. A note explains that restoring a page to an older version still shows the current published blocks.
- A bundle name cannot be changed after it is created. The display name (1–50 characters, no line breaks or control characters) can be changed and is escaped on output.
- Public data API `GET /api/plugins/g7-builder/pages/embed-<name>` returns the published layout only; `draft` and `preset` are ignored. An unknown name and a bundle without a published layout return the same empty response.
- Admin API `admin/bundles`: list, create, change display name, delete. Permission is the existing `g7-builder.pages.manage`.
- Artisan: `--page=embed-<name>` for `page-import` (creates the bundle when needed, `--label`), `page-export`, `page-publish` and `page-clear`. New `page-delete --page=embed-<name>` reports by default and deletes only with `--apply`. `import-home-widgets` stays home-only.

### Changed
- The search-bot home cache is cleared only when the home layout is published (publishing a bundle does not touch it).
- The publish confirmation text no longer mentions the home page.
- `composer.json` version now matches the plugin version.

## [0.6.3] - 2026-11-28 — First public release

First public release. Requires Gnuboard7 core 7.2.0 or later and the board module `sirsoft-board` 1.1.2 or later.

### Added
- The home page body (`main_content` of the `home` layout) is drawn from a published section / column / block layout (JSON). Only the published layout is shown to visitors and search bots.
- 12 block types: text, recent posts, popular posts (week / month / year tabs), news ticker, gallery, webzine recent posts, HTML (cleaned by the core HTML sanitiser), hero, buttons, image (by address), feature grid and spacer / divider.
- Admin screen (menu "Builder"): add, remove and reorder sections and blocks, section settings, draft save, publish, discard, and restore from the history into the draft. The previous published layouts are kept in the history (latest 10).
- One admin permission, `g7-builder.pages.manage`, for editing, publishing and draft preview (granted to the `admin` role by default).
- Four presets — community, magazine, landing and portfolio. Preview any of them with `/?preset=<id>` (bot responses are noindexed). Applying a preset to the draft first backs up the current layout (latest 5 preset backups).
- Draft preview `/?draft=1` for users with the builder permission; everyone else gets the published layout.
- Search-bot pages are always filled for a guest audience.
- Artisan command `g7-builder:import-home-widgets` converts the stored g7-home-widgets home sections into a builder layout. The default run writes nothing and prints a report; `--apply` writes the draft only, after a "Backup before import".
- Artisan commands `g7-builder:page-import`, `page-export`, `page-publish` and `page-clear`.
- 61 Font Awesome Free 6.4.0 Solid icons bundled (CC BY 4.0, see `resources/icons/NOTICE.md`); icons need no network requests.
- Builder API responses are sent with `Cache-Control: private, no-store` and `Vary: Authorization`.

### Known limitations
- Images are set by address (site path or `https://`); there is no image upload.
- The header and footer are not edited by the builder.
- Search-bot HTML carries the content only (titles and text) — no `style` or layout values such as column counts or background colours.
- Secret posts are shown with a lock and their title only; the news ticker leaves them out.

## Earlier versions
- 0.1.0–0.6.2: pre-release development builds (not published).
