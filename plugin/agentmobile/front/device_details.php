<?php

include('../../../inc/includes.php');

use GlpiPlugin\Agentmobile\DashboardPage;
use GlpiPlugin\Agentmobile\Rights;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

Session::checkLoginUser();
if (!Rights::canView()) {
    http_response_code(403);
    echo json_encode(['error' => 'Sem permissão para visualizar o Agent Mobile.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$deviceId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($deviceId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID do dispositivo inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$detail = DashboardPage::collectDeviceDetail($deviceId);
if ($detail === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Dispositivo não encontrado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
