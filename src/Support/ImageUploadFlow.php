<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\ImageSizes;
use Plugins\G7\Builder\Store\RefUsage;
use Throwable;

/**
 * What an image upload or delete answers — no HTTP here, so the decisions are testable. The controller turns the result
 * into the JSON response (message key in the plugin's `messages` file).
 *
 * Upload: check the file ({@see ImageUpload}) → make the copies ({@see ImageEncoder}, or the function given) → check
 * every copy again by its own header (planned name, planned size, one frame, nothing after it) → store the copies.
 * The uploaded bytes themselves are never stored.
 *
 * Names: an image gets a random name plus the size of its largest stored copy ({@see ImageRef}) — for an original up
 * to 2560 wide that is the original's own size. No value computed from the file's content is in the name, so holding a file
 * does not tell its address.
 * The same content uploaded again is found by its content hash, which only the store remembers ({@see ImageFileStore::find()}).
 *
 * @phpstan-type Result array{status: int, message: string, data: array<string, mixed>, error: Throwable|null}
 */
final class ImageUploadFlow
{
    private const OUT_TYPES = ['webp', 'jpg', 'png'];

    /** How many random names are tried before giving up (one taken already is next to impossible) */
    private const NAME_TRIES = 3;

    /** @var \Closure(): string */
    private readonly \Closure $token;

    /**
     * @param  callable|null  $token  gives the 32 hex digits of a new name; random by default, fixed in tests
     */
    public function __construct(private readonly ImageFileStore $files, ?callable $token = null)
    {
        $this->token = $token !== null ? $token(...) : static fn (): string => bin2hex(random_bytes(16));
    }

    /**
     * @param  callable|null  $make  (bytes, type, plan, orientation) →['ext' => …, 'files' => [l · x · s1…s9 => bytes]] or null when
     *                               the server cannot make copies; replaces the server encoder in tests
     * @return Result
     */
    public function upload(string $bytes, string $extension, ?callable $make = null): array
    {
        $check = ImageUpload::inspect($bytes, $extension);
        if (! $check['ok']) {
            return self::result(422, 'image_rejected_'.$check['reason']);
        }

        $type = (string) $check['type'];
        // every size is counted from the largest stored copy: that size is what a name carries
        $plan = ImageSizes::stored($check['width'], $check['height']);
        [$width, $height] = $plan['source'];
        $key = hash('sha256', $bytes);
        $meta = ['width' => $width, 'height' => $height, 'has_square' => $plan['square']];

        // the same content uploaded again: the copies already kept are used (whatever format they were stored in)
        $known = $this->files->find($key);
        if ($known !== null) {
            return self::result(200, 'image_reused', ['name' => $known, 'url' => ImageRef::PREFIX.$known, 'reused' => true] + $meta);
        }

        try {
            $made = $make !== null ? $make($bytes, $type, $plan, $check['orientation']) : ImageEncoder::make($bytes, $type, $plan, $check['orientation']);
        } catch (Throwable $e) {
            return self::result(422, 'image_rejected_content', [], $e);
        }
        if ($made === null) {
            return self::result(422, 'image_rejected_unsupported');
        }

        $ext = is_string($made['ext'] ?? null) ? $made['ext'] : '';
        if (! in_array($ext, self::OUT_TYPES, true)) {
            return self::result(422, 'image_rejected_content');
        }
        try {
            $base = $this->freeName($width, $height, $ext);
        } catch (Throwable $e) {
            return self::result(500, 'image_save_failed', [], $e);
        }
        $named = $base !== null ? self::named($base, $ext, $plan, is_array($made['files'] ?? null) ? $made['files'] : []) : null;
        if ($base !== null && $named === null) {
            return self::result(422, 'image_rejected_content');
        }
        if ($named === null) {
            return self::result(500, 'image_save_failed');
        }

        try {
            $saved = $this->files->put($base, $named, $key);
        } catch (Throwable $e) {
            return self::result(500, 'image_save_failed', [], $e);
        }

        return self::result(201, 'image_uploaded', $saved + ['reused' => false] + $meta);
    }

    /**
     * A name no stored image has: a new random value (never anything of the upload) with the size of the largest copy.
     * Null when no try gives a name of the stored shape ({@see ImageRef::fileNames()}) that is still free — nothing is
     * stored then.
     */
    private function freeName(int $width, int $height, string $ext): ?string
    {
        for ($i = 0; $i < self::NAME_TRIES; $i++) {
            $base = ImageRef::baseName(($this->token)(), $width, $height, $ext);
            if (ImageRef::fileNames($base) !== [] && ! $this->files->exists($base)) {
                return $base;
            }
        }

        return null;
    }

    /**
     * @param  string  $usage  {@see RefUsage} current · history · unused
     * @param  bool  $confirmed  `?confirm=history` was sent
     * @return Result
     */
    public function delete(string $base, string $usage, bool $confirmed): array
    {
        // copies an earlier delete could not take away count as there: deleting again clears them
        if (! $this->files->any($base)) {
            return self::result(404, 'image_not_found');
        }
        if ($usage === RefUsage::CURRENT) {
            return self::result(409, 'image_in_use');
        }
        if ($usage === RefUsage::HISTORY && ! $confirmed) {
            return self::result(409, 'image_history_confirm');
        }

        // something was there: when a copy is left, the answer says so instead of "no such image"
        return $this->files->delete($base) ? self::result(200, 'image_deleted', ['deleted' => true]) : self::result(500, 'image_delete_failed');
    }

    /**
     * The copies under their stored names, or null unless they are exactly the planned set: every planned copy and
     * nothing else, each of the stored type and the planned size, one frame, nothing after the image.
     *
     * @param  array{l: array{0: int, 1: int}, x: array{0: int, 1: int}|null, square: bool}  $plan
     * @param  array<mixed>  $files
     * @return array<string, string>|null
     */
    private static function named(string $base, string $ext, array $plan, array $files): ?array
    {
        $want = ['l' => $plan['l']];
        if ($plan['x'] !== null) {
            $want['x'] = $plan['x'];
        }
        if ($plan['square']) {
            foreach (ImageSizes::FOCI as $f) {
                $want['s'.$f] = [ImageSizes::SQUARE, ImageSizes::SQUARE];
            }
        }
        if (array_keys($files) !== array_keys($want)) {
            return null;
        }

        $names = ImageRef::fileNames($base);
        if (count($names) !== count($want)) {
            return null;
        }
        $out = [];
        $i = 0;
        foreach ($want as $key => [$w, $h]) {
            $bytes = $files[$key];
            $head = is_string($bytes) ? ImageHeader::read($bytes) : null;
            if ($head === null || $head['type'] !== $ext || $head['width'] !== $w || $head['height'] !== $h || $head['animated'] || $head['trailing']) {
                return null;
            }
            $out[$names[$i++]] = $bytes;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Result
     */
    private static function result(int $status, string $message, array $data = [], ?Throwable $error = null): array
    {
        return ['status' => $status, 'message' => $message, 'data' => $data, 'error' => $error];
    }
}
