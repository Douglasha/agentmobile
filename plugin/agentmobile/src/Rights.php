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

    /**
     * Verifica no banco se um usuário (em qualquer um dos seus perfis atribuídos)
     * é Super-Admin ou possui permissão de gerenciar/configurar o Agent Mobile.
     */
    public static function userCanManageById(int $userId): bool
    {
        global $DB;

        if ($userId <= 0) {
            return false;
        }

        $profiles = $DB->request([
            'SELECT'    => ['glpi_profiles.id', 'glpi_profiles.name'],
            'FROM'      => 'glpi_profiles_users',
            'INNER JOIN' => [
                'glpi_profiles' => [
                    'ON' => [
                        'glpi_profiles_users' => 'profiles_id',
                        'glpi_profiles'       => 'id',
                    ],
                ],
            ],
            'WHERE' => [
                'glpi_profiles_users.users_id' => $userId,
            ],
        ]);

        $profileIds = [];
        foreach ($profiles as $row) {
            $pid        = (int) $row['id'];
            $normalized = preg_replace('/[^a-z]/', '', strtolower((string) ($row['name'] ?? '')));
            if ($pid === 4 || $normalized === 'superadmin') {
                return true;
            }
            $profileIds[] = $pid;
        }

        if ($profileIds === []) {
            return false;
        }

        $rights = $DB->request([
            'SELECT' => ['rights'],
            'FROM'   => 'glpi_profilerights',
            'WHERE'  => [
                'profiles_id' => $profileIds,
                'name'        => self::RIGHT_NAME,
            ],
        ]);

        foreach ($rights as $row) {
            $mask = (int) ($row['rights'] ?? 0);
            if (($mask & (self::RIGHT_MANAGE | UPDATE)) > 0) {
                return true;
            }
        }

        return false;
    }
}
