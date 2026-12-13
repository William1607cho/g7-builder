<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Plugins\G7\Builder\Embed\CodeGuard;
use Plugins\G7\Builder\Support\BuilderPermission;
use Throwable;

/**
 * Page module save filters (`sirsoft-page.page.filter_create_data`, `filter_update_data`): a template code that is new in
 * a page body, or that the page draws after the save and did not before, is saved only for someone with the builder
 * permission ({@see CodeGuard}). Otherwise the save is refused with a field message on `content`
 * (a validation error — the page editor shows it, nothing is written).
 *
 * The builder's own page linking saves through the same page service as the signed-in builder manager, so it passes.
 * With no signed-in person (a console command or a job) nothing is refused. When the permission cannot be read, the
 * person is taken as not holding it (safe side).
 */
class TemplateCodeGuardListener implements HookListenerInterface
{
    public const HOOKS = ['sirsoft-page.page.filter_create_data', 'sirsoft-page.page.filter_update_data'];

    /** The page module's content media service (optional — read by class name, the builder does not depend on it) */
    private const MEDIA = 'Modules\\Sirsoft\\Page\\Services\\PageContentMediaService';

    public static function getSubscribedHooks(): array
    {
        return [
            self::HOOKS[0] => ['method' => 'onCreate', 'type' => 'filter', 'priority' => 30],
            self::HOOKS[1] => ['method' => 'onUpdate', 'type' => 'filter', 'priority' => 30],
        ];
    }

    public function handle(...$args): void {}

    /**
     * @param  mixed  $data  the new page's fields
     */
    public function onCreate(mixed $data = null): mixed
    {
        $fields = is_array($data) ? $data : [];
        self::guard(null, $fields['content'] ?? null, 'html', self::mode($fields, 'html'));

        return $data;
    }

    /**
     * @param  mixed  $data  the fields being saved
     * @param  mixed  $page  the page model before the save
     */
    public function onUpdate(mixed $data = null, mixed $page = null): mixed
    {
        if (is_array($data) && (array_key_exists('content', $data) || array_key_exists('content_mode', $data))) {
            $old = self::before($page, 'content');
            $oldMode = self::before($page, 'content_mode');
            $new = array_key_exists('content', $data) ? $data['content'] : $old;
            self::guard($old, $new, $oldMode, self::mode($data, $oldMode));
        }

        return $data;
    }

    /**
     * A field of the page before the save — one that cannot be read counts as missing (a missing body is empty, so every
     * code in the new body is then new; a missing mode is html, the page module's default)
     */
    private static function before(mixed $page, string $field): mixed
    {
        try {
            return is_object($page) ? ($page->{$field} ?? null) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The body mode after the save: the saved field when it is there (empty is html, as the page module shows it), else
     * the one before
     *
     * @param  array<mixed>  $data
     */
    private static function mode(array $data, mixed $before): string
    {
        $mode = array_key_exists('content_mode', $data) ? $data['content_mode'] : $before;

        return is_string($mode) && $mode !== '' ? $mode : 'html';
    }

    private static function guard(mixed $old, mixed $new, mixed $oldMode, string $newMode): void
    {
        $oldMode = is_string($oldMode) && $oldMode !== '' ? $oldMode : 'html';
        $builder = self::builder();
        $refused = $builder === false ? CodeGuard::refused($old, $new, $builder, $oldMode, $newMode, self::stored($new)) : [];
        if ($refused !== []) {
            throw ValidationException::withMessages([
                'content' => [(string) __('g7-builder::messages.embed_code_needs_builder', ['name' => implode(', ', $refused)])],
            ]);
        }
    }

    /**
     * The new body as the page module will store it ({@see MEDIA} `normalizeContent()`). Without the module, or when that
     * fails, nothing (the body as sent is checked either way).
     */
    private static function stored(mixed $content): mixed
    {
        if ($content === null || ! class_exists(self::MEDIA)) {
            return null;
        }
        try {
            $media = app(self::MEDIA);

            return is_object($media) && method_exists($media, 'normalizeContent') ? $media->normalizeContent($content) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** true / false: the signed-in person holds the builder permission or not; null: nobody is signed in */
    private static function builder(): ?bool
    {
        try {
            $user = Auth::user();

            return $user === null ? null : BuilderPermission::heldBy($user);
        } catch (Throwable) {
            return false;
        }
    }
}
