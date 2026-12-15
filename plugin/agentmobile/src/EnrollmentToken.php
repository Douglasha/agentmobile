<?php

namespace GlpiPlugin\Agentmobile;

final class EnrollmentToken
{
    public const TABLE = 'glpi_plugin_agentmobile_tokens';

    /**
     * Gera um token temporário de uso único para pareamento (QR Code / Código manual).
     * Apenas o hash SHA-256 é armazenado no banco.
     *
     * @return array{id: int, token: string, expires_at: string}
     */
    public static function generate(
        int $entitiesId,
        ?int $usersId = null,
        ?int $phonesId = null,
        ?string $assetTag = null,
        int $ttlMinutes = 30,
        int $createdBy = 0
    ): array {
        global $DB;

        $ttlMinutes = max(5, min(10080, $ttlMinutes));
        $rawToken   = bin2hex(random_bytes(24));
        $tokenHash  = hash('sha256', $rawToken);
        $tokenHint  = substr($rawToken, 0, 8) . '...';
        $expiresAt  = date('Y-m-d H:i:s', time() + ($ttlMinutes * 60));

        $DB->insert(self::TABLE, [
            'token_hash'  => $tokenHash,
            'token_hint'  => $tokenHint,
            'entities_id' => $entitiesId,
            'users_id'    => $usersId ?: null,
            'phones_id'   => $phonesId ?: null,
            'asset_tag'   => $assetTag !== null && trim($assetTag) !== '' ? trim($assetTag) : null,
            'created_by'  => $createdBy,
            'expires_at'  => $expiresAt,
        ]);

        return [
            'id'         => (int) $DB->insertId(),
            'token'      => $rawToken,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Valida e consome um token de pareamento (uso único).
     *
     * @return array<string, mixed>|null
     */
    public static function consume(string $rawToken): ?array
    {
        global $DB;

        $rawToken = trim($rawToken);
        if ($rawToken === '') {
            return null;
        }

        $tokenHash = hash('sha256', $rawToken);
        $now       = date('Y-m-d H:i:s');

        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => [
                'token_hash' => $tokenHash,
                'used_at'    => null,
                ['expires_at' => ['>=', $now]],
            ],
            'LIMIT' => 1,
        ]);

        if (count($iterator) === 0) {
            return null;
        }

        $row = $iterator->current();
        if (!hash_equals((string) $row['token_hash'], $tokenHash)) {
            return null;
        }

        $DB->update(
            self::TABLE,
            ['used_at' => $now],
            ['id' => (int) $row['id']]
        );

        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listActive(int $limit = 20): array
    {
        global $DB;

        $now = date('Y-m-d H:i:s');
        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => [
                'used_at' => null,
                ['expires_at' => ['>=', $now]],
            ],
            'ORDER' => ['date_creation DESC'],
            'LIMIT' => $limit,
        ]);

        $rows = [];
        foreach ($iterator as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    public static function revoke(int $id): bool
    {
        global $DB;

        return $DB->delete(self::TABLE, ['id' => $id]) !== false;
    }
}
