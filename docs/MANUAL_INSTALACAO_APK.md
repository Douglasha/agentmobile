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

4. Na página do **Cloud Hospital Unimed**, toque sobre o arquivo **`app-release.apk`** para iniciar o download.
5. Caso o navegador exiba o alerta *"O arquivo pode ser nocivo"*, toque em **Baixar mesmo assim** *(trata-se do instalador corporativo oficial assinado pela T.I.)*.
6. Aguarde a conclusão do download e toque em **Abrir** (ou abra o arquivo na pasta *Downloads / Transferências*).

| Tela do Cloud Unimed | Confirmar Download | Download Concluído |
| :---: | :---: | :---: |
| ![Cloud Unimed](images/manual/03_nextcloud_arquivo_apk.jpg) | ![Baixar mesmo assim](images/manual/04_aviso_baixar_mesmo_assim.jpg) | ![Download concluído](images/manual/06_download_concluido_abrir.jpg) |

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

## Manutenção — Como Acessar Novamente ou Atualizar o Aplicativo

* **Para acessar a Área T.I. em um aparelho já pareado:** abra o aplicativo e faça login com o **seu usuário e senha do GLPI/rede** *(somente perfis Super-Admin ou com permissão em Administração → Perfis → Agent Mobile conseguem acessar)*.
* **Para atualizar para uma nova versão do APK:** dentro da Área T.I., toque em **Verificar Atualização do APK** (o botão ficará destacado em laranja quando houver nova versão publicada no GLPI) → **Baixar APK** → **Instalar**. A atualização mantém o pareamento e as configurações salvas.
* **O app precisa ficar aberto?** **Não.** Após configurado, ele sincroniza automaticamente em segundo plano (Heartbeat + GPS a cada 60 min e Inventário completo a cada 6h), inclusive após reiniciar o aparelho.
