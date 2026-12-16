<?php

namespace GlpiPlugin\Agentmobile;

use CommonDBTM;
use CommonITILActor;
use CommonITILObject;
use CronTask;
use Group_Ticket;
use ITILFollowup;
use Item_Ticket;
use Phone;
use Ticket;

/**
 * Ação Automática nativa do GLPI (Configurar -> Ações automáticas -> CheckInactiveDevices).
 * Verifica dispositivos corporativos sem contato acima do limite configurado, abre chamado
 * de alerta sem duplicar (anti-spam) e registra acompanhamento quando o dispositivo volta online.
 */
final class AlertTask extends CommonDBTM
{
    public static $rightname = Rights::RIGHT_NAME;

    public static function getTypeName($nb = 0): string
    {
        return 'Agent Mobile — Alertas de Inatividade';
    }

    /**
     * @return array<string, mixed>
     */
    public static function cronInfo(string $name): array
    {
        if ($name === 'CheckInactiveDevices') {
            return [
                'description' => 'Verifica dispositivos móveis inativos acima do limite configurado, abre chamados de alerta e limpa histórico antigo de GPS.',
            ];
        }

        return [];
    }

    public static function cronCheckInactiveDevices(?CronTask $task = null): int
    {
        global $DB;

        // 1. Mantém limpeza periódica do histórico de GPS conforme política de retenção (LGPD)
        LocationLog::pruneOld();

        if (!PluginConfig::getBool('inactivity_ticket_enabled', false)) {
            return 0;
        }

        $alertHours = max(1, PluginConfig::getInt('inactivity_alert_hours', 48));
        $groupId    = PluginConfig::getInt('inactivity_ticket_group_id', 0);
        $categoryId = PluginConfig::getInt('inactivity_ticket_category_id', 0);
        $devices    = Device::listAllWithPhoneDetails();
        $processed  = 0;

        foreach ($devices as $dev) {
            if (!empty($dev['is_revoked'])) {
                continue;
            }

            $deviceId = (int) $dev['id'];
            $phoneId  = !empty($dev['phones_id']) ? (int) $dev['phones_id'] : 0;
            $lastSeen = $dev['last_heartbeat_at'] ?? $dev['last_inventory_at'] ?? null;
            $status   = Device::computeStatus($lastSeen, $alertHours);
            $openTid  = !empty($dev['last_inactivity_ticket_id']) ? (int) $dev['last_inactivity_ticket_id'] : 0;

            if ($status === 'offline') {
                // Se já existe chamado aberto/em andamento para este episódio, não duplica
                if ($openTid > 0 && self::isTicketStillOpen($openTid)) {
                    continue;
                }

                $ticketId = self::openInactivityTicket($dev, $alertHours, $groupId, $categoryId, $phoneId);
                if ($ticketId > 0) {
                    $DB->update(
                        Device::TABLE,
                        ['last_inactivity_ticket_id' => $ticketId],
                        ['id' => $deviceId]
                    );
                    $processed++;
                    $task?->addVolume(1);
                }
            } elseif ($openTid > 0) {
                // Dispositivo voltou a se comunicar: adiciona acompanhamento automático no chamado aberto
                if (self::isTicketStillOpen($openTid)) {
                    self::addRecoveryFollowup($openTid, $dev, (string) $lastSeen);
                    $processed++;
                    $task?->addVolume(1);
                }

                $DB->update(
                    Device::TABLE,
                    ['last_inactivity_ticket_id' => null],
                    ['id' => $deviceId]
                );
            }
        }

        return $processed > 0 ? 1 : 0;
    }

    private static function isTicketStillOpen(int $ticketId): bool
    {
        $ticket = new Ticket();
        if (!$ticket->getFromDB($ticketId)) {
            return false;
        }
        if (!empty($ticket->fields['is_deleted'])) {
            return false;
        }

        $status = (int) ($ticket->fields['status'] ?? 0);
        $closedStatuses = [
            CommonITILObject::SOLVED,
            CommonITILObject::CLOSED,
        ];

        return !in_array($status, $closedStatuses, true);
    }

    /**
     * @param array<string, mixed> $dev
     */
    private static function openInactivityTicket(
        array $dev,
        int $alertHours,
        int $groupId,
        int $categoryId,
        int $phoneId
    ): int {
        $name      = (string) ($dev['phone_name'] ?: $dev['device_name'] ?: $dev['model'] ?: 'Dispositivo Mobile');
        $assetTag  = (string) ($dev['asset_tag'] ?: $dev['phone_asset_tag'] ?: 'Não informado');
        $userLabel = (string) ($dev['user_display'] ?: 'Não atribuído');
        $lastSeen  = (string) ($dev['last_heartbeat_at'] ?: $dev['last_inventory_at'] ?: 'Nunca');
        $ip        = (string) ($dev['ip_address'] ?: '-');
        $battery   = $dev['battery_level'] !== null ? ($dev['battery_level'] . '%') : '-';
        $entityId  = (int) ($dev['entities_id'] ?? 0);

        $gpsLine = 'Sem registro de GPS';
        if ($dev['last_latitude'] !== null && $dev['last_longitude'] !== null) {
            $lat     = (string) $dev['last_latitude'];
            $lng     = (string) $dev['last_longitude'];
            $gpsDate = (string) ($dev['last_location_at'] ?? '');
            $gpsLine = sprintf(
                '%s, %s (%s) — https://www.openstreetmap.org/?mlat=%s&mlon=%s#map=16/%s/%s',
                $lat,
                $lng,
                $gpsDate,
                $lat,
                $lng,
                $lat,
                $lng
            );
        }

        $title = sprintf(
            '[Agent Mobile] Dispositivo inativo há mais de %dh: %s (Patrimônio: %s)',
            $alertHours,
            $name,
            $assetTag
        );

        $content = "<p>O agente corporativo <strong>Agent Mobile</strong> detectou que o dispositivo abaixo ultrapassou o limite de <strong>{$alertHours} horas</strong> sem enviar heartbeat ao GLPI.</p>"
            . '<ul>'
            . '<li><strong>Dispositivo:</strong> ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars(trim((string) ($dev['manufacturer'] ?? '') . ' ' . (string) ($dev['model'] ?? '')), ENT_QUOTES, 'UTF-8') . ')</li>'
            . '<li><strong>Patrimônio / Nº Inventário:</strong> ' . htmlspecialchars($assetTag, ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li><strong>Usuário Responsável:</strong> ' . htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li><strong>Último Contato:</strong> ' . htmlspecialchars($lastSeen, ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li><strong>Último IP / Bateria:</strong> ' . htmlspecialchars($ip, ENT_QUOTES, 'UTF-8') . ' / ' . htmlspecialchars($battery, ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li><strong>Última Localização GPS:</strong> ' . htmlspecialchars($gpsLine, ENT_QUOTES, 'UTF-8') . '</li>'
            . '</ul>'
            . '<p>Verifique se o aparelho está desligado, sem conexão com a rede, ou se houve extravio.</p>';

        $ticketInput = [
            'name'        => substr($title, 0, 255),
            'content'     => $content,
            'entities_id' => $entityId,
            'urgency'     => 3,
            'impact'      => 3,
            'priority'    => 3,
            'type'        => Ticket::INCIDENT_TYPE,
        ];

        if ($categoryId > 0) {
            $ticketInput['itilcategories_id'] = $categoryId;
        }

        $ticket   = new Ticket();
        $newId    = $ticket->add($ticketInput);
        $ticketId = is_int($newId) ? $newId : (int) $newId;

        if ($ticketId <= 0) {
            return 0;
        }

        // Vincula o ativo nativo Phone ao chamado
        if ($phoneId > 0 && class_exists(Item_Ticket::class)) {
            $itemTicket = new Item_Ticket();
            $itemTicket->add([
                'itemtype'   => Phone::class,
                'items_id'   => $phoneId,
                'tickets_id' => $ticketId,
            ]);
        }

        // Atribui o grupo técnico configurado (ex.: T.I.)
        if ($groupId > 0 && class_exists(Group_Ticket::class)) {
            $groupTicket = new Group_Ticket();
            $groupTicket->add([
                'tickets_id' => $ticketId,
                'groups_id'  => $groupId,
                'type'       => CommonITILActor::ASSIGN,
            ]);
        }

        return $ticketId;
    }

    /**
     * @param array<string, mixed> $dev
     */
    private static function addRecoveryFollowup(int $ticketId, array $dev, string $lastSeen): void
    {
        if (!class_exists(ITILFollowup::class)) {
            return;
        }

        $ip      = (string) ($dev['ip_address'] ?: '-');
        $battery = $dev['battery_level'] !== null ? ($dev['battery_level'] . '%') : '-';

        $fup = new ITILFollowup();
        $fup->add([
            'itemtype'   => Ticket::class,
            'items_id'   => $ticketId,
            'is_private' => 1,
            'content'    => sprintf(
                '[Agent Mobile] O dispositivo voltou a se comunicar em %s (IP: %s | Bateria: %s).',
                $lastSeen,
                $ip,
                $battery
            ),
        ]);
    }
}
