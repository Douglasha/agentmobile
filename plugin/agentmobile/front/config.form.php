<?php

include('../../../inc/includes.php');

use GlpiPlugin\Agentmobile\ConfigPage;
use GlpiPlugin\Agentmobile\PluginConfig;
use GlpiPlugin\Agentmobile\Rights;

Session::checkLoginUser();
if (!Rights::canConfigure()) {
    Html::displayErrorAndDie('Você não possui permissão para configurar o Agent Mobile.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    PluginConfig::save($_POST);
    Session::addMessageAfterRedirect('Configurações do Agent Mobile salvas com sucesso.', true, INFO);
    Html::redirect($_SERVER['PHP_SELF']);
}

$usesHub = Plugin::isPluginActive('unimedhub');
Html::header(
    'Agent Mobile',
    $_SERVER['PHP_SELF'],
    $usesHub ? 'unimedapps' : 'config',
    $usesHub ? 'GlpiPlugin\\Unimedhub\\Menu' : 'plugins',
    $usesHub ? 'agentmobile' : ''
);

ConfigPage::render();

Html::footer();
