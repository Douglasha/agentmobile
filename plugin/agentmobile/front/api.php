<?php

/**
 * Endpoint REST fallback compatível com GLPI 10/11/12 (ex.: /plugins/agentmobile/front/api.php?action=enroll).
 * No GLPI 11+, as rotas limpas /plugins/agentmobile/api/* também funcionam via src/Controller/ApiController.php.
 */

define('DO_NOT_CHECK_HTTP_REFERER', 1);

include('../../../inc/includes.php');

use GlpiPlugin\Agentmobile\ApiService;

header('Content-Type: application/json; charset=utf-8');

$action = strtolower(trim((string) ($_GET['action'] ?? '')));
if ($action === '' && !empty($_SERVER['PATH_INFO'])) {
    $action = strtolower(trim((string) $_SERVER['PATH_INFO'], '/'));
}

$rawBody = file_get_contents('php://input');
$payload = is_string($rawBody) && trim($rawBody) !== '' ? json_decode($rawBody, true) : null;
if (!is_array($payload)) {
    $payload = null;
}

$authHeader = '';
if (!empty($_SERVER['HTTP_X_AGENT_TOKEN'])) {
    $authHeader = (string) $_SERVER['HTTP_X_AGENT_TOKEN'];
} elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
    $authHeader = (string) $_SERVER['HTTP_AUTHORIZATION'];
} elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
    $authHeader = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
} elseif (function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) {
        $lower = strtolower((string) $k);
        if (($lower === 'x-agent-token' || $lower === 'authorization') && trim((string) $v) !== '') {
            $authHeader = (string) $v;
            break;
        }
    }
}

$result = match ($action) {
    'enroll'     => ApiService::handleEnroll($payload),
    'inventory'  => ApiService::handleInventory($authHeader, $payload),
    'heartbeat'  => ApiService::handleHeartbeat($authHeader, $payload),
    'admin-auth' => ApiService::handleAdminAuth($authHeader, $payload),
    'version'    => ApiService::handleVersion(),
    default      => ['status_code' => 404, 'body' => ['error' => 'Ação inválida. Use: enroll, inventory, heartbeat, admin-auth ou version.']],
};

http_response_code($result['status_code']);
echo json_encode($result['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
