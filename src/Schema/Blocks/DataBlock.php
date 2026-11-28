<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * 요청마다 데이터를 채우는 블록(1c — 게시판 목록 5종·HTML).
 *
 * 공통 칸: 제목(일반 텍스트 60자, 비우면 종류 기본 제목), 아이콘(목록 안), 그 밖은 종류마다.
 * `view()` 는 표시용 값(제목·아이콘·감싸개 클래스)과 데이터 입력 `_data`(정제된 칸 값)만 돌려준다.
 * 글 목록·HTML 은 {@see \Plugins\G7\Builder\View\BlockDataService} 가 요청마다 채우고 `_data` 를 지운다
 * (뼈대 캐시는 사용자와 무관해야 하므로 글 목록을 넣지 않는다).
 *
 * 블록 노드의 정적 클래스는 overlay(`resources/extensions/home.json`)에 있다 — 종류마다 모양이 고정이라 서버가 보낼 것이 없다.
 */
abstract class DataBlock implements BlockType
{
    /** 공통 카드 감싸개(home-widgets `.g7hw-w-*` 카드와 같은 모양) */
    public const CARD = 'gbuilder:min-w-0 gbuilder:rounded-xl gbuilder:border gbuilder:border-gray-100 gbuilder:bg-white gbuilder:p-5 gbuilder:shadow-sm gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    public const TITLE_MAX = 60;

    /** 기본 아이콘(아이콘 목록 안) */
    abstract protected function defaultIcon(): string;

    /**
     * 요청별 데이터 제공자 클래스({@see \Plugins\G7\Builder\Data\Blocks\BlockData} 구현) — 블록 파일과 짝(한 블록 = 선언 + 제공자).
     *
     * @return class-string
     */
    abstract public function dataClass(): string;

    /**
     * 종류 전용 칸(공통 칸 뒤에 붙는다).
     *
     * @return array<string, array<string, mixed>>
     */
    abstract protected function ownFields(): array;

    public function fields(): array
    {
        return [
            'title' => ['kind' => 'text', 'max' => self::TITLE_MAX, 'default' => ''],
            'icon' => ['kind' => 'icon', 'default' => $this->defaultIcon()],
        ] + $this->ownFields();
    }

    public function view(array $props, ?string $tone = null): array
    {
        $data = [];

        foreach (array_keys($this->ownFields()) as $name) {
            $data[$name] = $props[$name] ?? null;
        }

        return [
            'title' => (string) ($props['title'] ?? ''),
            'icon' => is_string($props['icon'] ?? null) && $props['icon'] !== '' ? $props['icon'] : $this->defaultIcon(),
            'wrap_class' => $this->wrapClass(),
            // 카드 머리(제목·아이콘)를 그릴지, 공통 빈 목록 문구(`items` 가 비면)를 쓸지 — overlay 노드 조건
            'card' => $this->card(),
            'list' => $this->sharedEmpty(),
            '_data' => $data,
        ];
    }

    protected function wrapClass(): string
    {
        return self::CARD;
    }

    /** 카드 머리(제목 줄)를 그리는 블록인가 — 티커는 띠 안에 제목을 둔다 */
    protected function card(): bool
    {
        return true;
    }

    /** `items` 목록 하나에 공통 빈 문구를 쓰는 블록인가 — 인기글(기간별)·HTML 은 아니다 */
    protected function sharedEmpty(): bool
    {
        return false;
    }
}
