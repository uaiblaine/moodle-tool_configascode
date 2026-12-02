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

$string['checkconfigascode_check'] = 'Verificação da política de Configuração como código';
$string['checkconfigascode_currenthash'] = 'Hash atual da política';
$string['checkconfigascode_environment'] = 'Ambiente';
$string['checkconfigascode_hashmatches_no'] = 'A sincronização da política com o banco de dados está pendente.';
$string['checkconfigascode_hashmatches_yes'] = 'A sincronização da política com o banco de dados está em dia.';
$string['checkconfigascode_hashnotset'] = '(não definido)';
$string['checkconfigascode_normalisedenvironment'] = 'Ambiente normalizado';
$string['checkconfigascode_policybootstrap'] = 'Inicialização presente no config.php';
$string['checkconfigascode_policyfileexists'] = 'O arquivo de política existe para o ambiente';
$string['checkconfigascode_policysynchash'] = 'Situação da sincronização da política com o banco de dados';
$string['checkconfigascode_policysynctime'] = 'Data da última sincronização da política com o banco de dados';
$string['checkconfigascode_resolvedpolicyfile'] = 'Arquivo de política resolvido';
$string['checkconfigascode_storedhash'] = 'Hash da política gravado no banco de dados';
$string['checkconfigascode_synclogsurl'] = 'Registros da tarefa de sincronização da política com o banco de dados';
$string['checkconfigascode_synctaskenabled'] = 'Tarefa de sincronização da política ativada';
$string['checkconfigascode_testingenvironment'] = 'Ambiente de testes';
$string['checkconfigascode_timenotset'] = '(não definido)';
$string['emptypresetfile'] = 'O arquivo XML da predefinição está vazio: {$a}';
$string['enforce_plugin_allowlist_task'] = 'Aplicar a lista de plugins permitidos';
$string['enforce_plugin_allowlist_task_enabled'] = 'Ativar a tarefa que aplica a lista de plugins permitidos';
$string['enforce_plugin_allowlist_task_enabled_desc'] = 'Quando desativada, a tarefa agendada não aplica a lista de plugins permitidos nem a lista de plugins proibidos.';
$string['invalidpresetxml'] = 'O arquivo XML da predefinição é inválido: {$a}';
$string['pluginallowlist'] = 'Lista de plugins permitidos';
$string['pluginallowlist_desc'] = 'Informe um nome completo de plugin por linha, por exemplo mod_quiz ou filter_activitynames. Use tipo_* (por exemplo mod_*) para permitir todos os plugins instalados de um tipo conhecido. Qualquer entrada passa a gerenciar o tipo de plugin inteiro: entradas completas desativam os demais plugins instalados do tipo, e um curinga permite todos. Tipos que não aceitam ser desativados e plugins indisponíveis são ignorados.';
$string['plugindenylist'] = 'Lista de plugins proibidos';
$string['plugindenylist_desc'] = 'Informe um nome completo de plugin por linha, por exemplo mod_scorm ou filter_activitynames. Curingas não são aceitos. Todo plugin listado aqui fica desativado à força, mesmo que a lista de plugins permitidos o ative.';
$string['pluginname'] = 'Configuração como código';
$string['policy:bootstrapmissing'] = 'A linha de inicialização da Configuração como código não está no config.php. Adicione o bloco require_once antes de lib/setup.php.';
$string['policy:default'] = 'A política padrão da Configuração como código foi aplicada.';
$string['policy:istesting'] = 'A política de testes da Configuração como código foi aplicada.';
$string['policy:notfound'] = 'A política \'{$a}\' da Configuração como código não foi encontrada. A política padrão foi aplicada.';
$string['policy:ok'] = 'A política \'{$a}\' da Configuração como código foi aplicada.';
$string['policy:synctaskdisabled'] = 'A tarefa de sincronização da política está desativada, então o estado no banco de dados pode estar desatualizado. {$a}';
$string['privacy:metadata'] = 'O plugin tool_configascode não armazena nenhum dado pessoal.';
$string['sync_policy_task'] = 'Sincronizar o estado da política com o banco de dados';
$string['sync_policy_task_enabled'] = 'Ativar a tarefa de sincronização da política';
$string['sync_policy_task_enabled_desc'] = 'Quando desativada, a tarefa agendada não sincroniza as configurações da política com o banco de dados.';
