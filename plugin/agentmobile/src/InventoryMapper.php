<?php

namespace GlpiPlugin\Agentmobile;

use Item_OperatingSystem;
use Manufacturer;
use OperatingSystem;
use OperatingSystemVersion;
use Phone;
use PhoneModel;

final class InventoryMapper
{
    /**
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

        if ($existingPhoneId !== null && $existingPhoneId > 0) {
            $found = $phone->getFromDB($existingPhoneId);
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

        $manufacturersId = $manufacturerName !== '' ? self::findOrCreateDropdown(Manufacturer::class, $manufacturerName) : 0;
        $phoneModelsId   = $modelName !== '' ? self::findOrCreateDropdown(PhoneModel::class, $modelName) : 0;

        $incomingSerial   = self::cleanNullable($payload['serial_number'] ?? null);
        $incomingImei     = self::cleanNullable($payload['imei'] ?? null);
        $incomingAssetTag = self::cleanNullable($payload['asset_tag'] ?? $defaultAssetTag);

        $serialValue = $incomingSerial ?? $incomingImei;

        $data = [
            'name' => substr($deviceName, 0, 255),
        ];

        if ($manufacturersId > 0) {
            $data['manufacturers_id'] = $manufacturersId;
        }
        if ($phoneModelsId > 0) {
            $data['phonemodels_id'] = $phoneModelsId;
        }

        if ($found) {
            $data['id'] = (int) $phone->getID();

            if ($serialValue !== null) {
                $data['serial'] = substr($serialValue, 0, 255);
            }
            if ($incomingAssetTag !== null) {
                $data['otherserial'] = substr($incomingAssetTag, 0, 255);
            }
            if ($usersId !== null && $usersId > 0 && empty($phone->fields['users_id'])) {
                $data['users_id'] = $usersId;
            }

            $phone->update($data);
            $phoneId = (int) $phone->getID();
        } else {
            $data['entities_id'] = $entitiesId;
            $data['is_dynamic']  = 1;

            if ($usersId !== null && $usersId > 0) {
                $data['users_id'] = $usersId;
            }
            if ($serialValue !== null) {
                $data['serial'] = substr($serialValue, 0, 255);
            }
            if ($incomingAssetTag !== null) {
                $data['otherserial'] = substr($incomingAssetTag, 0, 255);
            }

            $newId   = $phone->add($data);
            $phoneId = is_int($newId) ? $newId : (int) $newId;
        }

        $osVersion = self::cleanNullable($payload['os_version'] ?? null);
        if ($phoneId > 0 && $osVersion !== null) {
            self::syncOperatingSystem($phoneId, $entitiesId, 'Android', $osVersion);
        }

        return $phoneId;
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

    private static function cleanNullable(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }
}
