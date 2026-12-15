<?php

namespace GlpiPlugin\Agentmobile;

use Session;

final class Rights
{
    public const RIGHT_NAME   = 'plugin_agentmobile_access';
    public const RIGHT_MANAGE = CREATE;

    public static function canView(): bool
    {
        return self::isSuperAdmin()
            || Session::haveRight(self::RIGHT_NAME, READ);
    }

    public static function canManage(): bool
    {
        return self::isSuperAdmin()
            || Session::haveRight(self::RIGHT_NAME, self::RIGHT_MANAGE);
    }

    public static function canConfigure(): bool
    {
        return self::isSuperAdmin()
            || Session::haveRight(self::RIGHT_NAME, UPDATE);
    }

    public static function isSuperAdmin(): bool
    {
        $profile    = $_SESSION['glpiactiveprofile'] ?? [];
        $name       = is_array($profile) ? (string) ($profile['name'] ?? '') : '';
        $normalized = preg_replace('/[^a-z]/', '', strtolower($name));
        $profileId  = is_array($profile) ? (int) ($profile['id'] ?? 0) : 0;

        return $normalized === 'superadmin' || $profileId === 4;
    }
}
