<?php

namespace GlpiPlugin\Agentmobile;

final class LocationLog
{
    public const TABLE = 'glpi_plugin_agentmobile_locations';

    public static function record(
        int $deviceId,
        float $latitude,
        float $longitude,
        ?float $accuracy = null,
        ?string $provider = null,
        ?int $batteryLevel = null,
        ?string $capturedAt = null
    ): void {
        global $DB;

        if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
            return;
        }

        $timestamp = self::normalizeTimestamp($capturedAt);

        $DB->insert(self::TABLE, [
            'devices_id'    => $deviceId,
            'latitude'      => round($latitude, 7),
            'longitude'     => round($longitude, 7),
            'accuracy'      => $accuracy,
            'provider'      => $provider !== null ? substr(trim($provider), 0, 32) : null,
            'battery_level' => $batteryLevel,
            'captured_at'   => $timestamp,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getRecentForDevice(int $deviceId, int $limit = 50): array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['devices_id' => $deviceId],
            'ORDER' => ['captured_at DESC', 'id DESC'],
            'LIMIT' => max(1, min(500, $limit)),
        ]);

        $points = [];
        foreach ($iterator as $row) {
            $points[] = [
                'id'            => (int) $row['id'],
                'latitude'      => (float) $row['latitude'],
                'longitude'     => (float) $row['longitude'],
                'accuracy'      => $row['accuracy'] !== null ? (float) $row['accuracy'] : null,
                'provider'      => $row['provider'],
                'battery_level' => $row['battery_level'] !== null ? (int) $row['battery_level'] : null,
                'captured_at'   => (string) $row['captured_at'],
            ];
        }

        return $points;
    }

    public static function pruneOld(): void
    {
        global $DB;

        $retentionDays = max(1, PluginConfig::getInt('location_retention_days', 30));
        $cutoff        = date('Y-m-d H:i:s', time() - ($retentionDays * 86400));

        $DB->delete(self::TABLE, [
            ['captured_at' => ['<', $cutoff]],
        ]);
    }

    private static function normalizeTimestamp(?string $input): string
    {
        if ($input === null || trim($input) === '') {
            return date('Y-m-d H:i:s');
        }

        $parsed = strtotime($input);
        if ($parsed === false) {
            return date('Y-m-d H:i:s');
        }

        return date('Y-m-d H:i:s', $parsed);
    }
}
