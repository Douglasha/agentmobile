<?php

namespace GlpiPlugin\Agentmobile;

use IPAddress;
use Item_OperatingSystem;
use Item_SoftwareVersion;
use Manufacturer;
use NetworkName;
use NetworkPort;
use OperatingSystem;
use OperatingSystemVersion;
use Phone;
use PhoneModel;
use Software;
use SoftwareVersion;

final class InventoryMapper
{
    /**
     * Reconcilia e sincroniza o dispositivo com um ativo nativo Phone no GLPI:
     * 1. Usa existingPhoneId se já vinculado.
     * 2. Caso contrário, procura um Phone já existente pelo Número de Inventário (otherserial),
     *    pelo nome no padrão Cel/Tab-<numero> ou por Serial/IMEI (incluindo IMEI em comentários).
     * 3. Se encontrar: ATUALIZA preservando nome, usuário, grupo, comentários, fabricante/modelo já cadastrados.
     * 4. Se não encontrar: CRIA um novo cadastro de Phone.
     *
     * @param array<string, mixed> $payload
     */
    public static function syncPhone(
        array $payload,
        int $entitiesId,
        ?int $existingPhoneId = null,
        ?int $usersId = null,
        ?string $defaultAssetTag = null
    ): int {
        $phone = new Phone();
        $found = false;

        $incomingSerial   = self::cleanNullable($payload['serial_number'] ?? null);
        $incomingImei     = self::cleanNullable($payload['imei'] ?? null);
        $incomingAssetTag = self::cleanNullable($payload['asset_tag'] ?? $defaultAssetTag);

        if ($existingPhoneId !== null && $existingPhoneId > 0) {
            $found = $phone->getFromDB($existingPhoneId);
        }

        // Reconciliação automática para aproveitar cadastros já existentes no GLPI e evitar duplicidade
        if (!$found) {
            $matchedId = self::findExistingPhoneId($incomingAssetTag, $incomingSerial, $incomingImei);
            if ($matchedId !== null && $matchedId > 0) {
                $found = $phone->getFromDB($matchedId);
            }
        }

        $manufacturerName = trim((string) ($payload['manufacturer'] ?? ''));
        $modelName        = trim((string) ($payload['model'] ?? ''));
        $deviceName       = trim((string) ($payload['device_name'] ?? ''));

        if ($deviceName === '') {
            $deviceName = trim($manufacturerName . ' ' . $modelName);
        }
        if ($deviceName === '') {
            $deviceName = 'Android-' . substr((string) ($payload['device_uuid'] ?? 'unknown'), 0, 8);
        }

        $serialValue = $incomingSerial ?? $incomingImei;

        if ($found) {
            $phoneId = (int) $phone->getID();
            $update  = ['id' => $phoneId];

            // Preserva nome já cadastrado no GLPI (ex.: Cel-1323-Comercial)
            if (trim((string) ($phone->fields['name'] ?? '')) === '') {
                $update['name'] = substr($deviceName, 0, 255);
            }

            // Só preenche fabricante/modelo se estiverem vazios no cadastro existente
            if (empty($phone->fields['manufacturers_id']) && $manufacturerName !== '') {
                $manufacturersId = self::findOrCreateDropdown(Manufacturer::class, $manufacturerName);
                if ($manufacturersId > 0) {
                    $update['manufacturers_id'] = $manufacturersId;
                }
            }
            if (empty($phone->fields['phonemodels_id']) && $modelName !== '') {
                $phoneModelsId = self::findOrCreateDropdown(PhoneModel::class, $modelName);
                if ($phoneModelsId > 0) {
                    $update['phonemodels_id'] = $phoneModelsId;
                }
            }

            // Só preenche serial se estiver vazio no cadastro existente
            if ($serialValue !== null && trim((string) ($phone->fields['serial'] ?? '')) === '') {
                $update['serial'] = substr($serialValue, 0, 255);
            }

            // Preserva formatação existente do Número de Inventário (ex.: "0433"); preenche se estava vazio
            if ($incomingAssetTag !== null && trim((string) ($phone->fields['otherserial'] ?? '')) === '') {
                $update['otherserial'] = substr($incomingAssetTag, 0, 255);
            }

            // Preserva usuário já vinculado; preenche apenas se estiver vazio
            if ($usersId !== null && $usersId > 0 && empty($phone->fields['users_id'])) {
                $update['users_id'] = $usersId;
            }

            if (count($update) > 1) {
                $phone->update($update);
            }

            // Usa a entidade real do ativo já existente no GLPI
            $targetEntity = (int) ($phone->fields['entities_id'] ?? $entitiesId);
        } else {
            $manufacturersId = $manufacturerName !== '' ? self::findOrCreateDropdown(Manufacturer::class, $manufacturerName) : 0;
            $phoneModelsId   = $modelName !== '' ? self::findOrCreateDropdown(PhoneModel::class, $modelName) : 0;

            $data = [
                'name'        => substr($deviceName, 0, 255),
                'entities_id' => $entitiesId,
                'is_dynamic'  => 1,
            ];

            if ($manufacturersId > 0) {
                $data['manufacturers_id'] = $manufacturersId;
            }
            if ($phoneModelsId > 0) {
                $data['phonemodels_id'] = $phoneModelsId;
            }
            if ($usersId !== null && $usersId > 0) {
                $data['users_id'] = $usersId;
            }
            if ($serialValue !== null) {
                $data['serial'] = substr($serialValue, 0, 255);
            }
            if ($incomingAssetTag !== null) {
                $data['otherserial'] = substr($incomingAssetTag, 0, 255);
            }

            $newId        = $phone->add($data);
            $phoneId      = is_int($newId) ? $newId : (int) $newId;
            $targetEntity = $entitiesId;
        }

        $osVersion = self::cleanNullable($payload['os_version'] ?? null);
        if ($phoneId > 0 && $osVersion !== null) {
            self::syncOperatingSystem($phoneId, $targetEntity, 'Android', $osVersion);
        }

        // Espelha IP atual na aba nativa "Portas de rede" e na coluna "Conectividade - IP" do Phone
        $ipAddress = self::cleanNullable($payload['ip_address'] ?? null);
        if ($phoneId > 0 && $ipAddress !== null && PluginConfig::getBool('mirror_native_network', true)) {
            self::syncNativeNetwork(
                $phoneId,
                $targetEntity,
                $ipAddress,
                self::cleanNullable($payload['network_type'] ?? null),
                self::cleanNullable($payload['wifi_ssid'] ?? null)
            );
        }

        // Espelha aplicativos instalados na aba nativa "Softwares" do Phone
        if (
            $phoneId > 0
            && isset($payload['apps'])
            && is_array($payload['apps'])
            && PluginConfig::getBool('mirror_native_software', true)
        ) {
            self::syncNativeSoftwares($phoneId, $targetEntity, $payload['apps']);
        }

        return $phoneId;
    }

    /**
     * Procura um ativo Phone já cadastrado no GLPI para evitar duplicidade:
     * 1º Número de inventário (otherserial) exato ou normalizado sem zeros à esquerda (ex.: 433 == 0433)
     * 2º Nome padrão contendo o número de inventário (ex.: Cel-1557-T.I quando otherserial está vazio)
     * 3º Serial exato ou IMEI presente em serial/comment
     */
    public static function findExistingPhoneId(
        ?string $assetTag,
        ?string $serialNumber = null,
        ?string $imei = null
    ): ?int {
        global $DB;

        $assetTag = self::cleanNullable($assetTag);
        if ($assetTag !== null) {
            // 1a. Match exato em otherserial (Número de inventário)
            $exact = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_phones',
                'WHERE'  => [
                    'otherserial' => $assetTag,
                    'is_deleted'  => 0,
                    'is_template' => 0,
                ],
                'ORDER' => ['id ASC'],
                'LIMIT' => 1,
            ]);
            if (count($exact) > 0) {
                return (int) $exact->current()['id'];
            }

            // 1b. Match normalizado sem zeros à esquerda (ex.: "433" encontra "0433")
            $normalizedDigits = self::normalizeDigits($assetTag);
            if ($normalizedDigits !== null) {
                $candidates = $DB->request([
                    'SELECT' => ['id', 'otherserial'],
                    'FROM'   => 'glpi_phones',
                    'WHERE'  => [
                        'is_deleted'  => 0,
                        'is_template' => 0,
                        ['NOT' => ['otherserial' => null]],
                        ['otherserial' => ['<>', '']],
                    ],
                    'ORDER' => ['id ASC'],
                ]);

                foreach ($candidates as $row) {
                    $rowDigits = self::normalizeDigits((string) $row['otherserial']);
                    if ($rowDigits !== null && $rowDigits === $normalizedDigits) {
                        return (int) $row['id'];
                    }
                }

                // 2. Fallback seguro: cadastro existente sem otherserial, mas com número no nome (ex.: Cel-1557-T.I)
                $nameMatches = [];
                $allPhones   = $DB->request([
                    'SELECT' => ['id', 'name'],
                    'FROM'   => 'glpi_phones',
                    'WHERE'  => [
                        'is_deleted'  => 0,
                        'is_template' => 0,
                    ],
                ]);

                $pattern = '/(?:^|[-_\s])0*' . preg_quote($normalizedDigits, '/') . '(?:[-_\s]|$)/';
                foreach ($allPhones as $row) {
                    if (preg_match($pattern, (string) $row['name']) === 1) {
                        $nameMatches[] = (int) $row['id'];
                    }
                }

                if (count($nameMatches) === 1) {
                    return $nameMatches[0];
                }
            }
        }

        // 3a. Match exato por Serial ou IMEI no campo serial
        foreach ([$serialNumber, $imei] as $identifier) {
            $cleanId = self::cleanNullable($identifier);
            if ($cleanId === null) {
                continue;
            }
            $serialMatch = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_phones',
                'WHERE'  => [
                    'serial'      => $cleanId,
                    'is_deleted'  => 0,
                    'is_template' => 0,
                ],
                'ORDER' => ['id ASC'],
                'LIMIT' => 1,
            ]);
            if (count($serialMatch) > 0) {
                return (int) $serialMatch->current()['id'];
            }
        }

        // 3b. Match por IMEI (14-16 dígitos) registrado nos comentários do GLPI (ex.: "IMEI 1: 353335...")
        $cleanImei = self::cleanNullable($imei);
        if ($cleanImei !== null && preg_match('/^\d{14,16}$/', $cleanImei) === 1) {
            $commentMatch = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_phones',
                'WHERE'  => [
                    'is_deleted'  => 0,
                    'is_template' => 0,
                    ['comment' => ['LIKE', '%' . $cleanImei . '%']],
                ],
                'LIMIT' => 2,
            ]);
            if (count($commentMatch) === 1) {
                return (int) $commentMatch->current()['id'];
            }
        }

        return null;
    }

    /**
     * Aproveita o Número de Inventário e o primeiro IMEI já cadastrados no Phone existente (ex.: em comment).
     *
     * @return array{asset_tag: ?string, imei: ?string, serial: ?string, entities_id: ?int}
     */
    public static function extractExistingIdentifiers(int $phoneId): array
    {
        $result = [
            'asset_tag'   => null,
            'imei'        => null,
            'serial'      => null,
            'entities_id' => null,
        ];

        if ($phoneId <= 0) {
            return $result;
        }

        $phone = new Phone();
        if (!$phone->getFromDB($phoneId)) {
            return $result;
        }

        $result['entities_id'] = (int) ($phone->fields['entities_id'] ?? 0);
        $result['asset_tag']   = self::cleanNullable($phone->fields['otherserial'] ?? null);
        $result['serial']      = self::cleanNullable($phone->fields['serial'] ?? null);

        $comment = (string) ($phone->fields['comment'] ?? '');
        if ($comment !== '' && preg_match('/\b(\d{15})\b/', $comment, $matches) === 1) {
            $result['imei'] = $matches[1];
        }

        return $result;
    }

    public static function syncManualIdentifiersToPhone(
        int $phoneId,
        ?string $imei,
        ?string $serialNumber,
        ?string $assetTag
    ): void {
        if ($phoneId <= 0) {
            return;
        }

        $phone = new Phone();
        if (!$phone->getFromDB($phoneId)) {
            return;
        }

        $update = ['id' => $phoneId];
        $serial = self::cleanNullable($serialNumber) ?? self::cleanNullable($imei);
        if ($serial !== null) {
            $update['serial'] = substr($serial, 0, 255);
        }

        $cleanAsset = self::cleanNullable($assetTag);
        if ($cleanAsset !== null) {
            $update['otherserial'] = substr($cleanAsset, 0, 255);
        }

        if (count($update) > 1) {
            $phone->update($update);
        }
    }

    /**
     * Espelha os aplicativos instalados do Android na aba nativa "Softwares" do ativo Phone.
     * Mantém intocados softwares adicionados manualmente (is_dynamic = 0).
     *
     * @param array<int, array<string, mixed>> $apps
     */
    public static function syncNativeSoftwares(int $phoneId, int $entitiesId, array $apps): void
    {
        global $DB;

        if ($phoneId <= 0 || !class_exists(Software::class) || !class_exists(SoftwareVersion::class) || !class_exists(Item_SoftwareVersion::class)) {
            return;
        }

        try {
            $activeVersionIds = [];

            foreach ($apps as $app) {
                if (!is_array($app)) {
                    continue;
                }

                $appName = trim((string) ($app['app_name'] ?? $app['package_name'] ?? ''));
                if ($appName === '') {
                    continue;
                }
                $appName     = substr($appName, 0, 255);
                $versionName = trim((string) ($app['version_name'] ?? ''));
                $versionName = $versionName !== '' ? substr($versionName, 0, 255) : 'N/A';

                // 1. Localiza ou cria o Software
                $software   = new Software();
                $softwareId = 0;
                $swIter     = $DB->request([
                    'SELECT' => ['id'],
                    'FROM'   => 'glpi_softwares',
                    'WHERE'  => [
                        'name'        => $appName,
                        'is_deleted'  => 0,
                        'is_template' => 0,
                    ],
                    'ORDER'  => ['id ASC'],
                    'LIMIT'  => 1,
                ]);
                if (count($swIter) > 0) {
                    $softwareId = (int) $swIter->current()['id'];
                } else {
                    $added = $software->add([
                        'name'         => $appName,
                        'entities_id'  => $entitiesId,
                        'is_recursive' => 1,
                    ]);
                    $softwareId = is_int($added) ? $added : (int) $added;
                }

                if ($softwareId <= 0) {
                    continue;
                }

                // 2. Localiza ou cria a SoftwareVersion
                $swVersion = new SoftwareVersion();
                $versionId = 0;
                $verIter   = $DB->request([
                    'SELECT' => ['id'],
                    'FROM'   => 'glpi_softwareversions',
                    'WHERE'  => [
                        'softwares_id' => $softwareId,
                        'name'         => $versionName,
                    ],
                    'ORDER'  => ['id ASC'],
                    'LIMIT'  => 1,
                ]);
                if (count($verIter) > 0) {
                    $versionId = (int) $verIter->current()['id'];
                } else {
                    $addedVer = $swVersion->add([
                        'softwares_id' => $softwareId,
                        'name'         => $versionName,
                        'entities_id'  => $entitiesId,
                        'is_recursive' => 1,
                    ]);
                    $versionId = is_int($addedVer) ? $addedVer : (int) $addedVer;
                }

                if ($versionId <= 0) {
                    continue;
                }

                $activeVersionIds[$versionId] = true;

                // 3. Vincula ao Phone se ainda não estiver vinculado
                $linkIter = $DB->request([
                    'SELECT' => ['id', 'is_deleted'],
                    'FROM'   => 'glpi_items_softwareversions',
                    'WHERE'  => [
                        'itemtype'            => Phone::class,
                        'items_id'            => $phoneId,
                        'softwareversions_id' => $versionId,
                    ],
                    'LIMIT'  => 1,
                ]);

                $itemSw = new Item_SoftwareVersion();
                if (count($linkIter) === 0) {
                    $itemSw->add([
                        'itemtype'            => Phone::class,
                        'items_id'            => $phoneId,
                        'softwareversions_id' => $versionId,
                        'entities_id'         => $entitiesId,
                        'is_dynamic'          => 1,
                    ]);
                } else {
                    $existing = $linkIter->current();
                    if (!empty($existing['is_deleted'])) {
                        $itemSw->update([
                            'id'         => (int) $existing['id'],
                            'is_deleted' => 0,
                            'is_dynamic' => 1,
                        ]);
                    }
                }
            }

            // Remove vínculos dinâmicos antigos de apps desinstalados (preserva manuais com is_dynamic = 0)
            $existingDynamic = $DB->request([
                'SELECT' => ['id', 'softwareversions_id'],
                'FROM'   => 'glpi_items_softwareversions',
                'WHERE'  => [
                    'itemtype'   => Phone::class,
                    'items_id'   => $phoneId,
                    'is_dynamic' => 1,
                    'is_deleted' => 0,
                ],
            ]);

            $itemSw = new Item_SoftwareVersion();
            foreach ($existingDynamic as $row) {
                $verId = (int) $row['softwareversions_id'];
                if (!isset($activeVersionIds[$verId])) {
                    $itemSw->delete(['id' => (int) $row['id']], true);
                }
            }
        } catch (\Throwable $e) {
            error_log('[agentmobile][syncNativeSoftwares] ' . $e->getMessage());
        }
    }

    /**
     * Espelha o endereço IP atual na aba nativa "Portas de rede" e coluna "Conectividade - IP" do Phone.
     */
    public static function syncNativeNetwork(
        int $phoneId,
        int $entitiesId,
        string $ipAddress,
        ?string $networkType = null,
        ?string $wifiSsid = null
    ): void {
        global $DB;

        if (
            $phoneId <= 0
            || filter_var($ipAddress, FILTER_VALIDATE_IP) === false
            || !class_exists(NetworkPort::class)
            || !class_exists(NetworkName::class)
            || !class_exists(IPAddress::class)
        ) {
            return;
        }

        try {
            $portLabel = strtoupper((string) $networkType) === 'WIFI'
                ? ('Wi-Fi' . ($wifiSsid ? ' (' . $wifiSsid . ')' : ''))
                : ($networkType ?: 'Mobile');
            $portLabel = substr($portLabel, 0, 255);

            // 1. Localiza ou cria NetworkPort dinâmico para este Phone
            $portIter = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_networkports',
                'WHERE'  => [
                    'itemtype'   => Phone::class,
                    'items_id'   => $phoneId,
                    'is_dynamic' => 1,
                    'is_deleted' => 0,
                ],
                'ORDER'  => ['id ASC'],
                'LIMIT'  => 1,
            ]);

            $networkPort = new NetworkPort();
            if (count($portIter) > 0) {
                $portId = (int) $portIter->current()['id'];
                $networkPort->update([
                    'id'   => $portId,
                    'name' => $portLabel,
                ]);
            } else {
                $addedPort = $networkPort->add([
                    'itemtype'           => Phone::class,
                    'items_id'           => $phoneId,
                    'entities_id'        => $entitiesId,
                    'logical_number'     => 0,
                    'name'               => $portLabel,
                    'instantiation_type' => 'NetworkPortWifi',
                    'is_dynamic'         => 1,
                ]);
                $portId = is_int($addedPort) ? $addedPort : (int) $addedPort;
            }

            if ($portId <= 0) {
                return;
            }

            // 2. Localiza ou cria NetworkName associado à porta
            $nameIter = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_networknames',
                'WHERE'  => [
                    'itemtype'   => NetworkPort::class,
                    'items_id'   => $portId,
                    'is_deleted' => 0,
                ],
                'ORDER'  => ['id ASC'],
                'LIMIT'  => 1,
            ]);

            $networkName = new NetworkName();
            if (count($nameIter) > 0) {
                $networkNameId = (int) $nameIter->current()['id'];
            } else {
                $addedName = $networkName->add([
                    'itemtype'    => NetworkPort::class,
                    'items_id'    => $portId,
                    'entities_id' => $entitiesId,
                    'name'        => 'agentmobile-iface',
                    'is_dynamic'  => 1,
                ]);
                $networkNameId = is_int($addedName) ? $addedName : (int) $addedName;
            }

            if ($networkNameId <= 0) {
                return;
            }

            // 3. Atualiza ou cria IPAddress vinculado ao NetworkName (preenche "Conectividade - IP" no Phone)
            $ipIter = $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => 'glpi_ipaddresses',
                'WHERE'  => [
                    'itemtype'   => NetworkName::class,
                    'items_id'   => $networkNameId,
                    'is_deleted' => 0,
                ],
                'ORDER'  => ['id ASC'],
                'LIMIT'  => 1,
            ]);

            $ipObj = new IPAddress();
            if (count($ipIter) > 0) {
                $existingIp = $ipIter->current();
                if ((string) $existingIp['name'] !== $ipAddress) {
                    $ipObj->update([
                        'id'           => (int) $existingIp['id'],
                        'name'         => $ipAddress,
                        'mainitemtype' => Phone::class,
                        'mainitems_id' => $phoneId,
                        'is_dynamic'   => 1,
                    ]);
                }
            } else {
                $ipObj->add([
                    'itemtype'     => NetworkName::class,
                    'items_id'     => $networkNameId,
                    'entities_id'  => $entitiesId,
                    'mainitemtype' => Phone::class,
                    'mainitems_id' => $phoneId,
                    'name'         => $ipAddress,
                    'is_dynamic'   => 1,
                ]);
            }
        } catch (\Throwable $e) {
            error_log('[agentmobile][syncNativeNetwork] ' . $e->getMessage());
        }
    }

    private static function syncOperatingSystem(
        int $phoneId,
        int $entitiesId,
        string $osName,
        string $osVersionName
    ): void {
        $osId        = self::findOrCreateDropdown(OperatingSystem::class, $osName);
        $osVersionId = self::findOrCreateDropdown(OperatingSystemVersion::class, $osVersionName);

        if ($osId <= 0) {
            return;
        }

        $itemOs = new Item_OperatingSystem();
        $exists = $itemOs->getFromDBByCrit([
            'itemtype' => Phone::class,
            'items_id' => $phoneId,
        ]);

        if ($exists) {
            $itemOs->update([
                'id'                         => (int) $itemOs->getID(),
                'operatingsystems_id'        => $osId,
                'operatingsystemversions_id' => $osVersionId,
            ]);
        } else {
            $itemOs->add([
                'itemtype'                   => Phone::class,
                'items_id'                   => $phoneId,
                'entities_id'                => $entitiesId,
                'operatingsystems_id'        => $osId,
                'operatingsystemversions_id' => $osVersionId,
                'is_dynamic'                 => 1,
            ]);
        }
    }

    /**
     * @param class-string<\CommonDropdown> $dropdownClass
     */
    private static function findOrCreateDropdown(string $dropdownClass, string $name): int
    {
        $clean = trim($name);
        if ($clean === '') {
            return 0;
        }

        $item = new $dropdownClass();
        if ($item->getFromDBByCrit(['name' => $clean])) {
            return (int) $item->getID();
        }

        $id = $item->add(['name' => substr($clean, 0, 255)]);
        return is_int($id) ? $id : (int) $id;
    }

    private static function normalizeDigits(string $value): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }

        $stripped = ltrim($trimmed, '0');
        return $stripped === '' ? '0' : $stripped;
    }

    private static function cleanNullable(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }
}
