# Linked page: empty band above the first section (measured before the fix)

What is measured: the distance from the bottom of the site's top bar to the top of the first builder section, on a
general page whose body links a builder template, compared with the same distance on the builder home.
Visitor view, light mode, window widths 1440 / 1024 / 768 / 390 px.

| Page | 1440 | 1024 | 768 | 390 |
|---|---|---|---|---|
| Home (target) | 0 | 0 | 0 | 0 |
| Linked page, code only (first section full width) | 88 | 88 | 44 | 44 |
| Linked page, code only (first section content width) | 88 | 88 | 44 | 44 |
| Linked page, one paragraph and then the code | 124 | 124 | 80 | 80 |

Where the 88 px (wide screens) come from, top to bottom:

| Box | From | Top padding | Height it adds |
|---|---|---|---|
| Body column wrapper (`py-12`; `py-6` on narrow screens) | site template, page layout | 48 (24) | 48 (24) |
| Page card (`rounded-lg shadow p-10`; `p-5` on narrow screens) | site template, page layout | 40 (20) | 40 (20) |
| Title row, version number, date (hidden by the "hide the title" option) | site template, hidden by the builder CSS | — | 0 |
| Builder template piece, first section | builder | — | (the target) |

The hidden title parts leave no height (taken out of the flow or not displayed). The band is the template's top
padding of the body column and of the page card: up to 0.8.0 it sat above the visible title inside a white card;
since 0.9.0 the builder makes that card transparent and hides the title, so the padding is left as an empty band.
The rules involved have the same body in 0.9.0, 1.0.0, 1.0.1 and 1.0.2.

## After the fix (1.0.3, the same measurement)

| Page | 1440 | 1024 | 768 | 390 |
|---|---|---|---|---|
| Home (target) | 0 | 0 | 0 | 0 |
| Linked page, code only (first section full width) | 0 | 0 | 0 | 0 |
| Linked page, code only (first section content width) | 0 | 0 | 0 | 0 |
| Linked page, one paragraph and then the code (unchanged) | 124 | 124 | 80 | 80 |
| General page without a template; board list page | unchanged | unchanged | unchanged | unchanged |

Measured for visitors only. Not measured in a browser: the admin view with the edit button (by the rules: body column
0, card keeps its 3rem top padding), and a page whose first template shows the title while a later one hides it (by the
rules: the band goes, as the title is hidden). Both are pinned by the unit tests on the selectors only.
