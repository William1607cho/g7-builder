<?php

namespace Plugins\G7\Builder\Support;

/**
 * 빌더 권한 식별자 — `plugin.php` 의 `getPermissions()` 선언(카테고리 `pages` · 동작 `manage`)과 같아야 한다.
 *
 * 편집·게시·초안 미리보기에 함께 쓴다. 기본 부여 역할은 admin 하나다(코어 플러그인 권한 선언 방식).
 */
final class BuilderPermission
{
    public const MANAGE = 'g7-builder.pages.manage';
}
