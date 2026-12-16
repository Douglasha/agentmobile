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
            'title'              => 'Agent Mobile — Configurações',
            'root_doc'           => (string) ($CFG_GLPI['root_doc'] ?? ''),
            'config'             => PluginConfig::all(),
            'groups_options'     => self::listAssignableGroups(),
            'categories_options' => self::listItilCategories(),
            'csrf_token'         => Session::getNewCSRFToken(),
        ]);
    }

    /**
     * @return array<int, array{id: int, label: string}>
     */
    private static function listAssignableGroups(): array
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT' => ['id', 'completename', 'name'],
            'FROM'   => 'glpi_groups',
            'WHERE'  => ['is_assign' => 1],
            'ORDER'  => ['completename ASC'],
            'LIMIT'  => 250,
        ]);

        $items = [];
        foreach ($iterator as $row) {
            $items[] = [
                'id'    => (int) $row['id'],
                'label' => (string) ($row['completename'] ?: $row['name']),
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array{id: int, label: string}>
     */
    private static function listItilCategories(): array
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT' => ['id', 'completename', 'name'],
            'FROM'   => 'glpi_itilcategories',
            'ORDER'  => ['completename ASC'],
            'LIMIT'  => 300,
        ]);

        $items = [];
        foreach ($iterator as $row) {
            $items[] = [
                'id'    => (int) $row['id'],
                'label' => (string) ($row['completename'] ?: $row['name']),
            ];
        }

        return $items;
    }
}
