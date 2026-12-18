# Manual de Instalação e Configuração — Agent Mobile GLPI (Android)

> **Público-alvo:** Equipe de T.I. / Suporte Técnico  
> **Finalidade:** Orientar a instalação, pareamento e configuração de permissões do aplicativo **Agent Mobile GLPI** em celulares e tablets corporativos Android, garantindo inventário automático, rastreabilidade de ativos e geolocalização no GLPI.  
> **Pré-requisitos:** Dispositivo Android 8.0+ com acesso à internet (Wi-Fi ou 4G/5G) e usuário da T.I. com permissão no plugin **Agent Mobile** do GLPI.

---

## Etapa 1 — Baixar e Instalar o Aplicativo (APK)

1. No computador, acesse o GLPI em **Aplicações Unimed → Agent Mobile**.
2. No card **Novo Pareamento (QR Code)**, clique no botão **Baixar Agente / QR Code**.

![Acesso ao menu Aplicações Unimed > Agent Mobile e botão Baixar Agente](images/manual/01_menu_agent_mobile_glpi.jpg)

3. Será exibido o QR Code da versão mais recente do aplicativo. No celular ou tablet Android, abra a **Câmera** e aponte para o QR Code para abrir o link de download.

![Modal Baixar Agent Mobile APK com QR Code](images/manual/02_modal_qr_baixar_apk.png)

4. Na página do **`drive.unimed256.coop.br`**, toque sobre o arquivo **`app-release.apk`** para iniciar o download.
5. Caso o navegador exiba o alerta *"O arquivo pode ser nocivo"*, toque em **Baixar mesmo assim** *(trata-se do instalador corporativo oficial assinado pela T.I.)*.
6. Aguarde a conclusão do download e toque em **Abrir** (ou abra o arquivo na pasta *Downloads / Transferências*).

| Tela do `drive.unimed256.coop.br` | Confirmar Download | Download Concluído |
| :---: | :---: | :---: |
| ![drive.unimed256.coop.br](images/manual/03_nextcloud_arquivo_apk.jpg) | ![Baixar mesmo assim](images/manual/04_aviso_baixar_mesmo_assim.jpg) | ![Download concluído](images/manual/06_download_concluido_abrir.jpg) |

7. Se o Android solicitar permissão para instalar aplicativos de fontes desconhecidas (do navegador/gerenciador de arquivos), **ative a permissão** e retorne.
8. Na janela *"Quer instalar esse app?"*, toque em **Instalar** e, ao finalizar, toque em **Abrir**.
   - Caso o Google Play Protect ou o verificador de segurança do fabricante (Samsung/Xiaomi) exiba algum alerta de bloqueio por ser um app fora da Play Store, selecione **Instalar assim mesmo / Permitir**.

| Instalar o Aplicativo | Tela Inicial (Não Pareado) |
| :---: | :---: |
| ![Instalar app](images/manual/07_instalar_app_android.jpg) | ![App instalado não pareado](images/manual/08_app_instalado_nao_pareado.jpg) |

---

## Etapa 2 — Gerar Token e Parear o Dispositivo no GLPI

1. De volta ao painel do **Agent Mobile** no GLPI, no card **Novo Pareamento (QR Code)**:
   - Confira que a **URL usada nos QR Codes** está como **`https://glpi.unimed256.coop.br`**.
   - **Para evitar duplicidade de cadastro:** informe o **Patrimônio / Nº de Inventário** no campo *Patrimônio / Tag* (ex.: `1557` ou `0433`) **ou** selecione o cadastro no campo *Vincular a Telefone já existente*.
     - *Se o patrimônio já existir no GLPI, o sistema atualiza o cadastro preservando nome, usuário, grupo, modelo e comentários. Se não existir, cria um novo ativo automaticamente.*
   - *(Opcional)* Selecione o **Usuário Responsável** se o aparelho ainda não estiver atribuído.
   - Clique em **Gerar Token / QR Code**.

![Card Novo Pareamento preenchido com patrimônio](images/manual/09_glpi_novo_pareamento_patrimonio.png)

2. O GLPI exibirá o **QR Code de Pareamento (Uso Único)** com validade padrão de 30 minutos.

![Token e QR Code de pareamento gerado no GLPI](images/manual/10_glpi_token_qr_gerado.png)

3. No celular/tablet, abra o **Agent Mobile GLPI** e toque em **Escanear QR Code do GLPI** *(conceda permissão de Câmera se solicitado)*.
4. Aponte a câmera para o QR Code gerado no GLPI. Os campos **URL**, **Token** e **Patrimônio** serão preenchidos automaticamente.
5. Toque em **Parear Dispositivo**.
6. Aguarde a confirmação **`STATUS: PAREADO E ATIVO`** e o envio automático do primeiro inventário.

| QR Code Lido — Clicar em Parear | Pareado com Sucesso (`Setup Inicial`) |
| :---: | :---: |
| ![QR lido pronto para parear](images/manual/11_app_qr_lido_parear.jpg) | ![Pareado e ativo](images/manual/12_app_pareado_setup_inicial.jpg) |

---

## Etapa 3 — Configurar Permissões Essenciais (Execução em Segundo Plano e GPS)

Logo após o pareamento, a sessão fica temporariamente aberta (`Sessão T.I.: Setup Inicial`) para finalizar as **3 configurações obrigatórias** na seção **Ações & Permissões (T.I.)**:

![Botões de Ações e Permissões da T.I.](images/manual/13_app_acoes_permissoes_ti.jpg)

### 3.1. Localização (GPS) — *"Permitir o tempo todo"*
1. Toque em **Conceder Permissão de Localização (GPS)**.
2. Nas configurações de **Permissões de Localização** do Android:
   - Selecione **Permitir o tempo todo** *(obrigatório para envio de GPS com o app fechado)*.
   - Mantenha ativada a opção **Usar local exato**.

| Permissões de Localização | Resumo das Permissões do App |
| :---: | :---: |
| ![Localização o tempo todo](images/manual/14_android_localizacao_tempo_todo.jpg) | ![Resumo de permissões](images/manual/15_android_permissoes_resumo.jpg) |

### 3.2. Bateria em Segundo Plano — *"Sem restrições"*
1. Toque em **Liberar Bateria em Segundo Plano**.
2. Permita a execução sem restrições *(em aparelhos Xiaomi/Samsung, selecione **Nenhuma restrição** / **Sem restrições**)*.
3. Ao voltar para o app, o botão ficará **verde**: **`Bateria em Segundo Plano: Liberada ✓`**.

![Detalhes da bateria sem restrições](images/manual/16_android_bateria_nenhuma_restricao.jpg)

### 3.3. Anti-hibernação (90 dias) — *Não revogar permissões*
1. Toque em **Desativar Hibernação (Não revogar GPS)**.
2. Na tela do Android, **desligue (deixe cinza)** a chave **"Pausar atividade do app quando sem uso"** *(ou **"Gerenciar aplicativo não usado / Remover permissões se app não for usado"**)*.
3. Ao voltar para o app, o botão ficará **verde**: **`Anti-hibernação (90 dias): Ativa ✓`**.

![Desativar pausa de app sem uso](images/manual/17_android_anti_hibernacao_desligado.jpg)

### 3.4. Apenas para Xiaomi / POCO / Redmi — *"Início automático em segundo plano"*
Nos celulares **Xiaomi, POCO e Redmi** (MIUI / HyperOS), além da bateria sem restrições, é obrigatório ativar o início automático em segundo plano para que o sistema não pause o envio de métricas com a tela apagada:
1. Abra **Configurações → Apps** do aparelho e toque em **Início automático em segundo plano**.
2. Localize o **Agent Mobile GLPI** e **ative a chave (azul)**.

| Apps → Início Automático em Segundo Plano | Ativar para Agent Mobile GLPI |
| :---: | :---: |
| ![Menu Apps Xiaomi](images/manual/17b_xiaomi_apps_inicio_automatico.jpg) | ![Início automático ativado](images/manual/17c_xiaomi_inicio_automatico_ativado.jpg) |

---

## Etapa 4 — Validação Final e Bloqueio da Área T.I.

1. Confira se ambos os botões estão **verdes**:
   - **`Bateria em Segundo Plano: Liberada ✓`**
   - **`Anti-hibernação (90 dias): Ativa ✓`**
2. Toque em **Enviar Heartbeat + GPS Agora** (e, se desejar, **Sincronizar Inventário Agora**) para confirmar o envio com localização.
3. No painel do GLPI, clique em **Atualizar** (ou **Atualizar lista**) e valide:
   - Dispositivo aparece como **Online** com bateria, IP, Wi-Fi e marcador verde no **Mapa da Frota**.
   - Ativo vinculado corretamente em **Ativos → Telefones** (sem duplicidade), com aba **Softwares**, **Portas de rede** e **Agent Mobile** preenchidas.
4. No celular/tablet, toque em **Bloquear** (ou apenas feche o app — ele trava automaticamente ao minimizar).
   - A partir desse momento, qualquer colaborador que abrir o aplicativo verá apenas o cartão informativo **`DISPOSITIVO CORPORATIVO GERENCIADO`** e a tela de **Área Restrita — T.I.**

| Tudo Configurado (Botões Verdes) | Tela Bloqueada para o Colaborador |
| :---: | :---: |
| ![Botões verdes liberados](images/manual/18_app_tudo_liberado_verde.jpg) | ![Tela bloqueada área restrita TI](images/manual/19_app_area_restrita_bloqueado.jpg) |

---

## Etapa 5 — Telas de Gerenciamento no GLPI

Após a instalação nos aparelhos, o acompanhamento contínuo da frota corporativa é feito em três telas integradas ao GLPI:

### 5.1. Painel Geral & Mapa da Frota (`Aplicações Unimed → Agent Mobile`)
* **Indicadores (KPIs):** total de dispositivos pareados, quantos estão **Online** (verde), em **Atenção** (amarelo), **Inativos** acima do limite de horas (vermelho), com **GPS** registrado e em modo **Device Owner**.
* **Mapa da Frota (OpenStreetMap):** visão consolidada da última posição dos aparelhos com marcadores coloridos por status e link direto para o ativo no GLPI.
* **Tabela de Dispositivos Corporativos Monitorados:**
  * Exibe status, ativo GLPI, usuário responsável, patrimônio/IMEI, versão do Android/APK, bateria, IP/rede, último Heartbeat/Inventário e link direto das coordenadas no mapa.
  * Conta com **busca instantânea** (por nome, usuário, patrimônio, IMEI ou IP), **filtro por status**, botão **Exportar CSV** (pronto para Excel) e **Atualizar lista** (atualiza em tempo real sem recarregar a página).
  * O botão **Revogar** bloqueia imediatamente o token de um aparelho em caso de perda, roubo ou desligamento.
* **Modo Foco do Ativo (Master-Detail — v1.4.0+):**
  * Ao clicar em qualquer **linha da tabela** ou em um **marcador no mapa**, a linha fica destacada em verde, o card lateral de pareamento dá lugar ao painel **Telemetria & Rastreabilidade** do equipamento selecionado (com botão **Abrir Ativo ↗**) e o mapa foca automaticamente no **trajeto GPS recente** com o resumo das últimas 5 leituras no rodapé.
  * Para retornar à visão completa da frota e ao formulário de pareamento, clique em **← Ver toda a frota**, no botão **×**, em **Voltar para Novo Pareamento** ou pressione **`Esc`**.

![Painel Geral e Mapa da Frota no GLPI](images/manual/20_glpi_painel_frota.jpg)

![Painel em Modo Foco do Ativo — Telemetria e Trajeto GPS](images/manual/20b_glpi_painel_foco_ativo.jpg)

### 5.2. Aba `Agent Mobile` dentro do Ativo `Telefone` (`Ativos → Telefones`)
Clicando sobre qualquer dispositivo na tabela (ou abrindo o cadastro em **Ativos → Telefones**), a aba **Agent Mobile** centraliza os detalhes técnicos daquele equipamento:
* **Telemetria & Rastreabilidade:** UUID do agente, fabricante/modelo, Android + patch de segurança, versão do APK, nível de bateria, armazenamento livre/total, RAM livre/total, rede/IP/Wi-Fi e horários de contato.
* **IMEI, Número de Série e Patrimônio:** permite consultar ou complementar manualmente esses campos sem que futuras sincronizações os sobrescrevam.
* **Última Localização & Histórico GPS:** mapa individual com trajeto recente, tabela de coordenadas, precisão (em metros), provedor (`gps`/`network`/`fused`) e bateria em cada leitura.
* **Aplicativos Instalados:** lista completa de apps instalados com nome, pacote e versão.
* **Integração com abas nativas do GLPI:** o plugin também preenche automaticamente as abas nativas **Sistemas operacionais**, **Softwares** e **Portas de rede** (incluindo a coluna *Conectividade - IP* na listagem de Telefones).

![Aba Agent Mobile dentro do ativo Telefone](images/manual/21_glpi_aba_phone_detalhes.jpg)

### 5.3. Configurações do Plugin (`Agent Mobile → Configurações`)
Acessível para administradores (e perfis com permissão de configuração em **Administração → Perfis → Agent Mobile**):
* **Endereço Público do GLPI (HTTPS):** define a URL externa (`https://glpi.unimed256.coop.br`) gravada nos QR Codes de pareamento para garantir comunicação tanto em Wi-Fi quanto em 4G/5G.
* **Sincronização & Geolocalização:** configura intervalos de Inventário Completo (padrão: 360 min / 6h), Heartbeat/GPS (padrão: 60 min), limite de alerta de inatividade (padrão: 48h), ativação global de GPS e retenção do histórico GPS em dias (padrão: 30 dias — LGPD).
* **Espelhamento nas Abas Nativas:** liga/desliga a sincronização automática com as abas **Softwares** e **Portas de rede** do Telefone.
* **Alerta Automático de Inatividade:** permite habilitar a abertura automática de chamados via ação automática `CheckInactiveDevices` (em *Configurar → Ações automáticas*), escolhendo Grupo Técnico e Categoria ITIL padrão — abrindo apenas 1 chamado por episódio e registrando acompanhamento quando o dispositivo volta online.
* **Distribuição do APK:** define a **Última Versão do APK** (usada para avisar a equipe sobre atualizações dentro do app) e a **URL de Download do APK** (usada no botão *Baixar Agente / QR Code*).

![Tela de Configurações do Plugin Agent Mobile](images/manual/22_glpi_configuracoes_plugin.jpg)

---

## Manutenção — Como Acessar Novamente ou Atualizar o Aplicativo

* **Para acessar a Área T.I. em um aparelho já pareado:** abra o aplicativo e faça login com o **seu usuário e senha do GLPI/rede** *(somente perfis Super-Admin ou com permissão em Administração → Perfis → Agent Mobile conseguem acessar)*.
* **Para atualizar para uma nova versão do APK:** dentro da Área T.I., toque em **Verificar Atualização do APK** (o botão ficará destacado em laranja quando houver nova versão publicada no GLPI) → **Baixar APK** → **Instalar**. A atualização mantém o pareamento e as configurações salvas.
* **O app precisa ficar aberto?** **Não.** Após configurado, ele sincroniza automaticamente em segundo plano (Heartbeat + GPS a cada 60 min e Inventário completo a cada 6h), inclusive após reiniciar o aparelho.
