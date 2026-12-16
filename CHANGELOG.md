# Changelog — Agent Mobile (Plugin GLPI + APK Android)

Todas as alterações relevantes do projeto seguem versionamento semântico (`MAJOR.MINOR.PATCH`).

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
