<?php

use GlpiPlugin\Agentmobile\AlertTask;
use GlpiPlugin\Agentmobile\Device;
use GlpiPlugin\Agentmobile\PluginConfig;
use GlpiPlugin\Agentmobile\Profile as AgentmobileProfile;

function plugin_agentmobile_install(): bool
{
    global $DB;

    $charset = method_exists(DBConnection::class, 'getDefaultCharset')
        ? DBConnection::getDefaultCharset()
        : 'utf8mb4';
    $collate = method_exists(DBConnection::class, 'getDefaultCollation')
        ? DBConnection::getDefaultCollation()
        : 'utf8mb4_unicode_ci';
    $keySign = method_exists(DBConnection::class, 'getDefaultPrimaryKeySignOption')
        ? DBConnection::getDefaultPrimaryKeySignOption()
        : 'UNSIGNED';

    $queries = [
        'glpi_plugin_agentmobile_tokens' => "
            CREATE TABLE `glpi_plugin_agentmobile_tokens` (
                `id` INT {$keySign} NOT NULL AUTO_INCREMENT,
                `token_hash` CHAR(64) NOT NULL,
                `token_hint` VARCHAR(12) NOT NULL,
                `entities_id` INT {$keySign} NOT NULL DEFAULT 0,
                `users_id` INT {$keySign} DEFAULT NULL,
                `phones_id` INT {$keySign} DEFAULT NULL,
                `asset_tag` VARCHAR(100) DEFAULT NULL,
                `created_by` INT {$keySign} NOT NULL DEFAULT 0,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME DEFAULT NULL,
                `date_creation` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_token_hash` (`token_hash`),
                KEY `idx_expires_at` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collate} ROW_FORMAT=DYNAMIC
        ",
        'glpi_plugin_agentmobile_devices' => "
            CREATE TABLE `glpi_plugin_agentmobile_devices` (
                `id` INT {$keySign} NOT NULL AUTO_INCREMENT,
                `phones_id` INT {$keySign} DEFAULT NULL,
                `entities_id` INT {$keySign} NOT NULL DEFAULT 0,
                `device_uuid` VARCHAR(64) NOT NULL,
                `token_hash` CHAR(64) NOT NULL,
                `device_name` VARCHAR(255) DEFAULT NULL,
                `manufacturer` VARCHAR(150) DEFAULT NULL,
                `model` VARCHAR(150) DEFAULT NULL,
                `os_version` VARCHAR(50) DEFAULT NULL,
                `security_patch` VARCHAR(50) DEFAULT NULL,
                `agent_version` VARCHAR(32) DEFAULT NULL,
                `is_device_owner` TINYINT(1) NOT NULL DEFAULT 0,
                `imei` VARCHAR(64) DEFAULT NULL,
                `serial_number` VARCHAR(100) DEFAULT NULL,
                `asset_tag` VARCHAR(100) DEFAULT NULL,
                `battery_level` SMALLINT DEFAULT NULL,
                `is_charging` TINYINT(1) NOT NULL DEFAULT 0,
                `storage_total_mb` BIGINT UNSIGNED DEFAULT NULL,
                `storage_free_mb` BIGINT UNSIGNED DEFAULT NULL,
                `ram_total_mb` INT UNSIGNED DEFAULT NULL,
                `ram_free_mb` INT UNSIGNED DEFAULT NULL,
                `ip_address` VARCHAR(64) DEFAULT NULL,
                `wifi_ssid` VARCHAR(128) DEFAULT NULL,
                `network_type` VARCHAR(32) DEFAULT NULL,
                `last_latitude` DECIMAL(10, 7) DEFAULT NULL,
                `last_longitude` DECIMAL(10, 7) DEFAULT NULL,
                `last_accuracy` FLOAT DEFAULT NULL,
                `last_location_at` DATETIME DEFAULT NULL,
                `last_heartbeat_at` DATETIME DEFAULT NULL,
                `last_inventory_at` DATETIME DEFAULT NULL,
                `last_inactivity_ticket_id` INT {$keySign} DEFAULT NULL,
                `is_revoked` TINYINT(1) NOT NULL DEFAULT 0,
                `date_creation` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `date_mod` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_device_uuid` (`device_uuid`),
                UNIQUE KEY `unicity_token_hash` (`token_hash`),
                KEY `idx_phones_id` (`phones_id`),
                KEY `idx_entities_id` (`entities_id`),
                KEY `idx_last_heartbeat_at` (`last_heartbeat_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collate} ROW_FORMAT=DYNAMIC
        ",
        'glpi_plugin_agentmobile_locations' => "
            CREATE TABLE `glpi_plugin_agentmobile_locations` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `devices_id` INT {$keySign} NOT NULL,
                `latitude` DECIMAL(10, 7) NOT NULL,
                `longitude` DECIMAL(10, 7) NOT NULL,
                `accuracy` FLOAT DEFAULT NULL,
                `provider` VARCHAR(32) DEFAULT NULL,
                `battery_level` SMALLINT DEFAULT NULL,
                `captured_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_device_captured` (`devices_id`, `captured_at`),
                KEY `idx_captured_at` (`captured_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collate} ROW_FORMAT=DYNAMIC
        ",
        'glpi_plugin_agentmobile_apps' => "
            CREATE TABLE `glpi_plugin_agentmobile_apps` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `devices_id` INT {$keySign} NOT NULL,
                `package_name` VARCHAR(255) NOT NULL,
                `app_name` VARCHAR(255) NOT NULL,
                `version_name` VARCHAR(64) DEFAULT NULL,
                `version_code` BIGINT DEFAULT NULL,
                `is_system` TINYINT(1) NOT NULL DEFAULT 0,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_devices_id` (`devices_id`),
                KEY `idx_package_name` (`package_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collate} ROW_FORMAT=DYNAMIC
        ",
    ];

    foreach ($queries as $table => $sql) {
        if (!$DB->tableExists($table)) {
            $DB->doQuery($sql);
        }
    }

    // Migração incremental (1.2.0 -> 1.3.0): coluna de controle anti-spam de chamados de inatividade
    if (
        $DB->tableExists('glpi_plugin_agentmobile_devices')
        && !$DB->fieldExists('glpi_plugin_agentmobile_devices', 'last_inactivity_ticket_id')
    ) {
        $DB->doQuery(
            "ALTER TABLE `glpi_plugin_agentmobile_devices` ADD COLUMN `last_inactivity_ticket_id` INT {$keySign} DEFAULT NULL AFTER `last_inventory_at`"
        );
    }

    // Registra ação automática nativa do GLPI (Configurar -> Ações automáticas -> CheckInactiveDevices)
    if (class_exists(CronTask::class)) {
        CronTask::register(
            AlertTask::class,
            'CheckInactiveDevices',
            defined('HOUR_TIMESTAMP') ? HOUR_TIMESTAMP : 3600,
            [
                'comment' => 'Verifica dispositivos móveis inativos no Agent Mobile e abre chamados de alerta.',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    // Configurações nativas GLPI (mesmo padrão do smartfilters)
    $existing = Config::getConfigurationValues(PluginConfig::CONTEXT);
    Config::setConfigurationValues(PluginConfig::CONTEXT, $existing + PluginConfig::defaults());

    // Direitos de perfil do plugin
    AgentmobileProfile::installRights();

    return true;
}

function plugin_agentmobile_uninstall(): bool
{
    global $DB;

    $tables = [
        'glpi_plugin_agentmobile_apps',
        'glpi_plugin_agentmobile_locations',
        'glpi_plugin_agentmobile_devices',
        'glpi_plugin_agentmobile_tokens',
    ];

    foreach ($tables as $table) {
        if ($DB->tableExists($table)) {
            $DB->doQuery("DROP TABLE IF EXISTS `{$table}`");
        }
    }

    Config::deleteConfigurationValues(
        PluginConfig::CONTEXT,
        array_keys(Config::getConfigurationValues(PluginConfig::CONTEXT))
    );

    AgentmobileProfile::uninstallRights();

    return true;
}

function plugin_agentmobile_item_purge(CommonDBTM $item): void
{
    if ($item instanceof Phone) {
        Device::detachPhone((int) $item->getID());
    }
}
