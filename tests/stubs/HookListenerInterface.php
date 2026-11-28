<?php

// 단위 테스트용 코어 계약 대역 — 코어가 없을 때만 선언한다(리스너 파일을 순수 판정 시험에 불러오기 위함).

namespace App\Contracts\Extension;

if (! interface_exists(HookListenerInterface::class, false)) {
    interface HookListenerInterface
    {
        public static function getSubscribedHooks(): array;

        public function handle(...$args): void;
    }
}
