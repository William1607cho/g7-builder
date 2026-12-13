# Changelog

## [1.0.3] - 2026-12-13

A layout fix for ordinary pages that start with a template, on top of 1.0.2. No migration; stored layouts are unchanged.

Upgrade: requires core 7.2.0 or later. Back up the database and `storage/app/plugins/g7-builder/` first. From 1.0.1 or 1.0.2, run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` once (no route, listener, command or script bundle changed). From 1.0.0 or older, run it twice with the same zip, and the upgrade notes of the versions in between apply too. The first section's own top and bottom padding is still its section setting; to match the home page, give it the same padding as the home page's first section (for example `sm`).

### Fixed
- Linked pages: when the page title is hidden and the page starts with a template, the empty band above the template's first section is gone; the section now starts right under the site's top bar, the same as on the home page. Pages that start with text, and pages whose title shows, keep their spacing. Signed-in admins who see the page's edit button keep a small gap above the section for that button.

## [1.0.2] - 2026-12-13

Fixes to page linking ("Link" in a template's edit screen) on top of 1.0.1. No migration; stored layouts and visitor pages are unchanged.

Upgrade: requires core 7.2.0 or later. Back up the database and `storage/app/plugins/g7-builder/` first. From 1.0.1, run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` once (no route, listener, command or script bundle changed). From 1.0.0 or older, run it twice with the same zip, and the upgrade notes of the versions in between apply too. If "Link" in an earlier version put the template code into a page twice, the extra line keeps showing to visitors as text until it is fixed: in the page editor, delete the code line that has formatting on it or stands among other text or in a list, and keep the plain line that holds only the code. The edit screen's "Pages to link" card names such pages.

### Added
- Page linking: the edit screen's "Pages to link" card names the pages that hold this template's code in a shape that is not shown as the template (visitors see it as text), so the line can be fixed in the page editor.

### Changed
- Page linking: a page whose body is empty in every language can be linked now. The template code alone goes into each language the page has a title in; before, "Link" refused such a page. A page with text in some language leaves its empty languages as they are, as before.
- Admin API: `POST …/admin/pages/{key}/links` answers 200 with `already: true` (nothing saved) when the body already holds the code in the shape shown as the template (it was 409 before), and 409 `code_unrecognized` when the code is there in a shape not shown as the template. `GET …/admin/links` gives `unrecognized` for each page.

### Fixed
- Page linking: "Link" no longer adds the template code again when the page body already holds it. A code that is already shown as the template counts as linked (the page is shown as linked, nothing is saved). When the same code is in the body in a shape that is not shown as the template (formatting on the line, other text or a list around it, and the like), nothing is added and the notice says to make that line the code alone, or delete it, in the page editor. For the same reason a page whose text quotes the code as an example is not linked by the button either; put a paragraph holding only the code into it in the page editor.

## [1.0.1] - 2026-12-13

Fixes and tidying on top of 1.0.0. No migration; stored layouts and visitor pages are unchanged.

Upgrade: requires core 7.2.0 or later. Back up the database and `storage/app/plugins/g7-builder/` first. Run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` twice with the same zip (a changed listener and the changed admin script bundle are picked up on the second run). Upgrading from 0.11.0 or older: the same two runs, and the upgrade notes of 1.0.0 apply too.

### Security
- Security hardening for administrator features (affects 1.0.0). Updating to 1.0.1 is recommended.

### Fixed
- Admin editor: when an image or icon field gets a second file while the first one is still uploading (after the layout was read again), the file picked last is the one that stays, whichever upload ends first, and a refused first file no longer ends the progress mark of the second one or shows its error there.

### Changed
- Admin editor: the picture box of a slide is now made by the same code as the picture boxes of the image and banner blocks. It looks and works as before.
- Internal tidy-up. Stored layouts are read as before.

## [1.0.0] - 2026-12-11

First stable release. It adds no block: it makes the pages faster and steadier, tidies the admin forms and fixes what a full review of the code found. No migration; published layouts are read as they are.

Upgrade: requires core 7.2.0 or later. Back up the database and `storage/app/plugins/g7-builder/` first. Run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` twice with the same zip (a changed listener and a new command are picked up on the second run). If a page looks wrong after the update, publish its template (or the home) again. If code of your own reads the public page data API, check "Removed" below and the README (「일반 페이지 본문에 넣기」), which describes its answers. Upgrading directly from 0.10.0 or older: the same two runs, and every upgrade note since your version applies too. A site that still has g7-home-widgets home sections to move installs 0.11.0 first (see "Removed"). Screen data cached by 0.11.0 is not used after the update.

### Security
- Security hardening for administrator features (affects 0.7.0 to 0.11.0).

### Added
- `php artisan g7-builder:upload-orphans` finds leftover uploaded files: copies of an image whose 1280 copy is gone, images named by an older rule, index entries of the older shape (counted only), and images and icons no layout names. It writes nothing by default; `--apply` takes away the first three kinds, one group at a time with its usage checked again right before (a group a layout names, one that changed since the scan, or a copy group changed in the last 10 minutes — an upload may still be writing it — is left alone) and never touches anything outside the plugin's own storage folders. Unused whole images and icons stay a report — delete them in the admin "Uploaded files" screen.

### Removed
- The one-off artisan command `g7-builder:import-home-widgets` (moving g7-home-widgets 0.5.0 home sections into the builder) and its classes. A site that has not moved yet installs 0.11.0 first, runs the command there (`php artisan g7-builder:import-home-widgets`, see the 0.11.0 README), then updates. Layouts and history rows it made (including "before import" backups) are read as before.
- The preset field `thumbnail` and its four pictures: the cards draw a sketch of the layout instead. The admin API `GET …/admin/presets` no longer sends it.
- `slides[].n`, `slides[].pic.loading` and `slides[].pic.priority` in the slider's screen data (the public page data API, and `data.gbuilder_embed` in the answer for an ordinary page that holds a template): nothing read the first, and the other two repeated `slides[].loading` and `slides[].priority`, which stay. Only code of your own that reads these three is affected.

### Changed
- Putting a new template code into an ordinary page's body needs the builder permission (`g7-builder.pages.manage`); the page editor tells so at the body field. Editing a page that already holds a code works as before.
- Admin editor: every block with two or more dropdowns, switches or number fields of its own draws them as one settings table, like the social links block — field names on one line, the controls on the next, five a line on a wide form and three on a narrow one. A field of the table that is only used with another setting is dimmed instead of hidden, and its value is kept. The fields typed in as words come first, then the table, with the notes under it; while more than one note shows, each starts with its field's name. Field hints reach screen readers. The borders of the table's dropdowns and number fields have more contrast in dark mode. Stored layouts are unchanged.
- Admin editor: the spacer's old height steps are no longer put into a new block (its height is the one pixel number, 0–240), and stored blocks that have them are drawn as before. The note about the YouTube title stands under the title.
- Admin editor: the same thing has the same name everywhere (overlay strength, preset slots, uploaded files), and the messages while a file uploads say "file" for images too.
- Captions of a map and a video on a section with a background colour are white or black like the other blocks' letters (they were a gray that could be hard to read).
- An uploaded banner (hero) background no longer always loads at once: like every other uploaded picture it loads at once with high priority only when it is the page's first picture, and lazily otherwise (0.11.0: "a banner background always loads at once").
- The preset slot API answers (`slot_saved`, `slot_reset`, `slot_empty`) have server messages in Korean and English instead of the bare key.
- `composer.json` no longer carries its own `version` (it had fallen behind; the core reads the version from `plugin.json` only).

### Fixed
- Link and image addresses ending in certain Korean letters (for example `/page/최신`) were refused. Addresses are now trimmed by whole letters.
- New, changed and deleted posts reach the builder's post lists and the search-bot pages in the same request. On a site whose queue worker was off or slow they could keep showing the old list.
- Admin editor: loading another layout while an image uploads no longer puts that image into the new layout, and an upload that ends does not break off the next one. The "Change display name" box closes when another template is opened (it could rename the one before).
- A save that fails is logged and answered with a message instead of a bare error, and a save that worked is no longer reported as failed when only a cache could not be cleared.
- `g7-builder:page-import` empties references to uploaded icons this site does not have, as it does for images, and tells how many.
- A reinstall within the cache lifetime (24 hours) never shows a template or home layout the previous install had published: the screen data cache keys carry an install generation.
- A visit at the very moment of a publish no longer keeps the old layout in the cache for a day.
- Saving a draft no longer clears the cache of the published layout.
- The visitor script checks a YouTube start time against the same limit as the server (43,200 seconds).

### Performance
- Home no longer jumps when the builder sections arrive: until the home data answers, an empty box (`gbuilder-wait`, one screen high) holds the first screen, and the page footer is hidden while the box is there (at most 3 seconds). The footer used to be drawn under the empty main area first and then pushed down by the sections (layout shift 0.25 on a 1440 px screen). A home without published sections, or a failed request, keeps its footer in place too. Other home content placed after the builder (by the theme or another extension) is hidden the same way while the box is there, so it does not jump up when the box goes away either.
- Image slider: a slide's picture box is not drawn while the slide is off screen (CSS `content-visibility: auto`; the box keeps its size), so the pictures of slides out of view are not asked for until a move brings them into view. On the test page this cut the builder pictures loaded with the first screen from 431 KB to 118 KB (1440 px) and from 126 KB to 74 KB (390 px); right after each move the picture of the slide in view had loaded.
- The public stylesheet and script are smaller: comments (a short notice is kept), indentation and needless whitespace are taken out at build time, with the build tools the plugin already uses (no new package). The script keeps its line breaks. The same sources still give the same bytes.
- An ordinary page with several templates has at most one first picture: it stands in the first template that shows a picture to every visitor, and the pictures of the templates after it load lazily (each template had its own first picture).
- A first section hidden on phones no longer holds the page's first picture: its picture (or first slide) loads lazily like the others, so phones do not ask at once for a picture they never show. A later section still does not take that place.
- Board picture blocks take part in the first picture rule: when a gallery or a webzine is the first picture block of the first section, its first row (gallery 4 thumbnails, webzine 1) loads at once, the first one with high priority; no picture after it is taken as the first one.
- Pictures given by address follow the same rule: an image or a banner background by address loads at once with high priority only as the page's first picture, and lazily otherwise (the banner background had no `loading` attribute, so it always loaded at once; the image was always lazy). An image by address with "fit: original ratio" keeps a 16:9 box until it has loaded (CSS `aspect-ratio: auto 16/9`), then takes its own shape.
- An uploaded social icon has `width` and `height` matching its size (icon box 32, 40 or 48 px; icon next to a name 20, 24 or 32 px), so the row does not move while the icons load.
- `sizes` of an uploaded picture follows the section width tier more closely: in a body or wide section the page side gutters and the gaps between columns are taken off below the section's maximum width (for example `(min-width: 1280px) 596px, calc((100vw - 88px) / 2)` for two wide columns). A full-width picture stays `100vw` — it really is as wide as the window, so on a 1440 px screen the 2560 copy is still the one that is not stretched.
- A page with several templates looks up which of them exist in one query, and works out the boards the visitor may read once for the whole page instead of once per template.
- The public preset preview (`?preset=<id>`, and a slot number answered with its bundled default) keeps its screen data for 5 minutes under the preset file's content hash instead of reading, cleaning and drawing the file on every request. An overwritten slot (builder permission) is still drawn every time.
- Changing a general page clears the search-bot cache of general pages (`page/show`) only when the page body held a template code before the change or holds one after it (a version restore still always clears it). Sites that do not put templates into pages no longer lose that cache on every page edit.

## [0.11.0] - 2026-12-09

Image uploads for the image, banner and slider blocks, and three new blocks — YouTube, Google map and image slider. No migration; published layouts and visitor pages are unchanged (an image given by address is drawn as before).

Upgrade from 0.10.0: requires core 7.2.0 or later. Run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` twice with the same zip (new routes and rate limiters are picked up on the second run). If a page looks wrong after the update, publish its template again. Upgrading directly from 0.9.0 or older: the same two runs, and every upgrade note since your version applies too.

### Image uploads
- The image block, the banner (hero) background and every slide of the slider take an uploaded image as well as an address. In the admin form the image field is a preview box (press it to pick a file; the file is uploaded at once), the address field, "Pick an uploaded image" and, for an uploaded image, a 3 × 3 choice of where the phone square is cut. An uploaded image is used instead of the address; taking it off a block keeps the file.
- Taken: PNG, WebP and JPG up to 5 MB. The file name extension, the file's own header and the content type must agree. Refused before anything is decoded: SVG and every other format, moving images (APNG, animated WebP), anything after the end of the image, a side longer than 16,383 px, more than 40 million pixels for a JPEG that can be read at a reduced size, and more than 20 million pixels for a PNG, a WebP or a JPEG that has to be read whole (progressive and the like). A server with GD only takes up to 12 million pixels (6 million for a photo stored turned or mirrored), within PHP's memory limit.
- The original file is not kept. Each upload is stored as resized copies, encoded again (WebP when the server can write it, else the uploaded type; quality 82): a copy 1280 px wide (or the original width when smaller), a copy up to 2560 px wide when the original is wider than 1280 px, and nine 640 × 640 squares — one per cut place — when the short side of the largest stored copy is at least 640 px. Metadata is dropped and a picture stored on its side by a camera is stored upright. Uploading the same file again reuses the stored copies. A stored file's name is a random value, the size of the largest stored copy (the original's own size when the original is at most 2560 px wide) and the format; no value computed from the file's content (such as a hash) is in a name.
- Visitors get a `<picture>`: from 768 px of window width the browser picks the 1280 or 2560 copy by the width of the section and column; below that it gets the 640 square when the image has one, so such an image or banner background is 1:1 on phones (a banner still grows with taller content); a smaller picture is shown as on wide screens. Slides are always 1:1 on phones. The first picture of the first section, when it is an uploaded one, loads at once with high priority; other uploaded images load lazily (a banner background always loads at once). Width and height are always set, so the page does not jump. Search-bot pages get the 1280 copy as a plain image.
- Files are stored in the plugin's own storage area (`storage/app/plugins/g7-builder/images/`). Updating, deactivating or uninstalling the plugin keeps them; uninstalling with "delete data" removes them with the rest of the plugin storage. Nothing is ever deleted automatically — include this folder in your backups. Next to it, `storage/app/plugins/g7-builder/image-index/` remembers which upload each image was made from (empty files named `<content hash of the uploaded file>.<image name>.ref`; no route serves them); without it everything works, only the same file uploaded again is stored once more.
- Visitors get the files from `GET /api/plugins/g7-builder/images/<name>` (name shape fixed) with `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; sandbox` and a long public cache header (`immutable`, one year). A deleted image may stay in browser and edge caches until they expire.
- The header button "Uploaded icons" is now "Uploaded files", with two tabs — icons and images. The images tab lists every uploaded image with the size of its largest stored copy, the number and total size of its stored copies and where it is used. Images used by a published layout, a draft or a preset slot cannot be deleted (the button is dimmed with the reason); images used only by history entries need a confirmation. Restoring a history entry whose image is gone empties that reference (the address, if any, is used). Image addresses written inside an HTML block, and the address of a larger or square copy, or an address written with the site's domain, typed into an address field, are not counted as use.
- `g7-builder:page-import` empties references to uploaded images this site does not have (a file exported from another site) and tells how many; the address of that block or slide, if any, is used.
- New admin API (builder permission): `GET`, `POST /api/plugins/g7-builder/admin/images` (multipart field `image`, 30 per minute per user; the public image route allows 1200 per minute per IP) and `DELETE …/images/<name>` (`?confirm=history` for history-only images; when the storage could not delete every copy the answer is an error, and deleting again removes what was left).

### New blocks
- **YouTube** (`youtube`): a video, a short, a live stream or a playlist by its address (`youtube.com`, `youtu.be`, `youtube-nocookie.com` and their usual address shapes; anything else is refused). Shape 16:9, 4:3 or upright 9:16, start time in seconds, title (100) and caption (120). A 16:9 or 4:3 video is as wide as its section or column — in a full-width section it runs from edge to edge of the window, with square corners; the upright shape is at most 360 px wide and shorts are always upright. Height is "Fit the video" (default: the height that the shape gives at that width) or "Set a height" (160–1200 px, default 400, the same on every screen): when the box is flatter than the video the top and bottom of the picture are cut off (the player's control bar may be hidden), and when it is taller a black band is left above and below. The thumbnail follows the same box, so nothing moves when play is pressed. The upright shape and shorts have no height field. The page first shows only the video's thumbnail (from `i.ytimg.com`; a playlist has none) under a play button. The player frame (`www.youtube-nocookie.com/embed/…`) is made only when the visitor presses play. There is no autoplay setting. Search-bot pages get a plain link to the video with its thumbnail.
- **Google map** (`map`): paste the code Google Maps gives under "Share → Embed a map → Copy HTML". Only the map address is read from it and stored, rebuilt as `https://www.google.com/maps/embed?pb=…`; any other frame address or extra markup is refused, the code's other attributes (width, height, style and the like) are not kept, and a short link, a map page address or an API-key address shows how to get the right code instead. Height 200–800 px (default 400), corner radius, title (100) and caption (120). The map frame is on the page from the start (`loading="lazy"`). Search-bot pages get a plain link to the map.
- **Image slider** (`slider`): 1–12 slides, each an uploaded image or an address with alternative text, an optional link and an optional caption (title 60, text 120) below the picture or over it. Shape 16:9, 4:3, 1:1 or 21:9 on wide screens and always 1:1 on phones; fit cover or contain. Slides are a native scroll-snap row, so swiping works even without the slider's script; previous and next buttons, dots and the arrow keys are added by a small script. The buttons sit on the picture at the middle of its left and right edges (a white arrow on a translucent dark disc, 44 px to press) and the dots sit on the picture at the bottom centre; a caption over the picture keeps clear of both, and on phones a long one is cut to a few lines. The slides go round: next from the last slide moves on in the same direction to the first, and previous from the first shows the last — by button, key, swipe and auto-advance alike. A slider with one slide has no buttons or dots. Auto-advance is off by default (4, 6 or 8 seconds). There is no pause button, even with auto-advance on: it waits while the pointer is over the slider, while keyboard focus is inside and while the page is hidden, it ends once the visitor moves the slides by hand (button, dot, key, swipe, wheel or Esc), and it never runs for visitors who ask for reduced motion. The slides load lazily; the first one loads at once when the slider is the first picture of the first section. The place the visitor moved to is announced to screen readers.

### Requests to other sites
- The player and map frames are sandboxed: they may run scripts, keep their own origin and open links in a new window, and cannot move the page they sit in (the YouTube player may also present to another screen).
- Two of the new blocks make requests to other sites: a YouTube block (the thumbnail from `i.ytimg.com` when the block comes near the screen; the player from `www.youtube-nocookie.com` and what it loads only after play is pressed) and a Google map block (`www.google.com` and what it loads, when the map comes near the screen). Images, banner backgrounds and slider slides given by an address on another site are requested from that site (images and banners as before). Apart from these and from what an HTML block's own markup loads, the builder adds no request to other sites. If you use these blocks, check that your site's privacy policy covers embedded videos and maps from other sites.

### Admin screen
- The add-block grid has the three new blocks in the media group (image, image slider, YouTube, Google map).
- YouTube address and map code fields show what the builder read from them when the field is left: what will be shown, or the reason a value is refused. This is asked from the server (`POST /api/plugins/g7-builder/admin/media-check`, 120 per minute per user); the string is only read — nothing is fetched from the other site.
- Slider slides are one row each: an image box, address and alternative text, link and caption fields, the 3 × 3 cut place, and up, down and remove. A refused file shows the reason on one line under its row.
- "Pages to link" now lists every page that can be linked and shows the linked page from the start (the one linked first when there are several, "―" when there is none). While the page shown is already linked, "Link" is dimmed with "Already linked"; picking another page makes it usable. The list of linked pages and "Unlink" are as before.

## [0.10.0] - 2026-12-07

Four new blocks — call-to-action band, number highlights, FAQ and social links — and icon uploads for the social links. No migration; published layouts and visitor pages are unchanged. The bundled landing and portfolio presets change on update (their public preview at `/?preset=<id>` and "Apply to draft" from a preset slot that was not overwritten now include the new blocks).

Upgrade from 0.9.0: requires core 7.2.0 or later. Run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` twice with the same zip (new routes, a changed listener and rate limiters are picked up on the second run). If a page looks wrong after the update, publish its template again. Upgrading directly from 0.8.0 or older: the same two runs, and every upgrade note since your version (0.9.0, 0.8.0, …) applies too.

### New blocks
- **Call-to-action band** (`cta`): a coloured box of its own with a title (80), body (300, line breaks kept) and 0–2 buttons (same fields and link checks as the button block). Any colour (default dark blue); the letters and buttons take white or black, whichever contrasts more. Text area width inside the band: content, wide or full; alignment left or centre; padding small, medium or large. The title is always an `h2`.
- **Number highlights** (`stats`): 1–6 items (whole number 0–999,999,999, prefix and suffix up to 8 letters, label 80, optional icon), 2–4 columns on desktop and 1–2 on mobile, flat or card style. Optional count-up animation in plain CSS: the real number (with thousands separators) is always in the page, so screen readers, search bots, pages without scripts and "reduce motion" see the final number. During the animation the counting figure has no thousands separators.
- **FAQ** (`faq`): 1–30 question and answer pairs (plain text, questions up to 200 letters, answers up to 2000 letters with line breaks), several open at once (default) or only one, first answer open or not, line or card style. Opening and closing use the core layout state, no script of the plugin; every answer is in the page and hidden by a class, and search bots get all answers open. Each question is a button with `aria-expanded` and `aria-controls`.
- **Social links** (`social`): 1–12 links (name 40, link `https://` or `mailto:` only, checked when saved and again when drawn). Each link shows its uploaded icon, or its name as text when it has none; the block can show icons only or icon and name. Every link is named by the item name (`aria-label`; with icons only the name is also the link `title` and the picture's `alt`). One block setting chooses where the links open — a new window (the default, with `rel="noopener noreferrer"`) or the same window; mail links always open in the same window. Size small, medium or large; border circle, square or none; alignment left, centre or right. No brand logos are bundled.

### Icon uploads (admin)
- A social link item is one row: an icon box, the name over the link, and up, down and remove. Pressing the icon box opens the file dialog and the picked file is uploaded at once; the box then shows the icon, with "Replace" and "Clear" on hover or keyboard focus ("Clear" only takes the icon off the item — the file stays). A refused file shows the reason on one line under the row. One file uploads at a time: while it is on its way the other icon boxes take no file and up, down, remove and "Add item" are dimmed with the reason; what is typed meanwhile is kept. On touch screens "Clear" is always shown. PNG, WebP and JPG only, at most 256 KB and 512 × 512 px; the file name extension, the content type and the image header must agree (SVG is refused). Every file is decoded and encoded again (Imagick, else GD), so metadata and anything after the image are dropped; a type the server cannot encode again is refused.
- Files are stored in the plugin's own storage area (`storage/app/plugins/g7-builder/icons/`), named from their re-encoded content (uploading the same file again reuses the stored file). Updating, deactivating or uninstalling the plugin keeps them; uninstalling with "delete data" removes them with the rest of the plugin storage.
- Visitors get the files from `GET /api/plugins/g7-builder/icons/<name>` (name shape fixed) with `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; sandbox` and a long public cache header (`immutable`, one year). A deleted icon may stay in browser and edge caches until they expire.
- The "Uploaded icons" card (header button) lists every uploaded icon with where it is used. Icons used by a published layout, a draft or a preset slot cannot be deleted (the button is dimmed with the reason); icons used only by history entries need a confirmation; nothing is ever deleted automatically. Restoring a history entry whose icon is gone shows that item by its name. Icon addresses written inside an HTML block are not counted as use.
- New admin API (builder permission): `GET`, `POST /api/plugins/g7-builder/admin/icons` (multipart field `icon`, 30 per minute per user; the public icon route allows 600 per minute per IP) and `DELETE …/icons/<name>` (`?confirm=history` for history-only icons).

### Presets
- Landing: the coloured text-and-buttons section is now a call-to-action band, and number highlights (sample numbers, labelled as examples) and an FAQ are added before it.
- Portfolio: ends with social links (names as text, example addresses — icons are added by uploading).

### Admin screen
- The add-block grid has the four new blocks (text group: FAQ and number highlights; layout group: call-to-action band and social links). Fields with a note show it under the field (band colour, count-up animation).
- The five settings of a social link block (display, link target, size, border, alignment) are a table without borders — names on one line, dropdowns on the next: five columns when that group is 800px or wider, else three columns (three settings, then two). That mail links stay in the same window is said by the choice itself ("New window (mail: same window)"), by the hover text of the "Open links in" name and by that dropdown's name for screen readers. A value too long for its column wraps inside the dropdown. "Add item" under the social link rows is a large button.

## [0.9.0] - 2026-12-04

Section widths now come in three sizes — full width (the window), wide (new) and content width. No migration: layouts are converted when they are read (schema 2), and saving stores the new schema.

Upgrade from 0.8.0: requires core 7.2.0 or later. Run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` once (no new listener, route or migration). Visitor pages change on update alone (see "Width scheme" and "Visitor pages" below). If a page still looks wrong after the update, publish its template again. A layout saved once by 0.9.0 cannot be read by 0.8.0, so back up the builder data before updating if you may roll back.

### Width scheme (screen changes on update alone)
- Three widths: "Full width" (stored value `full`, now the whole window width), "Wide" (new stored value `outer`, up to 1216px) and "Content width" (stored value `content`, up to 896px). The stored name `wide` is not used, because an old value `wide` is still read as the content width.
- Layouts of schema 1 are converted when read, never rewritten in the database: in home, the content width (drawn 1216px wide there until now) becomes wide, so home looks the same; templates other than home keep the content width (their sections grow from the page body width to 896px); full keeps its stored value and now spans the window. Saving again stores schema 2. This applies to the published layout, drafts, history entries, overwritten preset slots (read as a layout of the template they came from) and imported files (read as a layout of the page they go into).
- Templates other than home may use full width again: the 0.8.0 block (dimmed choice, refused save, conversion to the content width when copying, restoring or applying a preset, and drawing a stored full width as the content width) is removed.
- A full-width section and every block in it span the window (there is no inner content width setting).
- Bundled presets use the new scheme (schema 2): their content widths are now wide; the landing preset's first section stays full width, so its hero spans the window.
- Importing home-widgets sections uses the wide width (the home-widgets area).

### Visitor pages
- Sections are sized by the builder's own CSS: width = min(maximum, window width − scrollbar − side gutters of the page frame: 1rem each side, 2rem on desktop), centred on the parent. On a general page the builder sections leave the page body (688px) and are centred on it; paragraphs before and after the template code keep the body width. Home: wide = the inner width of the page frame, as before.
- Full width spans the window, also in templates other than home, and so do the blocks in it (no side padding on the column grid). With a background colour the background runs edge to edge (no rounded corners). Blocks whose letters would touch the window edge — text, buttons, a hero without a background and a flat feature grid — keep the page frame's side gutter (1rem, 2rem on desktop) inside their box; card blocks, images and heroes with a background go edge to edge (a caption below an image keeps the gutter).
- In a full-width section the outer box of every block is square: board list and HTML cards, the news ticker band, a hero with a background, the picture of an image block and the cards of a card grid lose their rounded corners (small parts inside a block, such as buttons and thumbnails, keep theirs). The section's "Corner radius" (block border) is not drawn there; its stored value is kept and applies again when the width is changed back to Wide or Content width. Wide and content-width sections are unchanged.
- On a general page whose body holds template code, the page's text card (the template's white card) loses its background, border, shadow and rounded corners, so the wider builder sections no longer sit on a narrow white strip; its padding stays, so the title and paragraphs keep their side inset. Pages without template code are unchanged. The card is found with CSS `:has()` (the template's `rounded-lg`·`shadow` card containing a builder template block that draws at least one section — an empty block, e.g. an unknown or unpublished template, keeps the card); browsers without `:has()` keep the card as before.
- New template setting "Hide the title of linked pages" (on by default; layouts without it read as on): on a general page that holds a template with it on, the title, version badge and published date at the top are hidden on screen. The title (`h1`) stays in the page for screen readers and search engines (visually hidden, not removed), and the admin edit button stays at the top right of the text card (the card keeps room for it above the content while it is shown). Pages without template code, and pages holding only templates with the setting off, are unchanged. Like the text card rule this is plain CSS (`:has()`, the section mark `gbuilder-ht`); browsers without `:has()` show the title as before.
- The scrollbar width comes from a small script (`--gbuilder-sbw` on the document root, recalculated on resize; no requests). Without the script (or on search-bot pages, which are not drawn) full width is 100vw, so a desktop browser with a visible scrollbar may scroll sideways by the scrollbar width.
- Feature grid blocks choose their column count from their own width (container query): 4 columns from 768px of block width, 3 from 576px, 2 from 384px, else 1 — a 4-column grid in a content-width section or a narrow column no longer squeezes its text. The mobile column choice is unchanged.
- Screen data cache keys carry a screen data shape mark (`…:w5:rev:N`), so screen data cached by an older version is not reused after the update.

### Admin screen
- Section "Width" offers Full width, Wide and Content width (widest first) in every template. The 0.8.0 dimmed "Full" outside home and its notice are gone.
- The template list guide has a 7th line on the three widths (the only place they are explained).
- "Template settings" card on the section layout tab with the "Hide the title of linked pages" switch. Home has no linked page: the switch is dimmed with the reason (the reason line keeps its place, so the card does not move). The setting is saved with the layout (top-level `options`, kept only when set) by "Save draft" and "Save" alike.
- Section "Corner radius" (block border group) is dimmed with the reason while the width is Full width (blocks are square there); the value is kept. The reason line keeps its place, so switching the width does not move the form.
- The edit view shows the current edit mode in a banner above its header — blue for Direct edit ("Save" goes to visitors at once), amber for Draft edit ("Save draft" does not change what visitors see; publishing does). The banner itself keeps its place and height in both modes (the edit header below it is still taller in Draft edit, as before).
- The permission tree shows the plugin as "Page Builder" (Korean "페이지 빌더"), the same name as the menu and the screen title; the identifier `g7-builder.pages.manage` and its default role are unchanged. The core rewrites the name from the plugin on update.

## [0.8.0] - 2026-12-01

Upgrade from 0.7.x: run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` twice with the same zip (`plugin.php`, a listener and the admin routes changed).

Admin screen redesign. No migration. Visitor pages, search-bot pages and the page API (`gbuilder_embed`) are unchanged except two display-context rules for templates other than home (below); home output is unchanged.

Upgrade note (history): each template now keeps 5 history entries in total, whatever the kind (was: 10 publish entries plus 5 backups of each kind). Nothing is deleted by the upgrade itself; a template that holds more than 5 entries keeps them until its next save, publish, preset apply or import, which trims the oldest down to 5.

Upgrade note (cache): screen data cached by the old version (keyed by page and published revision) may stay for up to 24 hours after the upgrade. Existing layouts produce the same screen data in 0.8.0; if a screen looks wrong anyway, publish that template again.

Upgrade note (name): the plugin list shows "William Page Builder" (Korean "윌리엄 페이지 빌더"); identifiers, the menu address and the permission name are unchanged.

### Page linking
- Templates can be linked to general pages: the builder puts the template code (`<p>[빌더페이지내용:name]</p>`, the form the page body recognises) at the start or the end of the page body in every locale that has a body, and takes it out again. Writes go through the page module's own save service (version history, hooks, SEO cache clearing and sitemap as a core save); nothing is written to the database directly.
- Linking needs the builder permission and the right to edit that page (core permission and scope); plain-text pages are not offered. After adding, the body is split again and saved only if the code is recognised exactly where it was put; the rest of the body is kept byte for byte.
- Unlinking removes only the recognised code paragraphs of that template. When the code was changed by hand and is no longer recognised, nothing is removed and the user is asked to remove it in the page editor.
- Admin API: `GET links`, `POST pages/{page}/links` (`page_id`, `where`), `DELETE pages/{page}/links/{pageId}`; `DELETE bundles/{page}?codes=1` deletes the template first and then removes its codes from the pages (`codes_left` lists the pages that kept theirs; `codes_module_missing` when the page module is off, `codes_truncated` past the safety limit). When deleting fails, no page is changed.
- `GET links` lists only the pages the caller could link (edit right, HTML page), so other pages' titles and addresses are not handed out. All pages are read in batches (no 500-page cut); past 5000 pages the list says so. Unlinking follows the same rule as linking (plain-text pages are refused).
- Edit view card "Pages to link" (templates other than home): pick one of the pages that can be linked and are not linked yet, the place (at the end, default, or at the start) and "Link"; the linked pages are listed with "Unlink" (dimmed with the reason when you may not edit that page). Home shows "Home screen (fixed)". A template with no published layout can be linked with a warning that visitors see nothing there; without the page module the card says so.
- Template list: each box shows its linked pages (the first title and "and N more", or "No linked pages"; home: "Home screen"), and a notice counts pages that still hold the code of a deleted template.
- Deleting a template offers "Delete with codes" and "Delete template only"; pages whose code could not be removed are named afterwards, and a warning says when the page module was off or there were too many pages.
- Tests: `tests/Feature/link_permission.php` runs the link, unlink, list and delete requests through the real application with four users (builder permission yes/no, page edit right yes/no) inside a rolled-back transaction, page saves recorded instead of written.
- The in-page notice for a missing template code (shown to people who may edit the page) now says "template" (Korean "템플릿", "발행") instead of "bundle".
- Draft preview through a linked page is not available yet (the page screen does not pass `?draft` on to the page API): "Preview" of templates other than home stays dimmed with that reason. Home keeps `/?draft=1`.

### Block styling
- Section settings: "Block border" group under the background colour — colour ("none" by default), width 1/2/4px, line solid/dotted/dashed, corner radius none/4/8/16px. It applies to every block card of the section, outside only (a radius of "none" leaves each block's own corners); with no colour nothing is drawn and the other three are dimmed (their values are kept). The fields are optional: layouts saved without them are stored and shown exactly as before. Values go to the page as CSS variables, so search-bot pages (no style objects) show no border; the text is unchanged.

- Image block caption: position "Below the image" (default, as before) or "Over the image (overlay)"; a caption title (about 60 characters, bold text — not a heading) and the caption text (the former "Caption" field, 120 characters); horizontal alignment is the former "Alignment". Over the image only: vertical position top/middle/bottom and the overlay strength 55–85% (default 60%) with white text, as in the hero. Existing captions continue as the caption text; with no title and the caption below the image, the output is byte-for-byte the same. New fields are optional (not added to stored blocks). The overlay layer uses the hero's fixed classes, so it stays under the white text on search-bot pages too.

- Image and hero: the add-block grid has one "Image · text overlay" tile (it adds an image block). The image and hero forms start with "Shape: Image / Banner (hero)". Switching changes the stored block type (`image` ⇄ `hero`, both kept as they are) and carries the matching fields — image address ⇄ background image, caption title ⇄ title (60 characters), caption text ⇄ subtitle (120 characters), alignment (left/center), overlay strength; a banner turned into an image puts its caption over the image, in the middle. A set value that cannot be carried is listed in a dialog first ("Fields not carried over: …"); with nothing to lose the switch happens at once. Stored blocks and presets are not changed until switched.

- Spacer: height as a number of pixels, 0–240 (the same height on mobile), sent as a CSS variable; the admin form shows this number only, reading the former height steps as pixels (xs 8, sm 24, md 48, lg 80, xl 128 — the heights the step classes draw) until a value is saved. Blocks saved with steps keep their exact output. Divider line: none / solid / dotted (new) / dashed; colour, thickness and width keep their fields. In Korean the dashed line is now named 「파선」 and the new dotted line 「점선」.
- Number fields in the admin form round to whole numbers within their range.

### Preset slots
- Four fixed preset slots. Slot 1–4 start as the bundled presets (community, magazine, commercial landing, portfolio).
- "More" in the edit view offers "Overwrite preset N with this layout" for each slot (dimmed while there are unsaved edits or no sections). The dialog names the slot number and its current name. The saved layout shown for the edit mode is written (draft edit: the draft, else the published layout; direct edit: the published layout).
- An overwritten slot is stored in the database (`builder_pages`, key `preset-N`, status `preset`); plugin upgrades do not replace it. Its card shows "Default: <name>" and "Back to default" (dialog), which deletes the stored row. Slot writes are not kept in the template history.
- Slot rows never appear as templates, page codes or pages (other queries filter by status; `preset-N` is not a page key).
- "Apply to draft" sends the slot number and applies the slot's current content; the "before preset" backup names `preset-N` for an overwritten slot.
- Admin API: `GET presets`, `PUT presets/{slot}` (`page`, `mode`), `DELETE presets/{slot}` (slot 1–4).
- Home preview `?preset=1`–`4` (exact strings): a slot at its default answers exactly like its bundled id (`?preset=2` = `?preset=magazine`, same body and block data cache). An overwritten slot is shown only to users with the builder permission (`preset: "N"`, its own block data cache tag, `private, no-store`); guests, other members and search bots get that slot's default. The bundled ids keep working as before; bot pages with `?preset` stay `noindex`.
- The preset cards' "Preview" opens `/?preset=<slot>`.
- Layout sketch: template boxes (published layout, else the draft) and preset cards (the slot's current content) show a structure-only sketch drawn by the server's flat cell list — one band per section, columns on a 12-column grid, one row per block (at most 6 sections and 3 blocks per column), six block shapes (post list, cards, picture, text, button, spacer) and empty columns. Section and block styling is not drawn; an empty layout keeps the dashed empty frame. No external requests, files or screenshots. The admin layout uses CSS variables in `style` only (the layout check accepts `--gbuilder-*` keys with expression values and nothing else). The bundled preset picture files are no longer shown.
- Tests: `tests/Feature/preset_slots.php` runs the slot API and the preview through the real application (rolled-back transaction).

### Admin screen polish
- Dark mode contrast: the pressed edit-mode button now has white text on a darker blue, and primary buttons (publish, save) and selected board chips use the darker blue too, so their text reaches 4.5:1. A test reads the colours from the built stylesheet and checks buttons, chips and status pills in light and dark.
- Icon fields (board block title icons, button and hero button icons, feature grid item icons) show the chosen icon, its name and a "Change" button instead of a drop-down. "Change" opens a dialog titled with the block ("Choose an icon · Recent posts"): a name filter on top (a one-line notice when nothing matches), "No icon" as the first cell (dimmed with the reason where the block needs an icon), then the 65 icons as pictures — each with its name as accessible name and hover title, the current one marked by its border colour. Picking closes the dialog, updates the field and returns focus to "Change"; Esc, a click outside and "Close" close it, and keyboard focus stays inside. A stored value that is not in the icon list shows as "Unknown icon". Stored values and visitor output are unchanged.
- Narrow screens: the icon grid and the add-block grid use fewer columns, and the icon grid scrolls inside the dialog.
- Preset apply and history restore switch to draft edit only when they were started in direct edit. From the template list the screen stays on the list (the status pill changes); in draft edit the open tab stays.
- Draft edit of a template with no saved draft (home included): "Publish draft to template" stays in its place, dimmed, with the reason "There is no draft" (the server still refuses).
- Direct save: when the server rejects the layout (for example "Full" width outside home), the problems are listed like a failed draft save; notes from a successful direct save are shown too.
- Direct edit: "Preview" stays in its place, dimmed, with the reason that saving shows the change to visitors at once.
- Draft saves send the revision the edited layout was based on (the shown draft's base, otherwise the published revision the editor was showing). A first draft records it; an existing draft's base is lowered to it when older (never raised). So direct edits made in another tab in between are flagged, also when that tab had already saved a draft. Copying the published layout into the draft keeps the copied revision as the base. Publishing sends the revision the dialog was shown with; if the template was edited directly since and the draft is based on an older revision, the server refuses (409, nothing written) and the dialog reloads to show the "direct edits will be lost" warning — confirming again publishes. Requests without these values (older screens, artisan) behave as before.
- Status pill: with the same base revision, a draft whose stored text differs from the published one (for example after a sanitizer change) is compared after sanitizing both, as old drafts are.
- Old drafts without a recorded base revision show the "direct edits will be lost" warning only when their content differs from the published layout.
- Direct edit: "Save" is dimmed while nothing has been changed, and when the published layout cannot be read (instead of saving the empty layout shown).
- "Copy the template layout to the draft" turns an old "Full" section width of a template into the content width in the draft (the published layout is unchanged).
- The edit header status pills fall back to the edit data when the template list cannot be loaded (the edit data now carries a "draft pending" flag in both edit modes).
- History: the title no longer shows a number; a line below says that publishing, direct saves, presets and imports keep the latest 5 entries. Unused wording keys were removed.
- Shape switch banner → image: a banner whose background kind is "image" but whose address is empty or would be dropped by the address check now lists "Background" in the dialog too (the image block draws nothing without an address, so the title and subtitle would have vanished).
- "Pages to link": each linked page address (`/page/<slug>`) is a link that opens in a new tab.
- Template list: a short text guide under the boxes (always open) — home, other templates, direct and draft edit with the history, presets, preview, and why "Builder home" is dimmed. The line under the page title describes direct and draft edit.
- Section settings: the padding field is labelled "Vertical padding" (it sets top and bottom padding; behaviour unchanged).
- Banner (hero) form: "Background colour" shows only when the background is "Builder colour", and "Background image address" and "Dark overlay" only when it is "Image" (admin form only; stored values are kept).

### Changed — block cards and edit modes
- Block cards: a tinted head band on every block — drag handle, the block icon (same as in the add-block grid), the block name in bold, and "Up · Down · Delete" on the right; in a narrow column the buttons move to a second line and the name is never cut. Darker card border and wider gaps between blocks. Drawn in one place for all block types.
- "Add block": one dashed "+ Add block" box at the end of each column (the icon grid under every column is gone) opens a dialog titled with the section and column. Picking a block appends it to that column, closes the dialog and moves keyboard focus and scrolling to the new block card. The dialog closes with "Close", Esc or a click outside and keeps keyboard focus inside.
- Adding a section scrolls the tab bar so the new tab is visible.
- Publishing home (or saving it in direct edit) shows one extra line when another plugin that draws the home page (Home Widgets) is active. It does not block; with an unknown plugin list nothing is shown.
- Edit modes in the edit header: "Direct edit" (the published layout; "Save" writes it at once after a dialog naming the template, and the published layout before the save goes to the history) and "Draft edit" ("Copy the template layout to the draft", with an overwrite dialog when a draft exists; "Save draft"; "Publish draft to template"). The mode is in the address (`&mode=direct|draft`), checked on the screen; anything else opens the default — draft edit when a saved draft exists, direct edit otherwise. Switching mode is blocked while there are unsaved changes. Template, view, tab and mode are kept together on reload and tab moves.
- In direct edit with a saved draft, a line says that direct edits do not go into the draft. Publishing a draft after the published layout changed in between warns that those direct edits will be lost.
- Preset apply and history restore still write the draft only, and the edit view then switches to draft edit.
- History: 5 entries per template in total (see the upgrade note), and each entry shows its kind — published, before direct save, before preset, before import.
- The draft row's `revision` now records the published revision the draft was based on (no migration; old drafts keep 0). The template list uses it to tell "same as published" without sanitizing both layouts for every template; old drafts are still compared the old way.
- Admin API: `GET pages/{page}/draft?mode=direct|draft`, `PUT pages/{page}/published` (direct save), `POST pages/{page}/draft/copy`.

### Changed — names, list boxes and edit tabs
- Names: the plugin list shows "William Page Builder" (Korean "윌리엄 페이지 빌더"), the admin menu "Page Builder" ("페이지 빌더"). Identifiers, the menu slug and address, and the permission wording are unchanged.
- Header row on every builder screen: "Page Builder" with a small "by William", then "Builder home" and "Presets". "Builder home" returns to the list with the template in view still selected and folds the presets; like the old "Back to list" (now removed) it is blocked while the edit view has unsaved changes. "Publish draft to template" keeps its width at the right end and wraps to its own line on narrow screens.
- Template boxes always show "Preview · Edit · Delete" in the same places at the bottom; a button that cannot be used there is dimmed with the reason on hover (home cannot be deleted; preview is home only for now). Selecting a box changes only its border. The thumbnail slot uses the box background with a dashed border.
- Status pills in the list and the edit header: green "Published", yellow "Draft pending", gray "Not published", two pills with "·" when a draft differs from the published layout (also "Published · Draft pending"). Dark mode uses a neutral background with coloured text. The edit view "Same as the published layout." line became the pill. Saving, discarding and restoring refresh the list status.
- Preset card buttons sit at the bottom of each card. The bottom bar is right-aligned — "More" (opens upward), "Preview", "Save draft" — with fixed padding and 80 px free on the right for the core layout editor button.
- If the template list cannot be loaded, the home box stays with a one-line notice; address, edit and write checks still use the real list only.
- Edit view tabs: "Section layout" (list, order, add, delete) and one tab per section (settings, columns, blocks). The open tab is in the address (`&tab=layout` or `&tab=<section number>`), kept on reload and when moving between tabs (no refetch, unsaved edits stay). The value is checked on the screen (1–2 digits, no leading zero, not above the section count, still the same section); anything else opens "Section layout" and the address is corrected. Adding a section opens its tab; tabs scroll horizontally when they overflow.
- Background colour "none" shows a dashed empty swatch instead of a white bar (the colour picker had the full-width text input class).
- "Add block" is an icon grid in four groups (text, boards, media, layout): each tile is a button with the icon above the block name, usable with the keyboard. Four Font Awesome Free 6.4.0 Solid icons were added from the same package (`arrows-up-down`, `hand-pointer`, `table-cells-large`, `panorama`); `resources/icons/icons.json` stays the single list (65 icons, also the block title icon list). Licence notice unchanged (CC BY 4.0).
- Display context for templates other than home (they sit inside a page body): section width "Full" is not available — dimmed in the editor, rejected when saving a draft (with the section position), turned into the content width by preset apply and history restore, and a stored "Full" is drawn at the content width; the hero title is always drawn as `h2`. Home is unchanged.

### Changed — two-step admin screen
- Wording: inside the builder screen a "bundle" is now a "template" (outside it, a "builder template"), and "publish" in Korean is "발행". Status words are "Published", "Draft pending" and "Not published". Codes, the `bundle` segment type, the `embed-` key prefix, artisan command names and options, admin API paths and the permission identifier are unchanged. The in-page notice for a missing code keeps its old wording for now.
- Admin screen in two steps. List: the title with a "Presets" toggle next to it, then one box per template (home first, a "+" box at the end to create one). Selecting a box shows "Preview · Edit · Delete" above it (no delete for home; preview for home only). Each box shows the name, the status and empty places reserved for a thumbnail and linked pages. Edit: template name (code, copy and rename for templates), "Back to list", "Publish draft to template", and a bottom bar with "Preview" (home), "Save draft" and "More" ("Discard draft", "History"). The "Editing:" line, the list toggle and the home-only description are gone.
- Address: the list is `/admin/plugins/g7-builder/pages` (optionally `?template=<key>`), the edit view adds `&view=edit`; selecting, editing and going back replace the address, so reload keeps the template and the view. The address key is shape-checked on the screen (`home` or `embed-` + 1–32 of `a-z0-9-`); a malformed key or one the server does not list falls back to home with a notice. The edit view (all write buttons) opens only for a key in the server list.
- Confirm dialogs for publish, preset and delete name the template; delete offers "Delete template only".
- Admin template list API: each row has `draft_pending` (a saved draft differs from the published layout), and home carries its display name.
- Spacing matches the core admin screens: 32 px outer padding from 1024 px wide (24 px from 640 px, 16 px below), 24 px page title (20 px below 640 px), 16 px gaps inside cards, 18 px card titles, darker card background in dark mode. The bottom bar is sticky at the bottom of the admin scroll area.

## [0.7.1] - 2026-11-29

Upgrade from 0.7.0: run `plugin:update g7-builder --zip=<zip> --force --allow-unsigned` twice with the same zip (`plugin.php` changed).

Upgrade note: a paragraph that holds a code with bare empty line breaks (`<br>` without attributes) or `&#160;` / `&#xA0;` (hex digits in either case) around it is now recognised as a code. Such a paragraph showed as plain text in 0.7.0; after the upgrade it is replaced by the bundle content (an empty place for guests, other members and bots if the bundle does not exist or is not published; users with the builder permission or permission to edit that page see a notice there). Spaces, tabs, line feeds, U+00A0 and `&nbsp;` around the code were already accepted in 0.7.0.

### Changed
- Page body code: the code paragraph may also hold bare line breaks (`<br>`, `<br/>`, `<br />`, any case and number) and the whitespace references `&#160;` / `&#xA0;` (hex digits in either case, so `&#xa0;` too) around the code, so a code typed after an empty line (`<p><br>[빌더페이지내용:name]</p>`) is recognised. Breaks with attributes, breaks inside the code text, invisible characters (U+200B, U+FEFF) inside or around the code, formatting tags, paragraphs with attributes, tables and lists, and two codes in one paragraph still stay as text. The whole paragraph is replaced; `data.content` is unchanged.

### Fixed
- Page API: if changing the response body fails, the response is restored as a whole (body bytes, the data read by `getData()` and the original value), not only the body bytes. The no-store headers stay.
- Admin screen: after "Publish", the bundle list is fetched again, so a published bundle no longer shows "not published" until the page is reloaded.
- Admin screen: the publish dialog shows which page will be published (home, or the bundle's display name and key). After a reload the editor returns to home, and the dialog now makes that visible before publishing.
- Admin screen: "No configuration yet" is shown only when the sections being edited are empty (missing, null and empty lists count as empty), not whenever no saved draft or published layout exists — it no longer stays after adding sections to a new bundle.

### Security
- Hardening of an error path in the page API.

### Documentation
- README upgrade lines include `--allow-unsigned`.
- README page body code rule lists the accepted whitespace and line breaks and what stays as text.
- README version, install and upgrade lines point to 0.7.1, with the upgrade note above.

## [0.7.0] - 2026-11-29

Builder blocks inside regular pages: block bundles and placing a published bundle into a page body with one line of code.

Upgrade from 0.6.3: requires core 7.2.0 or later. Run `plugin:update g7-builder --zip=<zip> --force` twice with the same zip (new listeners and a route middleware are registered in the hook cache on the second run).

### Added
- Page body code: a paragraph that holds only `[빌더페이지내용:<name>]` (alias `[g7-builder:<name>]`) in a regular page body is replaced by the published bundle `embed-<name>` at that place. Only a top-level `<p>` without attributes that contains nothing but the code (surrounding spaces and `&nbsp;` allowed) is recognised; anything else stays as text. Up to 20 codes per page.
- Page API: a route middleware adds one field, `data.gbuilder_embed` (`v`, `degraded`, `segments` of `html` pieces cut at the original byte positions and `bundle` pieces with the bundle sections), to the public page response. `data.content` is unchanged. Pages without a code and non-200 responses are left byte for byte. Responses with the field are sent with `Cache-Control: private, no-store` and `Authorization` added to `Vary`; these headers are set before the body is changed, and if changing the body fails, the original body bytes are restored and the no-store headers stay.
- Page screen: a `page/show` overlay replaces the body node `page_html_content` with the same node (which draws the original body when there are no pieces) followed by the pieces — HTML pieces through the same `HtmlContent` component and sanitiser as the original body, bundle pieces through the same section tree as the home page. The overlay decides whether CKEditor 5 is on from the active plugin list (`_global.activePlugins`, the same list the core uses to attach extension point pieces), not from the plugin settings; when the active list is unknown, it is read as on, like the core layout guards.
- Search bots: the bot render's own data request is filled as a guest. When filling fails there, the page API answers 503 so the core does not keep that render in the shared bot cache. Filling has a 1.2 second budget.
- Notice: users with the builder permission or permission to edit that page see "bundle does not exist or is not published" at an empty place. Guests, other members and bots do not.
- Admin screen: a "Rename" entry for the bundle display name, and a note that the page manager's content preview shows the code as text.
- Block bundles: page keys `embed-<name>` next to `home`. A name is 1–32 lowercase letters and digits joined by single hyphens (no leading, trailing or double hyphens); other forms are rejected, not rewritten. Up to 50 bundles. Each bundle has its own draft, published layout and history (latest 10).
- Admin screen: a "Block bundles" panel with the bundle list (home first, then bundles by name — display name, published state, last publish time), create (name and display name), delete (engine confirmation dialog), "Copy code" for the page code `[빌더페이지내용:<name>]`, and "Edit", which opens the bundle in the same editor. A note explains that restoring a page to an older version still shows the current published blocks.
- A bundle name cannot be changed after it is created. The display name (1–50 characters, no line breaks or control characters) can be changed and is escaped on output.
- Public data API `GET /api/plugins/g7-builder/pages/embed-<name>` returns the published layout only; `draft` and `preset` are ignored. An unknown name and a bundle without a published layout return the same empty response.
- Admin API `admin/bundles`: list, create, change display name, delete. Permission is the existing `g7-builder.pages.manage`.
- Artisan: `--page=embed-<name>` for `page-import` (creates the bundle when needed, `--label`), `page-export`, `page-publish` and `page-clear`. New `page-delete --page=embed-<name>` reports by default and deletes only with `--apply`. `import-home-widgets` stays home-only.

### Changed
- The search-bot home cache is cleared only when the home layout is published (publishing a bundle does not touch it).
- The search-bot cache of regular pages (`page/show`) is cleared after commit when a bundle is published, cleared or deleted, when a regular page is created, updated, deleted, published or restored to a version, when posts change while bundles exist, when the webzine add-on is toggled, and when the builder is activated or deactivated (once more at the end of the request or command, after the core has finished recording the state and registering or removing the layout extensions; a failed clear is logged as a warning with the reason key, exception class and code only).
- The publish confirmation text no longer mentions the home page.
- `composer.json` version now matches the plugin version.

### Fixed
- Publish revisions: after the published layout is cleared (for example `page-clear --published-only`), the next publish continues from the cleared revision instead of reusing an old number, for the home page and bundles alike. The cleared revision is kept as one marker row in `builder_pages`; there is no new table or column.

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
