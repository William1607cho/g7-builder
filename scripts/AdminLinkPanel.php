<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Page linking on the admin screen:
 * - edit view card "Pages to link": pick a page (every page that can be linked; the page the template was linked to
 *   first is shown picked, and for a page already linked "Link" is dimmed with the reason), where
 *   (end, default, or start), "Link"; the linked pages below with "Unlink" (dimmed with the reason when the page
 *   cannot be edited). Home shows "home screen (fixed)", no picker. A template with no published layout links with
 *   a warning only. No page module: a reason line, nothing to pick.
 * - list box "linked pages" line: first page title + "and N more", or "No linked pages".
 * - list notice: pages still holding a code of a deleted template.
 * Data source `pageLinks` (admin API `links`: pages with their template codes and edit right). Page ids in write
 * addresses come only from that list; the template name only from the shape-checked address key.
 */
trait AdminLinkPanel
{
    public const LINKS_API = '/api/plugins/g7-builder/admin/links';

    /** Pages from the links API */
    private const LPAGES = '(pageLinks?.data?.pages ?? [])';

    /** Template name of the address key (`embed-` cut off; home has none) */
    private const LNAME = '('.self::KEY.".startsWith('embed-') ? ".self::KEY.".slice(6) : '')";

    /** Pages linked to the template being edited */
    private const LINKED = '('.self::LPAGES.'.filter((p) => p.codes.includes('.self::LNAME.')))';

    /** Linked page address: a text link (blue-700 / dark blue-300 — 4.5:1 or more on the card in both modes) */
    private const C_PAGE_LINK = 'gbuilder:break-all gbuilder:text-sm gbuilder:text-blue-700 gbuilder:underline gbuilder:underline-offset-2 gbuilder:hover:text-blue-800 gbuilder:dark:text-blue-300 gbuilder:dark:hover:text-blue-200';

    private const C_LINK_ROW = 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-2 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:px-3 gbuilder:py-2 gbuilder:dark:border-gray-700';

    /**
     * @return array<string, mixed>
     */
    private function linksDataSource(): array
    {
        return [
            'id' => 'pageLinks',
            'label_key' => '$t:g7-builder.editor.data_source.pageLinks',
            'type' => 'api',
            'endpoint' => self::LINKS_API,
            'method' => 'GET',
            'auto_fetch' => true,
            'auth_required' => true,
            'loading_strategy' => 'progressive',
            'fallback' => ['data' => ['available' => true, 'truncated' => false, 'pages' => []]],
        ];
    }

    /**
     * List box line: linked pages of box `b` (home: the home screen).
     *
     * @return array<string, mixed>
     */
    private function boxLinks(): array
    {
        $linked = '('.self::LPAGES.".filter((p) => p.codes.includes(b.key.startsWith('embed-') ? b.key.slice(6) : '')))";

        return [
            'type' => 'basic',
            'name' => 'Span',
            'props' => ['className' => self::C_LINKS_SLOT.' gbuilder:truncate gbuilder:text-sm gbuilder:text-gray-600 gbuilder:dark:text-gray-300', 'data-testid' => 'gbuilder-admin-box-links-{{b.key}}'],
            'children' => [
                $this->text('Span', '', self::LANG.'links.box_home', '{{b.home === true}}'),
                $this->text('Span', '', self::LANG.'links.box_none', "{{b.home !== true && {$linked}.length === 0}}"),
                $this->text('Span', '', "{{{$linked}[0]?.title ?? ''}}", "{{b.home !== true && {$linked}.length > 0}}"),
                // separate span: keep a gap after the first title ("Title and 2 more")
                $this->text('Span', 'gbuilder:ms-1', self::LANG."links.more|count={{{$linked}.length - 1}}", "{{b.home !== true && {$linked}.length > 1}}"),
            ],
        ];
    }

    /**
     * List notice: pages still holding the code of a template that no longer exists (they show nothing there).
     *
     * @return array<string, mixed>
     */
    private function orphanNotice(): array
    {
        $orphans = '('.self::LPAGES.".filter((p) => p.codes.some((c) => !".self::LIST.".some((x) => x.key === 'embed-' + c))))";

        return [
            'type' => 'basic',
            'name' => 'P',
            'if' => "{{(bundles?.data?.length ?? 0) > 0 && {$orphans}.length > 0}}",
            'props' => ['className' => self::C_WARN, 'role' => 'status', 'data-testid' => 'gbuilder-admin-orphan-codes'],
            'text' => self::LANG."links.orphans|count={{{$orphans}.length}}",
        ];
    }

    /**
     * One linked page (iteration `lp`): title, address, "Unlink" (dimmed with the reason when the page cannot be edited).
     *
     * @return array<string, mixed>
     */
    private function linkRow(): array
    {
        $row = $this->div(self::C_LINK_ROW, [
            $this->text('Span', self::C_H3.' gbuilder:text-sm', '{{lp.title}}'),
            // the page address opens in a new tab — a site path made from the slug only (a private page may answer 404)
            [
                'type' => 'basic',
                'name' => 'A',
                'props' => [
                    'className' => self::C_PAGE_LINK,
                    'href' => "{{'/page/' + encodeURIComponent(String(lp.slug ?? ''))}}",
                    'target' => '_blank',
                    'rel' => 'noopener noreferrer',
                    'data-testid' => 'gbuilder-admin-link-open-{{lp.id}}',
                ],
                'text' => "{{'/page/' + lp.slug}}",
            ],
            $this->button(self::C_BTN_SMALL, self::LANG.'links.unlink', [$this->linkCall('DELETE', self::LINKS_BASE.'/{{lp.id}}', null, 'page_unlinked')], [
                'data-testid' => 'gbuilder-admin-link-unlink-{{lp.id}}',
            ]) + ['if' => '{{lp.can_update === true}}'],
            $this->offButton(self::C_BTN_OFF, 'links.unlink', 'links.unlink_forbidden', 'gbuilder-admin-link-unlink-off-{{lp.id}}', '{{lp.can_update !== true}}'),
        ], ['data-testid' => 'gbuilder-admin-link-row-{{lp.id}}']);
        $row['iteration'] = ['source' => '{{'.self::LINKED.'}}', 'item_var' => 'lp'];

        return $row;
    }

    /**
     * The picker line: which page, where in its body, "Link" (dimmed with the reason when that page is already linked).
     *
     * @return array<string, mixed>
     */
    private function linkForm(string $embed): array
    {
        $pick = '('.self::LPAGES.'.filter((p) => p.linkable === true))';
        // Nothing picked by hand (`gbLinkPage` empty): the page this template was linked to first, which the server
        // marks in `first`; no link at all leaves 「―」. A pick by hand — a page id, or '-' for 「―」 — wins.
        $first = '('.self::LPAGES.'.filter((p) => (p.first ?? []).includes('.self::LNAME."))[0]?.id ?? '')";
        $shown = "((_local.gbLinkPage ?? '') !== '' ? String(_local.gbLinkPage) : String({$first}))";
        $picked = "({$shown} === '-' ? '' : {$shown})";
        $already = '('.self::LINKED.".some((p) => String(p.id) === {$picked}))";
        $off = "(pageLinks?.data?.available === false || {$picked} === '')";

        return $this->div(self::C_INLINE, [
            $this->text('Label', self::C_LABEL, self::LANG.'links.pick'),
            [
                'type' => 'basic',
                'name' => 'Select',
                'props' => [
                    'className' => str_replace('gbuilder:w-full', 'gbuilder:w-auto gbuilder:min-w-48 gbuilder:max-w-md', self::C_INPUT),
                    'value' => "{{{$picked} === '' ? '-' : {$picked}}}",
                    'options' => "{{[{value: '-', label: '―'}, ...{$pick}.map((p) => ({value: String(p.id), label: p.title + ' (/page/' + p.slug + ')'}))]}}",
                    'aria-label' => self::LANG.'links.pick',
                    'data-testid' => 'gbuilder-admin-link-pick',
                ],
                'actions' => [['type' => 'change', 'handler' => 'setState', 'params' => ['target' => 'local', 'gbLinkPage' => '{{$event.target.value}}']]],
            ],
            $this->text('Label', self::C_LABEL, self::LANG.'links.where'),
            [
                'type' => 'basic',
                'name' => 'Select',
                'props' => [
                    // the input class is full width; the place picker keeps its own width on the same line
                    'className' => str_replace('gbuilder:w-full', 'gbuilder:w-auto', self::C_INPUT),
                    'value' => "{{_local.gbLinkWhere === 'start' ? 'start' : 'end'}}",
                    'options' => [['value' => 'end', 'label' => self::LANG.'links.where_end'], ['value' => 'start', 'label' => self::LANG.'links.where_start']],
                    'aria-label' => self::LANG.'links.where',
                    'data-testid' => 'gbuilder-admin-link-where',
                ],
                'actions' => [['type' => 'change', 'handler' => 'setState', 'params' => ['target' => 'local', 'gbLinkWhere' => '{{$event.target.value}}']]],
            ],
            // the server's own words: "added", or "already there, shown as linked" (nothing saved)
            $this->button(self::C_BTN_PRIMARY, self::LANG.'links.link', [$this->linkCall('POST', self::LINKS_BASE, [
                'page_id' => "{{Number({$picked} === '' ? '0' : {$picked})}}",
                'where' => "{{_local.gbLinkWhere === 'start' ? 'start' : 'end'}}",
            ], '{{response.message}}')], ['disabled' => "{{{$off}}}", 'data-testid' => 'gbuilder-admin-link-add']) + ['if' => "{{!{$already}}}"],
            // the page shown is already linked: the same button dimmed, the reason on hover and in words beside it
            $this->offButton(self::C_BTN_OFF_MD, 'links.link', 'links.already_linked', 'gbuilder-admin-link-add-off', "{{{$already}}}"),
            array_replace($this->text('Span', self::C_MUTED, self::LANG.'links.already_linked', "{{{$already}}}"), ['props' => ['className' => self::C_MUTED, 'role' => 'status', 'data-testid' => 'gbuilder-admin-link-already']]),
        ], ['data-testid' => 'gbuilder-admin-link-form'], "{{{$embed} && pageLinks?.data?.available !== false}}");
    }

    /**
     * Card notice: pages holding this template's code on a line that is not shown as the template (formatting on the
     * line — visitors see it as text). Names the pages; the line is fixed in the page editor.
     *
     * @return array<string, mixed>
     */
    private function unrecognizedNotice(string $embed): array
    {
        $pages = '('.self::LPAGES.'.filter((p) => (p.unrecognized ?? []).includes('.self::LNAME.')))';
        // the page titles are written by people: each in its own span, never inside the words' parameters
        // a comma before every page after the first, so titles with blanks stay apart
        $page = $this->text('Span', 'gbuilder:ms-1', "{{(upIndex > 0 ? ', ' : '') + up.title + ' (/page/' + up.slug + ')'}}");
        $page['iteration'] = ['source' => "{{{$pages}}}", 'item_var' => 'up', 'index_var' => 'upIndex'];

        return $this->div(self::C_WARN, [$this->text('Span', '', self::LANG.'links.unrecognized'), $page],
            ['role' => 'status', 'data-testid' => 'gbuilder-admin-link-unrecognized'], "{{{$embed} && {$pages}.length > 0}}");
    }

    /**
     * Edit view card "Pages to link".
     *
     * @return array<string, mixed>
     */
    private function linkPanel(): array
    {
        $embed = self::KEY." !== 'home'";

        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'links.title'),
            $this->text('P', self::C_MUTED, self::LANG.'links.home_fixed', '{{'.self::KEY." === 'home'}}"),
            $this->text('P', self::C_WARN, self::LANG.'links.module_missing', "{{{$embed} && pageLinks?.data?.available === false}}"),
            $this->text('P', self::C_WARN, self::LANG.'links.no_published', "{{{$embed} && pageDraft?.data?.has_published !== true}}"),
            $this->text('P', self::C_WARN, self::LANG.'links.truncated', "{{{$embed} && pageLinks?.data?.truncated === true}}"),
            $this->linkForm($embed),
            $this->unrecognizedNotice($embed),
            $this->text('P', self::C_MUTED, self::LANG.'links.none', "{{{$embed} && ".self::LINKED.'.length === 0}}'),
            $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-2', [$this->linkRow()],['data-testid' => 'gbuilder-admin-link-list'], "{{{$embed}}}"),
        ], ['data-testid' => 'gbuilder-admin-links']);
    }

    /** Link API of the template being edited (address key, `embed-` only — the server route takes nothing else) */
    public const LINKS_BASE = '/api/plugins/g7-builder/admin/pages/{{'.self::KEY.'}}/links';

    /**
     * @param  array<string, mixed>|null  $body
     * @param  string  $message  key under `messages.`, or an expression (`{{…}}`) for the success notice
     * @return array<string, mixed>
     */
    private function linkCall(string $method, string $target, ?array $body, string $message): array
    {
        return [
            'type' => 'click',
            'handler' => 'apiCall',
            'auth_required' => true,
            'target' => $target,
            'params' => ['method' => $method] + ($body !== null ? ['body' => $body] : []),
            'onSuccess' => [['handler' => 'sequence', 'actions' => [
                ['handler' => 'setState', 'params' => ['target' => 'local', 'gbLinkPage' => '']],
                ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => str_starts_with($message, '{{') ? $message : self::LANG.'messages.'.$message]],
                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageLinks']],
            ]]],
            // on refusal the list may be stale (linked elsewhere, page gone): clear the pick and read it again
            'onError' => [['handler' => 'sequence', 'actions' => [
                ['handler' => 'setState', 'params' => ['target' => 'local', 'gbLinkPage' => '']],
                ['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']],
                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageLinks']],
            ]]],
        ];
    }
}
