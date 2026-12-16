# Changelog — Agent Mobile (Plugin GLPI + APK Android)

Todas as alterações relevantes do projeto seguem versionamento semântico (`MAJOR.MINOR.PATCH`).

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
