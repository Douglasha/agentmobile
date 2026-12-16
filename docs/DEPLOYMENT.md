# Guia de Implantação — GLPI 11 e Agent APK

## Parte 1: Instalação do Plugin no GLPI 11

### 1. Copiar os arquivos
Copie a pasta `plugin/agentmobile` diretamente para o diretório `plugins/` do seu servidor GLPI (ela já está com o nome exato **`agentmobile`** e sem arquivos do Android):

```bash
cp -r plugin/agentmobile /var/www/html/glpi/plugins/agentmobile
chown -R www-data:www-data /var/www/html/glpi/plugins/agentmobile
```

### 2. Instalar e Ativar no GLPI
1. Acesse o GLPI como administrador.
2. Vá em **Configurar → Plugins**.
3. Localize **Agent Mobile**, clique em **Instalar** e depois em **Ativar**.
4. Acesse o painel pelo menu **Unimed Hub (`unimedapps`) → Agent Mobile** *(ou **Ferramentas → Agent Mobile** se o `unimedhub` não estiver ativo)*.
5. Gerencie permissões por perfil em **Administração → Perfis → Agent Mobile**.

> **Nota sobre HTTPS:** Para proteger os tokens e dados de localização em trânsito, utilize sempre HTTPS no servidor GLPI.

### 3. Configurar Políticas
Em **Agent Mobile → Configurações**, defina:
- Intervalo de inventário completo (padrão: 360 min / 6 horas).
- Intervalo de heartbeat (padrão: 60 min / 1 hora).
- Limite de inatividade para alerta (padrão: 48 horas).
- **Rastreamento GPS:** Ativado ou desativado globalmente + dias de retenção (padrão: 30 dias).
- Versão e URL do APK (caso queira hospedar o `.apk` internamente).

---

## Parte 2: Compilação do Agent APK (Android)

### Pré-requisitos na máquina de build
- **Android Studio** (Koala / Ladybug ou superior) ou **JDK 17 + Android SDK (API 34)**.

### Como gerar o APK
1. Abra a pasta `android-agent/` no **Android Studio** (ele fará o sync automático do Gradle).
2. **Para testes / homologação (permite HTTP):**
   - Menu **`≡ → Build → Generate App Bundles or APKs → Generate APKs`**.
   - O APK será gerado em: `android-agent/app/build/outputs/apk/debug/app-debug.apk`.
3. **Para produção (APK `Release` assinado — exige HTTPS):**
   - No Android Studio: **`≡ → Build → Generate Signed App Bundle or APK → APK`**.
   - Na primeira vez, clique em **Create new...** para gerar a keystore corporativa (`.jks`) — **guarde esse arquivo e a senha em local seguro** (você precisará da mesma chave para todas as atualizações futuras do APK!).
   - Selecione o build variant **`release`** e clique em **Create**.
   - O APK pronto para produção ficará em: `android-agent/app/build/outputs/apk/release/app-release.apk`.
   - *(Opcional via CLI)* Copie `android-agent/keystore.properties.example` para `android-agent/keystore.properties`, preencha os dados da keystore e execute `.\gradlew.bat assembleRelease`.
   - Publique o `app-release.apk` em um link interno (HTTPS) e informe a URL em **Agent Mobile → Configurações → URL de Download do APK** para liberar o botão **Baixar Agente / QR Code** no painel.

---

## Parte 2.5: Ativar Alertas Automáticos de Inatividade no GLPI

1. Em **Agent Mobile → Configurações**, marque **Abrir chamado automático quando um dispositivo ultrapassar o limite de inatividade** e escolha o **Grupo Técnico** (ex.: T.I.) e a **Categoria ITIL** (opcional).
2. No GLPI, acesse **Configurar → Ações automáticas** e localize **`CheckInactiveDevices`**.
3. Garanta que o status esteja como **Agendado** (modo CLI recomendado se o cron do servidor GLPI já estiver configurado, ou GLPI para testes). Você pode clicar em **Executar** manualmente para testar.

---

## Parte 3: Pareamento dos Dispositivos

### Opção A — Modo Padrão (Aparelhos já em uso, sem formatar)
1. No GLPI, abra **Agent Mobile → Novo Pareamento**.
2. Opcionalmente vincule a um **Telefone (`Phone`)** já existente, **Usuário** ou **Patrimônio** e clique em **Gerar Token / QR Code**.
3. Instale o APK no aparelho Android e conceda as permissões solicitadas (Localização, se GPS estiver ativo).
4. Abra o app **Agent Mobile**, informe a URL do GLPI e o Token (ou escaneie o QR Code) e, se desejar, preencha manualmente o **IMEI / Serial / Patrimônio**.
5. Clique em **Parear Dispositivo**. O inventário inicial será enviado automaticamente.

### Opção B — Modo *Device Owner* (Aparelhos novos ou formatados — captura IMEI/Serial automática)
Para dispositivos corporativos zerados (sem nenhuma conta Google adicionada):
1. Ative a Depuração USB temporariamente e instale o APK:
   ```bash
   adb install app-release.apk
   ```
2. Promova o agente a *Device Owner*:
   ```bash
   adb shell dpm set-device-owner com.agentmobile.glpi/.admin.AgentDeviceAdminReceiver
   ```
3. Desative a Depuração USB e realize o pareamento normal no app. A partir daí, o agente capturará **IMEI e Serial** automaticamente (quando permitido pela versão do Android/hardware) e impedirá desinstalação acidental.
