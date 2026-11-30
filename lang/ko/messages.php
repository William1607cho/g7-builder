<?php

return [
    'draft_saved' => '초안을 저장했습니다.',
    'direct_saved' => '저장했습니다. 방문자 화면에 바로 반영됩니다.',
    'copied_to_draft' => '템플릿 구성을 초안으로 복사했습니다.',
    'no_published' => '발행된 구성이 없어 복사하지 않았습니다.',
    'draft_discarded' => '초안을 버렸습니다.',
    'published' => '발행했습니다.',
    'restored' => '이력을 초안으로 가져왔습니다. 확인한 뒤 발행하세요.',
    'invalid' => '구성에 오류가 있어 저장하지 않았습니다.',
    'too_large' => '구성이 너무 큽니다(상한 1MiB).',
    'no_draft' => '저장된 초안이 없습니다. 먼저 초안을 저장하세요.',
    'invalid_draft' => '저장된 초안이 올바르지 않아 발행하지 않았습니다.',
    'stale_changed' => '그 사이 템플릿이 바로 고쳐졌습니다. 다시 확인한 뒤 발행해 주세요.',
    'history_not_found' => '이력을 찾을 수 없습니다.',
    'invalid_history' => '이력 구성이 올바르지 않아 가져오지 않았습니다.',
    // 1d-2 프리셋
    'preset_applied' => '프리셋을 초안에 적용했습니다. 적용 전 구성은 이력에 백업했습니다.',
    'invalid_preset' => '알 수 없는 프리셋입니다.',
    'bundle_not_found' => '템플릿을 찾을 수 없습니다.',
    'rename_not_allowed' => '템플릿 이름은 만든 뒤 바꿀 수 없습니다. 표시 이름만 바꿀 수 있습니다.',
    'invalid_label' => '표시 이름은 1~50자로 적어 주세요(줄바꿈·제어 문자 없이).',
    'label_saved' => '표시 이름을 저장했습니다.',
    'invalid_name' => '이름은 영문 소문자·숫자·하이픈 1~32자로 적어 주세요(앞뒤·연속 하이픈 없이).',
    'bundle_exists' => '같은 이름의 템플릿이 있습니다.',
    'bundle_limit' => '템플릿은 50개까지 만들 수 있습니다.',
    'bundle_created' => '템플릿을 만들었습니다.',
    'bundle_deleted' => '템플릿을 지웠습니다.',
    'bundle_write_failed' => '저장하지 못했습니다. 잠시 뒤 다시 시도하세요.',
    // 0.8.0 관리자 템플릿 목록의 홈 표시 이름
    'home_label' => '홈',
    // 일반 페이지 본문 자리 안내(빌더 권한자·그 페이지 수정 권한자에게만)
    'embed_missing' => '빌더 묶음 「:name」이 없거나 게시되지 않았습니다.',
    // 1c 블록 — 제목을 비웠을 때의 기본 제목, 목록이 비었을 때 문구(home-widgets 0.5.0 문구와 같다)
    'blocks' => [
        'titles' => [
            'recent' => '최근 게시글',
            'popular' => '인기글',
            'ticker' => '공지',
            'gallery' => '갤러리',
            'webzine' => '웹진',
            'html' => '알림판',
        ],
        'empty' => [
            'recent' => '아직 게시글이 없습니다.',
            'popular' => '인기 게시글이 없습니다',
            'ticker' => '',
            'gallery' => '아직 게시글이 없습니다.',
            'webzine' => '아직 게시글이 없습니다.',
            'html' => '',
        ],
        'periods' => [
            'week' => '이번주',
            'month' => '이번달',
            'year' => '1년',
        ],
    ],
];
