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

namespace tool_configascode\local;

use advanced_testcase;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\presetshelper;

/**
 * What the export page sends: the table's data block that no value can break out of, no refused value anywhere, the
 * preview posting back only the choices, and errors that name no server path.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(export_page::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class export_page_test extends advanced_testcase {
    /**
     * Loads the fixture.
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../fixtures/testable_policy_reader.php');
    }

    /**
     * A table of a preset with the given ADMIN_SETTINGS sections over a policy directory holding the given files, as the
     * administrator.
     *
     * @param string $settings XML of the ADMIN_SETTINGS sections.
     * @param array $files Policy file names and contents.
     * @param string $plugins XML of the PLUGINS sections.
     * @return export_table
     */
    private function table(string $settings, array $files = [], string $plugins = ''): export_table {
        $this->resetAfterTest();
        $this->setAdminUser();
        $xml = '<?xml version="1.0"?><PRESET><ADMIN_SETTINGS>' . $settings . '</ADMIN_SETTINGS><PLUGINS>' . $plugins
            . '</PLUGINS></PRESET>';
        $rules = new presetshelper(policy_export::source_file($xml, 'Site preset'));
        $reader = new testable_policy_reader($rules);
        $reader->directory = make_request_directory();
        foreach ($files as $name => $text) {
            file_put_contents($reader->directory . '/' . $name, $text);
        }
        return new export_table($rules, $reader, 'prod');
    }

    /**
     * A value written to end the data block and run a script comes back from the block whole, and the block holds no
     * '<', '>', '&' or apostrophe; the control, the same value through a plain json_encode(), would end it.
     */
    public function test_table_data_cannot_end_its_script_element(): void {
        $attack = '</script><script>alert("x&y")</script>';
        $table = $this->table(
            '<NONE><SETTINGS><CUSTOMMENUITEMS>' . htmlspecialchars($attack) . '</CUSTOMMENUITEMS></SETTINGS></NONE>'
        );
        $request = new export_request('site', 0, 0, 'prod');

        $context = export_page::table_context($request, $table, null, true);

        $this->assertStringContainsString('</script>', json_encode($attack, JSON_UNESCAPED_SLASHES));
        foreach (['<', '>', '&', "'"] as $character) {
            $this->assertStringNotContainsString($character, $context['tablejson'], $character);
        }
        $data = json_decode($context['tablejson'], true);
        $values = array_column(array_merge(...array_column($data['sections'], 'rows')), 'value', 'key');
        $this->assertSame($attack, $values['s:none/custommenuitems']['text']);
    }

    /**
     * A refused setting's value reaches neither the table's context nor its data block nor the preview; the control,
     * an exported setting's value, does.
     */
    public function test_no_refused_value_reaches_the_page(): void {
        $table = $this->table(
            '<NONE><SETTINGS><SMTPPASS>Hunter2</SMTPPASS><PATHTOPHP>/opt/secret-php</PATHTOPHP>'
                . '<FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>',
            ['prod.php' => "<?php\n\$CFG->smtppass = 'Swordfish';\n\$CFG->forcelogin = 0;\n"]
        );
        $request = new export_request('site', 0, 0, 'prod');
        $choices = [['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => true]];

        $page = serialize(export_page::table_context($request, $table, $choices, true));
        $preview = serialize(export_page::files_context($request, $table, $table->build($choices), $choices, true));

        foreach (['Hunter2', 'secret-php', 'Swordfish'] as $secret) {
            $this->assertStringNotContainsString($secret, $page, $secret);
            $this->assertStringNotContainsString($secret, $preview, $secret);
        }
        $this->assertStringContainsString('$CFG->forcelogin = 0;', $preview);
        $this->assertStringContainsString('Line 2: moodle/smtppass (value not shown)', $preview);
    }

    /**
     * Download and "Back to the settings" post the source and the choices again, nothing else: no value, no file text.
     */
    public function test_preview_posts_back_only_the_source_and_the_choices(): void {
        $table = $this->table('<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>');
        $request = new export_request('site', 0, 0, 'prod');
        $choices = [['key' => 's:none/forcelogin', 'kind' => 'initial']];

        $context = export_page::files_context($request, $table, $table->build($choices), $choices, false);

        $names = ['sesskey', 'source', 'presetid', 'draftitemid', 'environment', 'step', 'choices', 'usefiles'];
        $this->assertSame($names, array_column($context['back'], 'name'));
        $this->assertSame(
            array_merge(array_slice($names, 0, 6), ['file', 'choices', 'usefiles']),
            array_column($context['files'][1]['download'], 'name')
        );
        $back = array_column($context['back'], 'value', 'name');
        $this->assertSame($choices, json_decode($back['choices'], true));
        $this->assertSame(['table', '0'], [$back['step'], $back['usefiles']]);
        $this->assertFalse($context['files'][0]['generated']);
        $this->assertTrue($context['files'][1]['generated']);
        $this->assertStringContainsString("\$defaults['moodle']['forcelogin'] = 1;", $context['files'][1]['content']);
        $this->assertStringContainsString(
            "require(\$CFG->dirroot . '/admin/tool/configascode/applydefaults.php');",
            $context['snippet']
        );
    }

    /**
     * Back from the preview, the table starts from the posted choices, not from the deployed files.
     */
    public function test_back_from_the_preview_restores_the_choices(): void {
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN><ENABLEBADGES>0</ENABLEBADGES></SETTINGS></NONE>',
            ['prod.php' => "<?php\n\$CFG->forcelogin = 0;\n"]
        );
        $request = new export_request('site', 0, 0, 'prod');

        $fresh = export_page::client_data($request, $table->get_table(), null, true);
        $back = export_page::client_data($request, $table->get_table(), [
            ['key' => 's:none/enablebadges', 'kind' => 'initial'],
            ['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => true],
        ], true);

        $this->assertNull($fresh['marks']);
        $this->assertSame(['s:none/enablebadges' => 'initial', 's:none/forcelogin' => 'forced'], $back['marks']);
        $this->assertSame(['s:none/forcelogin'], $back['keep']);
        $this->assertTrue($back['fromsite']);
    }

    /**
     * The page says what failed in the plugin's own words, and a refusal of anything else (the converter's messages
     * name the temporary file) in a general message that names no path.
     */
    public function test_errors_name_no_server_path(): void {
        $failed = get_string('export_failed', 'tool_configascode');

        $this->assertSame(
            get_string('export_uploadgone', 'tool_configascode'),
            export_page::error_message(new moodle_exception('export_uploadgone', 'tool_configascode'))
        );
        $this->assertSame(
            $failed,
            export_page::error_message(new moodle_exception('filenotfound', 'error', '', '/var/moodledata/temp/x.xml'))
        );
        $this->assertSame($failed, export_page::error_message(new moodle_exception('missingparam', 'error', '', 'source')));
        $this->assertSame($failed, export_page::error_message(new moodle_exception('invalidgeneratedpolicy', 'tool_configascode')));
    }

    /**
     * Row keys are shown as the policies write them: core as 'moodle', a plugin row as its component.
     */
    public function test_display_key(): void {
        $this->assertSame('moodle/forcelogin', export_page::display_key('s:none/forcelogin'));
        $this->assertSame('mod_lesson/maxanswers', export_page::display_key('s:mod_lesson/maxanswers'));
        $this->assertSame('mod_forum', export_page::display_key('d:mod_forum'));
    }

    /**
     * The lines a row cannot carry are counted in the warning about what the new files would lose, on the table and on
     * the preview, with the unread lines and in the order of the file.
     */
    public function test_lost_lines_are_counted_in_the_warning(): void {
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN><SUPPORTPAGE>https://u:Hunter2@x.example</SUPPORTPAGE>'
                . '</SETTINGS></NONE>',
            [
                'prod.php' => "<?php\n\$CFG->supportpage = 'https://x.example';\n\$CFG->smtppass = 'Swordfish';\n"
                    . "\$CFG->forcelogin = 0;\n",
                'prod.initial.php' => "<?php\n\$defaults['moodle']['forcelogin'] = 1;\n",
            ]
        );
        $request = new export_request('site', 0, 0, 'prod');

        $unread = export_page::table_context($request, $table, null, true)['unread'];
        $preview = export_page::files_context($request, $table, $table->build([]), [], true)['unread'];

        $this->assertSame($unread, $preview);
        $this->assertSame(['prod.php', 'prod.initial.php'], array_column($unread['files'], 'filename'));
        $this->assertStringStartsWith('2 lines', $unread['files'][0]['heading']);
        $this->assertSame([
            ['text' => 'Line 2: moodle/supportpage (the value in the source cannot be exported)'],
            ['text' => 'Line 3: moodle/smtppass (value not shown)'],
        ], $unread['files'][0]['lines']);
        $this->assertSame(
            [['text' => 'Line 2: moodle/forcelogin is also in prod.php; the new files keep only one of the two']],
            $unread['files'][1]['lines']
        );
    }

    /**
     * "No policy file declares anything yet" is said only when it is so: not beside a deployed file that could not be
     * read, in part or whole, and not when a common file's disabled plugins start marked.
     */
    public function test_no_deployed_banner_only_when_nothing_is_there(): void {
        $request = new export_request('site', 0, 0, 'prod');
        $settings = '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>';
        $common = "<?php\n\$denylist = [];\n\$denylist[] = 'mod_forum';\n"
            . "\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = "
            . 'implode("' . chr(92) . 'n", $denylist);' . "\n";
        $cases = [
            'nothing deployed' => [[], true],
            'an empty file' => [['prod.php' => "<?php\n"], true],
            'a hand-written line' => [['prod.php' => "<?php\nfoo();\n"], false],
            'a file too large' => [['prod.initial.php' => str_repeat(' ', policy_reader::MAX_FILE_SIZE + 1)], false],
            'an unread common file' => [['common.php' => "<?php\nfoo();\n"], false],
            'a common denylist' => [['common.php' => $common], false],
        ];

        foreach ($cases as $case => [$files, $expected]) {
            $context = export_page::table_context($request, $this->table($settings, $files), null, true);
            $this->assertSame($expected, $context['nofiles'], $case);
        }
    }

    /**
     * The preview shows what a new list does to the common file: the plugins it drops as removed, even with no deployed
     * environment file and after "Start empty", and a warning with line and name, never a value, for a list there that
     * cannot be read.
     */
    public function test_preview_says_what_a_new_list_does_to_the_common_file(): void {
        $request = new export_request('site', 0, 0, 'prod');
        $settings = '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>';
        $block = "<?php\n\$denylist = [];\n\$denylist[] = 'mod_chat';\n"
            . "\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = "
            . 'implode("' . chr(92) . 'n", $denylist);' . "\n";
        $string = "<?php\n\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = 'mod_swordfish';\n";

        $table = $this->table($settings, ['common.php' => $block], '<MOD><WIKI>0</WIKI></MOD>');
        $choices = [['key' => 'd:mod_wiki', 'kind' => 'forced']];
        $context = export_page::files_context($request, $table, $table->build($choices), $choices, false);
        $this->assertSame([['key' => 'mod_chat']], $context['files'][0]['comparison']['removed']['keys']);
        $this->assertNull($context['files'][1]['comparison']);
        $this->assertFalse($context['hasreplacescommon']);

        $table = $this->table($settings, ['common.php' => $string], '<MOD><WIKI>0</WIKI></MOD>');
        $context = export_page::files_context($request, $table, $table->build($choices), $choices, true);
        $this->assertTrue($context['hasreplacescommon']);
        $this->assertSame(
            [['text' => 'Line 2 of common.php sets tool_configascode/plugindenylist in a way this page cannot read; '
                . 'the list of disabled plugins in the new forced file replaces it.']],
            $context['replacescommon']
        );
        $this->assertStringNotContainsString('swordfish', serialize($context));
    }
}
