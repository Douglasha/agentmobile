<?php

use Glpi\Http\Firewall;
use Glpi\Http\SessionManager;
use GlpiPlugin\Agentmobile\AlertTask;
use GlpiPlugin\Agentmobile\Device;
use GlpiPlugin\Agentmobile\Menu;
use GlpiPlugin\Agentmobile\Profile as AgentmobileProfile;
use GlpiPlugin\Agentmobile\Rights;

define('PLUGIN_AGENTMOBILE_VERSION', '1.4.0');
define('PLUGIN_AGENTMOBILE_MIN_GLPI_VERSION', '10.0.0');
define('PLUGIN_AGENTMOBILE_MAX_GLPI_VERSION', '12.99.99');

function plugin_init_agentmobile(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['agentmobile'] = true;
    $PLUGIN_HOOKS['config_page']['agentmobile'] = 'front/config.form.php';
    $PLUGIN_HOOKS['change_profile']['agentmobile'] = [AgentmobileProfile::class, 'initProfile'];

    // Registra rotas da API do agente como stateless no GLPI 11+ (dispensa sessão/CSRF para POST externo)
    if (class_exists(SessionManager::class) && method_exists(SessionManager::class, 'registerPluginStatelessPath')) {
        SessionManager::registerPluginStatelessPath('agentmobile', '#^/api/#');
        SessionManager::registerPluginStatelessPath('agentmobile', '#^/front/api\.php#');
    }

    // Permite acesso sem sessão ao endpoint fallback front/api.php no GLPI 11+
    if (class_exists(Firewall::class)) {
        Firewall::addPluginStrategyForLegacyScripts(
            'agentmobile',
            '#^/front/api\.php$#',
            Firewall::STRATEGY_NO_CHECK
        );
    }

    Plugin::registerClass(AgentmobileProfile::class, [
        'addtabon' => Profile::class,
    ]);

    Plugin::registerClass(Device::class, [
        'addtabon' => Phone::class,
    ]);

    Plugin::registerClass(AlertTask::class);

    $PLUGIN_HOOKS['item_purge']['agentmobile'] = [
        Phone::class => 'plugin_agentmobile_item_purge',
    ];

    $usesHub = Plugin::isPluginActive('unimedhub');
    if ($usesHub) {
        $PLUGIN_HOOKS['unimedhub_modules']['agentmobile'] = [
            'class' => Menu::class,
            'order' => 60,
        ];
    }

    if (Rights::canView()) {
        $menuSection = $usesHub ? 'unimedapps' : 'tools';
        $PLUGIN_HOOKS['menu_toadd']['agentmobile'] = [
            $menuSection => Menu::class,
        ];
    }
}

function plugin_version_agentmobile(): array
{
    return [
        'name'         => 'Agent Mobile',
        'version'      => PLUGIN_AGENTMOBILE_VERSION,
        'author'       => 'Douglas Amaral & Gemini',
        'license'      => 'GPLv3+',
        'homepage'     => 'https://github.com/Douglasha/agentmobile',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_AGENTMOBILE_MIN_GLPI_VERSION,
                'max' => PLUGIN_AGENTMOBILE_MAX_GLPI_VERSION,
            ],
            'php' => [
                'min' => '8.2.0',
            ],
        ],
    ];
}

function plugin_agentmobile_check_prerequisites(): bool
{
    if (version_compare(PHP_VERSION, '8.2.0', '<')) {
        echo 'O plugin Agent Mobile requer PHP 8.2 ou superior.';
        return false;
    }

    return true;
}

function plugin_agentmobile_check_config(bool $verbose = false): bool
{
    return true;
}
