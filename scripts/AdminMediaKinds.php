<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — the input parts of the two media address fields: `youtube` (one line) and `map_code` (a few lines,
 * the iframe from Google Maps or its address). {@see AdminLayoutGenerator} uses it (node helpers are the generator's).
 *
 * Under the input: a one-line hint, a note while the field is empty (nothing is drawn on the page), and what the
 * server made of the value — asked when the field is left ({@see MEDIA_API}), so the answer is the server's own
 * reading and not a second copy of the rules. The answer is shown only while it is about this field and the value
 * still in it (`_local.gbMedia` = {at, value, state, message}).
 *
 * Depth: the field wrapper is at 7 in the block form, so these leaves are at 8.
 */
trait AdminMediaKinds
{
    public const MEDIA_API = '/api/plugins/g7-builder/admin/media-check';

    private const C_MEDIA_OK = 'gbuilder:text-sm gbuilder:font-medium gbuilder:text-green-700 gbuilder:dark:text-green-400';

    /**
     * @param  callable(string): string  $update
     * @return list<array<string, mixed>>
     */
    private function mediaControls(string $kind, string $name, string $valueExpr, callable $update, string $testid): array
    {
        $youtube = $kind === 'youtube';
        $value = "String({$valueExpr} ?? '')";
        $key = "(blk.id + ':{$name}')";
        // compared without the ends: the value may come back trimmed
        $mine = "(_local.gbMedia?.at === {$key} && String(_local.gbMedia?.value ?? '').trim() === {$value}.trim())";

        $input = $youtube
            ? $this->input('Input', ['type' => 'text', 'inputMode' => 'url', 'maxLength' => 2048, 'spellCheck' => 'false', 'placeholder' => 'https://youtu.be/…'], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid)
            : $this->input('Textarea', ['rows' => 3, 'maxLength' => 4096, 'spellCheck' => 'false', 'placeholder' => '<iframe src="https://www.google.com/maps/embed?pb=…"></iframe>'], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid);

        // leaving the field asks the server what it makes of the value (nothing is asked for an empty field)
        $input['actions'][] = [
            'type' => 'blur',
            'if' => "{{String(\$event.target.value ?? '').trim() !== ''}}",
            'handler' => 'apiCall',
            'auth_required' => true,
            'target' => self::MEDIA_API,
            'params' => ['method' => 'POST', 'body' => ['kind' => $youtube ? 'youtube' : 'map', 'value' => '{{$event.target.value}}']],
            'onSuccess' => [[
                'handler' => 'setState',
                'params' => ['target' => 'local', 'gbMedia' => [
                    'at' => "{{{$key}}}", 'value' => '{{response.data.value}}', 'state' => '{{response.data.state}}', 'message' => '{{response.message}}',
                ]],
            ]],
            'onError' => [['handler' => 'setState', 'params' => ['target' => 'local', 'gbMedia' => null]]],
        ];

        return [
            $input,
            $this->text('P', self::C_MUTED, self::LANG.($youtube ? 'youtube_hint' : 'map_hint')),
            [
                'type' => 'basic',
                'name' => 'P',
                'if' => "{{{$mine} && _local.gbMedia?.state === 'ok'}}",
                'props' => ['className' => self::C_MEDIA_OK, 'role' => 'status', 'data-testid' => $testid.'-ok'],
                'text' => '{{_local.gbMedia?.message}}',
            ],
            [
                'type' => 'basic',
                'name' => 'P',
                'if' => "{{{$mine} && _local.gbMedia?.state !== 'ok'}}",
                'props' => ['className' => self::C_WARN, 'role' => 'status', 'data-testid' => $testid.'-bad'],
                'text' => '{{_local.gbMedia?.message}}',
            ],
            $this->text('P', self::C_MUTED, self::LANG.($youtube ? 'youtube_empty' : 'map_empty'), "{{{$value}.trim() === ''}}"),
        ];
    }
}
