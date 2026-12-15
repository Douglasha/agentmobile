# Agent Mobile para GLPI 11+ (Plugin GLPI + Agent APK Android)

Solução **100% open-source e custo zero** para inventário, gestão e rastreabilidade (status, hardware, apps, rede, bateria e geolocalização GPS em mapa gratuito) de dispositivos corporativos Android integrados ao **GLPI 11** (preparado para **GLPI 12**).

## Visão Geral

O repositório é organizado em dois módulos independentes:

- [`plugin/agentmobile/`](plugin/agentmobile/): Plugin GLPI (`agentmobile`) no mesmo padrão do `smartfilters` — compatível com GLPI 10/11/12, PHP 8.2+, PSR-4, integração automática com `unimedhub`, gestão de permissões em `Perfis` e mapa Leaflet + OpenStreetMap (custo zero). **Basta copiar a pasta `plugin/agentmobile` diretamente para `glpi/plugins/`.**
- [`android-agent/`](android-agent/): Aplicativo Android nativo em Kotlin com `WorkManager`, coleta de inventário/apps/bateria/rede, geolocalização nativa via `LocationManager` (sem dependência do Google Play Services) e suporte opcional a modo **Device Owner** para coleta automática de IMEI/Serial.

## Principais Recursos do MVP

1. **Catálogo Unificado (`Phone`):** Dispositivos Android inventariados automaticamente e dispositivos iOS cadastrados manualmente convivem no mesmo catálogo nativo de Telefones do GLPI.
2. **Pareamento Seguro via QR Code ou Código:** Token temporário de uso único trocado por um *Bearer Token* exclusivo por aparelho (armazenado como hash SHA-256 no banco do GLPI e criptografado no Android Keystore).
3. **Modo Duplo de Coleta (Sem travar implantação):**
   - **Modo Padrão:** Funciona em aparelhos já em uso sem precisar formatar; captura hardware, SO, patch de segurança, RAM, armazenamento, bateria, rede/Wi-Fi e aplicativos instalados. Permite informar IMEI, Serial e Patrimônio manualmente na ativação ou no GLPI sem sobrescrever esses dados nas sincronizações futuras.
   - **Modo *Device Owner* (Opcional):** Para dispositivos corporativos novos/formatados; captura IMEI e Número de Série automaticamente e bloqueia desinstalação acidental.
4. **Rastreabilidade Completa a Custo Zero:**
   - **Ativo:** Último contato (*heartbeat*), alerta visual de inatividade (online / atenção / offline), bateria, IP/SSID Wi-Fi, versão do agente e lista de apps instalados.
   - **Geolocalização (Opcional / Configurável):** Captura GPS nativa no Android + visualização de frota e histórico de trajeto em mapa **Leaflet + OpenStreetMap** dentro do GLPI.

## Documentação

- [Arquitetura, Modelo de Dados e Contrato da API](docs/ARCHITECTURE.md)
- [Guia de Instalação no GLPI 11 e Build do APK](docs/DEPLOYMENT.md)
