<?php

namespace GlpiPlugin\Agentmobile;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use ProfileRight;

final class Profile extends \Profile
{
    public static $rightname = 'profile';

    public static function getTypeName($nb = 0): string
    {
        return 'Agent Mobile';
    }

    public static function getIcon(): string
    {
        return 'ti ti-device-mobile';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if (
            $item instanceof \Profile
            && (int) $item->getID() > 0
            && $item->getField('interface') === 'central'
        ) {
            return self::createTabEntry(self::getTypeName());
        }

        return '';
    }

    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0
    ): bool {
        if (!$item instanceof \Profile || !self::canView()) {
            return false;
        }

        $profile = new \Profile();
        if (!$profile->getFromDB($item->getID())) {
            return false;
        }

        TemplateRenderer::getInstance()->display('@agentmobile/profile.html.twig', [
            'id'      => $item->getID(),
            'profile' => $profile,
            'title'   => self::getTypeName(),
            'rights'  => self::getAllRights(),
        ]);

        return true;
    }

    /** @return list<array{itemtype: class-string, label: string, field: string, rights: array<int, string>}> */
    public static function getAllRights(): array
    {
        return [[
            'itemtype' => Menu::class,
            'label'    => self::getTypeName(),
            'field'    => Rights::RIGHT_NAME,
            'rights'   => [
                READ                 => 'Visualizar painel e mapa',
                Rights::RIGHT_MANAGE => 'Parear e gerenciar dispositivos',
                UPDATE               => 'Configurar políticas e GPS',
            ],
        ]];
    }

    public static function installRights(): void
    {
        global $DB;

        $existingRights = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => ProfileRight::getTable(),
            'WHERE'  => ['name' => Rights::RIGHT_NAME],
            'LIMIT'  => 1,
        ]);

        if (count($existingRights) === 0) {
            ProfileRight::addProfileRights([Rights::RIGHT_NAME]);

            $profileId = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
            if ($profileId > 0) {
                $grantedRights = READ | Rights::RIGHT_MANAGE | UPDATE;
                $DB->update(
                    ProfileRight::getTable(),
                    ['rights' => $grantedRights],
                    ['profiles_id' => $profileId, 'name' => Rights::RIGHT_NAME]
                );
                $_SESSION['glpiactiveprofile'][Rights::RIGHT_NAME] = $grantedRights;
            }
        }
    }

    public static function uninstallRights(): void
    {
        ProfileRight::deleteProfileRights([Rights::RIGHT_NAME]);
        unset($_SESSION['glpiactiveprofile'][Rights::RIGHT_NAME]);
    }

    public static function initProfile(): void
    {
        $profileId = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        if ($profileId <= 0) {
            return;
        }

        $rights = ProfileRight::getProfileRights($profileId, [Rights::RIGHT_NAME]);
        $_SESSION['glpiactiveprofile'][Rights::RIGHT_NAME]
            = (int) ($rights[Rights::RIGHT_NAME] ?? 0);
    }
}
