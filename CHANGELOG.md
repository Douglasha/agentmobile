# Changelog — Agent Mobile (Plugin GLPI + APK Android)

Todas as alterações relevantes do projeto seguem versionamento semântico (`MAJOR.MINOR.PATCH`).

## [1.4.0] - 2026-12-18

### Plugin GLPI (`plugin/agentmobile`)
- **Painel Master-Detail (Foco no Ativo + Telemetria & Trajeto GPS):**
  - **Seleção bidirecional (Tabela ↔ Mapa):** Clicar em qualquer linha da tabela (ou marcador no mapa) destaca o dispositivo com borda lateral verde Unimed e entra no *Modo Foco do Ativo*, mantendo o link do nome clicável para abrir o cadastro completo em *Ativos → Telefones*.
  - **Card direito dinâmico (Novo Pareamento ↔ Telemetria & Rastreabilidade):** Ao selecionar um dispositivo, o card *Novo Pareamento (QR Code)* é substituído por *Telemetria & Rastreabilidade* (UUID, modelo, Android/Patch, versão APK, bateria, armazenamento, RAM, rede/IP/Wi-Fi, IMEI/Serial, último Heartbeat, último Inventário e total de apps), com badge de status, botão **Abrir Ativo ↗**, botão **×** e botão **Voltar para Novo Pareamento** (além de suporte à tecla `Esc`).
  - **Mapa com Foco e Trajeto do Ativo:** Ao selecionar um aparelho, o mapa muda para **Localização & Trajeto — \<Ativo\>**, exibe os botões **← Ver toda a frota** e **Abrir no OpenStreetMap**, faz `flyTo` / `flyToBounds` suave desenhando a *polyline* e pontos intermediários das últimas leituras GPS e exibe um resumo compacto das últimas 5 leituras no rodapé. Ao sair do foco, enquadra toda a frota novamente.
  - **Carregamento sob demanda e resiliência:** Novo endpoint autenticado `front/device_details.php?id=...`, cancelamento de requisições concorrentes via `AbortController` e preservação automática do dispositivo selecionado ao clicar em **Atualizar**.

---

## [1.3.4] - 2026-12-17

### Plugin GLPI (`plugin/agentmobile`)
- **Remoção automática do QR Code já utilizado ao clicar em "Atualizar":** O painel verifica via `data-token-id` se o token temporário exibido na tela já foi consumido pelo pareamento (ou expirado/revogado) e substitui automaticamente o QR Code pela confirmação de pareamento concluído (além de incluir botão `×` para fechar manualmente).
- **Contraste dos botões no tema Unimed:** Ajustados os botões **Atualizar** e **Baixar Agente / QR Code** para `btn-outline-secondary`, garantindo melhor legibilidade.

---

## [1.3.3] - 2026-12-17

### Aplicativo Android (`android-agent` v1.3.3 / `versionCode 6`)
- **Botão "Verificar / Baixar Atualização do APK" na área T.I.:** Compara automaticamente a versão instalada com `latest_apk_version` configurada no GLPI (recebida na `policy` e consultada em tempo real via `/version`), destaca o botão em laranja quando há nova versão disponível e abre o link configurado (`latest_apk_url`) para baixar e instalar a atualização por cima mantendo o pareamento.

---

## [1.3.2] - 2026-12-17

### Aplicativo Android (`android-agent` v1.3.2 / `versionCode 5`)
- **Botão e indicador "Anti-hibernação (90 dias)":** Verifica via `PackageManager.isAutoRevokeWhitelisted` (Android 11+) se o app está protegido contra pausa/revogação automática de permissões de apps não abertos e abre diretamente a tela de configuração do sistema (`IntentCompat.createManageUnusedAppRestrictionsIntent`) para desativar em 1 toque, mantendo a sessão da T.I. aberta ao retornar.

---

## [1.3.1] - 2026-12-17

### Plugin GLPI (`plugin/agentmobile`)
- **URL Pública / Externa configurável (`public_server_url`):** Novo campo em **Configurações** para definir explicitamente o endereço externo HTTPS do GLPI (ex.: `https://glpi.unimed256.coop.br`) usado nos QR Codes de pareamento, evitando que o QR Code herde o IP interno da rede local e garantindo comunicação via 4G/5G.
- **Indicador de URL no card de Pareamento:** Exibe qual URL será gravada no QR Code e alerta quando estiver em `http://` (lembrando de configurar `https://` para produção/APK Release).

### Aplicativo Android (`android-agent` v1.3.1 / `versionCode 4`)
- **Endpoint universal como rota primária:** `ApiClient` agora envia primeiro para `/plugins/agentmobile/front/api.php?action=<action>` (100% imune a cache de rotas Symfony no GLPI 11/Nginx) com fallback automático para `/plugins/agentmobile/api/<action>`.
- **Correção do build Release no JDK 25:** `lint { checkReleaseBuilds = false }` em `app/build.gradle.kts`.

---

## [1.3.0] - 2026-12-16

### Plugin GLPI (`plugin/agentmobile`)
- **Espelhamento na aba nativa `Softwares` do `Phone`:** Os aplicativos instalados coletados pelo agente passam a ser sincronizados automaticamente com `Software`, `SoftwareVersion` e `Item_SoftwareVersion` (`is_dynamic = 1`), removendo apps desinstalados e preservando softwares adicionados manualmente (`is_dynamic = 0`).
- **Espelhamento na aba nativa `Portas de rede` e coluna `Conectividade - IP`:** Atualiza automaticamente `NetworkPort`, `NetworkName` e `IPAddress` no `Phone` a cada inventário e heartbeat, preenchendo a coluna de IP na listagem nativa de Telefones do GLPI.
- **Alerta automático de inatividade (`CronTask` `CheckInactiveDevices`):** Nova ação automática em **Configurar → Ações automáticas** que abre chamado (com grupo técnico e categoria ITIL configuráveis + vínculo ao `Phone`) quando um dispositivo ultrapassa o limite sem contato, sem duplicar chamados (anti-spam) e adicionando acompanhamento automático quando o aparelho volta online.
- **Busca, filtro por status e Exportação CSV no painel:** Filtro instantâneo na tabela de dispositivos (nome, patrimônio, usuário, IMEI, IP) + botão **Exportar CSV** (`front/export_csv.php`, UTF-8 com BOM compatível com Excel).
- **Migração incremental:** Adiciona coluna `last_inactivity_ticket_id` na tabela `glpi_plugin_agentmobile_devices` e registra a `CronTask` automaticamente ao atualizar o plugin.

### Aplicativo Android (`android-agent` v1.3.0 / `versionCode 3`)
- **Separação Debug vs. Release:** Build `release` agora exige **HTTPS** (`src/release/res/xml/network_security_config.xml`) enquanto o build `debug` continua permitindo HTTP para servidores internos de homologação.
- **Suporte à assinatura corporativa (`keystore.properties`):** Configuração pronta em `app/build.gradle.kts` + modelo `keystore.properties.example` para geração de APK `Release` assinado.

---

## [1.2.0] - 2026-12-16

### Plugin GLPI (`plugin/agentmobile`)
- **Autenticação de T.I. via GLPI/AD (`/api/admin-auth`):** Novo endpoint stateless autenticado pelo token do dispositivo que valida usuário e senha nativamente no GLPI (local ou LDAP/Active Directory) e verifica se o colaborador possui perfil **Super-Admin** ou permissão de **Parear e gerenciar dispositivos** no Agent Mobile (`Rights::userCanManageById()`).

### Aplicativo Android (`android-agent` v1.2.0 / `versionCode 2`)
- **Tela de Login Restrito para T.I.:** Quando o aparelho já está pareado, qualquer usuário que abrir o app vê apenas o cartão informativo (*Dispositivo Corporativo Gerenciado*) e o formulário de login GLPI. Ações administrativas (desvincular, editar patrimônio/IMEI, sincronizar, permissões) ficam ocultas até a autenticação de um colaborador da T.I. e travam automaticamente ao sair/minimizar o app.
- **Botão "Liberar Bateria em Segundo Plano":** Solicita ao Android isenção da otimização de bateria (`REQUEST_IGNORE_BATTERY_OPTIMIZATIONS`) para evitar suspensão profunda (Samsung/Xiaomi) e garantir o envio periódico automático em segundo plano.
- **Novo ícone oficial do aplicativo:** Gerados ícones em todas as densidades (`mipmap-mdpi` até `xxxhdpi`), *Adaptive Icon* (Android 8+) e logo exibido no cabeçalho interno do app.
- **Confirmação de desvinculação:** Diálogo de confirmação antes de desvincular o dispositivo.

---

## [1.1.0] - 2026-12-16

### Plugin GLPI (`plugin/agentmobile`)
- **Reconciliação sem duplicidade:** Busca automática por Número de Inventário (`otherserial`, inclusive normalizando zeros à esquerda como `433` → `0433`), nome no padrão `Cel/Tab-<numero>` e Serial/IMEI (inclusive nos comentários).
- **Preservação do catálogo existente:** Mantém nome, usuário, grupo, comentários, fabricante e modelo amigável já cadastrados no GLPI ao vincular o agente, preenchendo apenas campos vazios e aproveitando o IMEI dos comentários.
- **Refresh AJAX no painel:** Novo endpoint `front/dashboard_data.php` e botões **Atualizar** / **Atualizar lista** para atualizar KPIs, mapa, tokens pendentes e tabela sem recarregar a página (preservando QR Code aberto).
- **Download do APK via QR Code:** Botão **Baixar Agente / QR Code** abaixo de *Gerar Token / QR Code* exibindo modal com QR Code da URL configurada em **Configurações**.
- **Compatibilidade Apache / PHP-FPM:** Suporte ao cabeçalho `X-Agent-Token` e fallbacks de `Authorization` (`REDIRECT_HTTP_AUTHORIZATION` / `getallheaders()`).
- **Badge de versão no painel:** Exibe a versão ativa do plugin (`v1.1.0`) no cabeçalho do dashboard.

### Aplicativo Android (`android-agent`)
- Suporte ao cabeçalho `X-Agent-Token` junto com `Authorization: Bearer`.
- Fallback automático de rota da API (`/plugins/agentmobile/api/*` → `/plugins/agentmobile/front/api.php?action=*`).
- Correção da leitura de `asset_tag` nulo no JSON do QR Code e melhoria nas mensagens de erro HTTP.

---

## [1.0.0] - 2026-12-15

### Plugin GLPI (`plugin/agentmobile`)
- MVP inicial no padrão `smartfilters` / `unimedhub` (compatível com GLPI 10, 11 e 12, PHP 8.2+).
- Gestão de permissões por perfil (`Administração → Perfis → Agent Mobile`).
- Pareamento seguro via QR Code / token temporário (hash SHA-256) e revogação de dispositivos.
- Aba **Agent Mobile** no ativo nativo `Telefone (Phone)` com telemetria, edição manual de IMEI/Serial/Patrimônio, histórico GPS e lista de aplicativos instalados.
- Mapa de frota e trajeto individual usando **Leaflet + OpenStreetMap** (custo zero).
- Registro de rotas *stateless* no GLPI 11 (`SessionManager::registerPluginStatelessPath`).

### Aplicativo Android (`android-agent`)
- MVP nativo em Kotlin com `WorkManager`, `EncryptedSharedPreferences`, leitor de QR Code offline (`ZXing`), coleta de hardware/apps/rede/bateria, geolocalização nativa via `LocationManager` e suporte opcional a modo *Device Owner*.
