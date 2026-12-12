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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\presetshelper;

/**
 * The export table and its file builder: values only from the server, refused rows never sent or built, the deployed
 * files' choices as the starting point.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(export_table::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class export_table_test extends advanced_testcase {
    /** The guard every policy starts with. */
    private const GUARD = "defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();";

    /**
     * Loads the fixture.
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../fixtures/testable_policy_reader.php');
    }

    /**
     * A table of a preset with the given ADMIN_SETTINGS and PLUGINS sections, over a policy directory holding the given
     * files, built as the administrator.
     *
     * @param string $settings XML of the ADMIN_SETTINGS sections.
     * @param array $files Policy file names and contents.
     * @param string $plugins XML of the PLUGINS sections.
     * @param bool $login Whether to switch to the administrator, which replaces the admin tree.
     * @return export_table
     */
    private function table(string $settings, array $files = [], string $plugins = '', bool $login = true): export_table {
        $this->resetAfterTest();
        if ($login) {
            $this->setAdminUser();
        }
        $xml = '<?xml version="1.0"?><PRESET><ADMIN_SETTINGS>' . $settings . '</ADMIN_SETTINGS><PLUGINS>' . $plugins
            . '</PLUGINS></PRESET>';
        $rules = new presetshelper(policy_export::source_file($xml, 'Site preset'));
        $reader = new testable_policy_reader($rules);
        $reader->directory = make_request_directory();
        foreach ($files as $name => $text) {
            file_put_contents($reader->directory . '/' . $name, $text);
        }
        return new export_table($rules, $reader, 'Production');
    }

    /**
     * Every row of a table, by key.
     *
     * @param array $table The result of get_table().
     * @return array
     */
    private static function rows(array $table): array {
        $rows = [];
        foreach ($table['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                $rows[$row['key']] = $row + ['section' => $section['type']];
            }
        }
        return $rows;
    }

    /**
     * Calls build() and returns the error code it refused with, or null with the result.
     *
     * @param export_table $table The table.
     * @param array $choices The choices.
     * @return array The error code (or null) and the result (or null).
     */
    private static function try_build(export_table $table, array $choices): array {
        try {
            return [null, $table->build($choices)];
        } catch (moodle_exception $e) {
            return [$e->errorcode, null];
        }
    }

    /**
     * A value posted beside a choice is dropped: the file holds the source's value.
     */
    public function test_builder_ignores_a_posted_value(): void {
        $table = $this->table('<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>');

        $result = $table->build([
            ['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => false, 'value' => "0; system('id'); //"],
        ]);

        $this->assertStringContainsString('$CFG->forcelogin = 1;', $result['forced']['content']);
        $this->assertStringNotContainsString('system', $result['forced']['content']);
        $this->assertSame('prod.php', $result['forced']['filename']);
        $this->assertNull($result['initial']);
    }

    /**
     * A key the table does not list is refused before any file is built; the control, a listed key, builds.
     */
    public function test_builder_refuses_an_unknown_key(): void {
        $table = $this->table('<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN><ALLOWEMOJIPICKER>1</ALLOWEMOJIPICKER></SETTINGS></NONE>');

        [$error, $result] = self::try_build($table, [['key' => 's:none/forcelogin', 'kind' => 'forced']]);
        $this->assertNull($error);
        $this->assertStringContainsString('$CFG->forcelogin = 1;', $result['forced']['content']);

        foreach (['s:none/enablebadges', 's:none/forcelogin ', 'none/forcelogin', 'd:mod_forum', ''] as $key) {
            [$error, $result] = self::try_build($table, [
                ['key' => 's:none/forcelogin', 'kind' => 'forced'],
                ['key' => $key, 'kind' => 'forced'],
            ]);
            $this->assertSame('export_unknownsetting', $error, $key);
            $this->assertNull($result);
        }
    }

    /**
     * A row the rules refuse (a secret, a path, a stored file of the source) is listed but cannot be built; the
     * control beside it builds.
     */
    public function test_builder_refuses_a_refused_row(): void {
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN><SMTPPASS>Hunter2</SMTPPASS><PATHTOPHP>/bin/sh</PATHTOPHP></SETTINGS>'
            . '</NONE><CORE_ADMIN><SETTINGS><LOGO>/logo.png</LOGO></SETTINGS></CORE_ADMIN>'
        );
        $rows = self::rows($table->get_table());
        $this->assertSame(presetshelper::REFUSAL_SECRET, $rows['s:none/smtppass']['refusal']);
        $this->assertSame(presetshelper::REFUSAL_PATH, $rows['s:none/pathtophp']['refusal']);
        $this->assertSame(presetshelper::REFUSAL_STORED_FILE, $rows['s:core_admin/logo']['refusal']);

        [$error] = self::try_build($table, [['key' => 's:none/forcelogin', 'kind' => 'initial']]);
        $this->assertNull($error);
        foreach (['s:none/smtppass', 's:none/pathtophp', 's:core_admin/logo'] as $key) {
            foreach (['forced', 'initial', 'leaveout'] as $kind) {
                [$error, $result] = self::try_build($table, [['key' => $key, 'kind' => $kind]]);
                $this->assertSame('export_refusedsetting', $error, $key . ' ' . $kind);
                $this->assertNull($result);
            }
        }
    }

    /**
     * Malformed choices are refused as a whole; the control, the same row chosen well, builds.
     *
     * @param array $choices The choices posted.
     */
    #[DataProvider('invalid_choices_provider')]
    public function test_builder_refuses_invalid_choices(array $choices): void {
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN><ENABLEBADGES>1</ENABLEBADGES></SETTINGS></NONE>',
            [],
            '<MOD><FORUM>0</FORUM></MOD>'
        );
        [$error] = self::try_build($table, [
            ['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => false],
            ['key' => 'd:mod_forum', 'kind' => 'forced'],
        ]);
        $this->assertNull($error);

        [$error, $result] = self::try_build($table, $choices);

        $this->assertSame('export_invalidchoice', $error);
        $this->assertNull($result);
    }

    /**
     * Choices the builder refuses.
     *
     * @return array
     */
    public static function invalid_choices_provider(): array {
        return [
            'unknown kind' => [[['key' => 's:none/forcelogin', 'kind' => 'locked']]],
            'kind of another type' => [[['key' => 's:none/forcelogin', 'kind' => 1]]],
            'keep without a deployed value' => [[['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => true]]],
            'keep that is not a boolean' => [[['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => 'yes']]],
            'the same key twice' => [[
                ['key' => 's:none/forcelogin', 'kind' => 'forced'],
                ['key' => 's:none/forcelogin', 'kind' => 'initial'],
            ]],
            'a choice that is no array' => [['s:none/forcelogin']],
            'no key' => [[['kind' => 'forced']]],
            'more choices than rows' => [[
                ['key' => 's:none/forcelogin', 'kind' => 'forced'],
                ['key' => 's:none/enablebadges', 'kind' => 'forced'],
                ['key' => 'd:mod_forum', 'kind' => 'forced'],
                ['key' => 's:none/notlisted', 'kind' => 'forced'],
            ]],
        ];
    }

    /**
     * Refused rows carry no value, default or deployed value at all; themes other than Boost are no rows and are
     * listed; nothing of a secret reaches the table.
     */
    public function test_rows_carry_no_refused_value(): void {
        $table = $this->table(
            '<NONE><SETTINGS><SMTPPASS>Hunter2-name</SMTPPASS><SUPPORTPAGE>https://u:Hunter2-url@x.example</SUPPORTPAGE>'
            . '<FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>'
            . '<THEME_CLASSIC><SETTINGS><BRANDCOLOR>Hunter2-theme</BRANDCOLOR></SETTINGS></THEME_CLASSIC>'
            . '<THEME_BOOST><SETTINGS><BRANDCOLOR>#f00</BRANDCOLOR></SETTINGS></THEME_BOOST>',
            ['prod.php' => "<?php\n\$CFG->smtppass = 'Hunter2-file';\n\$CFG->forcelogin = 0;\n"]
        );

        $data = $table->get_table();
        $rows = self::rows($data);

        $this->assertStringNotContainsString('Hunter2', json_encode($data));
        foreach (['s:none/smtppass', 's:none/supportpage'] as $key) {
            $this->assertSame(presetshelper::REFUSAL_SECRET, $rows[$key]['refusal']);
            $this->assertNull($rows[$key]['value']);
            $this->assertNull($rows[$key]['default']);
            $this->assertSame([], $rows[$key]['kinds']);
        }
        $this->assertSame('1', $rows['s:none/forcelogin']['value']['text']);
        $this->assertSame('#f00', $rows['s:theme_boost/brandcolor']['value']['text']);
        $this->assertArrayNotHasKey('s:theme_classic/brandcolor', $rows);
        $this->assertSame(['theme_classic'], $data['themes']);
        $this->assertSame([2 => 'none/smtppass'], array_column($data['deployed']['env']['unread'], 'name', 'line'));
    }

    /**
     * A value over the excerpt length, or on more than one line, is sent as an excerpt with its length and line count;
     * the secret check still reads the whole value, past the excerpt.
     */
    public function test_long_values_are_sent_as_excerpts(): void {
        $long = str_repeat('a', 70) . 'TAIL';
        $hiddensecret = str_repeat('b', 70) . ' https://u:p@x.example';
        $table = $this->table(
            '<NONE><SETTINGS><ADDITIONALHTMLHEAD>' . $long . '</ADDITIONALHTMLHEAD>'
            . '<ADDITIONALHTMLFOOTER>' . "first\nsecond" . '</ADDITIONALHTMLFOOTER>'
            . '<SUPPORTPAGE>' . $hiddensecret . '</SUPPORTPAGE></SETTINGS></NONE>'
        );

        $data = $table->get_table();
        $rows = self::rows($data);

        $this->assertStringNotContainsString('TAIL', json_encode($data));
        $this->assertSame(
            ['text' => str_repeat('a', 60), 'truncated' => true, 'length' => 74, 'lines' => 1],
            $rows['s:none/additionalhtmlhead']['value']
        );
        $this->assertSame(
            ['text' => 'first', 'truncated' => true, 'length' => 12, 'lines' => 2],
            $rows['s:none/additionalhtmlfooter']['value']
        );
        $this->assertSame(presetshelper::REFUSAL_SECRET, $rows['s:none/supportpage']['refusal']);
        $this->assertSame([presetshelper::REVIEW_MARKUP], $rows['s:none/additionalhtmlhead']['review']);

        $result = $table->build([['key' => 's:none/additionalhtmlhead', 'kind' => 'forced']]);
        $this->assertStringContainsString("\$CFG->additionalhtmlhead = '" . $long . "';", $result['forced']['content']);
        $this->assertContains(
            presetshelper::review_message(presetshelper::REVIEW_MARKUP, 'none', 'additionalhtmlhead'),
            $result['messages']
        );
    }

    /**
     * The default column is core's own default (the setting's defaultsetting property), not the custom default
     * local/defaults.php gives get_defaultsetting(), which is asserted first.
     */
    public function test_core_default_read_despite_a_custom_default(): void {
        global $ADMIN, $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $root = admin_get_root(false, true);
        $saved = $ADMIN->custom_defaults;
        $ADMIN->custom_defaults = ['moodle' => ['forcelogin' => '0']];
        try {
            $this->assertSame('0', $root->locate('loginsettings')->settings->forcelogin->get_defaultsetting());

            // No second login: it would replace the tree, and the custom default with it.
            $xml = '<NONE><SETTINGS><FORCELOGIN>0</FORCELOGIN></SETTINGS></NONE>';
            $rows = self::rows($this->table($xml, [], '', false)->get_table());

            // The table read this very tree, so the custom default was there to be read.
            $this->assertSame($root, admin_get_root(false, true));
            $this->assertSame('1', $rows['s:none/forcelogin']['default']['text']);
            $this->assertTrue($rows['s:none/forcelogin']['changed']);
            $this->assertSame('loginsettings', $rows['s:none/forcelogin']['page']);
            $this->assertSame('page', $rows['s:none/forcelogin']['section']);
        } finally {
            $ADMIN->custom_defaults = $saved;
        }
    }

    /**
     * A heading of the administration stores nothing, so the table does not list it; the setting beside it is listed.
     */
    public function test_display_only_elements_are_not_listed(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $xml = '<NONE><SETTINGS><ADDITIONALHTML_HEADING>1</ADDITIONALHTML_HEADING><ADDITIONALHTMLHEAD>x</ADDITIONALHTMLHEAD>'
            . '</SETTINGS></NONE>';
        $rows = self::rows($this->table($xml)->get_table());

        $settings = admin_get_root(false, true)->locate('additionalhtml')->settings;
        $this->assertTrue($settings->additionalhtml_heading->nosave);
        $this->assertArrayHasKey('s:none/additionalhtmlhead', $rows);
        $this->assertArrayNotHasKey('s:none/additionalhtml_heading', $rows);
    }

    /**
     * A new export starts from the deployed files: rows take the kind their environment file gives them, differences
     * are flagged, settings only the files know get rows of their own, and a setting of the common file stays out.
     * Building takes the source's value unless the row keeps the file's.
     */
    public function test_rows_start_from_the_deployed_files(): void {
        $implode = "\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = "
            . 'implode("' . chr(92) . 'n", $denylist);';
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN><ENABLEBADGES>1</ENABLEBADGES><ENABLEBLOGS>1</ENABLEBLOGS>'
            . '<ALLOWEMOJIPICKER>1</ALLOWEMOJIPICKER></SETTINGS></NONE><MOD_GONE><SETTINGS><Y>2</Y></SETTINGS></MOD_GONE>',
            [
                'prod.php' => implode("\n", [
                    '<?php',
                    self::GUARD,
                    "require_once(__DIR__ . '/common.php');",
                    '$CFG->forcelogin = 0;',
                    '$CFG->allowemojipicker = 1;',
                    "\$CFG->forced_plugin_settings['mod_gone']['x'] = 'kept';",
                    '$denylist = [];',
                    "\$denylist[] = 'mod_forum';",
                    $implode,
                    '',
                ]),
                'common.php' => "<?php\n\$CFG->enableblogs = 0;\n",
                'prod.initial.php' => "<?php\n\$defaults['moodle']['enablebadges'] = 0;\n",
            ]
        );

        $rows = self::rows($table->get_table());

        $this->assertSame('forced', $rows['s:none/forcelogin']['choice']);
        $this->assertSame(['kind' => 'forced', 'value' => ['text' => '0', 'truncated' => false, 'length' => 1, 'lines' => 1],
            'differs' => true, 'difference' => null], $rows['s:none/forcelogin']['deployed']);
        $this->assertFalse($rows['s:none/allowemojipicker']['deployed']['differs']);
        $this->assertSame('initial', $rows['s:none/enablebadges']['choice']);
        $this->assertSame('leaveout', $rows['s:none/enableblogs']['choice']);
        $this->assertTrue($rows['s:none/enableblogs']['incommon']);
        $this->assertNull($rows['s:none/enableblogs']['deployed']);
        $this->assertSame('fileonly', $rows['s:mod_gone/x']['section']);
        $this->assertSame('forced', $rows['s:mod_gone/x']['choice']);
        $this->assertFalse($rows['s:mod_gone/x']['insource']);
        $this->assertSame('notintree', $rows['s:mod_gone/y']['section']);
        $this->assertSame('plugins', $rows['d:mod_forum']['section']);
        $this->assertSame('forced', $rows['d:mod_forum']['choice']);
        $this->assertSame(['initial', 'forced', 'leaveout'], $rows['d:mod_forum']['kinds']);

        $choices = [
            ['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => false],
            ['key' => 's:mod_gone/x', 'kind' => 'forced'],
            ['key' => 'd:mod_forum', 'kind' => 'forced'],
            ['key' => 's:none/enablebadges', 'kind' => 'initial'],
        ];
        $current = $table->build($choices);
        $choices[0]['keep'] = true;
        $kept = $table->build($choices);

        $this->assertStringContainsString('$CFG->forcelogin = 1;', $current['forced']['content']);
        $this->assertStringContainsString('$CFG->forcelogin = 0;', $kept['forced']['content']);
        $this->assertStringContainsString("\$CFG->forced_plugin_settings['mod_gone']['x'] = 'kept';", $kept['forced']['content']);
        $this->assertStringContainsString("\$denylist[] = 'mod_forum';", $kept['forced']['content']);
        $this->assertStringContainsString("\$defaults['moodle']['enablebadges'] = 1;", $kept['initial']['content']);
        $this->assertSame('prod.initial.php', $kept['initial']['filename']);
        $this->assertSame(
            ['added' => [], 'changed' => ['s:none/forcelogin'], 'removed' => ['s:none/allowemojipicker']],
            $current['comparison']['forced']
        );
        $this->assertSame(
            ['added' => [], 'changed' => [], 'removed' => ['s:none/allowemojipicker']],
            $kept['comparison']['forced']
        );
        $this->assertSame(['added' => [], 'changed' => ['s:none/enablebadges'], 'removed' => []], $kept['comparison']['initial']);
    }

    /**
     * The lines a deployed file holds that no table row can carry are reported by line (and name, for an assignment)
     * without values, by the table and by every build; a build with nothing marked produces no file.
     */
    public function test_unread_lines_are_reported_and_nothing_marked_builds_nothing(): void {
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>',
            ['prod.php' => "<?php\n\$CFG->forcelogin = 1;\nif (true) { \$CFG->x = 1; }\n\$CFG->smtppass = 'Hunter2';\n"]
        );

        $result = $table->build([]);

        $this->assertNull($result['forced']);
        $this->assertNull($result['initial']);
        // A statement that is no single assignment has no name to report.
        $this->assertSame([3 => null, 4 => 'none/smtppass'], array_column($result['unread']['env'], 'name', 'line'));
        $this->assertSame(['added' => [], 'changed' => [], 'removed' => ['s:none/forcelogin']], $result['comparison']['forced']);
        $this->assertStringNotContainsString('Hunter2', json_encode($result));
    }

    /**
     * The generated initial file is core's local/defaults.php format behind the guard, and passes its own token check;
     * the forced file keeps the converter's shape.
     */
    public function test_initial_file_shape(): void {
        $table = $this->table('<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>'
            . '<MOD_LESSON><SETTINGS><MAXANSWERS>4</MAXANSWERS></SETTINGS></MOD_LESSON>');

        $result = $table->build([
            ['key' => 's:none/forcelogin', 'kind' => 'initial'],
            ['key' => 's:mod_lesson/maxanswers', 'kind' => 'initial'],
        ]);

        $content = $result['initial']['content'];
        $this->assertStringContainsString(self::GUARD . "\nrequire(__DIR__ . '/common.initial.php');\n", $content);
        $this->assertStringContainsString(
            "\$defaults['moodle']['forcelogin'] = 1;\n\$defaults['mod_lesson']['maxanswers'] = 4;",
            $content
        );
        $this->assertStringContainsString(' * Source preset: Site preset.xml', $content);
        $this->assertStringNotContainsString('$CFG', $content);
        $this->assertNull($result['forced']);
    }

    /**
     * The plugins the deployed common.php disables are rows that start forced, flagged as in common, so the list the
     * new forced file writes, which replaces the common one, still holds them. The control: left out, the new list
     * does not hold them.
     */
    public function test_plugins_the_common_file_disables_stay_in_the_new_list(): void {
        $common = implode("\n", [
            '<?php',
            self::GUARD,
            '$denylist = [];',
            "\$denylist[] = 'mod_chat';",
            "\$denylist[] = 'mod_forum';",
            "\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = "
                . 'implode("' . chr(92) . 'n", $denylist);',
            '',
        ]);
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>',
            ['common.php' => $common],
            '<MOD><FORUM>0</FORUM><WIKI>0</WIKI></MOD>'
        );

        $rows = self::rows($table->get_table());

        foreach (['d:mod_chat' => false, 'd:mod_forum' => true] as $key => $insource) {
            $this->assertSame('forced', $rows[$key]['choice'], $key);
            $this->assertTrue($rows[$key]['incommon'], $key);
            $this->assertSame($insource, $rows[$key]['insource'], $key);
        }
        $this->assertSame('leaveout', $rows['d:mod_wiki']['choice']);

        $choices = [];
        foreach ($rows as $key => $row) {
            if ($row['choice'] !== 'leaveout') {
                $choices[] = ['key' => $key, 'kind' => $row['choice']];
            }
        }
        $content = $table->build($choices)['forced']['content'];
        $this->assertStringContainsString("\$denylist[] = 'mod_chat';", $content);
        $this->assertStringContainsString("\$denylist[] = 'mod_forum';", $content);

        $without = $table->build([['key' => 'd:mod_wiki', 'kind' => 'forced']])['forced']['content'];
        $this->assertStringNotContainsString('mod_chat', $without);
    }

    /**
     * A plugin row offers initial: marked so, it goes to the initial file's denylist block and not to the forced list,
     * through the initial file's token check; deployed, the two files read back as the same choices, and the initial
     * plugin lists the task would apply hold exactly that plugin.
     */
    public function test_a_plugin_row_goes_to_the_initial_denylist_and_reads_back(): void {
        $settings = '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>';
        $plugins = '<MOD><FORUM>0</FORUM><WIKI>0</WIKI></MOD>';
        $table = $this->table($settings, [], $plugins);
        $this->assertSame(['initial', 'forced', 'leaveout'], self::rows($table->get_table())['d:mod_forum']['kinds']);

        $result = $table->build([
            ['key' => 'd:mod_forum', 'kind' => 'initial'],
            ['key' => 'd:mod_wiki', 'kind' => 'forced'],
            ['key' => 's:none/forcelogin', 'kind' => 'initial'],
        ]);

        $initial = $result['initial']['content'];
        $forced = $result['forced']['content'];
        $this->assertStringContainsString("\$initialdenylist = [];\n\$initialdenylist[] = 'mod_forum';\n", $initial);
        $this->assertStringNotContainsString('mod_wiki', $initial);
        $this->assertStringContainsString("\$denylist[] = 'mod_wiki';", $forced);
        $this->assertStringNotContainsString('mod_forum', $forced);
        $this->assertSame(
            ['added' => ['s:none/forcelogin', 'd:mod_forum'], 'changed' => [], 'removed' => []],
            $result['comparison']['initial']
        );

        $files = ['prod.initial.php' => $initial, 'prod.php' => $forced];
        $again = $this->table($settings, $files, $plugins);
        $rows = self::rows($again->get_table());

        $this->assertSame('initial', $rows['d:mod_forum']['choice']);
        $this->assertSame('forced', $rows['d:mod_wiki']['choice']);
        $this->assertSame('initial', $rows['s:none/forcelogin']['choice']);
        $this->assertSame([], $again->get_table()['deployed']['envinitial']['unread']);
        $reader = new testable_policy_reader(new presetshelper('unused.xml'));
        $reader->directory = make_request_directory();
        file_put_contents($reader->directory . '/prod.initial.php', $initial);
        $read = $reader->read('prod')['files'];
        $lists = initial_plugin_lists::resolve($read['commoninitial'], $read['envinitial']);
        $this->assertSame(['mod_forum'], $lists['denylist']['entries']);
        $this->assertSame([], $lists['allowlist']['entries']);
    }

    /**
     * The plugins the deployed common initial file disables start initial, flagged as in common, while the environment's
     * initial file sets no list of its own; a new initial list that leaves one out names it as removed. The control: an
     * empty list of the environment's own replaces the common one, and the row starts left out.
     */
    public function test_plugins_the_common_initial_file_disables_start_initial(): void {
        $common = "<?php\n\$initialdenylist = [];\n\$initialdenylist[] = 'mod_chat';\n";
        $settings = '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>';
        $table = $this->table($settings, ['common.initial.php' => $common], '<MOD><WIKI>0</WIKI></MOD>');

        $row = self::rows($table->get_table())['d:mod_chat'];

        $this->assertSame('initial', $row['choice']);
        $this->assertTrue($row['incommon']);
        $built = $table->build([['key' => 'd:mod_wiki', 'kind' => 'initial']]);
        $this->assertSame(['d:mod_chat'], $built['comparison']['initial']['removed']);

        $own = $this->table(
            $settings,
            ['common.initial.php' => $common, 'prod.initial.php' => "<?php\n\$initialdenylist = [];\n"],
            '<MOD><WIKI>0</WIKI></MOD>'
        );

        $this->assertSame('leaveout', self::rows($own->get_table())['d:mod_chat']['choice']);
        $this->assertSame([], $own->build([['key' => 'd:mod_wiki', 'kind' => 'initial']])['comparison']['initial']['removed']);
    }

    /**
     * A plugin both deployed environment files disable starts forced and is flagged as in both; the initial line is
     * reported as one the new files cannot both keep.
     */
    public function test_a_plugin_in_both_lists_starts_forced(): void {
        $implode = "\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = "
            . 'implode("' . chr(92) . 'n", $denylist);';
        $table = $this->table('<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>', [
            'prod.php' => implode("\n", ['<?php', '$denylist = [];', "\$denylist[] = 'mod_forum';", $implode, '']),
            'prod.initial.php' => "<?php\n\$initialdenylist = [];\n\$initialdenylist[] = 'mod_forum';\n",
        ]);

        $view = $table->get_table();
        $row = self::rows($view)['d:mod_forum'];

        $this->assertSame('forced', $row['choice']);
        $this->assertTrue($row['inboth']);
        $this->assertSame([['line' => 3, 'name' => 'mod_forum', 'reason' => 'both']], $view['lost']['envinitial']);
    }

    /**
     * A source section named 'moodle' is never offered as initial, which would land among core's own custom defaults
     * and which the renderer refuses; forced is, and core's own section keeps all three.
     */
    public function test_a_section_named_moodle_is_never_initial(): void {
        $table = $this->table(
            '<MOODLE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></MOODLE>'
            . '<NONE><SETTINGS><ENABLEBADGES>1</ENABLEBADGES></SETTINGS></NONE>'
        );

        $rows = self::rows($table->get_table());

        $this->assertSame(['forced', 'leaveout'], $rows['s:moodle/forcelogin']['kinds']);
        $this->assertSame(['initial', 'forced', 'leaveout'], $rows['s:none/enablebadges']['kinds']);
        [$error] = self::try_build($table, [['key' => 's:moodle/forcelogin', 'kind' => 'initial']]);
        $this->assertSame('export_invalidchoice', $error);
        [$error] = self::try_build($table, [['key' => 's:moodle/forcelogin', 'kind' => 'forced']]);
        $this->assertNull($error);
    }

    /**
     * The lines of the deployed files that a table row cannot carry are listed, by the table and by a build: every line
     * of a setting whose value in the source is refused, and the initial line of a setting both files declare. A
     * setting one file declares and the source can export is not listed.
     */
    public function test_lines_a_row_cannot_carry_are_listed(): void {
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN><ENABLEBADGES>1</ENABLEBADGES>'
            . '<SUPPORTPAGE>https://u:Hunter2@x.example</SUPPORTPAGE></SETTINGS></NONE>',
            [
                'prod.php' => "<?php\n\$CFG->supportpage = 'https://x.example';\n\$CFG->forcelogin = 0;\n",
                'prod.initial.php' => "<?php\n\$defaults['moodle']['forcelogin'] = 1;\n\$defaults['moodle']['enablebadges'] = 0;\n",
            ]
        );

        $data = $table->get_table();
        $rows = self::rows($data);

        $this->assertSame(['forced'], $rows['s:none/supportpage']['lostfrom']);
        $this->assertFalse($rows['s:none/supportpage']['inboth']);
        $this->assertSame([], $rows['s:none/forcelogin']['lostfrom']);
        $this->assertTrue($rows['s:none/forcelogin']['inboth']);
        $this->assertFalse($rows['s:none/enablebadges']['inboth']);
        $expected = [
            'env' => [['line' => 2, 'name' => 'none/supportpage', 'reason' => export_table::LOST_REFUSED]],
            'envinitial' => [['line' => 2, 'name' => 'none/forcelogin', 'reason' => export_table::LOST_BOTH]],
        ];
        $this->assertSame($expected, $data['lost']);
        $this->assertSame($expected, $table->build([])['lost']);
    }

    /**
     * The entries of the deployed initial allowlist, which no row carries and the new initial file would drop, are listed
     * as lines to copy by hand; the initial denylist beside them is carried by its rows and not listed.
     */
    public function test_the_initial_allowlist_is_listed_as_lines_to_copy(): void {
        $table = $this->table('<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>', [
            'prod.initial.php' => implode("\n", [
                '<?php',
                '$initialdenylist = [];',
                "\$initialdenylist[] = 'mod_wiki';",
                '$initialallowlist = [];',
                "\$initialallowlist[] = 'format_topics';",
                "\$initialallowlist[] = 'format_weeks';",
                '',
            ]),
        ]);

        $expected = [
            ['line' => 5, 'name' => 'format_topics', 'reason' => export_table::LOST_HANDWRITTEN],
            ['line' => 6, 'name' => 'format_weeks', 'reason' => export_table::LOST_HANDWRITTEN],
        ];
        $this->assertSame($expected, $table->get_table()['lost']['envinitial']);
        $this->assertSame($expected, $table->build([])['lost']['envinitial']);
        $this->assertSame('initial', self::rows($table->get_table())['d:mod_wiki']['choice']);
    }

    /**
     * Restoring posted choices drops the ones that cannot be built (unknown, refused, a kind the row does not accept,
     * no choice at all) and counts them; a 'keep' with no deployed value is cleared, not dropped.
     */
    public function test_restorable_choices_drop_what_cannot_be_built(): void {
        $table = $this->table(
            '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN><ENABLEBADGES>1</ENABLEBADGES><SMTPPASS>Hunter2</SMTPPASS>'
            . '</SETTINGS></NONE>'
        );

        [$choices, $dropped] = $table->restorable_choices([
            ['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => true, 'value' => 'x'],
            ['key' => 's:none/enablebadges', 'kind' => 'initial'],
            ['key' => 's:none/gone', 'kind' => 'forced'],
            ['key' => 's:none/smtppass', 'kind' => 'forced'],
            ['key' => 's:none/enablebadges', 'kind' => 'locked'],
            'forced',
        ]);

        $this->assertSame([
            ['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => false],
            ['key' => 's:none/enablebadges', 'kind' => 'initial', 'keep' => false],
        ], $choices);
        $this->assertSame(4, $dropped);
        [$error] = self::try_build($table, $choices);
        $this->assertNull($error);
    }

    /**
     * A forced file's denylist block for the given components.
     *
     * @param string ...$components Components to disable.
     * @return string PHP text.
     */
    private static function denylist_file(string ...$components): string {
        $lines = ['<?php', '$denylist = [];'];
        foreach ($components as $component) {
            $lines[] = "\$denylist[] = '{$component}';";
        }
        $lines[] = "\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = "
            . 'implode("' . chr(92) . 'n", $denylist);';
        return implode("\n", $lines) . "\n";
    }

    /**
     * When the deployed environment file writes a list of its own, readable or not, the common list is not in effect
     * there: a plugin only the common file disables starts left out. The control: with no list of its own, forced.
     */
    public function test_a_common_plugin_is_not_forced_over_the_environments_own_list(): void {
        $string = "<?php\n\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = 'mod_wiki';\n";
        $cases = [
            'no environment file' => [[], 'forced'],
            'no list of its own' => [['prod.php' => "<?php\n\$CFG->forcelogin = 1;\n"], 'forced'],
            'its own block' => [['prod.php' => self::denylist_file('mod_wiki')], 'leaveout'],
            'its own list as a string' => [['prod.php' => $string], 'leaveout'],
        ];

        foreach ($cases as $case => [$files, $expected]) {
            $table = $this->table(
                '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>',
                $files + ['common.php' => self::denylist_file('mod_chat')]
            );
            $row = self::rows($table->get_table())['d:mod_chat'];
            $this->assertSame($expected, $row['choice'], $case);
            $this->assertTrue($row['incommon'], $case);
        }
    }

    /**
     * A new list that drops plugins the common file disables names them as removed, with no environment file at all;
     * not when it keeps them, writes no list, or the environment already had a list of its own.
     */
    public function test_common_plugins_a_new_list_drops_are_named_as_removed(): void {
        $settings = '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>';
        $plugins = '<MOD><WIKI>0</WIKI></MOD>';
        $common = ['common.php' => self::denylist_file('mod_chat', 'mod_forum')];
        $wiki = ['key' => 'd:mod_wiki', 'kind' => 'forced'];
        $chat = ['key' => 'd:mod_chat', 'kind' => 'forced'];
        $table = $this->table($settings, $common, $plugins);

        $this->assertSame(['d:mod_chat', 'd:mod_forum'], $table->build([$wiki])['comparison']['forced']['removed']);
        $this->assertSame(['d:mod_forum'], $table->build([$wiki, $chat])['comparison']['forced']['removed']);
        $nolist = $table->build([['key' => 's:none/forcelogin', 'kind' => 'forced']]);
        $this->assertSame([], $nolist['comparison']['forced']['removed']);

        $own = $this->table($settings, $common + ['prod.php' => self::denylist_file('mod_wiki')], $plugins);
        $this->assertSame([], $own->build([$wiki])['comparison']['forced']['removed']);
    }

    /**
     * A list the common file sets in a way the reader cannot read is reported, by line and name, when the new forced
     * file writes a list; not when it writes none, and not for a common block that reads.
     */
    public function test_an_unreadable_common_list_is_reported_when_a_new_list_replaces_it(): void {
        $settings = '<NONE><SETTINGS><FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE>';
        $plugins = '<MOD><WIKI>0</WIKI></MOD>';
        $wiki = ['key' => 'd:mod_wiki', 'kind' => 'forced'];
        $string = "<?php\n\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = 'mod_chat';\n";
        $entry = str_replace("'mod_chat'", 'getenv(\'X\')', self::denylist_file('mod_chat'));
        $table = $this->table($settings, ['common.php' => $string], $plugins);

        $this->assertSame(
            [['line' => 2, 'name' => 'tool_configascode/plugindenylist']],
            $table->build([$wiki])['replacescommon']
        );
        $this->assertSame([], $table->build([['key' => 's:none/forcelogin', 'kind' => 'forced']])['replacescommon']);

        $block = $this->table($settings, ['common.php' => $entry], $plugins);
        $this->assertSame([['line' => 3, 'name' => 'denylist']], $block->build([$wiki])['replacescommon']);
        $readable = $this->table($settings, ['common.php' => self::denylist_file('mod_chat')], $plugins);
        $this->assertSame([], $readable->build([$wiki])['replacescommon']);
    }

    /**
     * The initial file holds each value in the form core reads: an array for a multiple choice and a duration, while the
     * forced file keeps the stored string. A deployed initial array that says the same is not a change.
     */
    public function test_initial_values_take_the_form_core_reads(): void {
        $settings = '<NONE><SETTINGS><SHOWUSERIDENTITY>email,idnumber</SHOWUSERIDENTITY>'
            . '<USERFILTERSDEFAULT>realname</USERFILTERSDEFAULT></SETTINGS></NONE>'
            . '<TOOL_DATAPRIVACY><SETTINGS><PRIVACYREQUESTEXPIRY>604800</PRIVACYREQUESTEXPIRY></SETTINGS></TOOL_DATAPRIVACY>';
        $table = $this->table($settings, ['prod.initial.php' => implode("\n", [
            '<?php',
            "\$defaults['moodle']['showuseridentity'] = ['idnumber' => 1, 'email' => 1];",
            '',
        ])]);
        $choices = [
            ['key' => 's:none/showuseridentity', 'kind' => 'initial'],
            ['key' => 's:none/userfiltersdefault', 'kind' => 'initial'],
            ['key' => 's:tool_dataprivacy/privacyrequestexpiry', 'kind' => 'initial'],
        ];

        $row = self::rows($table->get_table())['s:none/showuseridentity'];
        $result = $table->build($choices);

        $this->assertFalse($row['deployed']['differs']);
        $this->assertStringContainsString(
            "\$defaults['moodle']['showuseridentity'] = ['email' => 1, 'idnumber' => 1];",
            $result['initial']['content']
        );
        $this->assertStringContainsString(
            "\$defaults['moodle']['userfiltersdefault'] = ['realname'];",
            $result['initial']['content']
        );
        $this->assertStringContainsString(
            "\$defaults['tool_dataprivacy']['privacyrequestexpiry'] = ['v' => 1, 'u' => 604800];",
            $result['initial']['content']
        );

        $kept = $table->build([['key' => 's:none/showuseridentity', 'kind' => 'forced', 'keep' => true]]);
        $this->assertStringContainsString("\$CFG->showuseridentity = 'idnumber,email';", $kept['forced']['content']);
    }

    /**
     * A setting core cannot take as an initial value is offered forced or left out only, and a deployed initial line of
     * it is listed as lost; a setting beside it keeps all three.
     */
    public function test_a_setting_core_cannot_take_as_initial(): void {
        $table = $this->table(
            '<BACKUP><SETTINGS><BACKUP_AUTO_HOUR>2</BACKUP_AUTO_HOUR>'
                . '<BACKUP_AUTO_ACTIVE>0</BACKUP_AUTO_ACTIVE></SETTINGS></BACKUP>',
            ['prod.initial.php' => "<?php\n\$defaults['backup']['backup_auto_hour'] = 3;\n"]
        );

        $view = $table->get_table();
        $rows = self::rows($view);

        $this->assertSame(['forced', 'leaveout'], $rows['s:backup/backup_auto_hour']['kinds']);
        $this->assertSame('leaveout', $rows['s:backup/backup_auto_hour']['choice']);
        $this->assertSame(['initial', 'forced', 'leaveout'], $rows['s:backup/backup_auto_active']['kinds']);
        $this->assertSame(
            [['line' => 2, 'name' => 'backup/backup_auto_hour', 'reason' => export_table::LOST_UNSUPPORTED]],
            $view['lost']['envinitial']
        );
        [$error] = self::try_build($table, [['key' => 's:backup/backup_auto_hour', 'kind' => 'initial']]);
        $this->assertSame('export_invalidchoice', $error);
    }

    /**
     * A duration or a multiple choice holding core's default is not marked as changed.
     */
    public function test_an_array_default_is_compared_as_stored(): void {
        $table = $this->table('<TOOL_DATAPRIVACY><SETTINGS><PRIVACYREQUESTEXPIRY>604800</PRIVACYREQUESTEXPIRY>'
            . '</SETTINGS></TOOL_DATAPRIVACY>');

        $row = self::rows($table->get_table())['s:tool_dataprivacy/privacyrequestexpiry'];

        $this->assertSame('604800', $row['default']['text']);
        $this->assertFalse($row['changed']);
    }

    /**
     * The minutes of a time of day are a row of their own beside the hour, from the current settings of the site: forced
     * or left out, never initial, since core reads a custom default only under the hour's name. The value is the stored
     * one, a minute core's preset reader would replace with the default included.
     */
    public function test_the_minutes_of_a_time_setting_are_a_forced_row(): void {
        global $CFG;
        // The export page loads the admin library before it asks for the site's settings.
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('backup_auto_hour', 2, 'backup');
        set_config('backup_auto_minute', 7, 'backup');
        $table = export_table::from_source(...[...policy_export::site_settings_xml(), 'Production']);
        $rows = self::rows($table->get_table());

        $hour = $rows['s:backup/backup_auto_hour'];
        $minute = $rows['s:backup/backup_auto_minute'] ?? null;
        $this->assertNotNull($minute);
        $this->assertSame('7', $minute['value']['text']);
        $this->assertSame($hour['page'], $minute['page']);
        $this->assertSame(['forced', 'leaveout'], $minute['kinds']);
        $content = $table->build([
            ['key' => 's:backup/backup_auto_hour', 'kind' => 'forced'],
            ['key' => 's:backup/backup_auto_minute', 'kind' => 'forced'],
        ])['forced']['content'];
        $this->assertStringContainsString("['backup']['backup_auto_hour'] = 2;", $content);
        $this->assertStringContainsString("['backup']['backup_auto_minute'] = 7;", $content);
        [$error] = self::try_build($table, [['key' => 's:backup/backup_auto_minute', 'kind' => 'initial']]);
        $this->assertSame('export_invalidchoice', $error);
    }

    /**
     * An initial file's line for the minutes of a time of day is listed as one no row can carry: core would never read it.
     */
    public function test_an_initial_line_for_the_minutes_is_lost(): void {
        $table = $this->table(
            '<BACKUP><SETTINGS><BACKUP_AUTO_HOUR backup_auto_minute="30">2</BACKUP_AUTO_HOUR></SETTINGS></BACKUP>',
            ['prod.initial.php' => "<?php\n\$defaults['backup']['backup_auto_minute'] = 30;\n"]
        );

        $view = $table->get_table();

        $this->assertSame(['forced', 'leaveout'], self::rows($view)['s:backup/backup_auto_minute']['kinds']);
        $this->assertSame(
            [['line' => 2, 'name' => 'backup/backup_auto_minute', 'reason' => 'unsupported']],
            $view['lost']['envinitial']
        );
    }

    /**
     * The flags of a setting are rows of their own beside it, from the current settings of the site, also those core's
     * preset reader leaves out (a select with a lock, flags a plugin adds to a plain setting): forced or left out, never
     * initial, since core gives a flag its default from the code and reads no custom one.
     */
    public function test_the_flags_of_a_setting_are_forced_rows(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $flags = [
            // A checkbox with a lock, a checkbox left unlocked, a select with a lock, a plain select given flags, a
            // checkbox with an advanced flag and the grade aggregation's own flag.
            'backup/backup_general_users_locked' => ['backup/backup_general_users', '1'],
            'backup/backup_general_anonymize_locked' => ['backup/backup_general_anonymize', ''],
            'restore/restore_general_enrolments_locked' => ['restore/restore_general_enrolments', '1'],
            'assign/maxattempts_locked' => ['assign/maxattempts', '1'],
            'mod_lesson/password_adv' => ['mod_lesson/password', '1'],
            'none/grade_aggregation_flag' => ['none/grade_aggregation', '1'],
        ];
        foreach ($flags as $name => [, $value]) {
            [$plugin, $setting] = explode('/', $name);
            set_config($setting, $value, ($plugin === 'none') ? null : $plugin);
        }
        $table = export_table::from_source(...[...policy_export::site_settings_xml(), 'Production']);
        $rows = self::rows($table->get_table());

        $choices = [];
        foreach ($flags as $name => [$parent, $value]) {
            $row = $rows['s:' . $name] ?? null;
            $this->assertNotNull($row, $name);
            $this->assertSame($value, $row['value']['text'], $name);
            $this->assertSame($rows['s:' . $parent]['page'], $row['page'], $name);
            $this->assertSame(['forced', 'leaveout'], $row['kinds'], $name);
            [$error] = self::try_build($table, [['key' => 's:' . $name, 'kind' => 'initial']]);
            $this->assertSame('export_invalidchoice', $error, $name);
            $choices[] = ['key' => 's:' . $name, 'kind' => 'forced'];
        }
        $content = $table->build($choices)['forced']['content'];
        $this->assertStringContainsString("['backup']['backup_general_users_locked'] = 1;", $content);
        $this->assertStringContainsString("['backup']['backup_general_anonymize_locked'] = '';", $content);
        $this->assertStringContainsString("['restore']['restore_general_enrolments_locked'] = 1;", $content);
        $this->assertStringContainsString("['assign']['maxattempts_locked'] = 1;", $content);
        $this->assertStringContainsString("['mod_lesson']['password_adv'] = 1;", $content);
        $this->assertStringContainsString('$CFG->grade_aggregation_flag = 1;', $content);
        // Changed means ticked or unticked against core's own default, however the table spells "off".
        $this->assertTrue($rows['s:backup/backup_general_users_locked']['changed']);
        $this->assertFalse($rows['s:backup/backup_general_anonymize_locked']['changed']);
    }

    /**
     * A flag's row names the row of the setting it is stored beside and follows it, so the page lists the two together;
     * a flag listed in another section than its setting (only the deployed file declares it) names none.
     */
    public function test_a_flag_row_names_its_setting(): void {
        $table = $this->table(
            '<BACKUP><SETTINGS><BACKUP_GENERAL_USERS backup_general_users_locked="1">0</BACKUP_GENERAL_USERS>'
            . '<BACKUP_GENERAL_ANONYMIZE>0</BACKUP_GENERAL_ANONYMIZE></SETTINGS></BACKUP>',
            ['prod.php' => "<?php\n\$CFG->forced_plugin_settings['backup']['backup_general_anonymize_locked'] = 1;\n"]
        );

        $view = $table->get_table();
        $rows = self::rows($view);

        $this->assertSame('s:backup/backup_general_users', $rows['s:backup/backup_general_users_locked']['owner']);
        $this->assertNull($rows['s:backup/backup_general_users']['owner']);
        $keys = array_keys($rows);
        $at = array_search('s:backup/backup_general_users', $keys, true);
        $this->assertSame('s:backup/backup_general_users_locked', $keys[$at + 1]);
        // Its setting is a row too, in a section of its own.
        $this->assertSame('fileonly', $rows['s:backup/backup_general_anonymize_locked']['section']);
        $this->assertNotSame('fileonly', $rows['s:backup/backup_general_anonymize']['section']);
        $this->assertNull($rows['s:backup/backup_general_anonymize_locked']['owner']);
    }

    /**
     * An initial file's line for a flag is listed as one no row can carry: core would never read it.
     */
    public function test_an_initial_line_for_a_flag_is_lost(): void {
        $table = $this->table(
            '<BACKUP><SETTINGS><BACKUP_GENERAL_USERS backup_general_users_locked="1">0</BACKUP_GENERAL_USERS></SETTINGS></BACKUP>',
            ['prod.initial.php' => "<?php\n\$defaults['backup']['backup_general_users_locked'] = 1;\n"]
        );

        $view = $table->get_table();

        $this->assertSame(['forced', 'leaveout'], self::rows($view)['s:backup/backup_general_users_locked']['kinds']);
        $this->assertSame(
            [['line' => 2, 'name' => 'backup/backup_general_users_locked', 'reason' => 'unsupported']],
            $view['lost']['envinitial']
        );
    }
}
