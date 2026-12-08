<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Reads a YouTube address — pure functions on the string, nothing is fetched.
 *
 * Taken: a video (`watch?v=`, `youtu.be/`, `shorts/`, `embed/`, `live/`) on the YouTube hosts ({@see HOSTS}), or a
 * playlist on its own (`playlist?list=`, `embed/videoseries?list=`). `http` is read like `https`. A start time
 * (`t=` in seconds or `1h2m3s`, or `start=`) is kept up to {@see START_MAX}; every other parameter is dropped.
 * Refused: anything that is not plain printable ASCII once the ends are trimmed, HTML entities, a backslash, user
 * information or a port, any other host, channel and other pages, a video id that is not 11 id letters.
 *
 * What is used on a page is never the text that was typed: the player address, the address to watch it on YouTube and
 * the thumbnail address are each put together from the checked id and start time.
 */
final class YoutubeUrl
{
    public const MAX_LENGTH = 2048;

    /** Longest start time taken, in seconds (12 hours) */
    public const START_MAX = 43200;

    public const HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com'];

    /** The player: YouTube's host that sets no cookies until the video is played */
    public const EMBED = 'https://www.youtube-nocookie.com/embed/';

    public const WATCH = 'https://www.youtube.com/';

    /** Thumbnail of a video (480 × 360, there for every video) */
    public const THUMB = 'https://i.ytimg.com/vi/%s/hqdefault.jpg';

    private const VIDEO_ID = '/^[A-Za-z0-9_-]{11}$/D';

    private const LIST_ID = '/^[A-Za-z0-9_-]{2,64}$/D';

    /**
     * @return array{ok: bool, reason: string|null, kind: string|null, id: string, start: int, vertical: bool, embed: string, watch: string, thumb: string, url: string}
     *         reason: empty · text · scheme · authority · host · shape · id · start;
     *         kind: video · playlist; vertical: a shorts address; url: the address as typed, ends trimmed
     */
    public static function parse(mixed $raw): array
    {
        $url = is_string($raw) ? preg_replace('/^[ \t\r\n\x{00A0}]+|[ \t\r\n\x{00A0}]+$/u', '', $raw) : '';
        if (! is_string($url) || $url === '' || strlen($url) > self::MAX_LENGTH) {
            return self::fail(is_string($raw) && $url === null ? 'text' : 'empty');
        }
        // plain printable ASCII only: no control characters, spaces or look-alike letters; no backslash, no entities
        if (preg_match('/[^\x21-\x7E]|\\\\/', $url) === 1 || html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $url) {
            return self::fail('text');
        }
        if (preg_match('~^https?://([^/?#]*)([^?#]*)(?:\?([^#]*))?~i', $url, $m) !== 1) {
            return self::fail('scheme');
        }
        if (str_contains($m[1], '@') || str_contains($m[1], ':')) {
            return self::fail('authority');
        }
        $host = strtolower($m[1]);
        if (! in_array($host, self::HOSTS, true)) {
            return self::fail('host');
        }

        $parts = array_values(array_filter(explode('/', $m[2]), static fn (string $p): bool => $p !== ''));
        $query = self::query($m[3] ?? '');
        $one = static fn (string $key): ?string => count($query[$key] ?? []) === 1 ? $query[$key][0] : null;

        $video = null;
        $vertical = false;
        if ($host === 'youtu.be') {
            $video = count($parts) === 1 ? $parts[0] : null;
        } elseif ($parts === ['watch']) {
            $video = $one('v');
        } elseif ($parts === ['playlist'] || $parts === ['embed', 'videoseries']) {
            return self::playlist($one('list'), $url);
        } elseif (count($parts) === 2 && in_array($parts[0], ['shorts', 'embed', 'live'], true)) {
            $video = $parts[1];
            $vertical = $parts[0] === 'shorts';
        }
        if ($video === null) {
            return self::fail('shape');
        }
        if (preg_match(self::VIDEO_ID, $video) !== 1 || strtolower($video) === 'videoseries') {
            return self::fail('id');
        }

        $start = self::start(isset($query['t']) ? $query['t'][0] : ($query['start'][0] ?? null));
        if ($start === null) {
            return self::fail('start');
        }

        return self::video($video, $start, $vertical, $url);
    }

    /**
     * The same video from another start time (a start time set on its own wins over the one in the address).
     * Anything but a read video, or a time outside 1–{@see START_MAX}, is given back as it is.
     *
     * @param  array{ok: bool, reason: string|null, kind: string|null, id: string, start: int, vertical: bool, embed: string, watch: string, thumb: string, url: string}  $read
     * @return array{ok: bool, reason: string|null, kind: string|null, id: string, start: int, vertical: bool, embed: string, watch: string, thumb: string, url: string}
     */
    public static function from(array $read, int $start): array
    {
        if ($read['ok'] !== true || $read['kind'] !== 'video' || $start < 1 || $start > self::START_MAX || preg_match(self::VIDEO_ID, $read['id']) !== 1) {
            return $read;
        }

        return self::video($read['id'], $start, $read['vertical'], $read['url']);
    }

    /**
     * @return array{ok: bool, reason: string|null, kind: string|null, id: string, start: int, vertical: bool, embed: string, watch: string, thumb: string, url: string}
     */
    private static function video(string $id, int $start, bool $vertical, string $url): array
    {
        return [
            'ok' => true, 'reason' => null, 'kind' => 'video', 'id' => $id, 'start' => $start, 'vertical' => $vertical,
            'embed' => self::EMBED.$id.($start > 0 ? '?start='.$start : ''),
            'watch' => self::WATCH.($vertical ? 'shorts/'.$id : 'watch?v='.$id.($start > 0 ? '&t='.$start.'s' : '')),
            'thumb' => sprintf(self::THUMB, $id),
            'url' => $url,
        ];
    }

    /** The address to store: as typed with the ends trimmed, or '' when it is not taken. */
    public static function clean(mixed $value): string
    {
        return self::parse($value)['url'];
    }

    /** Something was typed and it is not taken (for the note in the admin form). */
    public static function rejected(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && ! self::parse($value)['ok'];
    }

    /**
     * @return array{ok: bool, reason: string|null, kind: string|null, id: string, start: int, vertical: bool, embed: string, watch: string, thumb: string, url: string}
     */
    private static function playlist(?string $list, string $url): array
    {
        if ($list === null) {
            return self::fail('shape');
        }
        if (preg_match(self::LIST_ID, $list) !== 1) {
            return self::fail('id');
        }

        return [
            'ok' => true, 'reason' => null, 'kind' => 'playlist', 'id' => $list, 'start' => 0, 'vertical' => false,
            'embed' => self::EMBED.'videoseries?list='.$list,
            'watch' => self::WATCH.'playlist?list='.$list,
            // a playlist has no thumbnail address that can be told from its id
            'thumb' => '',
            'url' => $url,
        ];
    }

    /**
     * Seconds of a start time (`90`, `90s`, `1m30s`, `1h2m3s`); 0 when there is none; null when it cannot be read or
     * is past {@see START_MAX}.
     */
    private static function start(?string $value): ?int
    {
        if ($value === null) {
            return 0;
        }
        if ($value === '' || preg_match('/^(?:(\d{1,2})h)?(?:(\d{1,4})m)?(?:(\d{1,6})s?)?$/D', $value, $m) !== 1) {
            return null;
        }
        $total = (int) ($m[1] ?? 0) * 3600 + (int) ($m[2] ?? 0) * 60 + (int) ($m[3] ?? 0);

        return $total <= self::START_MAX ? $total : null;
    }

    /**
     * @return array<string, list<string>> every value of every key, decoded once
     */
    private static function query(string $query): array
    {
        $out = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $out[urldecode($key)][] = urldecode($value);
        }

        return $out;
    }

    /**
     * @return array{ok: bool, reason: string|null, kind: string|null, id: string, start: int, vertical: bool, embed: string, watch: string, thumb: string, url: string}
     */
    private static function fail(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason, 'kind' => null, 'id' => '', 'start' => 0, 'vertical' => false, 'embed' => '', 'watch' => '', 'thumb' => '', 'url' => ''];
    }
}
