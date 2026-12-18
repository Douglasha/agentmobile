<?php

namespace GlpiPlugin\Agentmobile;

use Glpi\Application\View\TemplateRenderer;
use Session;

final class DashboardPage
{
    public static function render(): void
    {
        global $CFG_GLPI;

        $rootDoc    = (string) ($CFG_GLPI['root_doc'] ?? '');
        $snapshot   = self::collectSnapshot();
        $alertHours = PluginConfig::getInt('inactivity_alert_hours', 48);

        $generatedPairing = $_SESSION['plugin_agentmobile_last_token'] ?? null;
        unset($_SESSION['plugin_agentmobile_last_token']);

        TemplateRenderer::getInstance()->display('@agentmobile/dashboard.html.twig', [
            'title'              => 'Agent Mobile — Rastreabilidade & Inventário',
            'root_doc'           => $rootDoc,
            'stats'              => $snapshot['stats'],
            'devices'            => $snapshot['devices'],
            'map_markers'        => $snapshot['map_markers'],
            'active_tokens'      => $snapshot['active_tokens'],
            'generated_pairing'  => $generatedPairing,
            'phones_options'     => self::listPhonesForSelect(),
            'users_options'      => self::listUsersForSelect(),
            'gps_enabled'        => PluginConfig::getBool('gps_enabled', true),
            'alert_hours'        => $alertHours,
            'latest_apk_version' => PluginConfig::getString('latest_apk_version', '1.3.0'),
            'latest_apk_url'     => trim(PluginConfig::getString('latest_apk_url', '')),
            'effective_base_url' => self::detectServerBaseUrl(),
            'plugin_version'     => defined('PLUGIN_AGENTMOBILE_VERSION') ? PLUGIN_AGENTMOBILE_VERSION : '1.4.0',
            'can_manage'         => Rights::canManage(),
            'can_configure'      => Rights::canConfigure(),
            'csrf_token'         => Session::getNewCSRFToken(),
        ]);
    }

    /**
     * Coleta snapshot atualizado para renderização inicial e refresh AJAX do painel.
     *
     * @return array{
     *     stats: array<string, int>,
     *     devices: array<int, array<string, mixed>>,
     *     map_markers: array<int, array<string, mixed>>,
     *     active_tokens: array<int, array<string, mixed>>,
     *     updated_at: string
     * }
     */
    public static function collectSnapshot(): array
    {
        $devices      = Device::listAllWithPhoneDetails();
        $activeTokens = EnrollmentToken::listActive(15);

        $stats = [
            'total'        => count($devices),
            'online'       => 0,
            'warning'      => 0,
            'offline'      => 0,
            'revoked'      => 0,
            'device_owner' => 0,
            'with_gps'     => 0,
        ];

        $mapMarkers = [];
        foreach ($devices as $dev) {
            $st = (string) ($dev['computed_status'] ?? 'offline');
            if (isset($stats[$st])) {
                $stats[$st]++;
            }
            if (!empty($dev['is_device_owner'])) {
                $stats['device_owner']++;
            }
            if ($dev['last_latitude'] !== null && $dev['last_longitude'] !== null && empty($dev['is_revoked'])) {
                $stats['with_gps']++;
                $mapMarkers[] = [
                    'id'          => (int) $dev['id'],
                    'phone_id'    => !empty($dev['phones_id']) ? (int) $dev['phones_id'] : null,
                    'name'        => (string) ($dev['phone_name'] ?: $dev['device_name'] ?: $dev['model'] ?: 'Dispositivo'),
                    'user'        => (string) ($dev['user_display'] ?? '-'),
                    'status'      => $st,
                    'battery'     => $dev['battery_level'] !== null ? (int) $dev['battery_level'] : null,
                    'lat'         => (float) $dev['last_latitude'],
                    'lng'         => (float) $dev['last_longitude'],
                    'accuracy'    => $dev['last_accuracy'] !== null ? (float) $dev['last_accuracy'] : null,
                    'location_at' => (string) ($dev['last_location_at'] ?? ''),
                ];
            }
        }

        return [
            'stats'         => $stats,
            'devices'       => $devices,
            'map_markers'   => $mapMarkers,
            'active_tokens' => $activeTokens,
            'updated_at'    => date('H:i:s'),
        ];
    }

    /**
     * Coleta telemetria completa e histórico GPS recente de um dispositivo sob demanda (Master-Detail).
     *
     * @return array<string, mixed>|null
     */
    public static function collectDeviceDetail(int $deviceId): ?array
    {
        global $CFG_GLPI;

        $device = Device::findWithPhoneDetailsById($deviceId);
        if ($device === null) {
            return null;
        }

        unset($device['token_hash']);

        $gpsEnabled = PluginConfig::getBool('gps_enabled', true);
        $locations  = $gpsEnabled ? LocationLog::getRecentForDevice($deviceId, 40) : [];
        $appsCount  = AppInventory::countForDevice($deviceId);
        $rootDoc    = (string) ($CFG_GLPI['root_doc'] ?? '');

        $phoneId     = !empty($device['phones_id']) ? (int) $device['phones_id'] : null;
        $displayName = (string) (
            $device['phone_name']
            ?: $device['device_name']
            ?: ($phoneId ? 'Phone #' . $phoneId : ($device['model'] ?: $device['device_uuid']))
        );

        return [
            'device' => [
                'id'                => (int) $device['id'],
                'phones_id'         => $phoneId,
                'phone_url'         => $phoneId ? $rootDoc . '/front/phone.form.php?id=' . $phoneId : null,
                'display_name'      => $displayName,
                'device_uuid'       => (string) ($device['device_uuid'] ?? ''),
                'manufacturer'      => (string) ($device['manufacturer'] ?? ''),
                'model'             => (string) ($device['model'] ?? ''),
                'os_version'        => (string) ($device['os_version'] ?? ''),
                'security_patch'    => (string) ($device['security_patch'] ?? ''),
                'agent_version'     => (string) ($device['agent_version'] ?? ''),
                'battery_level'     => $device['battery_level'] !== null ? (int) $device['battery_level'] : null,
                'is_charging'       => !empty($device['is_charging']),
                'storage_free_mb'   => $device['storage_free_mb'] !== null ? (int) $device['storage_free_mb'] : null,
                'storage_total_mb'  => $device['storage_total_mb'] !== null ? (int) $device['storage_total_mb'] : null,
                'ram_free_mb'       => $device['ram_free_mb'] !== null ? (int) $device['ram_free_mb'] : null,
                'ram_total_mb'      => $device['ram_total_mb'] !== null ? (int) $device['ram_total_mb'] : null,
                'network_type'      => (string) ($device['network_type'] ?? ''),
                'ip_address'        => (string) ($device['ip_address'] ?? ''),
                'wifi_ssid'         => (string) ($device['wifi_ssid'] ?? ''),
                'last_heartbeat_at' => (string) ($device['last_heartbeat_at'] ?? ''),
                'last_inventory_at' => (string) ($device['last_inventory_at'] ?? ''),
                'last_latitude'     => $device['last_latitude'] !== null ? (float) $device['last_latitude'] : null,
                'last_longitude'    => $device['last_longitude'] !== null ? (float) $device['last_longitude'] : null,
                'last_accuracy'     => $device['last_accuracy'] !== null ? (float) $device['last_accuracy'] : null,
                'last_location_at'  => (string) ($device['last_location_at'] ?? ''),
                'computed_status'   => (string) ($device['computed_status'] ?? 'offline'),
                'is_revoked'        => !empty($device['is_revoked']),
                'is_device_owner'   => !empty($device['is_device_owner']),
                'user_display'      => (string) ($device['user_display'] ?? '-'),
                'asset_tag'         => (string) ($device['asset_tag'] ?: ($device['phone_asset_tag'] ?? '')),
                'imei'              => (string) ($device['imei'] ?? ''),
                'serial_number'     => (string) ($device['serial_number'] ?? ''),
                'apps_count'        => $appsCount,
            ],
            'locations'   => $locations,
            'gps_enabled' => $gpsEnabled,
            'updated_at'  => date('H:i:s'),
        ];
    }

    public static function detectServerBaseUrl(): string
    {
        global $CFG_GLPI;

        $configured = rtrim(trim(PluginConfig::getString('public_server_url', '')), '/');
        if ($configured !== '') {
            return $configured;
        }

        if (!empty($CFG_GLPI['url_base'])) {
            return rtrim((string) $CFG_GLPI['url_base'], '/');
        }

        $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host    = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $rootDoc = (string) ($CFG_GLPI['root_doc'] ?? '');

        return rtrim($scheme . '://' . $host . $rootDoc, '/');
    }

    /**
     * @return array<int, array{id: int, label: string}>
     */
    private static function listPhonesForSelect(): array
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT' => ['id', 'name', 'otherserial'],
            'FROM'   => 'glpi_phones',
            'WHERE'  => ['is_deleted' => 0, 'is_template' => 0],
            'ORDER'  => ['name ASC'],
            'LIMIT'  => 250,
        ]);

        $items = [];
        foreach ($iterator as $row) {
            $label = (string) $row['name'];
            if (!empty($row['otherserial'])) {
                $label .= ' [' . $row['otherserial'] . ']';
            }
            $items[] = [
                'id'    => (int) $row['id'],
                'label' => $label,
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array{id: int, label: string}>
     */
    private static function listUsersForSelect(): array
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT' => ['id', 'name', 'firstname', 'realname'],
            'FROM'   => 'glpi_users',
            'WHERE'  => ['is_deleted' => 0, 'is_active' => 1],
            'ORDER'  => ['name ASC'],
            'LIMIT'  => 250,
        ]);

        $items = [];
        foreach ($iterator as $row) {
            $full  = trim(((string) ($row['firstname'] ?? '')) . ' ' . ((string) ($row['realname'] ?? '')));
            $label = $full !== '' ? $full . ' (' . $row['name'] . ')' : (string) $row['name'];
            $items[] = [
                'id'    => (int) $row['id'],
                'label' => $label,
            ];
        }

        return $items;
    }
}
