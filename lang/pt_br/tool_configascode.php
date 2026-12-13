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
$string['apply_action_change'] = 'Substituir';
$string['apply_action_create'] = 'Incluir';
$string['apply_action_forced'] = 'Forçada';
$string['apply_action_invalid'] = 'Valor não aceito';
$string['apply_action_keep'] = 'Manter';
$string['apply_action_same'] = 'Já está assim';
$string['apply_action_unknown'] = 'Não é configuração deste site';
$string['apply_action_unsupported'] = 'Não pode ser inicial';
$string['apply_col_current'] = 'Valor atual';
$string['apply_col_initial'] = 'Valor inicial';
$string['apply_col_result'] = 'O que acontece';
$string['apply_col_setting'] = 'Configuração';
$string['apply_done'] = 'Configurações gravadas: {$a}';
$string['apply_environment'] = 'Ambiente: {$a}';
$string['apply_fullvalue'] = 'Valor completo';
$string['apply_group_skip'] = 'Não serão gravadas ({$a})';
$string['apply_group_unchanged'] = 'Sem alteração ({$a})';
$string['apply_group_write'] = 'Serão gravadas ({$a})';
$string['apply_initial_dashboard_task'] = 'Aplicar o Painel inicial';
$string['apply_initial_plugins_task'] = 'Aplicar as listas iniciais de plugins';
$string['apply_mode'] = 'O que aplicar';
$string['apply_mode_missing'] = 'Só as configurações ausentes';
$string['apply_mode_missing_dashboard'] = 'Uma página padrão só é gravada enquanto ainda tem os blocos do próprio Moodle.';
$string['apply_mode_missing_desc'] = 'Grava o valor inicial onde a configuração não tem nenhum e mantém os valores salvos. Como na página dela, gravar uma configuração pode alterar outras relacionadas.';
$string['apply_mode_reset'] = 'Redefinir';
$string['apply_mode_reset_dashboard'] = 'Substitui todos os blocos das páginas padrão.';
$string['apply_mode_reset_desc'] = 'Grava todos os valores iniciais, substituindo o que foi salvo depois.';
$string['apply_nofiles'] = 'Não há configurações iniciais implantadas para o ambiente {$a}.';
$string['apply_nothing'] = 'Não há nada a gravar neste modo.';
$string['apply_notkept'] = 'A configuração gravou outro valor';
$string['apply_pending'] = 'Configurações que só agora podem ser gravadas: {$a}. Gere a prévia novamente, confira e grave.';
$string['apply_preview'] = 'Mostrar o que vai acontecer';
$string['apply_refusalintro'] = 'Este nó não pode aplicar as configurações iniciais.';
$string['apply_rejected'] = 'Estas configurações apresentaram problema:';
$string['apply_rejectedline'] = '{$a->name}: {$a->error}';
$string['apply_run'] = 'Gravar configurações: {$a}';
$string['apply_savedthenfailed'] = 'O valor foi gravado, mas em seguida houve um erro: {$a}';
$string['apply_unreadheading'] = 'Linhas dos arquivos iniciais que não são aplicadas:';
$string['apply_unreadhelp'] = 'Uma linha fica de fora quando não é um valor simples, ou quando nomeia uma configuração que não pode ser exportada: um segredo, um caminho, um tema, uma configuração de inicialização ou uma configuração deste plugin.';
$string['apply_unreadline'] = '{$a->file}, linha {$a->line}: {$a->name}';
$string['apply_unreadstatement'] = '{$a->file}, linha {$a->line}';
$string['apply_value_empty'] = '(vazio)';
$string['apply_value_hidden'] = 'Não exibido (parece um segredo)';
$string['apply_value_none'] = 'Não definido';
$string['applyinitial'] = 'Aplicar configurações iniciais';
$string['applyinitial_intro'] = 'O core lê os arquivos iniciais só para configurações sem valor, como na instalação. Aqui você os aplica a este site, a partir dos arquivos do ambiente deste nó. Confira a tabela e grave.';
$string['applyrefused'] = 'As configurações iniciais não foram aplicadas. {$a}';
$string['applyrefused_changed'] = 'As configurações iniciais não foram aplicadas: já não são as que a pré-visualização mostrou. Confira a tabela novamente.';
$string['applyrefused_mode'] = 'Escolha o que aplicar: só as configurações ausentes ou redefinir.';
$string['applyrefused_resetusers'] = 'O Painel próprio de cada usuário só é redefinido com o Painel inicial no modo redefinir.';
$string['applyrefused_unreadfile'] = 'Não foi possível ler {$a}, então nada pode ser aplicado.';
$string['applyrefused_unreadstatement'] = '{$a->file}, linha {$a->line}, tem uma instrução que não dá para acompanhar sem executá-la, e ela pode alterar qualquer configuração.';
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
$string['cli_applyinitial_dryrun'] = 'Nada foi gravado. Execute novamente com --run para aplicar.';
$string['cli_applyinitial_help'] = 'Aplica as configurações iniciais do ambiente deste nó ao site instalado.

Sem --run, mostra o que aconteceria e não grava nada.

Opções:
--mode=missing  Grava só as configurações sem valor (padrão).
--mode=reset    Grava todas as configurações que os arquivos iniciais declaram.
--dashboard     Aplica o arquivo do Painel inicial (<ambiente>.dashboard.php) em vez das configurações. Com
                --mode=missing, uma página padrão só é gravada enquanto ainda tem os blocos do próprio Moodle; com
                --mode=reset, cada página do arquivo que difere é substituída.
--reset-users   Só com --dashboard e --mode=reset: depois de gravar o Painel padrão, redefine o Painel próprio de cada
                usuário, como faz "Redefinir o Painel para todos os usuários". Não pode ser desfeito.
--run           Aplica.
-h, --help      Mostra esta ajuda.

Exemplos:
$ sudo -u www-data env ENV=prod php admin/tool/configascode/cli/applyinitial.php --mode=reset
$ sudo -u www-data env ENV=prod php admin/tool/configascode/cli/applyinitial.php --dashboard --mode=reset --reset-users';
$string['cli_applyinitial_resetusers'] = '--reset-users exige --dashboard e --mode=reset.';
$string['cli_convertpresets_heading'] = 'Converter uma predefinição de administração do site em um arquivo de política da Configuração como código';
$string['dashboard_action_create'] = 'Gravar os blocos do arquivo (a página ainda tem os blocos do próprio Moodle)';
$string['dashboard_action_keep'] = 'Manter: a página foi editada. Escolha redefinir para substituí-la.';
$string['dashboard_action_nopage'] = 'Não gravada: este site não tem essa página';
$string['dashboard_action_replace'] = 'Substituir';
$string['dashboard_action_same'] = 'Já definida';
$string['dashboard_after'] = 'Depois';
$string['dashboard_badge_create'] = 'Gravar';
$string['dashboard_badge_keep'] = 'Manter';
$string['dashboard_badge_nopage'] = 'Não gravada';
$string['dashboard_badge_replace'] = 'Substituir';
$string['dashboard_blockadded'] = '{$a} (novo)';
$string['dashboard_blockhidden'] = '{$a} (oculto)';
$string['dashboard_blockmoved'] = '{$a} (movido)';
$string['dashboard_blockremoved'] = '{$a} (removido)';
$string['dashboard_chipskipped'] = '{$a->title}: {$a->reason}, ignorado';
$string['dashboard_col_infile'] = 'No arquivo';
$string['dashboard_col_now'] = 'Agora';
$string['dashboard_col_page'] = 'Página';
$string['dashboard_col_result'] = 'O que acontece';
$string['dashboard_confirm_body'] = 'O Painel padrão é substituído e, em seguida, o Painel de cada um dos {$a} usuários que alteraram o seu é excluído. Eles perdem os blocos que adicionaram e recomeçam a partir da nova página padrão.';
$string['dashboard_confirm_continue'] = 'Substituir e redefinir {$a} Painéis';
$string['dashboard_confirm_title'] = 'Redefinir {$a} Painéis?';
$string['dashboard_confirm_undo'] = 'Isto não pode ser desfeito.';
$string['dashboard_done'] = 'Páginas padrão substituídas: {$a->pages}. Painéis redefinidos: {$a->users}.';
$string['dashboard_dryrun'] = 'Nada foi gravado. Execute novamente com --run para gravar as páginas padrão: {$a}.';
$string['dashboard_emptypage'] = 'nenhum bloco';
$string['dashboard_heading'] = 'Painel padrão e página Meus cursos';
$string['dashboard_infile'] = 'Blocos: {$a}';
$string['dashboard_intro'] = 'De {$a}. Usuários que nunca alteraram o Painel veem os novos blocos na hora; os que alteraram mantêm o seu até que o Painel deles seja redefinido.';
$string['dashboard_legend_added'] = 'Adicionado';
$string['dashboard_legend_moved'] = 'Movido';
$string['dashboard_legend_removed'] = 'Removido';
$string['dashboard_legend_rewrite'] = 'Todos os blocos são gravados de novo, então um bloco que fica perde o que foi definido nele aqui e recebe as configurações do arquivo.';
$string['dashboard_markerfile'] = '[Arquivo a enviar: {$a}]';
$string['dashboard_markerimage'] = '[Imagem a enviar: {$a}]';
$string['dashboard_markers'] = 'a fazer: {$a->title} tem {$a->count} marcador(es) de envio; envie cada arquivo manualmente onde está o seu marcador: {$a->markers}';
$string['dashboard_markersafter'] = 'Depois da substituição, {$a->title} mostra {$a->markers}: edite o bloco e envie cada arquivo onde está o seu marcador.';
$string['dashboard_markersdone'] = '{$a->title} mostra {$a->markers}: edite o bloco e envie cada arquivo onde está o seu marcador.';
$string['dashboard_markerunnamed'] = 'arquivo sem nome';
$string['dashboard_nofile'] = '{$a} não está implantado: não há Painel inicial a aplicar.';
$string['dashboard_note_keep'] = 'A página foi editada. Escolha Redefinir para substituí-la.';
$string['dashboard_note_nopage'] = 'Este site não tem essa página.';
$string['dashboard_note_same'] = 'A página tem os blocos do arquivo: nada a gravar.';
$string['dashboard_nothing'] = 'Não há nada a gravar neste modo.';
$string['dashboard_now'] = 'Agora';
$string['dashboard_now_core'] = 'Os do próprio Moodle: {$a} blocos';
$string['dashboard_now_edited'] = 'Editada desde a instalação: {$a} blocos';
$string['dashboard_page_courses'] = 'Meus cursos';
$string['dashboard_page_default'] = 'Painel padrão';
$string['dashboard_pageline'] = '{$a->name} ({$a->page}): {$a->action}';
$string['dashboard_refusalintro'] = 'Este nó não pode aplicar as páginas padrão.';
$string['dashboard_region'] = '{$a->name} ({$a->region})';
$string['dashboard_region_content'] = 'Conteúdo';
$string['dashboard_region_shownin'] = '{$a->name}, gravado como {$a->region}';
$string['dashboard_removed'] = 'removidos: {$a}';
$string['dashboard_resetusers'] = 'Redefinir também o Painel próprio de cada usuário';
$string['dashboard_resetusers_desc'] = '{$a} usuários alteraram o seu Painel. Os blocos próprios deles são excluídos e eles recomeçam a partir da página padrão. O mesmo que "Redefinir o Painel para todos os usuários" na página do Painel padrão. Meus cursos não tem cópias por usuário.';
$string['dashboard_review'] = 'revisar: {$a->title} tem marcação que o Painel mostra como está escrita; leia antes de aplicar: {$a->excerpt}';
$string['dashboard_run_missing'] = 'Gravar as páginas padrão: {$a}';
$string['dashboard_run_reset'] = 'Substituir as páginas padrão: {$a}';
$string['dashboard_skip_config'] = 'suas configurações não são as que o seu formulário de edição grava';
$string['dashboard_skip_configsave'] = 'suas configurações são salvas pelo próprio código, que um arquivo não alimenta';
$string['dashboard_skip_disabled'] = 'desativado neste site';
$string['dashboard_skip_multiple'] = 'só cabe um por página';
$string['dashboard_skip_notallowed'] = 'não pode ser adicionado a esta página';
$string['dashboard_skip_notinstalled'] = 'não instalado neste site';
$string['dashboard_skip_records'] = 'ele aponta registros de um site (um feed, um curso, um usuário), que não podem ser aplicados de um arquivo';
$string['dashboard_skip_secret'] = 'suas configurações têm um segredo, que pertence ao config.php';
$string['dashboard_skipped'] = 'ignorado: {$a->title} (block_{$a->block}): {$a->reason}';
$string['dashboard_usercopies_kept'] = 'Painéis próprios dos usuários: mantidos ({$a} alterados; --reset-users os redefine)';
$string['dashboard_usercopies_reset'] = 'Painéis próprios dos usuários: {$a} redefinidos depois que o Painel padrão for gravado';
$string['dashboardexport_badchoice'] = 'As escolhas enviadas citam uma página ou um bloco que não pode ser exportado deste site. Carregue os blocos novamente.';
$string['dashboardexport_reason_config'] = 'Suas configurações têm valores que um arquivo não comporta.';
$string['dashboardexport_reason_configsave'] = 'Suas configurações são salvas pelo próprio código, que um arquivo não alimenta.';
$string['dashboardexport_reason_files'] = 'Ele tem arquivos próprios, que não viajam.';
$string['dashboardexport_reason_notinstalled'] = 'Seu código não está neste site.';
$string['dashboardexport_reason_records'] = 'Suas configurações citam registros deste site. Adicione o bloco e configure-o novamente no novo site.';
$string['dashboardexport_reason_secret'] = 'Suas configurações guardam um segredo, que pertence ao config.php e nunca a um arquivo.';
$string['dashboardexport_reason_undecodable'] = 'Não é possível ler as configurações armazenadas.';
$string['dashboardexport_unwritable'] = 'Não foi possível gerar o arquivo do Painel a partir destes blocos.';
$string['dashboardinitial_unread'] = 'Painel inicial não aplicado: {$a}';
$string['dashboardinitial_wait'] = 'Painel inicial ainda não aplicado; nova tentativa em uma hora ou assim que o ambiente for aceito: {$a}';
$string['dashboardrefused_resetusersnopage'] = '{$a} não tem um Painel padrão que este site tenha, então os Painéis próprios dos usuários não são redefinidos para ele.';
$string['dashboardrefused_unread'] = '{$a->file}, linha {$a->line}, não pode ser lido: {$a->reason} Nenhuma página é gravada.';
$string['dashboardunread_block'] = 'um nome de bloco não é válido.';
$string['dashboardunread_config'] = 'as configurações de um bloco têm algo que o arquivo não comporta: só texto, números, true, false, null, constantes FORMAT_ e arrays de até dois níveis.';
$string['dashboardunread_duplicate'] = 'uma página ou região aparece duas vezes, ou uma chave duas vezes no mesmo array.';
$string['dashboardunread_entry'] = 'uma entrada não é um bloco com \'block\' e, opcionalmente, \'visible\' e \'config\'.';
$string['dashboardunread_file'] = 'o arquivo é grande demais, um link para fora do diretório de políticas ou não pode ser lido.';
$string['dashboardunread_page'] = 'a página não é __default nem __courses.';
$string['dashboardunread_pluginfile'] = 'um texto cita um arquivo enviado em outro site (@@PLUGINFILE@@).';
$string['dashboardunread_region'] = 'o nome da região não é um que o Moodle armazena.';
$string['dashboardunread_statement'] = 'não é uma atribuição de $dashboard no formato do arquivo.';
$string['emptypresetfile'] = 'O arquivo XML da predefinição está vazio: {$a}';
$string['enforce_plugin_allowlist_task'] = 'Aplicar a lista de plugins permitidos';
$string['enforce_plugin_allowlist_task_enabled'] = 'Ativar a tarefa que aplica a lista de plugins permitidos';
$string['enforce_plugin_allowlist_task_enabled_desc'] = 'Quando desativada, a tarefa agendada não aplica a lista de plugins permitidos nem a lista de plugins proibidos.';
$string['event_policy_exported'] = 'Política exportada';
$string['export_allsections'] = 'Todas as seções';
$string['export_back'] = 'Voltar às configurações';
$string['export_badge_changed'] = 'Alterada';
$string['export_badge_forcedcount'] = 'Forçadas: {$a}';
$string['export_badge_incommon'] = 'Em um arquivo comum';
$string['export_badge_initialcount'] = 'Iniciais: {$a}';
$string['export_badge_review'] = 'Revisar';
$string['export_batch_forced'] = 'Marcar como forçada';
$string['export_batch_initial'] = 'Marcar como inicial';
$string['export_batch_leaveout'] = 'Deixar de fora';
$string['export_category'] = 'Seção';
$string['export_change'] = 'Alterar';
$string['export_choice_forced'] = 'Forçada';
$string['export_choice_initial'] = 'Inicial';
$string['export_choice_leaveout'] = 'Deixar de fora';
$string['export_choicefilter'] = 'Escolha';
$string['export_choicegroup'] = 'Na exportação: {$a}';
$string['export_choicesdropped'] = '{$a} das escolhas enviadas não puderam ser restauradas: as configurações delas não estão na tabela, não podem ser exportadas ou não podem ser marcadas assim. Confira a tabela antes de pré-visualizar de novo.';
$string['export_choose'] = 'Escolher as configurações';
$string['export_chooseblocks'] = 'Escolher os blocos';
$string['export_clearfilters'] = 'Limpar os filtros';
$string['export_clearselection'] = 'Limpar a seleção';
$string['export_col_choice'] = 'Na exportação';
$string['export_col_default'] = 'Padrão do core';
$string['export_col_setting'] = 'Configuração';
$string['export_col_value'] = 'Valor na origem';
$string['export_collapseall'] = 'Recolher tudo';
$string['export_compare_added'] = 'Adicionadas: {$a}';
$string['export_compare_changed'] = '{$a} com outro valor';
$string['export_compare_removed'] = 'Removidas: {$a}';
$string['export_compareheading'] = 'Comparado com o que está implantado:';
$string['export_copy'] = 'Copiar';
$string['export_counter_forced'] = 'Forçadas';
$string['export_counter_initial'] = 'Iniciais';
$string['export_counter_leaveout'] = 'Deixadas de fora';
$string['export_counter_locked'] = 'Não podem ser exportadas';
$string['export_dashboard_added'] = 'Não está no arquivo implantado';
$string['export_dashboard_back'] = 'Voltar';
$string['export_dashboard_backtoblocks'] = 'Voltar aos blocos';
$string['export_dashboard_blockchoice'] = '{$a}: na exportação ou deixado de fora';
$string['export_dashboard_blockin'] = 'Na exportação';
$string['export_dashboard_blockleftout'] = '{$a->page}, {$a->title}: deixado de fora.';
$string['export_dashboard_blockname'] = '{$a->title} (block_{$a->block})';
$string['export_dashboard_blockout'] = 'Deixar de fora';
$string['export_dashboard_cannot'] = 'não pode ser exportado. {$a}';
$string['export_dashboard_cannotbadge'] = 'Não pode ser exportado';
$string['export_dashboard_compare_added'] = 'Adicionados: {$a}';
$string['export_dashboard_compare_moved'] = 'Em outro lugar: {$a}';
$string['export_dashboard_compare_removed'] = 'Removidos: {$a}';
$string['export_dashboard_compared'] = 'Comparado com o {$a->file} implantado ({$a->count} blocos): adicionados {$a->added}, removidos {$a->removed}, em outro lugar {$a->moved}.';
$string['export_dashboard_compareline'] = '{$a->page}: {$a->blocks}';
$string['export_dashboard_coursesdesc'] = 'uma página para todos';
$string['export_dashboard_defaultdesc'] = 'página padrão, o ponto de partida de cada usuário';
$string['export_dashboard_deploy'] = 'Salve o arquivo no diretório policy do plugin em cada nó web, pela implantação que entrega o código. Esta página não grava nada no servidor.';
$string['export_dashboard_hidden'] = 'Oculto';
$string['export_dashboard_leftoutsummary'] = 'Deixados de fora do arquivo por escolha: {$a}';
$string['export_dashboard_markercount'] = 'Arquivos enviados trocados por marcadores: {$a}';
$string['export_dashboard_markersreplaced'] = '{$a->page}, {$a->title}: arquivos enviados trocados por marcadores no texto: {$a->count}. Envie-os de novo no novo site onde estão os marcadores.';
$string['export_dashboard_markerwarning'] = '{$a->name} foi enviado a este bloco e não viaja. O texto é exportado com {$a->marker} no lugar dele: envie o arquivo ali no novo site.';
$string['export_dashboard_moved'] = 'Em outro lugar que no arquivo';
$string['export_dashboard_nofile'] = 'Nenhum {$a} está implantado ainda: todo bloco que pode ser exportado começa na exportação.';
$string['export_dashboard_nosettings'] = 'Sem configurações próprias';
$string['export_dashboard_notexported'] = '{$a->page}, {$a->title}: não exportado. {$a->reason}';
$string['export_dashboard_pagechoice'] = '{$a}: no arquivo ou deixada de fora';
$string['export_dashboard_pagein'] = 'No arquivo';
$string['export_dashboard_pageleftout'] = '{$a}: deixada de fora do arquivo. Aplicar o arquivo deixa esta página como está.';
$string['export_dashboard_pageout'] = 'Deixar a página de fora';
$string['export_dashboard_pagesummary'] = '{$a->total} blocos · {$a->in} na exportação · {$a->cannot} não podem ser exportados';
$string['export_dashboard_pagesummary_one'] = '1 bloco · {$a->in} na exportação · {$a->cannot} não pode ser exportado';
$string['export_dashboard_preview'] = 'Pré-visualizar o arquivo';
$string['export_dashboard_removedsince'] = 'Removidos desde o arquivo: {$a}. Listados na pré-visualização.';
$string['export_dashboard_settings'] = 'Configurações: {$a}';
$string['export_dashboard_textlimit'] = 'Blocos de texto são exportados sem as imagens e os arquivos enviados. Cada um é trocado no texto por um marcador, como {$a}. Depois de aplicar o arquivo, edite o bloco no novo site e envie o arquivo onde está o marcador.';
$string['export_dashboard_textmarkers'] = 'Marcadores em {$a->title}: {$a->count}.';
$string['export_dashboard_travelsummary'] = 'Blocos que não viajam inteiros: {$a}';
$string['export_dashboard_unread'] = 'O {$a->file} implantado, linha {$a->line}, não pode ser lido: {$a->reason} Os blocos não são comparados com ele.';
$string['export_dashboard_visible'] = 'Visível';
$string['export_dashboard_warning'] = 'Antes de exportar: {$a} blocos não viajam inteiros.';
$string['export_dashboard_warningnone'] = 'Antes de exportar';
$string['export_defaultsheading'] = 'Uma vez por site, em local/defaults.php';
$string['export_defaultsintro'] = 'O core lê o arquivo inicial por estas linhas, que o site acrescenta ao seu próprio local/defaults.php. Os valores iniciais passam então a ser os padrões das configurações: gravados quando o Moodle é instalado e quando uma configuração aparece pela primeira vez, e mostrados como "Padrão" na administração. Uma configuração que já tem valor o mantém: este plugin ainda não tem um comando que aplique os valores iniciais a um site existente.';
$string['export_deploy'] = 'Salve cada arquivo no diretório policy do plugin em cada nó web, pela implantação que entrega o código. Esta página não grava nada no servidor.';
$string['export_deployeddiffer'] = '{$a} valores da origem diferem dos arquivos. Os novos arquivos recebem o valor da origem, a menos que você mantenha o do arquivo.';
$string['export_deployedloaded'] = 'Escolhas carregadas dos arquivos implantados {$a->forced} ({$a->forcedcount}) e {$a->initial} ({$a->initialcount}).';
$string['export_done_forced'] = 'Marcadas como forçadas: {$a}.';
$string['export_done_initial'] = 'Marcadas como iniciais: {$a}.';
$string['export_done_leaveout'] = 'Deixadas de fora: {$a}.';
$string['export_done_loadfiles'] = 'Escolhas dos arquivos implantados carregadas.';
$string['export_done_startempty'] = 'Começou vazio.';
$string['export_download'] = 'Baixar';
$string['export_environment'] = 'Ambiente';
$string['export_environment_help'] = 'O ambiente ao qual os arquivos se destinam; ele dá nome a eles, policy/<ambiente>.php e policy/<ambiente>.initial.php.

* Um nome que começa com prod, stage, dev, local ou default é salvo com esse nome: "production" gera prod.php.
* Qualquer outro nome de letras, dígitos, \'_\' e \'-\' é mantido, em minúsculas: "QA" gera qa.php, carregado pelos nós cujo ENV é exatamente esse nome.
* "common" é recusado: toda política o inclui.

**Exemplo**: prod, para baixar prod.php e prod.initial.php para os nós de produção.';
$string['export_expandall'] = 'Expandir tudo';
$string['export_failed'] = 'Não foi possível converter as configurações: a predefinição está vazia, não é um XML válido ou declara um tipo de documento, ou a política gerada falhou na verificação de segurança. Nada foi exportado.';
$string['export_filter_any'] = 'Qualquer escolha';
$string['export_filter_differs'] = 'Diferem dos arquivos';
$string['export_filter_forced'] = 'Marcadas como forçadas';
$string['export_filter_initial'] = 'Marcadas como iniciais';
$string['export_filter_leaveout'] = 'Deixadas de fora';
$string['export_filter_locked'] = 'Não podem ser exportadas';
$string['export_filter_review'] = 'Pedem revisão';
$string['export_filter_selected'] = 'Linhas selecionadas';
$string['export_firstdifference'] = 'Primeira diferença, no caractere {$a}:';
$string['export_handwritten'] = 'Escrita no arquivo implantado; o novo arquivo não a terá.';
$string['export_heading'] = 'Exportar uma política';
$string['export_inbothfiles'] = 'Em {$a->forced} e em {$a->initial}: os novos arquivos mantêm só uma.';
$string['export_incommon_help'] = 'Declarada em um arquivo comum. Uma configuração deixada de fora mantém o valor do arquivo comum. Um plugin desativado só continua desativado, quando deixado de fora, enquanto o novo arquivo não listar nenhum plugin desativado: a lista dele substitui a comum.';
$string['export_infile'] = 'Em {$a->file}:';
$string['export_intro'] = 'Converte as configurações deste site, ou uma predefinição de administração do site, em arquivos da Configuração como código, configuração por configuração: uma política forçada, travada na administração, e um arquivo inicial, cujos valores passam a ser padrões editáveis. Segredos, configurações que apontam para um arquivo ou programa no servidor, arquivos enviados, as configurações deste próprio plugin e as dos temas que não são o Boost ficam de fora.';
$string['export_invalidchoice'] = 'As escolhas enviadas não são válidas para esta tabela. Nada foi exportado.';
$string['export_invalidenvironment'] = 'Informe um nome de ambiente com letras, dígitos, \'_\' e \'-\', como prod, stage ou qa, ou "default". "common" é compartilhado por todos os ambientes e não pode ser exportado.';
$string['export_keep'] = 'Manter este';
$string['export_keepall'] = 'Manter todos os valores dos arquivos';
$string['export_keptall'] = 'Mantendo o valor do arquivo de {$a} configurações.';
$string['export_kind_dashboard'] = 'Painel inicial';
$string['export_kind_forced'] = 'Forçada';
$string['export_kind_initial'] = 'Inicial';
$string['export_leftoutsummary'] = '{$a} configurações ou seções da origem não podem ser exportadas';
$string['export_loadfiles'] = 'Carregar as escolhas deles';
$string['export_loading'] = 'Carregando as configurações…';
$string['export_lostbothline'] = 'Linha {$a->line}: {$a->name} também está em {$a->file}; os novos arquivos mantêm só uma das duas';
$string['export_losthandwrittenline'] = 'Linha {$a->line}: {$a->name} (a exportação não escreve a lista inicial de plugins permitidos: copie o bloco à mão)';
$string['export_lostrefused'] = 'No arquivo implantado {$a}: os novos arquivos não a terão.';
$string['export_lostrefusedline'] = 'Linha {$a->line}: {$a->name} (o valor na origem não pode ser exportado)';
$string['export_lostunsupportedline'] = 'Linha {$a->line}: {$a->name} (o core não aceita esta configuração como valor inicial)';
$string['export_newtab'] = 'Abre em uma nova aba';
$string['export_nodeployed'] = 'Nenhum arquivo de política declara nada para {$a} ainda, então toda configuração começa deixada de fora.';
$string['export_nomatch'] = 'Nenhuma configuração corresponde a estes filtros.';
$string['export_nopreset'] = 'Escolha uma das predefinições deste site.';
$string['export_nosource'] = 'Escolha de onde vêm as configurações.';
$string['export_notgenerated_forced'] = 'Nada está marcado como forçado, então este arquivo não é gerado.';
$string['export_notgenerated_initial'] = 'Nada está marcado como inicial, então este arquivo não é gerado.';
$string['export_opensetting'] = 'Abrir a configuração';
$string['export_plugin_disabled'] = 'Desativado';
$string['export_plugin_enabled'] = 'Ativado';
$string['export_plugin_noinitial'] = 'O estado ativado ou desativado de um plugin ainda não tem forma inicial';
$string['export_preset'] = 'Predefinição';
$string['export_presetfile'] = 'Arquivo da predefinição';
$string['export_previewfiles'] = 'Pré-visualizar os arquivos';
$string['export_refusal_bootstrap'] = 'Não mostrado: o config.php é dono desta configuração.';
$string['export_refusal_ownplugin'] = 'Não mostrado: configuração deste próprio plugin. Defina-a à mão na política.';
$string['export_refusal_path'] = 'Não mostrado: aponta para um arquivo ou programa no servidor. Defina-a no config.php.';
$string['export_refusal_pluginname'] = 'Não mostrado: não é um nome de plugin válido.';
$string['export_refusal_secret'] = 'Não mostrado: guarda um segredo. Mantenha-o no config.php.';
$string['export_refusal_settingname'] = 'Não mostrado: não é um nome de configuração válido.';
$string['export_refusal_storedfile'] = 'Não mostrado: guarda um arquivo enviado, que uma política não pode levar. Envie-o em cada site.';
$string['export_refusal_theme'] = 'Não mostrado: um tema que não é o Boost.';
$string['export_refusedsetting'] = 'Foi escolhida uma configuração que não pode ser exportada: ela guarda um segredo, aponta para um arquivo ou programa no servidor, guarda um arquivo enviado ou pertence ao config.php, a este plugin ou a um tema que não é o Boost. Nada foi exportado.';
$string['export_replacescommon'] = 'A linha {$a->line} de common.php define {$a->name} de um modo que esta página não consegue ler; a lista de plugins desativados do novo arquivo forçado a substitui.';
$string['export_review_access'] = 'Mantida no arquivo; ela abre ou fecha um caminho para dentro do site.';
$string['export_review_markup'] = 'Mantida no arquivo; ela põe marcação em todas as páginas.';
$string['export_review_outbound'] = 'Mantida no arquivo; ela faz o site chamar outro servidor.';
$string['export_reviewheading'] = 'Revise antes de implantar:';
$string['export_search'] = 'Buscar configurações';
$string['export_search_placeholder'] = 'Buscar por nome, plugin ou seção';
$string['export_section_fileonly'] = 'Só nos arquivos implantados';
$string['export_section_notintree'] = 'Fora da administração deste site';
$string['export_section_plugins'] = 'Plugins desativados';
$string['export_sectioncounts'] = '{$a->listed} de {$a->total} listadas';
$string['export_selectall'] = 'Selecionar todas as configurações listadas';
$string['export_selected'] = 'Selecionadas: {$a}';
$string['export_selectedhidden'] = '({$a} fora da lista agora)';
$string['export_selecthint'] = 'Selecione linhas para alterá-las juntas';
$string['export_selectrow'] = 'Selecionar {$a}';
$string['export_selectsection'] = 'Selecionar as configurações listadas de {$a}';
$string['export_setting_noinitial'] = 'O core não aceita esta configuração como valor inicial';
$string['export_showdiffers'] = 'Mostrar quais';
$string['export_shown'] = '{$a->listed} de {$a->total} configurações listadas';
$string['export_showselected'] = 'Mostrar as selecionadas';
$string['export_skipped'] = 'Ignoradas: {$a}. Essas configurações só podem ser forçadas ou deixadas de fora.';
$string['export_source'] = 'Origem';
$string['export_source_dashboard'] = 'O Painel padrão e a página Meus cursos';
$string['export_source_dashboard_desc'] = 'Os blocos com que todo novo usuário começa. Eles viram o arquivo do ambiente, como prod.dashboard.php, aplicado quando um site é instalado e por "Aplicar as configurações iniciais".';
$string['export_source_help'] = 'Quais configurações viram a política.

* **As configurações atuais deste site**: todas as configurações da administração do site como estão agora, e quais plugins estão habilitados ou desabilitados.
* **Uma predefinição deste site**: uma das predefinições listadas na página "Predefinições de administração do site". As que vêm com o Moodle ("Starter" e "Full") têm só algumas configurações.
* **Um arquivo de predefinição enviado**: um arquivo XML exportado de "Predefinições de administração do site" neste site ou em outro.
* **O Painel padrão e a página Meus cursos**: os blocos das duas páginas padrão, escolhidos bloco a bloco, como o arquivo do ambiente, por exemplo prod.dashboard.php, em vez das configurações.

Quando usar cada uma:

* Para copiar a configuração deste site para outro ambiente, escolha **As configurações atuais deste site**.
* Para aplicar um conjunto escolhido de configurações, guarde-o como predefinição na página "Predefinições de administração do site" e escolha **Uma predefinição deste site**.
* Para trazer as configurações de outro site, exporte a predefinição dele lá e escolha **Um arquivo de predefinição enviado**.
* Para dar a todo novo site o mesmo Painel, escolha **O Painel padrão e a página Meus cursos**.

**Exemplo**: as configurações atuais do site de homologação, exportadas como prod.php.

Uma política forçada trava na administração cada configuração que contém, então uma política com todas as configurações do site não deixa nenhuma editável: tire do arquivo as configurações que os administradores devem continuar alterando.';
$string['export_source_preset'] = 'Uma predefinição deste site';
$string['export_source_site'] = 'As configurações atuais deste site';
$string['export_source_upload'] = 'Um arquivo de predefinição enviado';
$string['export_sourcesummary'] = '{$a->source} · ambiente {$a->environment}';
$string['export_startedempty'] = 'Começou vazio. Os arquivos implantados de {$a} são ignorados.';
$string['export_startempty'] = 'Começar vazio';
$string['export_step_blocks'] = 'Blocos';
$string['export_step_preview'] = 'Pré-visualização';
$string['export_step_settings'] = 'Configurações';
$string['export_step_source'] = 'Origem';
$string['export_tableintro'] = 'Inicial é um padrão editável, gravado em {$a->initial}. Forçada fica travada, gravada em {$a->forced}. Uma linha deixada de fora não vai para nenhum dos dois arquivos.';
$string['export_themesleftout'] = 'Fora desta exportação: as configurações dos outros temas deste site ({$a}). Leve-as com a exportação do próprio tema, onde houver uma.';
$string['export_toolarge'] = 'O arquivo da predefinição é maior que {$a}.';
$string['export_totals'] = 'Iniciais: {$a->initial} · Forçadas: {$a->forced}';
$string['export_undo'] = 'Desfazer';
$string['export_unknownsetting'] = 'Foi escolhida uma configuração que não está na tabela. Nada foi exportado.';
$string['export_unreadfile'] = 'O arquivo inteiro não pôde ser lido: é grande demais ou não é um arquivo do diretório policy.';
$string['export_unreadheading'] = '{$a->count} linhas do arquivo implantado {$a->file} não estarão no novo arquivo. Copie-as à mão antes de implantar:';
$string['export_unreadline'] = 'Linha {$a->line}: {$a->name} (valor não mostrado)';
$string['export_unreadstatement'] = 'Linha {$a}: uma instrução que esta página não consegue escrever de novo';
$string['export_uploadgone'] = 'O arquivo de predefinição enviado não está mais disponível: os envios são guardados só por alguns dias. Envie-o de novo.';
$string['export_value_empty'] = 'Vazio';
$string['export_value_notinsource'] = 'Fora da origem';
$string['export_value_notshown'] = 'Não mostrado';
$string['export_value_size'] = '{$a->length} caracteres';
$string['export_value_sizelines'] = '{$a->length} caracteres, {$a->lines} linhas';
$string['export_value_unknown'] = 'Desconhecido';
$string['export_view'] = 'Quais configurações listar';
$string['export_view_all'] = 'Todas as configurações';
$string['export_view_changed'] = 'Alteradas ou marcadas';
$string['export_wholeinpreview'] = 'valor inteiro na pré-visualização';
$string['initialpluginsunread'] = 'A lista inicial de plugins {$a->list} de {$a->file} não é aplicada: a linha {$a->line} não pode ser lida (0 é o arquivo inteiro).';
$string['initialpluginswait'] = 'Listas iniciais de plugins ainda não aplicadas; nova tentativa em uma hora ou quando o ambiente for aceito: {$a}';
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
