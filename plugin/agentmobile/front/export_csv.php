<?php

include('../../../inc/includes.php');

use GlpiPlugin\Agentmobile\Device;
use GlpiPlugin\Agentmobile\Rights;

Session::checkLoginUser();
if (!Rights::canView()) {
    Html::displayErrorAndDie('Você não possui permissão para exportar dispositivos do Agent Mobile.');
}

$devices  = Device::listAllWithPhoneDetails();
$filename = 'agentmobile_dispositivos_' . date('Y-m-d_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'w');
if ($out === false) {
    exit;
}

// UTF-8 BOM para abrir acentos corretamente no Excel em português
fwrite($out, "\xEF\xBB\xBF");

$headers = [
    'Status',
    'Ativo GLPI',
    'ID Telefone',
    'Fabricante',
    'Modelo',
    'Usuário',
    'Entidade',
    'Patrimônio',
    'IMEI',
    'Número de Série',
    'Android',
    'Patch Segurança',
    'Versão APK',
    'Device Owner',
    'Bateria (%)',
    'Carregando',
    'Armazenamento Livre (MB)',
    'Armazenamento Total (MB)',
    'RAM Livre (MB)',
    'RAM Total (MB)',
    'Rede',
    'IP',
    'Wi-Fi SSID',
    'Último Heartbeat',
    'Último Inventário',
    'Latitude',
    'Longitude',
    'Último GPS',
];

fputcsv($out, $headers, ';');

$statusMap = [
    'online'  => 'Online',
    'warning' => 'Atenção',
    'offline' => 'Inativo',
    'revoked' => 'Revogado',
];

foreach ($devices as $d) {
    $stKey   = (string) ($d['computed_status'] ?? 'offline');
    $stLabel = $statusMap[$stKey] ?? $stKey;

    fputcsv($out, [
        $stLabel,
        (string) ($d['phone_name'] ?: $d['device_name'] ?: ''),
        (string) ($d['phones_id'] ?? ''),
        (string) ($d['manufacturer'] ?? ''),
        (string) ($d['model'] ?? ''),
        (string) ($d['user_display'] ?? ''),
        (string) ($d['entity_name'] ?? ''),
        (string) ($d['asset_tag'] ?: $d['phone_asset_tag'] ?: ''),
        (string) ($d['imei'] ?? ''),
        (string) ($d['serial_number'] ?? ''),
        (string) ($d['os_version'] ?? ''),
        (string) ($d['security_patch'] ?? ''),
        (string) ($d['agent_version'] ?? ''),
        !empty($d['is_device_owner']) ? 'Sim' : 'Não',
        $d['battery_level'] !== null ? (string) $d['battery_level'] : '',
        !empty($d['is_charging']) ? 'Sim' : 'Não',
        $d['storage_free_mb'] !== null ? (string) $d['storage_free_mb'] : '',
        $d['storage_total_mb'] !== null ? (string) $d['storage_total_mb'] : '',
        $d['ram_free_mb'] !== null ? (string) $d['ram_free_mb'] : '',
        $d['ram_total_mb'] !== null ? (string) $d['ram_total_mb'] : '',
        (string) ($d['network_type'] ?? ''),
        (string) ($d['ip_address'] ?? ''),
        (string) ($d['wifi_ssid'] ?? ''),
        (string) ($d['last_heartbeat_at'] ?? ''),
        (string) ($d['last_inventory_at'] ?? ''),
        $d['last_latitude'] !== null ? (string) $d['last_latitude'] : '',
        $d['last_longitude'] !== null ? (string) $d['last_longitude'] : '',
        (string) ($d['last_location_at'] ?? ''),
    ], ';');
}

fclose($out);
exit;
