<?php

namespace GlpiPlugin\Agentmobile;

use Glpi\Application\View\TemplateRenderer;
use Session;

final class ConfigPage
{
    public static function render(): void
    {
        global $CFG_GLPI;

        TemplateRenderer::getInstance()->display('@agentmobile/config.html.twig', [
            'title'      => 'Agent Mobile — Configurações',
            'root_doc'   => (string) ($CFG_GLPI['root_doc'] ?? ''),
            'config'     => PluginConfig::all(),
            'csrf_token' => Session::getNewCSRFToken(),
        ]);
    }
}
