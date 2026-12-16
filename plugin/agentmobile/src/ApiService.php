<?php

namespace GlpiPlugin\Agentmobile;

/**
 * Lógica central da API consumida pelo Agent Mobile APK.
 * Reutilizada tanto pelo Symfony Controller (GLPI 11+) quanto pelo fallback front/api.php.
 */
final class ApiService
{
    /**
     * @param array<string, mixed>|null $payload
     * @return array{status_code: int, body: array<string, mixed>}
     */
    public static function handleEnroll(?array $payload): array
    {
        global $DB;

        if ($payload === null) {
            return self::error(400, 'Payload JSON inválido.');
        }

        $enrollmentToken = trim((string) ($payload['enrollment_token'] ?? ''));
        $deviceUuid      = trim((string) ($payload['device_uuid'] ?? ''));

        if ($enrollmentToken === '' || $deviceUuid === '') {
            return self::error(400, 'Campos enrollment_token e device_uuid são obrigatórios.');
        }

        $tokenRow = EnrollmentToken::consume($enrollmentToken);
        if ($tokenRow === null) {
            return self::error(401, 'Token de pareamento inválido, expirado ou já utilizado.');
        }

        $entitiesId = (int) ($tokenRow['entities_id'] ?? 0);
        $usersId    = !empty($tokenRow['users_id']) ? (int) $tokenRow['users_id'] : null;
        $prePhoneId = !empty($tokenRow['phones_id']) ? (int) $tokenRow['phones_id'] : null;
        $assetTag   = $tokenRow['asset_tag'] ?? ($payload['asset_tag'] ?? null);

        $existingDevice = Device::findByUuid($deviceUuid);
        $matchedByInv   = InventoryMapper::findExistingPhoneId(
            is_string($assetTag) ? $assetTag : null,
            self::nullableString($payload['serial_number'] ?? null, 100),
            self::nullableString($payload['imei'] ?? null, 64)
        );
        $targetPhoneId  = $prePhoneId
            ?? $matchedByInv
            ?? ($existingDevice !== null && !empty($existingDevice['phones_id'])
                ? (int) $existingDevice['phones_id']
                : null);

        $phoneId = InventoryMapper::syncPhone(
            $payload,
            $entitiesId,
            $targetPhoneId,
            $usersId,
            is_string($assetTag) ? $assetTag : null
        );

        // Aproveita entidade, patrimônio e IMEI já existentes no Phone vinculado (ex.: comentados no cadastro)
        $existingIds = InventoryMapper::extractExistingIdentifiers($phoneId);
        $resolvedEntity = $existingIds['entities_id'] ?? $entitiesId;

        $rawDeviceToken = bin2hex(random_bytes(32));
        $tokenHash      = hash('sha256', $rawDeviceToken);
        $now            = date('Y-m-d H:i:s');

        $record = [
            'phones_id'         => $phoneId > 0 ? $phoneId : null,
            'entities_id'       => $resolvedEntity,
            'device_uuid'       => substr($deviceUuid, 0, 64),
            'token_hash'        => $tokenHash,
            'device_name'       => self::nullableString($payload['device_name'] ?? null, 255),
            'manufacturer'      => self::nullableString($payload['manufacturer'] ?? null, 150),
            'model'             => self::nullableString($payload['model'] ?? null, 150),
            'os_version'        => self::nullableString($payload['os_version'] ?? null, 50),
            'security_patch'    => self::nullableString($payload['security_patch'] ?? null, 50),
            'agent_version'     => self::nullableString($payload['agent_version'] ?? null, 32),
            'is_device_owner'   => !empty($payload['is_device_owner']) ? 1 : 0,
            'last_heartbeat_at' => $now,
            'is_revoked'        => 0,
        ];

        $resolvedImei   = self::nullableString($payload['imei'] ?? null, 64) ?? $existingIds['imei'];
        $resolvedSerial = self::nullableString($payload['serial_number'] ?? null, 100) ?? $existingIds['serial'];
        $resolvedAsset  = $existingIds['asset_tag'] ?? self::nullableString($assetTag, 100);

        if ($resolvedImei !== null) {
            $record['imei'] = $resolvedImei;
        }
        if ($resolvedSerial !== null) {
            $record['serial_number'] = $resolvedSerial;
        }
        if ($resolvedAsset !== null) {
            $record['asset_tag'] = $resolvedAsset;
        }

        if ($existingDevice !== null) {
            $deviceId = (int) $existingDevice['id'];
            $DB->update(Device::TABLE, $record, ['id' => $deviceId]);
        } else {
            $DB->insert(Device::TABLE, $record);
            $deviceId = (int) $DB->insertId();
        }

        return [
            'status_code' => 200,
            'body'        => [
                'status'       => 'enrolled',
                'device_id'    => $deviceId,
                'phone_id'     => $phoneId,
                'device_token' => $rawDeviceToken,
                'server_time'  => $now,
                'policy'       => PluginConfig::getClientPolicy(),
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{status_code: int, body: array<string, mixed>}
     */
    public static function handleInventory(string $authHeader, ?array $payload): array
    {
        global $DB;

        $device = self::authenticateDevice($authHeader, $payload);
        if ($device === null) {
            return self::error(401, 'Não autorizado ou dispositivo revogado.');
        }

        if ($payload === null) {
            return self::error(400, 'Payload JSON inválido.');
        }

        $deviceId   = (int) $device['id'];
        $entitiesId = (int) ($device['entities_id'] ?? 0);
        $phoneId    = !empty($device['phones_id']) ? (int) $device['phones_id'] : null;

        $syncedPhoneId = InventoryMapper::syncPhone($payload, $entitiesId, $phoneId);
        $now           = date('Y-m-d H:i:s');

        $update = [
            'phones_id'         => $syncedPhoneId > 0 ? $syncedPhoneId : $phoneId,
            'device_name'       => self::nullableString($payload['device_name'] ?? $device['device_name'], 255),
            'manufacturer'      => self::nullableString($payload['manufacturer'] ?? $device['manufacturer'], 150),
            'model'             => self::nullableString($payload['model'] ?? $device['model'], 150),
            'os_version'        => self::nullableString($payload['os_version'] ?? $device['os_version'], 50),
            'security_patch'    => self::nullableString($payload['security_patch'] ?? $device['security_patch'], 50),
            'agent_version'     => self::nullableString($payload['agent_version'] ?? $device['agent_version'], 32),
            'is_device_owner'   => isset($payload['is_device_owner']) ? (!empty($payload['is_device_owner']) ? 1 : 0) : (int) $device['is_device_owner'],
            'battery_level'     => self::nullableInt($payload['battery_level'] ?? null, 0, 100),
            'is_charging'       => !empty($payload['is_charging']) ? 1 : 0,
            'storage_total_mb'  => self::nullableInt($payload['storage_total_mb'] ?? null, 0),
            'storage_free_mb'   => self::nullableInt($payload['storage_free_mb'] ?? null, 0),
            'ram_total_mb'      => self::nullableInt($payload['ram_total_mb'] ?? null, 0),
            'ram_free_mb'       => self::nullableInt($payload['ram_free_mb'] ?? null, 0),
            'ip_address'        => self::nullableString($payload['ip_address'] ?? null, 64),
            'wifi_ssid'         => self::nullableString($payload['wifi_ssid'] ?? null, 128),
            'network_type'      => self::nullableString($payload['network_type'] ?? null, 32),
            'last_inventory_at' => $now,
            'last_heartbeat_at' => $now,
        ];

        if (($imei = self::nullableString($payload['imei'] ?? null, 64)) !== null) {
            $update['imei'] = $imei;
        }
        if (($serial = self::nullableString($payload['serial_number'] ?? null, 100)) !== null) {
            $update['serial_number'] = $serial;
        }
        if (($assetTag = self::nullableString($payload['asset_tag'] ?? null, 100)) !== null) {
            $update['asset_tag'] = $assetTag;
        }

        self::processLocation($deviceId, $payload, $update);

        $DB->update(Device::TABLE, $update, ['id' => $deviceId]);

        if (isset($payload['apps']) && is_array($payload['apps'])) {
            AppInventory::replaceForDevice($deviceId, $payload['apps']);
        }

        return [
            'status_code' => 200,
            'body'        => [
                'status'    => 'synced',
                'phone_id'  => $syncedPhoneId,
                'synced_at' => $now,
                'policy'    => PluginConfig::getClientPolicy(),
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{status_code: int, body: array<string, mixed>}
     */
    public static function handleHeartbeat(string $authHeader, ?array $payload): array
    {
        global $DB;

        $device = self::authenticateDevice($authHeader, $payload);
        if ($device === null) {
            return self::error(401, 'Não autorizado ou dispositivo revogado.');
        }

        $payload  = $payload ?? [];
        $deviceId = (int) $device['id'];
        $now      = date('Y-m-d H:i:s');

        $update = [
            'last_heartbeat_at' => $now,
        ];

        if (array_key_exists('battery_level', $payload)) {
            $update['battery_level'] = self::nullableInt($payload['battery_level'], 0, 100);
        }
        if (array_key_exists('is_charging', $payload)) {
            $update['is_charging'] = !empty($payload['is_charging']) ? 1 : 0;
        }
        if (array_key_exists('ip_address', $payload)) {
            $update['ip_address'] = self::nullableString($payload['ip_address'], 64);
        }
        if (array_key_exists('wifi_ssid', $payload)) {
            $update['wifi_ssid'] = self::nullableString($payload['wifi_ssid'], 128);
        }
        if (array_key_exists('network_type', $payload)) {
            $update['network_type'] = self::nullableString($payload['network_type'], 32);
        }
        if (array_key_exists('agent_version', $payload)) {
            $update['agent_version'] = self::nullableString($payload['agent_version'], 32);
        }

        self::processLocation($deviceId, $payload, $update);

        $DB->update(Device::TABLE, $update, ['id' => $deviceId]);

        if (
            !empty($device['phones_id'])
            && !empty($update['ip_address'])
            && PluginConfig::getBool('mirror_native_network', true)
        ) {
            InventoryMapper::syncNativeNetwork(
                (int) $device['phones_id'],
                (int) ($device['entities_id'] ?? 0),
                (string) $update['ip_address'],
                $update['network_type'] ?? ($device['network_type'] ?? null),
                $update['wifi_ssid'] ?? ($device['wifi_ssid'] ?? null)
            );
        }

        if (random_int(1, 20) === 1) {
            LocationLog::pruneOld();
        }

        return [
            'status_code' => 200,
            'body'        => [
                'status'      => 'ok',
                'server_time' => $now,
                'policy'      => PluginConfig::getClientPolicy(),
            ],
        ];
    }

    /**
     * Autentica um analista da T.I. usando o login nativo do GLPI (local ou LDAP/AD)
     * e valida se o usuário possui permissão de gerenciamento/Super-Admin no Agent Mobile.
     *
     * @param array<string, mixed>|null $payload
     * @return array{status_code: int, body: array<string, mixed>}
     */
    public static function handleAdminAuth(string $authHeader, ?array $payload): array
    {
        $device = self::authenticateDevice($authHeader, $payload);
        if ($device === null) {
            return self::error(401, 'Dispositivo não autorizado ou revogado.');
        }

        if ($payload === null) {
            return self::error(400, 'Payload JSON inválido.');
        }

        $username = trim((string) ($payload['username'] ?? ''));
        $password = (string) ($payload['password'] ?? '');

        if ($username === '' || $password === '') {
            return self::error(400, 'Informe usuário e senha do GLPI.');
        }

        $startedTempSession = false;
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
            $startedTempSession = true;
        }

        try {
            $auth = new \Auth();
            $loggedIn = $auth->login($username, $password, true);

            if (!$loggedIn) {
                return self::error(401, 'Usuário ou senha inválidos no GLPI.');
            }

            $userId = 0;
            if (isset($auth->user) && $auth->user instanceof \User && (int) $auth->user->getID() > 0) {
                $userId = (int) $auth->user->getID();
            } elseif (!empty($_SESSION['glpiID'])) {
                $userId = (int) $_SESSION['glpiID'];
            }

            if ($userId <= 0) {
                return self::error(401, 'Não foi possível identificar o usuário autenticado.');
            }

            if (!Rights::userCanManageById($userId)) {
                return self::error(403, 'Acesso negado: seu perfil no GLPI não tem permissão de T.I. no Agent Mobile.');
            }

            $user = new \User();
            $displayName = $username;
            if ($user->getFromDB($userId)) {
                $full = trim(((string) ($user->fields['firstname'] ?? '')) . ' ' . ((string) ($user->fields['realname'] ?? '')));
                $displayName = $full !== '' ? $full : (string) ($user->fields['name'] ?? $username);
            }

            return [
                'status_code' => 200,
                'body'        => [
                    'status' => 'authorized',
                    'user'   => [
                        'id'    => $userId,
                        'login' => $username,
                        'name'  => $displayName,
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            error_log('[agentmobile][admin-auth] ' . $e->getMessage());
            return self::error(500, 'Erro interno ao validar login no GLPI.');
        } finally {
            if ($startedTempSession && session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION = [];
                @session_destroy();
            }
        }
    }

    /**
     * @return array{status_code: int, body: array<string, mixed>}
     */
    public static function handleVersion(): array
    {
        return [
            'status_code' => 200,
            'body'        => [
                'latest_apk_version' => PluginConfig::getString('latest_apk_version', '1.0.0'),
                'latest_apk_url'     => PluginConfig::getString('latest_apk_url', ''),
                'plugin_version'     => defined('PLUGIN_AGENTMOBILE_VERSION') ? PLUGIN_AGENTMOBILE_VERSION : '1.0.0',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $deviceUpdate
     */
    private static function processLocation(int $deviceId, array $payload, array &$deviceUpdate): void
    {
        if (!PluginConfig::getBool('gps_enabled', true)) {
            return;
        }

        $loc = $payload['location'] ?? null;
        if (!is_array($loc)) {
            return;
        }

        if (!isset($loc['latitude'], $loc['longitude']) || !is_numeric($loc['latitude']) || !is_numeric($loc['longitude'])) {
            return;
        }

        $lat      = (float) $loc['latitude'];
        $lng      = (float) $loc['longitude'];
        $accuracy = isset($loc['accuracy']) && is_numeric($loc['accuracy']) ? (float) $loc['accuracy'] : null;
        $provider = self::nullableString($loc['provider'] ?? null, 32);
        $captured = self::nullableString($loc['captured_at'] ?? null, 40);
        $battery  = self::nullableInt($payload['battery_level'] ?? null, 0, 100);

        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $deviceUpdate['last_latitude']    = round($lat, 7);
        $deviceUpdate['last_longitude']   = round($lng, 7);
        $deviceUpdate['last_accuracy']    = $accuracy;
        $deviceUpdate['last_location_at'] = $now;

        LocationLog::record($deviceId, $lat, $lng, $accuracy, $provider, $battery, $captured ?? $now);
    }

    /**
     * Aceita tanto "Authorization: Bearer <token>", quanto token puro via "X-Agent-Token"
     * ou fallback no campo JSON "device_token" (protege contra Apache/PHP-FPM que remove Authorization).
     *
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>|null
     */
    private static function authenticateDevice(string $header, ?array $payload = null): ?array
    {
        $token = trim($header);
        if (stripos($token, 'Bearer ') === 0) {
            $token = trim(substr($token, 7));
        }

        if ($token === '' && is_array($payload) && !empty($payload['device_token']) && is_string($payload['device_token'])) {
            $token = trim($payload['device_token']);
        }

        if ($token === '') {
            return null;
        }

        return Device::findByBearerToken($token);
    }

    /**
     * @return array{status_code: int, body: array<string, string>}
     */
    private static function error(int $code, string $message): array
    {
        return [
            'status_code' => $code,
            'body'        => ['error' => $message],
        ];
    }

    private static function nullableString(mixed $value, int $maxLength): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : substr($trimmed, 0, $maxLength);
    }

    private static function nullableInt(mixed $value, ?int $min = null, ?int $max = null): ?int
    {
        if (!is_numeric($value)) {
            return null;
        }

        $intVal = (int) $value;
        if ($min !== null && $intVal < $min) {
            $intVal = $min;
        }
        if ($max !== null && $intVal > $max) {
            $intVal = $max;
        }

        return $intVal;
    }
}
