<?php

namespace GlpiPlugin\Agentmobile;

use CommonGLPI;

final class Menu extends CommonGLPI
{
    public static $rightname = Rights::RIGHT_NAME;

    public static function getTypeName($nb = 0): string
    {
        return 'Agent Mobile';
    }

    public static function canView(): bool
    {
        return Rights::canView();
    }

    public static function getMenuContent(): array|false
    {
        if (!self::canView()) {
            return false;
        }

        $options = [
            'dashboard' => [
                'title' => 'Painel e Mapa da Frota',
                'page'  => '/plugins/agentmobile/front/dashboard.php',
                'icon'  => 'ti ti-device-mobile',
            ],
        ];

        if (Rights::canConfigure()) {
            $options['config'] = [
                'title' => 'Configuração',
                'page'  => '/plugins/agentmobile/front/config.form.php',
                'icon'  => 'ti ti-settings',
            ];
        }

        return [
            'title'   => self::getTypeName(),
            'page'    => '/plugins/agentmobile/front/dashboard.php',
            'icon'    => 'ti ti-device-mobile',
            'options' => $options,
            'links'   => Rights::canConfigure()
                ? ['config' => '/plugins/agentmobile/front/config.form.php']
                : [],
        ];
    }
}
