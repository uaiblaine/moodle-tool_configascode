<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Language strings (Brazilian Portuguese).
 *
 * @package    tool_configascode
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['acceptrefused_expected'] = 'Nada foi alterado: o ambiente esperado \'{$a->expected}\' foi comparado com o ambiente que este nó resolveu, \'{$a->current}\' (de ENV, ou a política padrão quando ENV não está definido), e eles diferem. Confira o valor de ENV deste processo (o sudo o descarta, a menos que seja passado na linha de comando: sudo -u www-data ENV=prod php ...).';
$string['acceptrefused_noenv'] = 'Nada foi alterado: ENV não está definido para este processo, então ele aplica a política \'{$a}\'. O sudo descarta ENV, a menos que seja passado na linha de comando (sudo -u www-data ENV=prod php ...). Se a política \'{$a}\' é a pretendida, execute de novo com --expected-env={$a}.';
$string['allowlistrefused'] = 'Aplicação da lista de plugins ignorada: este nó força as listas de plugins na sua política, e a sincronização da política também se recusaria, então nenhum plugin foi alterado. {$a}';
$string['checkconfigascode_check'] = 'Verificação da política de Configuração como código';
$string['checkconfigascode_currenthash'] = 'Hash atual da política';
$string['checkconfigascode_environment'] = 'Ambiente';
$string['checkconfigascode_environmentnotset'] = '(não definido)';
$string['checkconfigascode_hashmatches_no'] = 'A sincronização da política com o banco de dados está pendente.';
$string['checkconfigascode_hashmatches_yes'] = 'A sincronização da política com o banco de dados está em dia.';
$string['checkconfigascode_hashnotset'] = '(não definido)';
$string['checkconfigascode_normalisedenvironment'] = 'Ambiente normalizado';
$string['checkconfigascode_policybootstrap'] = 'Inicialização presente no config.php';
$string['checkconfigascode_policyfileexists'] = 'O arquivo de política existe para o ambiente';
$string['checkconfigascode_policysynchash'] = 'Situação da sincronização da política com o banco de dados';
$string['checkconfigascode_policysynctime'] = 'Data da última sincronização da política com o banco de dados';
$string['checkconfigascode_resolvedpolicyfile'] = 'Arquivo de política resolvido';
$string['checkconfigascode_storedenvironment'] = 'Ambiente da última sincronização';
$string['checkconfigascode_storedhash'] = 'Hash da política gravado no banco de dados';
$string['checkconfigascode_synclogsurl'] = 'Registros da tarefa de sincronização da política com o banco de dados';
$string['checkconfigascode_synctaskenabled'] = 'Tarefa de sincronização da política ativada';
$string['checkconfigascode_testingenvironment'] = 'Ambiente de testes';
$string['checkconfigascode_timenotset'] = '(não definido)';
$string['cli_acceptenvironment_done'] = 'A sincronização da política agora segue o ambiente \'{$a}\'. A próxima execução da tarefa agendada grava a política dele.';
$string['cli_acceptenvironment_dryrun'] = 'Nada foi alterado. Execute de novo com --run para que a sincronização da política passe a seguir o ambiente deste nó.';
$string['cli_acceptenvironment_heading'] = 'Aceitar o ambiente deste nó para a sincronização da política';
$string['cli_acceptenvironment_help'] = 'Faz do ambiente deste nó (o valor de ENV) o ambiente que a sincronização da política segue, para que a próxima execução grave a política dele.

Opções:
-h, --help        Mostra esta ajuda
--run             Faz a alteração; sem ela o script só mostra os dois ambientes.
--expected-env    O ambiente que este nó deve aplicar. Obrigatório quando ENV não está definido (o sudo o descarta), e então deve ser o aplicado, por exemplo --expected-env=default.

Exemplo:
sudo -u www-data ENV=prod /usr/bin/php admin/tool/configascode/cli/acceptenvironment.php --run';
$string['cli_acceptenvironment_state'] = 'Este nó aplica a política \'{$a->current}\'. O banco de dados foi sincronizado pela última vez a partir de \'{$a->stored}\'.';
$string['cli_convertpresets_heading'] = 'Converter uma predefinição de administração do site em um arquivo de política da Configuração como código';
$string['emptypresetfile'] = 'O arquivo XML da predefinição está vazio: {$a}';
$string['enforce_plugin_allowlist_task'] = 'Aplicar a lista de plugins permitidos';
$string['enforce_plugin_allowlist_task_enabled'] = 'Ativar a tarefa que aplica a lista de plugins permitidos';
$string['enforce_plugin_allowlist_task_enabled_desc'] = 'Quando desativada, a tarefa agendada não aplica a lista de plugins permitidos nem a lista de plugins proibidos.';
$string['event_policy_exported'] = 'Política exportada';
$string['export_deploy'] = 'Salve este arquivo como policy/{$a} no diretório do plugin de cada nó web, pela implantação que entrega o código. Esta página não grava nada no servidor.';
$string['export_download'] = 'Baixar';
$string['export_environment'] = 'Ambiente';
$string['export_environment_help'] = 'O ambiente ao qual a política se destina; ele dá nome ao arquivo, policy/<ambiente>.php.

* Um nome que começa com prod, stage, dev, local ou default é salvo com esse nome: "production" gera prod.php.
* Qualquer outro nome de letras, dígitos, \'_\' e \'-\' é mantido, em minúsculas: "QA" gera qa.php, carregado pelos nós cujo ENV é exatamente esse nome.
* "common" é recusado: toda política o inclui.

**Exemplo**: prod, para baixar prod.php para os nós de produção.';
$string['export_failed'] = 'Não foi possível converter as configurações: a predefinição está vazia, não é um XML válido ou declara um tipo de documento, ou a política gerada falhou na verificação de segurança. Nada foi exportado.';
$string['export_heading'] = 'Exportar uma política';
$string['export_intro'] = 'Converte as configurações deste site, ou uma predefinição de administração do site, em um arquivo de política da Configuração como código, como faz o cli/convertpresets.php, e o mostra ou baixa. Configurações que apontam para um arquivo ou programa no servidor, segredos e as configurações deste próprio plugin ficam fora do arquivo.';
$string['export_invalidenvironment'] = 'Informe um nome de ambiente com letras, dígitos, \'_\' e \'-\', como prod, stage ou qa, ou "default". "common" é compartilhado por todos os ambientes e não pode ser exportado.';
$string['export_messages'] = 'A conversão deixou de fora as configurações a seguir, ou as manteve e pede que você as revise:';
$string['export_nopreset'] = 'Escolha uma das predefinições deste site.';
$string['export_preset'] = 'Predefinição';
$string['export_presetfile'] = 'Arquivo da predefinição';
$string['export_preview'] = 'Pré-visualizar';
$string['export_previewheading'] = 'Arquivo de política {$a}';
$string['export_source'] = 'Origem';
$string['export_source_help'] = 'Quais configurações viram a política.

* **As configurações atuais deste site**: todas as configurações da administração do site como estão agora, e quais plugins estão habilitados ou desabilitados.
* **Uma predefinição deste site**: uma das predefinições listadas na página "Predefinições de administração do site". As que vêm com o Moodle ("Starter" e "Full") têm só algumas configurações.
* **Um arquivo de predefinição enviado**: um arquivo XML exportado de "Predefinições de administração do site" neste site ou em outro.

Quando usar cada uma:

* Para copiar a configuração deste site para outro ambiente, escolha **As configurações atuais deste site**.
* Para aplicar um conjunto escolhido de configurações, guarde-o como predefinição na página "Predefinições de administração do site" e escolha **Uma predefinição deste site**.
* Para trazer as configurações de outro site, exporte a predefinição dele lá e escolha **Um arquivo de predefinição enviado**.

**Exemplo**: as configurações atuais do site de homologação, exportadas como prod.php.

Uma política forçada trava na administração cada configuração que contém, então uma política com todas as configurações do site não deixa nenhuma editável: tire do arquivo as configurações que os administradores devem continuar alterando.';
$string['export_source_preset'] = 'Uma predefinição deste site';
$string['export_source_site'] = 'As configurações atuais deste site';
$string['export_source_upload'] = 'Um arquivo de predefinição enviado';
$string['export_toolarge'] = 'O arquivo da predefinição é maior que {$a}.';
$string['invalidgeneratedpolicy'] = 'O arquivo de política gerado não passou na verificação de segurança e não foi gravado.';
$string['invalidpresetxml'] = 'O arquivo XML da predefinição é inválido: {$a}';
$string['pluginallowlist'] = 'Lista de plugins permitidos';
$string['pluginallowlist_desc'] = 'Informe um nome completo de plugin por linha, por exemplo mod_quiz ou filter_activitynames. Use tipo_* (por exemplo mod_*) para permitir todos os plugins instalados de um tipo conhecido. Qualquer entrada passa a gerenciar o tipo de plugin inteiro: entradas completas desativam os demais plugins instalados do tipo, e um curinga permite todos. Tipos que não aceitam ser desativados e plugins indisponíveis são ignorados.';
$string['plugindenylist'] = 'Lista de plugins proibidos';
$string['plugindenylist_desc'] = 'Informe um nome completo de plugin por linha, por exemplo mod_scorm ou filter_activitynames. Curingas não são aceitos. Todo plugin listado aqui fica desativado à força, mesmo que a lista de plugins permitidos o ative.';
$string['pluginname'] = 'Configuração como código';
$string['policy:bootstrapmissing'] = 'A linha de inicialização da Configuração como código não está no config.php. Adicione o bloco require_once antes de lib/setup.php. Até lá a sincronização da política não grava nada.';
$string['policy:default'] = 'A política padrão da Configuração como código foi aplicada.';
$string['policy:environmentmismatch'] = 'A sincronização da política está parada: este nó aplica a política \'{$a->current}\', mas o banco de dados foi sincronizado pela última vez a partir de \'{$a->stored}\'. Se a mudança for intencional, execute admin/tool/configascode/cli/acceptenvironment.php --run em um nó com o novo ambiente.';
$string['policy:environmentnotaccepted'] = 'A sincronização da política está parada: nenhum ambiente foi aceito para este banco de dados ainda, então nenhum nó pode gravar sua política. Em um nó cujo ENV indique o ambiente pretendido, execute admin/tool/configascode/cli/acceptenvironment.php --run.';
$string['policy:invalidenvironment'] = 'O valor de ENV não é um nome de ambiente válido, então a política padrão foi aplicada e a sincronização da política não grava nada.';
$string['policy:istesting'] = 'A política de testes da Configuração como código foi aplicada.';
$string['policy:notfound'] = 'A política \'{$a}\' da Configuração como código não foi encontrada. A política padrão foi aplicada, e a sincronização da política não grava nada até que este ambiente tenha um arquivo de política próprio.';
$string['policy:ok'] = 'A política \'{$a}\' da Configuração como código foi aplicada.';
$string['policy:synctaskdisabled'] = 'A tarefa de sincronização da política está desativada, então o estado no banco de dados pode estar desatualizado. {$a}';
$string['privacy:metadata'] = 'O plugin tool_configascode não armazena nenhum dado pessoal.';
$string['sync_policy_task'] = 'Sincronizar o estado da política com o banco de dados';
$string['sync_policy_task_enabled'] = 'Ativar a tarefa de sincronização da política';
$string['sync_policy_task_enabled_desc'] = 'Quando desativada, a tarefa agendada não sincroniza as configurações da política com o banco de dados.';
$string['syncnote_reapplied'] = 'A política foi aplicada mais {$a} vez(es) neste processo; o primeiro registro prevalece.';
$string['syncrefused_bootstrap'] = 'Sincronização da política recusada: o config.php não aplicou nenhuma política neste processo (applypolicy.php não está incluído), então não há nada a gravar.';
$string['syncrefused_corename'] = 'A sincronização da política se recusou a gravar a configuração do núcleo \'{$a}\': o config.php é o dono dela, ou ela decide quem pode entrar ou que código é executado.';
$string['syncrefused_environment'] = 'Sincronização da política recusada: este nó aplica a política \'{$a->current}\', mas o banco de dados foi sincronizado pela última vez a partir de \'{$a->stored}\'. Execute admin/tool/configascode/cli/acceptenvironment.php --run em um nó com o ambiente pretendido.';
$string['syncrefused_fallback'] = 'Sincronização da política recusada: o ambiente deste nó não tem arquivo de política próprio, ou o valor de ENV é inválido, então policy/default.php foi usado no lugar.';
$string['syncrefused_locked'] = 'Sincronização da política ignorada: outro processo detém a trava da sincronização da política.';
$string['syncrefused_secretvalue'] = 'A sincronização da política se recusou a gravar a configuração \'{$a}\': o valor parece uma chave privada ou um endereço com senha.';
$string['syncrefused_unaccepted'] = 'Sincronização da política recusada: ambiente ainda não aceito. Execute admin/tool/configascode/cli/acceptenvironment.php --run em um nó cujo ENV indique o ambiente pretendido.';
