<?php

namespace GlpiPlugin\Agentmobile;

final class AppInventory
{
    public const TABLE = 'glpi_plugin_agentmobile_apps';

    /**
     * @param array<int, array<string, mixed>> $apps
     */
    public static function replaceForDevice(int $deviceId, array $apps): void
    {
        global $DB;

        $now = date('Y-m-d H:i:s');
        $DB->delete(self::TABLE, ['devices_id' => $deviceId]);

        foreach ($apps as $app) {
            if (!is_array($app)) {
                continue;
            }

            $packageName = trim((string) ($app['package_name'] ?? ''));
            if ($packageName === '') {
                continue;
            }

            $appName = trim((string) ($app['app_name'] ?? $packageName));

            $DB->insert(self::TABLE, [
                'devices_id'   => $deviceId,
                'package_name' => substr($packageName, 0, 255),
                'app_name'     => substr($appName, 0, 255),
                'version_name' => isset($app['version_name']) ? substr(trim((string) $app['version_name']), 0, 64) : null,
                'version_code' => isset($app['version_code']) && is_numeric($app['version_code']) ? (int) $app['version_code'] : null,
                'is_system'    => !empty($app['is_system']) ? 1 : 0,
                'updated_at'   => $now,
            ]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getForDevice(int $deviceId): array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['devices_id' => $deviceId],
            'ORDER' => ['is_system ASC', 'app_name ASC'],
        ]);

        $rows = [];
        foreach ($iterator as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    public static function countForDevice(int $deviceId): int
    {
        global $DB;

        $iterator = $DB->request([
            'COUNT' => 'total',
            'FROM'  => self::TABLE,
            'WHERE' => ['devices_id' => $deviceId],
        ]);

        if (count($iterator) === 0) {
            return 0;
        }

        $row = $iterator->current();
        return (int) ($row['total'] ?? 0);
    }
}
