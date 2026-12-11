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
 * a page body is saved only for someone with the builder permission ({@see CodeGuard}). Otherwise the save is refused
 * with a field message on `content` (a validation error — the page editor shows it, nothing is written).
 *
 * The builder's own page linking saves through the same page service as the signed-in builder manager, so it passes.
 * With no signed-in person (a console command or a job) nothing is refused. When the permission cannot be read, the
 * person is taken as not holding it (safe side).
 */
class TemplateCodeGuardListener implements HookListenerInterface
{
    public const HOOKS = ['sirsoft-page.page.filter_create_data', 'sirsoft-page.page.filter_update_data'];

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
        self::guard(null, is_array($data) ? ($data['content'] ?? null) : null);

        return $data;
    }

    /**
     * @param  mixed  $data  the fields being saved (`content` only when the body is saved)
     * @param  mixed  $page  the page model before the save
     */
    public function onUpdate(mixed $data = null, mixed $page = null): mixed
    {
        if (is_array($data) && array_key_exists('content', $data)) {
            self::guard(self::before($page), $data['content']);
        }

        return $data;
    }

    /** The body before the save — a body that cannot be read counts as empty (every code in the new body is then new) */
    private static function before(mixed $page): mixed
    {
        try {
            return is_object($page) ? ($page->content ?? null) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function guard(mixed $old, mixed $new): void
    {
        $refused = CodeGuard::refused($old, $new, self::builder());
        if ($refused !== []) {
            throw ValidationException::withMessages([
                'content' => [(string) __('g7-builder::messages.embed_code_needs_builder', ['name' => implode(', ', $refused)])],
            ]);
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
