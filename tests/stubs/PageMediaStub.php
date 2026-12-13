<?php

namespace Modules\Sirsoft\Page\Services;

if (! class_exists(PageContentMediaService::class, false)) {
    /** Test stand-in for the page module's content media service: only `normalizeContent()`, with the module's rule */
    class PageContentMediaService
    {
        public function normalizeContent(mixed $content): mixed
        {
            $one = static fn (mixed $html): mixed => is_string($html)
                ? (preg_replace_callback(
                    '#(?<quote>["\'])(?<url>(?:https?://[^"\'/\s]+)?/api/modules/sirsoft-page/pages/content-media/(?<hash>[A-Za-z0-9]{12}))(?:\?[^"\']*)?(?P=quote)#',
                    static fn (array $m): string => $m['quote'].$m['url'].$m['quote'],
                    $html,
                ) ?? $html)
                : $html;

            return is_array($content) ? array_map($one, $content) : $one($content);
        }
    }
}
