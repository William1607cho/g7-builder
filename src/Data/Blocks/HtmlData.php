<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Schema\HtmlCleaner;

/**
 * HTML 블록 데이터 — 출력 때 정제 한 번 더(명령서 1c 4-2 「저장 때 1회 + 출력 때 1회」의 출력 쪽).
 * 원본: g7-home-widgets v0.5.0 src/Home/Widgets/HtmlWidget.php `data()`(같은 정제기 `HomeHtml::sanitize`).
 */
final class HtmlData implements BlockData
{
    public function type(): string
    {
        return 'html';
    }

    public function usesBoards(): bool
    {
        return false;
    }

    public function data(array $input, array $boards, Audience $audience): array
    {
        return ['html' => HtmlCleaner::clean($input['html'] ?? '')];
    }
}
