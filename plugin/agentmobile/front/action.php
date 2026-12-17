<?php

include('../../../inc/includes.php');

use GlpiPlugin\Agentmobile\DashboardPage;
use GlpiPlugin\Agentmobile\Device;
use GlpiPlugin\Agentmobile\EnrollmentToken;
use GlpiPlugin\Agentmobile\Rights;

Session::checkLoginUser();
if (!Rights::canManage()) {
    Html::displayErrorAndDie('Você não possui permissão para gerenciar dispositivos do Agent Mobile.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Html::redirect('dashboard.php');
}

$action = trim((string) ($_POST['action'] ?? ''));

switch ($action) {
    case 'generate_token':
        $phonesId   = (int) ($_POST['phones_id'] ?? 0) ?: null;
        $usersId    = (int) ($_POST['users_id'] ?? 0) ?: null;
        $ttlMinutes = (int) ($_POST['ttl_minutes'] ?? 30);
        $assetTag   = trim((string) ($_POST['asset_tag'] ?? ''));
        $entitiesId = (int) ($_SESSION['glpiactive_entity'] ?? 0);
        $createdBy  = (int) Session::getLoginUserID();

        $generated = EnrollmentToken::generate(
            $entitiesId,
            $usersId,
            $phonesId,
            $assetTag !== '' ? $assetTag : null,
            $ttlMinutes,
            $createdBy
        );

        $serverUrl = DashboardPage::detectServerBaseUrl();
        $qrData = [
            'server_url'       => $serverUrl,
            'enrollment_token' => $generated['token'],
        ];
        if ($assetTag !== '') {
            $qrData['asset_tag'] = $assetTag;
        }
        $qrPayload = json_encode($qrData, JSON_UNESCAPED_SLASHES);

        $_SESSION['plugin_agentmobile_last_token'] = [
            'id'         => $generated['id'],
            'token'      => $generated['token'],
            'expires_at' => $generated['expires_at'],
            'server_url' => $serverUrl,
            'qr_payload' => $qrPayload,
        ];

        Session::addMessageAfterRedirect('Token de pareamento gerado com sucesso.', true, INFO);
        Html::redirect('dashboard.php');
        break;

    case 'revoke_token':
        $tokenId = (int) ($_POST['token_id'] ?? 0);
        if ($tokenId > 0) {
            EnrollmentToken::revoke($tokenId);
            Session::addMessageAfterRedirect('Token temporário revogado.', true, INFO);
        }
        Html::redirect('dashboard.php');
        break;

    case 'revoke_device':
        $deviceId = (int) ($_POST['device_id'] ?? 0);
        if ($deviceId > 0) {
            Device::revokeDevice($deviceId);
            Session::addMessageAfterRedirect('Token do dispositivo revogado. O agente não poderá mais sincronizar.', true, WARNING);
        }
        Html::redirect('dashboard.php');
        break;

    case 'update_manual_identifiers':
        $deviceId = (int) ($_POST['device_id'] ?? 0);
        $phoneId  = (int) ($_POST['phone_id'] ?? 0);
        $imei     = (string) ($_POST['imei'] ?? '');
        $serial   = (string) ($_POST['serial_number'] ?? '');
        $assetTag = (string) ($_POST['asset_tag'] ?? '');

        if ($deviceId > 0) {
            Device::updateManualIdentifiers($deviceId, $imei, $serial, $assetTag);
            Session::addMessageAfterRedirect('Identificadores (IMEI / Serial / Patrimônio) atualizados.', true, INFO);
        }

        if ($phoneId > 0) {
            global $CFG_GLPI;
            $rootDoc = (string) ($CFG_GLPI['root_doc'] ?? '');
            Html::redirect($rootDoc . '/front/phone.form.php?id=' . $phoneId);
        }
        Html::redirect('dashboard.php');
        break;

    default:
        Html::redirect('dashboard.php');
        break;
}
