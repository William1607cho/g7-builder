<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Image ↔ banner (hero) — one "Image · text overlay" tile adds an image block; the block form starts with
 * "Shape: Image / Banner (hero)". Switching changes the stored block type (`image` ⇄ `hero`, both kept as they are)
 * and carries the fields that match:
 *
 *   image → hero : src → bg_image (background "image"), caption_title → title, caption → subtitle,
 *                  align left/center → align, overlay → overlay
 *   hero → image : bg_image (background "image") → src, title → caption_title (60), subtitle → caption (120),
 *                  align → align, overlay → overlay; the caption goes over the image (middle)
 *
 * A value that cannot be carried (set, not the default) is listed in a dialog first ("Fields not carried over: …");
 * with nothing to lose the switch happens at once. Older blocks and presets are not touched until switched.
 */
trait AdminShapeSwitch
{
    public const SHAPE_MODAL = 'gbuilder_shape_modal';

    /**
     * Image address `u` that the server checker (`LinkUrl::clean`, IMAGE) surely keeps — a narrower test, never a wider
     * one: not empty, at most 2048 units, no space · control · backslash · `&` (entities) · zero-width or other blank
     * character, then a site path (`/`, not `//`) or `https://` with a host and no `@`. An address it doubts only adds
     * the "Background" line to the dialog; an address it passes is one the image block can draw.
     */
    private const SHAPE_IMAGE_OK = "u.length > 0 && u.length <= 2048"
        ." && u.split('').every((ch) => [ch.charCodeAt(0)].some((c) => c > 32 && c !== 38 && c !== 92 && c !== 127 && (c < 128 || c > 160)"
        .' && c !== 5760 && (c < 8192 || c > 8205) && c !== 8232 && c !== 8233 && c !== 8239 && c !== 8287 && c !== 12288 && c !== 65279))'
        ." && ((u.startsWith('/') && !u.startsWith('//'))"
        ." || (u.toLowerCase().startsWith('https://') && [u.slice(8).split('/')[0].split('?')[0].split('#')[0]].some((h) => h !== '' && !h.includes('@'))))";

    /** Field (from-type.name) → test of a value that would be lost, on the block expression `B` */
    private const SHAPE_LOST = [
        'image' => [
            'alt' => "(B.props?.alt ?? '') !== ''",
            'decorative' => 'B.props?.decorative === true',
            'href' => "(B.props?.href ?? '') !== ''",
            'fit' => "(B.props?.fit ?? 'contain') !== 'contain'",
            'radius' => "(B.props?.radius ?? 'md') !== 'md'",
            'max_width' => "(B.props?.max_width ?? 'full') !== 'full'",
            'align' => "B.props?.align === 'right'",
            'caption_v' => "B.props?.caption_pos === 'overlay' && (B.props?.caption_v ?? 'bottom') !== 'bottom'",
        ],
        'hero' => [
            'eyebrow' => "(B.props?.eyebrow ?? '') !== ''",
            'title' => "String(B.props?.title ?? '').length > 60",
            // the caption is one line: line breaks of the subtitle are lost too
            'subtitle' => "String(B.props?.subtitle ?? '').length > 120 || String(B.props?.subtitle ?? '').includes('\\n')",
            // no usable background image (other background kind, empty address, or an address the checker drops):
            // the image block draws nothing without an address, so its words would vanish
            'background' => "((B.props?.title ?? '') !== '' || (B.props?.subtitle ?? '') !== '')"
                ." && !(B.props?.background === 'image' && typeof B.props?.bg_image === 'string' && [B.props.bg_image].some((u) => ".self::SHAPE_IMAGE_OK.'))',
            'buttons' => '(B.props?.buttons?.length ?? 0) > 0',
            'heading' => "(B.props?.heading ?? 'h1') !== 'h1'",
            'height' => "(B.props?.height ?? 'md') !== 'md'",
            'bg_color' => "B.props?.background === 'color' && (B.props?.bg_color ?? '') !== ''",
        ],
    ];

    /**
     * The lost-field list for a block expression (`blk` in the form, `b` in the dialog).
     */
    private function shapeLost(string $from, string $b): string
    {
        $parts = [];
        foreach (self::SHAPE_LOST[$from] as $name => $test) {
            $parts[] = '('.str_replace('B.', $b.'.', $test).") ? '{$from}.{$name}' : ''";
        }

        return '['.implode(', ', $parts)."].filter((x) => x !== '')";
    }

    /**
     * The switched block for a block expression `b`.
     */
    private function shapeConvert(string $to): string
    {
        if ($to === 'hero') {
            $defaults = $this->defaultsLiteral($this->blocks->get('hero')->fields());

            return "{id: b.id, type: 'hero', props: {...{$defaults}, title: String(b.props?.caption_title ?? ''), subtitle: String(b.props?.caption ?? ''),"
                ." align: (b.props?.align === 'left' ? 'left' : 'center'), background: ((b.props?.src ?? '') !== '' ? 'image' : 'none'),"
                ." bg_image: (b.props?.src ?? ''), overlay: (b.props?.overlay ?? '60')}}";
        }

        $defaults = $this->defaultsLiteral($this->blocks->get('image')->fields());

        return "{id: b.id, type: 'image', props: {...{$defaults}, src: (b.props?.background === 'image' ? (b.props?.bg_image ?? '') : ''),"
            ." caption_pos: 'overlay', caption_v: 'middle', caption_title: String(b.props?.title ?? '').slice(0, 60),"
            ." caption: String(b.props?.subtitle ?? '').slice(0, 120), align: (b.props?.align === 'left' ? 'left' : 'center'), overlay: (b.props?.overlay ?? '60')}}";
    }

    /**
     * Block form head for image and hero: "Shape: Image / Banner (hero)".
     *
     * @return array<string, mixed>
     */
    private function shapeSwitch(): array
    {
        $buttons = [];
        foreach (['image' => 'hero', 'hero' => 'image'] as $from => $to) {
            $lost = $this->shapeLost($from, 'blk');
            $buttons[] = [
                'type' => 'basic',
                'name' => 'Button',
                'props' => [
                    'type' => 'button',
                    'className' => self::C_BTN_SMALL.' gbuilder:aria-pressed:border-blue-700 gbuilder:aria-pressed:bg-blue-700 gbuilder:aria-pressed:text-white',
                    'aria-pressed' => "{{blk.type === '{$to}'}}",
                    'data-testid' => "gbuilder-admin-shape-{$to}",
                ],
                'actions' => [[
                    'type' => 'click',
                    'handler' => 'sequence',
                    'actions' => [
                        ['handler' => 'setState', 'params' => ['target' => 'global', 'gbShape' => null]],
                        ['handler' => 'setState', 'params' => ['target' => 'global', 'gbShape' => ['s' => '{{'.$this->sel().'}}', 'c' => '{{ci}}', 'b' => '{{bi}}', 'to' => $to, 'lost' => "{{{$lost}}}"]]],
                        // nothing to lose: switch at once; otherwise the dialog lists what goes
                        ['if' => "{{blk.type === '{$from}' && ({$lost}).length === 0}}", 'handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.$this->mapBlock($this->shapeConvert($to)).'}}', 'dirty' => true]],
                        ['if' => "{{blk.type === '{$from}' && ({$lost}).length > 0}}", 'handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.self::S.'}}']],
                        ['if' => "{{blk.type === '{$from}' && ({$lost}).length > 0}}", 'handler' => 'openModal', 'target' => self::SHAPE_MODAL],
                    ],
                ]],
                'text' => self::LANG.'shape_'.$to,
            ];
        }

        return $this->div(self::C_INLINE, [$this->text('Span', self::C_LABEL, self::LANG.'shape'), ...$buttons], [
            'role' => 'group',
            'aria-label' => self::LANG.'shape',
            'data-testid' => 'gbuilder-admin-shape',
        ], "{{blk.type === 'image' || blk.type === 'hero'}}");
    }

    /**
     * @return array<string, mixed>
     */
    private function shapeModal(): array
    {
        $names = [];
        foreach (self::SHAPE_LOST as $from => $fields) {
            foreach (array_keys($fields) as $name) {
                $names[] = $this->text('Span', 'gbuilder:rounded gbuilder:bg-gray-100 gbuilder:px-2 gbuilder:py-0.5 gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:bg-gray-700 gbuilder:dark:text-gray-100',
                    self::LANG."field.{$from}.{$name}", "{{(_global.gbShape?.lost ?? []).includes('{$from}.{$name}')}}");
            }
        }

        $apply = [];
        foreach (['hero', 'image'] as $to) {
            $sections = self::PARENT_S.'.map((x, i) => i === (_global.gbShape?.s ?? -1) ? {...x, columns: x.columns.map((c, k) => k === (_global.gbShape?.c ?? -1)'
                .' ? {...c, blocks: c.blocks.map((b, j) => j === (_global.gbShape?.b ?? -1) ? ('.$this->shapeConvert($to).') : b)} : c)} : x)';
            $apply[] = ['if' => "{{_global.gbShape?.to === '{$to}'}}", 'handler' => 'setState', 'params' => ['target' => '$parent._local', 'sections' => '{{'.$sections.'}}', 'dirty' => true]];
        }

        return [
            'id' => self::SHAPE_MODAL,
            'type' => 'composite',
            'name' => 'Modal',
            'props' => ['title' => self::LANG.'modal.shape_title', 'size' => 'sm'],
            'children' => [
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-3', [
                    $this->text('P', 'gbuilder:text-sm gbuilder:font-medium gbuilder:text-gray-900 gbuilder:dark:text-gray-100', self::LANG.'modal.shape_lost'),
                    $this->div('gbuilder:flex gbuilder:flex-wrap gbuilder:gap-1', $names, ['data-testid' => 'gbuilder-admin-shape-lost']),
                    $this->text('P', 'gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:text-gray-100', self::LANG.'modal.shape_confirm'),
                    $this->div('gbuilder:flex gbuilder:justify-end gbuilder:gap-2', [
                        $this->button(self::C_BTN, self::LANG.'modal.cancel', [['type' => 'click', 'handler' => 'closeModal', 'target' => self::SHAPE_MODAL]]),
                        $this->button(self::C_BTN_PRIMARY, self::LANG.'modal.confirm', [[
                            'type' => 'click',
                            'handler' => 'sequence',
                            // parent state first, then close (engine modal-usage rule)
                            'actions' => [...$apply, ['handler' => 'closeModal', 'target' => self::SHAPE_MODAL]],
                        ]], ['data-testid' => self::SHAPE_MODAL.'-confirm']),
                    ]),
                ]),
            ],
        ];
    }
}
