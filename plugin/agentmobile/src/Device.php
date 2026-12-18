<?php

namespace GlpiPlugin\Agentmobile;

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Phone;
use Session;

final class Device extends CommonDBTM
{
    public const TABLE = 'glpi_plugin_agentmobile_devices';

    public static $rightname = Rights::RIGHT_NAME;

    public static function getTypeName($nb = 0): string
    {
        return 'Agent Mobile';
    }

    public static function getIcon(): string
    {
        return 'ti ti-device-mobile';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if ($item instanceof Phone && Rights::canView()) {
            $linked = self::findByPhoneId((int) $item->getID());
            return self::createTabEntry(self::getTypeName(), $linked !== null ? 1 : 0);
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if (!$item instanceof Phone || !Rights::canView()) {
            return false;
        }

        global $CFG_GLPI;
        $rootDoc    = (string) ($CFG_GLPI['root_doc'] ?? '');
        $phoneId    = (int) $item->getID();
        $device     = self::findByPhoneId($phoneId);
        $alertHours = PluginConfig::getInt('inactivity_alert_hours', 48);
        $locations  = [];
        $apps       = [];
        $status     = 'unlinked';

        if ($device !== null) {
            $deviceId  = (int) $device['id'];
            $locations = LocationLog::getRecentForDevice($deviceId, 40);
            $apps      = AppInventory::getForDevice($deviceId);
            $status    = self::computeStatus(
                $device['last_heartbeat_at'] ?? $device['last_inventory_at'] ?? null,
                $alertHours
            );
        }

        TemplateRenderer::getInstance()->display('@agentmobile/phone_tab.html.twig', [
            'root_doc'    => $rootDoc,
            'phone_id'    => $phoneId,
            'phone_name'  => (string) ($item->fields['name'] ?? ''),
            'device'      => $device,
            'status'      => $status,
            'locations'   => $locations,
            'apps'        => $apps,
            'gps_enabled' => PluginConfig::getBool('gps_enabled', true),
            'can_manage'  => Rights::canManage(),
            'csrf_token'  => Session::getNewCSRFToken(),
        ]);

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByBearerToken(string $rawToken): ?array
    {
        global $DB;

        $rawToken = trim($rawToken);
        if ($rawToken === '') {
            return null;
        }

        $hash = hash('sha256', $rawToken);
        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => [
                'token_hash' => $hash,
                'is_revoked' => 0,
            ],
            'LIMIT' => 1,
        ]);

        if (count($iterator) === 0) {
            return null;
        }

        $row = $iterator->current();
        if (!hash_equals((string) $row['token_hash'], $hash)) {
            return null;
        }

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByPhoneId(int $phoneId): ?array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['phones_id' => $phoneId],
            'ORDER' => ['id DESC'],
            'LIMIT' => 1,
        ]);

        return count($iterator) > 0 ? $iterator->current() : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByUuid(string $deviceUuid): ?array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['device_uuid' => trim($deviceUuid)],
            'LIMIT' => 1,
        ]);

        return count($iterator) > 0 ? $iterator->current() : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['id' => $id],
            'LIMIT' => 1,
        ]);

        return count($iterator) > 0 ? $iterator->current() : null;
    }

    /**
     * Busca um dispositivo específico enriquecido com dados de Phone, User e Entity.
     *
     * @return array<string, mixed>|null
     */
    public static function findWithPhoneDetailsById(int $id): ?array
    {
        global $DB;

        if ($id <= 0) {
            return null;
        }

        $alertHours = PluginConfig::getInt('inactivity_alert_hours', 48);

        $iterator = $DB->request([
            'SELECT' => [
                self::TABLE . '.*',
                'glpi_phones.name AS phone_name',
                'glpi_phones.users_id AS phone_users_id',
                'glpi_phones.otherserial AS phone_asset_tag',
                'glpi_users.name AS user_login',
                'glpi_users.realname AS user_realname',
                'glpi_users.firstname AS user_firstname',
                'glpi_entities.completename AS entity_name',
            ],
            'FROM'      => self::TABLE,
            'LEFT JOIN' => [
                'glpi_phones' => [
                    'ON' => [
                        self::TABLE   => 'phones_id',
                        'glpi_phones' => 'id',
                    ],
                ],
                'glpi_users' => [
                    'ON' => [
                        'glpi_phones' => 'users_id',
                        'glpi_users'  => 'id',
                    ],
                ],
                'glpi_entities' => [
                    'ON' => [
                        self::TABLE     => 'entities_id',
                        'glpi_entities' => 'id',
                    ],
                ],
            ],
            'WHERE' => [self::TABLE . '.id' => $id],
            'LIMIT' => 1,
        ]);

        if (count($iterator) === 0) {
            return null;
        }

        $row = $iterator->current();
        $lastSeen = $row['last_heartbeat_at'] ?? $row['last_inventory_at'] ?? null;
        $row['computed_status'] = !empty($row['is_revoked'])
            ? 'revoked'
            : self::computeStatus($lastSeen, $alertHours);

        $fullName = trim(((string) ($row['user_firstname'] ?? '')) . ' ' . ((string) ($row['user_realname'] ?? '')));
        $row['user_display'] = $fullName !== '' ? $fullName : ((string) ($row['user_login'] ?? '-'));

        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listAllWithPhoneDetails(): array
    {
        global $DB;

        $alertHours = PluginConfig::getInt('inactivity_alert_hours', 48);

        $iterator = $DB->request([
            'SELECT' => [
                self::TABLE . '.*',
                'glpi_phones.name AS phone_name',
                'glpi_phones.users_id AS phone_users_id',
                'glpi_phones.otherserial AS phone_asset_tag',
                'glpi_users.name AS user_login',
                'glpi_users.realname AS user_realname',
                'glpi_users.firstname AS user_firstname',
                'glpi_entities.completename AS entity_name',
            ],
            'FROM'      => self::TABLE,
            'LEFT JOIN' => [
                'glpi_phones' => [
                    'ON' => [
                        self::TABLE   => 'phones_id',
                        'glpi_phones' => 'id',
                    ],
                ],
                'glpi_users' => [
                    'ON' => [
                        'glpi_phones' => 'users_id',
                        'glpi_users'  => 'id',
                    ],
                ],
                'glpi_entities' => [
                    'ON' => [
                        self::TABLE     => 'entities_id',
                        'glpi_entities' => 'id',
                    ],
                ],
            ],
            'ORDER' => [self::TABLE . '.last_heartbeat_at DESC', self::TABLE . '.id DESC'],
        ]);

        $devices = [];
        foreach ($iterator as $row) {
            $lastSeen = $row['last_heartbeat_at'] ?? $row['last_inventory_at'] ?? null;
            $row['computed_status'] = !empty($row['is_revoked'])
                ? 'revoked'
                : self::computeStatus($lastSeen, $alertHours);

            $fullName = trim(((string) ($row['user_firstname'] ?? '')) . ' ' . ((string) ($row['user_realname'] ?? '')));
            $row['user_display'] = $fullName !== '' ? $fullName : ((string) ($row['user_login'] ?? '-'));
            $devices[] = $row;
        }

        return $devices;
    }

    public static function computeStatus(?string $lastContact, int $alertHours = 48): string
    {
        if ($lastContact === null || trim($lastContact) === '') {
            return 'offline';
        }

        $ts = strtotime($lastContact);
        if ($ts === false) {
            return 'offline';
        }

        $ageHours  = (time() - $ts) / 3600;
        $warnHours = max(6, $alertHours / 2);

        if ($ageHours <= $warnHours) {
            return 'online';
        }
        if ($ageHours <= $alertHours) {
            return 'warning';
        }

        return 'offline';
    }

    public static function revokeDevice(int $id): bool
    {
        global $DB;

        return $DB->update(
            self::TABLE,
            ['is_revoked' => 1],
            ['id' => $id]
        ) !== false;
    }

    public static function detachPhone(int $phoneId): void
    {
        global $DB;

        $DB->update(
            self::TABLE,
            [
                'phones_id'  => null,
                'is_revoked' => 1,
            ],
            ['phones_id' => $phoneId]
        );
    }

    public static function updateManualIdentifiers(
        int $deviceId,
        ?string $imei,
        ?string $serialNumber,
        ?string $assetTag
    ): bool {
        global $DB;

        $device = self::findById($deviceId);
        if ($device === null) {
            return false;
        }

        $cleanImei   = $imei !== null && trim($imei) !== '' ? substr(trim($imei), 0, 64) : null;
        $cleanSerial = $serialNumber !== null && trim($serialNumber) !== '' ? substr(trim($serialNumber), 0, 100) : null;
        $cleanAsset  = $assetTag !== null && trim($assetTag) !== '' ? substr(trim($assetTag), 0, 100) : null;

        $DB->update(
            self::TABLE,
            [
                'imei'          => $cleanImei,
                'serial_number' => $cleanSerial,
                'asset_tag'     => $cleanAsset,
            ],
            ['id' => $deviceId]
        );

        if (!empty($device['phones_id'])) {
            InventoryMapper::syncManualIdentifiersToPhone(
                (int) $device['phones_id'],
                $cleanImei,
                $cleanSerial,
                $cleanAsset
            );
        }

        return true;
    }
}
