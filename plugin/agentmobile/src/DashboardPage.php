<?php

namespace GlpiPlugin\Agentmobile;

use Glpi\Application\View\TemplateRenderer;
use Session;

final class DashboardPage
{
    public static function render(): void
    {
        global $CFG_GLPI;

        $rootDoc      = (string) ($CFG_GLPI['root_doc'] ?? '');
        $devices      = Device::listAllWithPhoneDetails();
        $activeTokens = EnrollmentToken::listActive(15);
        $alertHours   = PluginConfig::getInt('inactivity_alert_hours', 48);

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

        $generatedPairing = $_SESSION['plugin_agentmobile_last_token'] ?? null;
        unset($_SESSION['plugin_agentmobile_last_token']);

        TemplateRenderer::getInstance()->display('@agentmobile/dashboard.html.twig', [
            'title'             => 'Agent Mobile — Rastreabilidade & Inventário',
            'root_doc'          => $rootDoc,
            'stats'             => $stats,
            'devices'           => $devices,
            'map_markers'       => $mapMarkers,
            'active_tokens'     => $activeTokens,
            'generated_pairing' => $generatedPairing,
            'phones_options'    => self::listPhonesForSelect(),
            'users_options'     => self::listUsersForSelect(),
            'gps_enabled'       => PluginConfig::getBool('gps_enabled', true),
            'alert_hours'       => $alertHours,
            'can_manage'        => Rights::canManage(),
            'can_configure'     => Rights::canConfigure(),
            'csrf_token'        => Session::getNewCSRFToken(),
        ]);
    }

    public static function detectServerBaseUrl(): string
    {
        global $CFG_GLPI;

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
