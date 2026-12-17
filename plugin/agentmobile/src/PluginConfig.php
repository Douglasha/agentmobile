<?php

namespace GlpiPlugin\Agentmobile;

use Config;

final class PluginConfig
{
    public const CONTEXT = 'plugin:agentmobile';

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'public_server_url'             => '',
            'sync_interval_minutes'         => 360,
            'heartbeat_interval_minutes'    => 60,
            'inactivity_alert_hours'        => 48,
            'gps_enabled'                   => 1,
            'location_retention_days'       => 30,
            'collect_system_apps'           => 0,
            'mirror_native_software'        => 1,
            'mirror_native_network'         => 1,
            'inactivity_ticket_enabled'     => 0,
            'inactivity_ticket_group_id'    => 0,
            'inactivity_ticket_category_id' => 0,
            'latest_apk_version'            => '1.3.0',
            'latest_apk_url'                => '',
        ];
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        $saved = Config::getConfigurationValues(self::CONTEXT);
        return array_merge(self::defaults(), is_array($saved) ? $saved : []);
    }

    public static function getInt(string $key, int $fallback = 0): int
    {
        $values = self::all();
        return isset($values[$key]) ? (int) $values[$key] : $fallback;
    }

    public static function getBool(string $key, bool $fallback = false): bool
    {
        $values = self::all();
        if (!isset($values[$key])) {
            return $fallback;
        }
        return in_array(strtolower((string) $values[$key]), ['1', 'true', 'yes', 'on'], true);
    }

    public static function getString(string $key, string $fallback = ''): string
    {
        $values = self::all();
        return isset($values[$key]) ? (string) $values[$key] : $fallback;
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            'public_server_url'             => rtrim(trim((string) ($input['public_server_url'] ?? '')), '/'),
            'sync_interval_minutes'         => self::bounded($input['sync_interval_minutes'] ?? 360, 15, 10080),
            'heartbeat_interval_minutes'    => self::bounded($input['heartbeat_interval_minutes'] ?? 60, 15, 1440),
            'inactivity_alert_hours'        => self::bounded($input['inactivity_alert_hours'] ?? 48, 1, 720),
            'gps_enabled'                   => !empty($input['gps_enabled']) ? 1 : 0,
            'location_retention_days'       => self::bounded($input['location_retention_days'] ?? 30, 1, 365),
            'collect_system_apps'           => !empty($input['collect_system_apps']) ? 1 : 0,
            'mirror_native_software'        => !empty($input['mirror_native_software']) ? 1 : 0,
            'mirror_native_network'         => !empty($input['mirror_native_network']) ? 1 : 0,
            'inactivity_ticket_enabled'     => !empty($input['inactivity_ticket_enabled']) ? 1 : 0,
            'inactivity_ticket_group_id'    => max(0, (int) ($input['inactivity_ticket_group_id'] ?? 0)),
            'inactivity_ticket_category_id' => max(0, (int) ($input['inactivity_ticket_category_id'] ?? 0)),
            'latest_apk_version'            => trim((string) ($input['latest_apk_version'] ?? '1.3.0')),
            'latest_apk_url'                => trim((string) ($input['latest_apk_url'] ?? '')),
        ]);
    }

    /**
     * Política retornada aos agentes Android a cada enroll/heartbeat/inventory.
     *
     * @return array<string, mixed>
     */
    public static function getClientPolicy(): array
    {
        return [
            'sync_interval_minutes'      => max(15, self::getInt('sync_interval_minutes', 360)),
            'heartbeat_interval_minutes' => max(15, self::getInt('heartbeat_interval_minutes', 60)),
            'gps_enabled'                => self::getBool('gps_enabled', true),
            'collect_system_apps'        => self::getBool('collect_system_apps', false),
            'latest_apk_version'         => self::getString('latest_apk_version', '1.3.0'),
            'latest_apk_url'             => self::getString('latest_apk_url', ''),
        ];
    }

    private static function bounded(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }
}
