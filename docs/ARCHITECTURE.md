# Arquitetura — Agent Mobile GLPI

## 1. Fluxo Geral de Comunicação

```mermaid
sequenceDiagram
    participant TI as Analista TI (GLPI Web)
    participant Plugin as Plugin GLPI 11 (agentmobile)
    participant DB as Banco GLPI (Phone + Plugin)
    participant APK as Agent Mobile (Android)

    TI->>Plugin: Gera Token / QR Code de Pareamento
    Plugin->>DB: Salva hash SHA-256 do token temporário (expira em 30 min)
    Plugin-->>TI: Exibe QR Code + Código manual

    APK->>Plugin: POST /plugins/agentmobile/api/enroll (token + dados iniciais)
    Plugin->>DB: Valida token, cria/vincula Phone + Device, salva hash do Bearer Token
    Plugin-->>APK: 200 OK { device_token, device_id, policy }

    loop A cada X minutos (HeartbeatWorker)
        APK->>Plugin: POST /plugins/agentmobile/api/heartbeat (Bearer Token + bateria, rede, GPS*)
        Plugin->>DB: Atualiza status online + grava ponto em locations (se GPS ativo)
        Plugin-->>APK: 200 OK { policy }
    end

    loop A cada Y horas ou manual (InventoryWorker)
        APK->>Plugin: POST /plugins/agentmobile/api/inventory (Bearer Token + hardware, SO, apps)
        Plugin->>DB: Atualiza Phone nativo + OS + apps + metadados do Device
        Plugin-->>APK: 200 OK { phone_id, synced_at, policy }
    end
```

## 2. Compatibilidade GLPI 11 → GLPI 12

Para evitar retrabalho na migração para o GLPI 12, o plugin segue rigorosamente os padrões modernos do GLPI 11:

- **Roteamento Symfony (`#[Route]`):** Controllers em `src/Controller/` estendendo `Glpi\Controller\AbstractController`. Nenhuma dependência de scripts legados em `front/` ou `ajax/`.
- **Firewall moderno:** Endpoints da API do agente usam `#[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]` e fazem autenticação própria via `Authorization: Bearer <token>` validada com `hash_equals()`.
- **QueryBuilder nativo (`$DB`):** Todas as operações SQL usam `$DB->request()`, `$DB->insert()`, `$DB->update()` e `$DB->delete()`, sem sanitização legada (`addslashes`).
- **Views em Twig (`templates/`):** Uso de `TemplateRenderer` e herança do layout oficial do GLPI (`layout/page_without_tabs.html.twig`).
- **PHP 8.2+ com `strict_types=1`** e autoload PSR-4 (`GlpiPlugin\Agentmobile\`).

## 3. Modelo de Dados (Banco GLPI)

Todas as tabelas usam o prefixo padrão `glpi_plugin_agentmobile_`:

| Tabela | Finalidade |
| --- | --- |
| `glpi_plugin_agentmobile_configs` | Configurações globais (intervalos de sync/heartbeat, alerta de inatividade, ativação de GPS, retenção do histórico GPS, versão/URL do APK). |
| `glpi_plugin_agentmobile_tokens` | Tokens temporários de pareamento (armazenados como `token_hash` SHA-256), com expiração, entidade, usuário e `phones_id` opcional. |
| `glpi_plugin_agentmobile_devices` | Vínculo 1:1 entre o dispositivo físico (`device_uuid`) e o ativo nativo `glpi_phones` (`phones_id`), guardando `token_hash`, telemetria atual (bateria, RAM, armazenamento, IP/Wi-Fi, SO, patch, último GPS) e timestamps de contato. |
| `glpi_plugin_agentmobile_locations` | Histórico de coordenadas GPS (`latitude`, `longitude`, `accuracy`, `provider`, `battery_level`, `captured_at`) com expurgo automático pela política de retenção. |
| `glpi_plugin_agentmobile_apps` | Snapshot de aplicativos instalados por dispositivo (`package_name`, `app_name`, `version_name`, `version_code`, `is_system`). |

## 4. Contrato da API REST

Base URL: `https://<seu-glpi>/plugins/agentmobile/api`

### `POST /api/enroll` (Público — autenticado pelo token temporário)
Vincula o dispositivo ao GLPI e retorna o `device_token` permanente.

```json
{
  "enrollment_token": "raw-one-time-token",
  "device_uuid": "550e8400-e29b-41d4-a716-446655440000",
  "device_name": "Samsung SM-A546E",
  "manufacturer": "Samsung",
  "model": "SM-A546E",
  "os_version": "14",
  "agent_version": "1.0.0",
  "is_device_owner": false,
  "imei": "351234567890123",
  "serial_number": "R58W12345AB",
  "asset_tag": "PAT-00142"
}
```

### `POST /api/inventory` (`Authorization: Bearer <device_token>`)
Envia inventário completo (hardware, SO, armazenamento, rede, bateria, lista de apps e GPS opcional).
Campos opcionais (`imei`, `serial_number`, `asset_tag`): se vierem vazios/nulos, o plugin **preserva** o valor cadastrado manualmente no GLPI.

### `POST /api/heartbeat` (`Authorization: Bearer <device_token>`)
Pacote leve enviado periodicamente para rastreabilidade (bateria, carregando, IP, SSID Wi-Fi, tipo de rede, versão do agente e localização GPS opcional). Retorna a `policy` atualizada do servidor para ajustar os agendamentos do `WorkManager` dinamicamente.

### `GET /api/version` (Público ou autenticado)
Retorna `latest_apk_version` e `latest_apk_url` configurados no GLPI para notificação/atualização do APK.

## 5. Custo Zero e Privacidade (LGPD)

- **Mapas sem custo:** Interface web usa **Leaflet.js** + tiles públicos do **OpenStreetMap** (`tile.openstreetmap.org`), sem custo de licença ou chave de faturamento.
- **Geolocalização sem Google Play Services:** O APK usa `android.location.LocationManager` nativo (GPS + Rede), funcionando inclusive em coletores/tablets Android AOSP sem conta Google.
- **Governança / LGPD:**
  - A coleta de GPS pode ser ligada/desligada globalmente nas configurações do plugin.
  - O histórico de localização possui **retenção configurável** (padrão: 30 dias) com limpeza automática.
  - Recomenda-se termo de ciência corporativo informando ao colaborador que o equipamento pertence à empresa e possui inventário/rastreabilidade ativos.
