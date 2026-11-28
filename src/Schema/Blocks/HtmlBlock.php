<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\HtmlCleaner;

/**
 * `html` — HTML 직접 입력(스크립트 불허). home-widgets `html` 위젯 흡수.
 *
 * 정제(명령서 1c 4-2): 저장 때 칸 종류 `html`(코어 `App\Seo\HtmlSanitizer`) + 출력 때 같은 정제기 한 번 더
 * ({@see \Plugins\G7\Builder\Data\Blocks\HtmlData}) + 화면 엔진 HtmlContent(DOMPurify)·봇 `html_content` 렌더.
 * 입력은 관리자 API(admin 권한 `g7-builder.pages.manage`)로만 들어온다.
 */
final class HtmlBlock extends DataBlock
{
    public function type(): string
    {
        return 'html';
    }

    protected function defaultIcon(): string
    {
        return 'code';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\HtmlData::class;
    }

    protected function ownFields(): array
    {
        return [
            'html' => ['kind' => 'html', 'max' => HtmlCleaner::MAX_LENGTH, 'default' => ''],
        ];
    }
}
