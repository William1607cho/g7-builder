<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * 블록 종류 하나의 선언.
 *
 * 블록을 더할 때는 이 인터페이스를 구현한 파일 하나를 만들고 {@see \Plugins\G7\Builder\Schema\BlockRegistry::defaults()}
 * 에 한 줄 등록한다(슈퍼팩의 「파일 하나 추가 + 등록」 방식).
 *
 * - `fields()`: 입력 칸·기본값·검증 규칙({@see \Plugins\G7\Builder\Schema\FieldSanitizer} 형식). 관리자 폼 생성기(1b-2)도 이 선언을 읽는다.
 * - `view()`: 정제된 props 를 화면 데이터로 바꾼다. 클래스 문자열은 서버가 정해서 보낸다(레이아웃 식은 표시에만).
 */
interface BlockType
{
    /** 블록 종류 이름(구성 JSON 의 `type`) */
    public function type(): string;

    /**
     * @return array<string, array<string, mixed>> 칸 이름 → 칸 선언
     */
    public function fields(): array;

    /**
     * @param  array<string, mixed>  $props  정제된 props
     * @param  string|null  $tone  섹션 배경 위 글자 톤({@see \Plugins\G7\Builder\Schema\Contrast}). 배경이 없으면 null
     * @return array<string, mixed> 화면 데이터(블록 노드가 읽는 값)
     */
    public function view(array $props, ?string $tone = null): array;
}
