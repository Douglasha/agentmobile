<?php

include('../../../inc/includes.php');

use GlpiPlugin\Agentmobile\DashboardPage;
use GlpiPlugin\Agentmobile\Rights;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

Session::checkLoginUser();
if (!Rights::canView()) {
    http_response_code(403);
    echo json_encode(['error' => 'Sem permissão para visualizar o Agent Mobile.']);
    exit;
}

echo json_encode(DashboardPage::collectSnapshot(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
