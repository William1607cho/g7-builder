<?php

namespace Plugins\G7\Builder\Schema;

/**
 * What the admin form is told about a media address it has just been given — pure, the same readers the sanitizer
 * and the blocks use ({@see YoutubeUrl}, {@see MapEmbed}), so the form never shows a second opinion.
 *
 * The answer is a state (`ok` · `bad` · `hint`), a message key of the plugin's `messages` file and the value it is
 * about (given back so the form can tell whether the field still holds it).
 */
final class MediaCheck
{
    public const KINDS = ['youtube', 'map'];

    /** Longest value looked at (the longer of the two fields' limits) */
    public const MAX_INPUT = MapEmbed::MAX_INPUT;

    /**
     * @return array{state: string, message: string, value: string}
     */
    public static function verdict(mixed $kind, mixed $value): array
    {
        if (! is_string($kind) || ! in_array($kind, self::KINDS, true) || ! is_string($value) || strlen($value) > self::MAX_INPUT || ! mb_check_encoding($value, 'UTF-8')) {
            return ['state' => 'bad', 'message' => 'media_bad_input', 'value' => ''];
        }

        if ($kind === 'youtube') {
            $read = YoutubeUrl::parse($value);
            if (! $read['ok']) {
                return ['state' => 'bad', 'message' => 'media_youtube_bad_'.$read['reason'], 'value' => $value];
            }
            $what = $read['kind'] === 'playlist' ? 'playlist' : ($read['vertical'] ? 'vertical' : 'video');

            return ['state' => 'ok', 'message' => 'media_youtube_'.$what, 'value' => $value];
        }

        $read = MapEmbed::parse($value);
        if ($read['ok']) {
            return ['state' => 'ok', 'message' => 'media_map_ok', 'value' => $value];
        }

        return ['state' => MapEmbed::isHint($read['reason']) ? 'hint' : 'bad', 'message' => 'media_map_bad_'.$read['reason'], 'value' => $value];
    }

    /**
     * Every message key {@see verdict()} can give (the language files must have them all).
     *
     * @return list<string>
     */
    public static function messages(): array
    {
        $out = ['media_bad_input', 'media_youtube_video', 'media_youtube_vertical', 'media_youtube_playlist', 'media_map_ok'];
        foreach (['empty', 'text', 'scheme', 'authority', 'host', 'shape', 'id', 'start'] as $r) {
            $out[] = 'media_youtube_bad_'.$r;
        }
        foreach (['empty', 'markup', 'encoding', 'scheme', 'authority', 'host', 'path', 'fragment', 'query', 'hint_short', 'hint_place', 'hint_key'] as $r) {
            $out[] = 'media_map_bad_'.$r;
        }

        return $out;
    }
}
