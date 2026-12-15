<?php

include('../../../inc/includes.php');

use GlpiPlugin\Agentmobile\DashboardPage;
use GlpiPlugin\Agentmobile\Menu;
use GlpiPlugin\Agentmobile\Rights;

Session::checkLoginUser();
if (!Rights::canView()) {
    Html::displayErrorAndDie('Você precisa de permissão para visualizar o painel do Agent Mobile.');
}

$usesHub = Plugin::isPluginActive('unimedhub');
Html::header(
    'Agent Mobile',
    $_SERVER['PHP_SELF'],
    $usesHub ? 'unimedapps' : 'tools',
    $usesHub ? 'GlpiPlugin\\Unimedhub\\Menu' : Menu::class,
    $usesHub ? 'agentmobile' : ''
);

try {
    DashboardPage::render();
} catch (Throwable $exception) {
    error_log('[agentmobile] ' . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine());
    $debug = Rights::isSuperAdmin()
        ? '<div class="mt-2 text-danger font-monospace small"><strong>Detalhe técnico:</strong> '
            . htmlspecialchars($exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine(), ENT_QUOTES, 'UTF-8')
            . '<pre class="mt-1 p-2 bg-dark text-light rounded font-monospace" style="font-size: 11px;">'
            . htmlspecialchars($exception->getTraceAsString(), ENT_QUOTES, 'UTF-8')
            . '</pre></div>'
        : '';
    echo '<div class="container-xl mt-3"><div class="alert alert-danger"><i class="ti ti-alert-circle me-2"></i>Não foi possível carregar o painel do Agent Mobile. Consulte os logs do GLPI para obter detalhes.' . $debug . '</div></div>';
}

Html::footer();
