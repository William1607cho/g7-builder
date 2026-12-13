<?php

namespace Plugins\G7\Builder\Support;

use App\Enums\ExtensionStatus;
use App\Enums\PermissionType;
use App\Helpers\PermissionHelper;
use App\Models\Module;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Models\PageVersion;
use Modules\Sirsoft\Page\Services\PageService;
use Throwable;

/**
 * {@see PageGateway} over the core page module (sirsoft-page). No core code is changed and nothing is written to
 * the database directly: the body is saved with `PageService::updatePage()` — the same call the core admin page
 * screen makes — so version history, hooks (activity log, SEO cache clearing, sitemap) and scope checks run as
 * for a core save. Edit right = the core admin route rule: `sirsoft-page.pages.update` (admin) and its scope.
 */
final class CorePageGateway implements PageGateway
{
    private const UPDATE = 'sirsoft-page.pages.update';

    private ?bool $available = null;

    private bool $versionsFailed = false;

    /** The module's classes exist and its row is active (read once per request) */
    public function available(): bool
    {
        if ($this->available !== null) {
            return $this->available;
        }

        $active = false;
        if (class_exists(Page::class) && class_exists(PageService::class)) {
            try {
                $active = Module::query()->where('identifier', 'sirsoft-page')->where('status', ExtensionStatus::Active->value)->exists();
            } catch (Throwable $e) {
                SafeLog::warning('page module check failed', $e);
            }
        }

        return $this->available = $active;
    }

    public function pages(int $limit, int $afterId = 0): array
    {
        if (! $this->available()) {
            return [];
        }

        return Page::query()->where('id', '>', max(0, $afterId))->orderBy('id')->limit(max(1, $limit))->get()
            ->map(fn (Page $p): array => $this->shape($p))->values()->all();
    }

    public function find(int $id): ?array
    {
        if (! $this->available()) {
            return null;
        }
        $page = Page::query()->find($id);

        return $page === null ? null : $this->shape($page);
    }

    public function versions(int $id, int $limit, int $offset = 0): array
    {
        if ($this->versionsFailed || ! $this->available() || ! class_exists(PageVersion::class)) {
            return [];
        }

        try {
            return PageVersion::query()->where('page_id', $id)->orderByDesc('version')->orderByDesc('id')
                ->offset(max(0, $offset))->limit(max(1, $limit))->get(['id', 'version', 'content', 'created_at'])
                ->map(static function (PageVersion $v): array {
                    $content = $v->content;

                    return ['at' => (int) ($v->created_at?->getTimestamp() ?? 0), 'content' => is_array($content) ? $content : (string) $content];
                })->values()->all();
        } catch (Throwable $e) {
            // the history only orders the linked pages; without it the lowest page number is used.
            // One line in the log, and no further tries in this request.
            $this->versionsFailed = true;
            SafeLog::warning('page versions read failed', $e);

            return [];
        }
    }

    public function saveContent(int $id, array|string $content): int
    {
        $page = Page::query()->findOrFail($id);
        $saved = app(PageService::class)->updatePage($page, ['content' => $content]);

        return (int) $saved->current_version;
    }

    /**
     * @return array{id: int, slug: string, title: string, locales: list<string>, mode: string, content: array<string, string>|string, can_update: bool}
     */
    private function shape(Page $page): array
    {
        $content = $page->content;

        return [
            'id' => (int) $page->id,
            'slug' => (string) $page->slug,
            'title' => self::title($page),
            'locales' => self::locales($page),
            'mode' => $page->content_mode === 'text' ? 'text' : 'html',
            'content' => is_array($content) ? $content : (string) $content,
            'can_update' => $this->canUpdate($page),
        ];
    }

    /** The title in the current locale; the slug when there is none */
    private static function title(Page $page): string
    {
        $title = trim((string) ($page->getLocalizedTitle() ?? ''));

        return $title !== '' ? $title : (string) $page->slug;
    }

    /**
     * The locales the title is written in (a locale with an empty title does not count)
     *
     * @return list<string>
     */
    private static function locales(Page $page): array
    {
        $title = $page->title;
        if (! is_array($title)) {
            return [];
        }
        $out = [];
        foreach ($title as $locale => $text) {
            if (is_string($locale) && is_string($text) && trim($text) !== '') {
                $out[] = $locale;
            }
        }

        return $out;
    }

    private function canUpdate(Page $page): bool
    {
        $user = Auth::user();

        return $user !== null
            && method_exists($user, 'hasPermission')
            && $user->hasPermission(self::UPDATE, PermissionType::Admin) === true
            && PermissionHelper::checkScopeAccess($page, self::UPDATE, $user);
    }
}
