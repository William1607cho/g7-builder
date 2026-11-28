<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Schema\IconSet;

/**
 * 관리자 생성기 — 1c 칸 종류의 입력 부품(아이콘·게시판 선택). {@see AdminLayoutGenerator} 가 쓴다(노드 도우미는 생성기 것).
 *
 * - icon: 선택 상자(목록 = `resources/icons/icons.json`, {@see IconSet}) + 고른 아이콘 미리보기(`g7-builder.Icon`).
 * - boards: 방식 선택(전체·포함·제외) + 게시판 칩(누르면 고름/풂) + 「전체 선택」「선택 해제」 + 고른 수.
 *   home-widgets 관리자 화면의 칩 선택·전체 선택·해제 방식을 본보기로 했다. 칩 목록은 데이터 소스 `adminBoards`
 *   (관리자 API, 활성 게시판 id·이름). 방식이 「전체」면 칩을 감춘다(고른 id 는 지우지 않는다 — 다시 바꾸면 그대로).
 *
 * 깊이: 칸 감싸개가 블록 폼에서 7단이므로 부품은 8단, 칩·버튼은 9단까지(상한 10 미만).
 */
trait AdminFieldKinds
{
    /**
     * @param  callable(string): string  $update  새 값 식 → 새 sections 식
     * @return list<array<string, mixed>>
     */
    private function iconControls(string $valueExpr, callable $update, string $testid, string $default): array
    {
        // 1d-1: 기본값이 빈 값인 칸(버튼·격자 항목 아이콘)은 「없음」 선택지를 맨 앞에 두고, 없음이면 미리보기를 감춘다.
        $preview = [
            'type' => 'composite',
            'name' => 'g7-builder.Icon',
            'props' => ['name' => "{{{$valueExpr} ?? '{$default}'}}", 'className' => self::C_ICON_PREVIEW, 'data-testid' => $testid.'-preview'],
        ];

        if ($default === '') {
            $preview = ['if' => "{{({$valueExpr} ?? '') !== ''}}"] + $preview;
        }

        return [
            [
                'type' => 'basic',
                'name' => 'Select',
                'props' => ['className' => self::C_INPUT, 'value' => "{{{$valueExpr} ?? '{$default}'}}", 'options' => $this->iconOptions($default === ''), 'data-testid' => $testid],
                'actions' => [$this->edit($update('$event.target.value'), [], 'change')],
            ],
            $preview,
        ];
    }

    /**
     * @param  callable(string): string  $update
     * @return list<array<string, mixed>>
     */
    private function boardControls(string $valueExpr, callable $update, string $testid): array
    {
        $mode = "({$valueExpr}?.mode ?? 'all')";
        $ids = "({$valueExpr}?.ids ?? [])";
        $set = static fn (string $idsExpr): string => "{mode: {$mode}, ids: {$idsExpr}}";
        $modes = [];

        foreach (['all', 'only', 'exclude'] as $m) {
            $modes[] = ['value' => $m, 'label' => self::LANG.'boards.mode.'.$m];
        }

        $chip = [
            'type' => 'basic',
            'name' => 'Button',
            'iteration' => ['source' => '{{adminBoards?.data ?? []}}', 'item_var' => 'bd'],
            'props' => [
                'type' => 'button',
                'className' => "{{{$ids}.includes(bd.id) ? '".self::C_CHIP_ON."' : '".self::C_CHIP_OFF."'}}",
                'aria-pressed' => "{{{$ids}.includes(bd.id) ? 'true' : 'false'}}",
                'data-testid' => $testid.'-chip-{{bd.id}}',
            ],
            'actions' => [$this->edit($update($set("({$ids}.includes(bd.id) ? {$ids}.filter((v) => v !== bd.id) : [...{$ids}, bd.id])")))],
            'text' => '{{bd.name}}',
        ];

        $picked = "{{{$mode} !== 'all'}}";

        return [
            [
                'type' => 'basic',
                'name' => 'Select',
                'props' => ['className' => self::C_INPUT, 'value' => "{{{$mode}}}", 'options' => $modes, 'data-testid' => $testid],
                'actions' => [$this->edit($update("{mode: \$event.target.value, ids: {$ids}}"), [], 'change')],
            ],
            $this->text('P', self::C_MUTED, self::LANG.'boards.hint.only', "{{{$mode} === 'only'}}"),
            $this->text('P', self::C_MUTED, self::LANG.'boards.hint.exclude', "{{{$mode} === 'exclude'}}"),
            $this->div('gbuilder:flex gbuilder:flex-wrap gbuilder:gap-1.5', [$chip], ['data-testid' => $testid.'-chips'], $picked),
            $this->div(self::C_INLINE, [
                $this->button(self::C_BTN_SMALL, self::LANG.'boards.select_all', [$this->edit($update($set('(adminBoards?.data ?? []).map((x) => x.id)')))], ['data-testid' => $testid.'-all']),
                $this->button(self::C_BTN_SMALL, self::LANG.'boards.clear', [$this->edit($update($set('[]')))], ['data-testid' => $testid.'-clear']),
                $this->text('Span', self::C_MUTED, self::LANG.'boards.picked'),
                $this->text('Span', self::C_MUTED, "{{{$ids}.length}}"),
            ], [], $picked),
            $this->text('P', self::C_MUTED, self::LANG.'boards.none_loaded', "{{{$mode} !== 'all' && (adminBoards?.data?.length ?? 0) === 0}}"),
        ];
    }
}
