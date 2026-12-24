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

namespace tool_configascode;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The one classification of the converter: themes other than Boost and uploaded-file settings refused at every door,
 * each refusal beside a control that is accepted.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(presetshelper::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class preset_rules_db_test extends advanced_testcase {
    /**
     * Loads the fixture.
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/fixtures/testable_presetshelper_tree.php');
        require_once(__DIR__ . '/fixtures/testable_presetshelper_unsafe.php');
    }

    /**
     * A preset file holding the given ADMIN_SETTINGS sections.
     *
     * @param string $sections XML of the sections.
     * @return string Path of the file.
     */
    private static function preset(string $sections): string {
        $path = make_request_directory() . '/preset.xml';
        file_put_contents($path, '<?xml version="1.0"?><PRESET><ADMIN_SETTINGS>' . $sections . '</ADMIN_SETTINGS></PRESET>');
        return $path;
    }

    /**
     * The converter keeps Boost's settings and leaves out another theme's, by its name alone (no tree lists
     * theme_classic here); core's settings about appearance stay.
     */
    public function test_theme_settings_left_out_beside_boost(): void {
        $this->resetAfterTest();
        $helper = new testable_presetshelper_tree(self::preset(
            '<THEME_BOOST><SETTINGS><BRANDCOLOR>#f00</BRANDCOLOR></SETTINGS></THEME_BOOST>'
            . '<THEME_CLASSIC><SETTINGS><BRANDCOLOR>#0f0</BRANDCOLOR></SETTINGS></THEME_CLASSIC>'
            . '<THEME_BOOST__X><SETTINGS><A>1</A></SETTINGS></THEME_BOOST__X>'
            . '<NONE><SETTINGS><THEME>classic</THEME><CUSTOMMENUITEMS>x</CUSTOMMENUITEMS></SETTINGS></NONE>'
        ));

        $policy = $helper->get_policy_content();

        $this->assertStringContainsString("\$CFG->forced_plugin_settings['theme_boost']['brandcolor'] = '#f00';", $policy);
        $this->assertStringNotContainsString('theme_classic', $policy);
        $this->assertStringNotContainsString('#0f0', $policy);
        $this->assertStringNotContainsString("'theme_boost/x'", $policy);
        $this->assertStringContainsString("\$CFG->theme = 'classic';", $policy);
        $this->assertStringContainsString("\$CFG->custommenuitems = 'x';", $policy);
        $this->assertSame([
            "Skipped plugin 'theme_classic': only the settings of theme_boost are exported; other themes keep their look "
                . "with their own tools.",
            "Skipped plugin 'theme_boost/x': only the settings of theme_boost are exported; other themes keep their look "
                . "with their own tools.",
        ], $helper->get_messages());
    }

    /**
     * An uploaded-file setting, decided by the class the admin tree gives it, is left out; Boost's colour on the same
     * page converts.
     */
    public function test_stored_file_setting_refused(): void {
        $this->resetAfterTest();
        $helper = new testable_presetshelper_tree(self::preset(
            '<THEME_BOOST><SETTINGS><BACKGROUNDIMAGE>/bg.png</BACKGROUNDIMAGE><BRANDCOLOR>#f00</BRANDCOLOR></SETTINGS>'
            . '</THEME_BOOST>'
        ));
        $helper->settingclassesoverride = [
            'theme_boost/backgroundimage' => \admin_setting_configstoredfile::class,
            'theme_boost/brandcolor' => \admin_setting_configcolourpicker::class,
        ];

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('bg.png', $policy);
        $this->assertStringContainsString("['theme_boost']['brandcolor'] = '#f00';", $policy);
        $this->assertSame(
            ["Skipped setting 'theme_boost/backgroundimage': it holds an uploaded file; upload the file on the site."],
            $helper->get_messages()
        );
    }

    /**
     * The real admin tree types core's logo as an uploaded file, and the converter leaves it out; an ordinary core
     * setting of the same preset converts.
     */
    public function test_stored_file_setting_of_the_real_tree_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $helper = new presetshelper(self::preset(
            '<CORE_ADMIN><SETTINGS><LOGO>/logo.png</LOGO></SETTINGS></CORE_ADMIN>'
            . '<NONE><SETTINGS><ENABLEBADGES>1</ENABLEBADGES></SETTINGS></NONE>'
        ));

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('logo.png', $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertSame(presetshelper::REFUSAL_STORED_FILE, $helper->classify('core_admin', 'logo', '/logo.png')['refusal']);
    }

    /**
     * Each refusal and review of classify(), each answered for one input while its control is accepted.
     *
     * @param array $refused Plugin, setting and value that are refused.
     * @param string $code The refusal expected.
     * @param array $accepted Plugin, setting and value of the control.
     */
    #[DataProvider('refusal_provider')]
    public function test_classify_refuses_beside_its_control(array $refused, string $code, array $accepted): void {
        $this->resetAfterTest();
        $helper = new testable_presetshelper_tree('unused.xml');
        $helper->settingclassesoverride = [
            'mod_x/upload' => \admin_setting_configstoredfile::class,
            'mod_x/key' => \admin_setting_configpasswordunmask::class,
            'mod_x/binary' => \admin_setting_configexecutable::class,
            'mod_x/text' => \admin_setting_configtext::class,
        ];

        $this->assertSame(['refusal' => $code, 'review' => []], $helper->classify(...$refused));
        $this->assertNull($helper->classify(...$accepted)['refusal']);
    }

    /**
     * Refused inputs and their controls.
     *
     * @return array
     */
    public static function refusal_provider(): array {
        return [
            'plugin name' => [['mod.x', 'a', '1'], presetshelper::REFUSAL_PLUGIN_NAME, ['mod_x', 'a', '1']],
            'plugin name with a newline' => [["mod_x\n", 'a', '1'], presetshelper::REFUSAL_PLUGIN_NAME, ['mod_x', 'a', '1']],
            'own plugin' => [['tool_configascode', 'a', '1'], presetshelper::REFUSAL_OWN_PLUGIN, ['tool_other', 'a', '1']],
            'theme' => [['theme_classic', 'a', '1'], presetshelper::REFUSAL_THEME, ['theme_boost', 'a', '1']],
            'setting name' => [['none', 'A', '1'], presetshelper::REFUSAL_SETTING_NAME, ['none', 'a', '1']],
            'setting name with a newline' => [['none', "a\n", '1'], presetshelper::REFUSAL_SETTING_NAME, ['none', 'a', '1']],
            'bootstrap' => [['none', 'wwwroot', 'x'], presetshelper::REFUSAL_BOOTSTRAP, ['mod_x', 'wwwroot', 'x']],
            'path by class' => [['mod_x', 'binary', '/bin/sh'], presetshelper::REFUSAL_PATH, ['mod_x', 'text', '/bin/sh']],
            'path by name' => [['none', 'pathtophp', 'x'], presetshelper::REFUSAL_PATH, ['none', 'phpversion', 'x']],
            'stored file' => [['mod_x', 'upload', '/a.png'], presetshelper::REFUSAL_STORED_FILE, ['mod_x', 'text', '/a.png']],
            'secret by name' => [['none', 'smtppass', 'x'], presetshelper::REFUSAL_SECRET, ['none', 'smtpuser2', 'x']],
            'licence key' => [['none', 'geoipmaxmindlicensekey', 'abc'], presetshelper::REFUSAL_SECRET,
                ['none', 'geoipmaxmindaccid', 'abc']],
            'licence key, British spelling' => [['mod_x', 'licence_key', 'abc'], presetshelper::REFUSAL_SECRET,
                ['mod_x', 'licence', 'abc']],
            'secret by class' => [['mod_x', 'key', 'x'], presetshelper::REFUSAL_SECRET, ['mod_x', 'text', 'x']],
            'secret by value' => [
                ['none', 'supportpage', 'https://u:p@example.com'],
                presetshelper::REFUSAL_SECRET,
                ['none', 'supportpage', 'https://example.com'],
            ],
        ];
    }

    /**
     * Review codes come with acceptance; the same names refused carry none.
     */
    public function test_classify_returns_review_codes(): void {
        $this->resetAfterTest();
        $helper = new presetshelper('unused.xml');

        $this->assertSame(['refusal' => null, 'review' => [presetshelper::REVIEW_MARKUP]], $helper->classify(
            'none',
            'additionalhtmlhead',
            '<script>'
        ));
        $this->assertSame([presetshelper::REVIEW_ACCESS], $helper->classify('none', 'enablewebservices', '1')['review']);
        $this->assertSame([presetshelper::REVIEW_OUTBOUND], $helper->classify('mod_x', 'serverurl', 'x')['review']);
        $this->assertSame([], $helper->classify('none', 'enablebadges', '1')['review']);
        $this->assertSame([], $helper->classify('theme_classic', 'serverurl', 'x')['review']);
    }

    /**
     * The renderers ask classify() again: a refused setting stops the text, whatever chose it; the control renders.
     */
    public function test_renderers_refuse_what_classify_refuses(): void {
        $this->resetAfterTest();
        $helper = new presetshelper('unused.xml');
        $accepted = [['plugin' => 'none', 'name' => 'forcelogin', 'value' => '1']];
        $this->assertStringContainsString('$CFG->forcelogin = 1;', $helper->render_forced_policy($accepted, ['mod_forum']));
        $this->assertStringContainsString(
            "\$defaults['moodle']['forcelogin'] = 1;",
            $helper->render_initial_policy($accepted)
        );

        $cases = [
            [['plugin' => 'theme_classic', 'name' => 'a', 'value' => '1']],
            [['plugin' => 'none', 'name' => 'smtppass', 'value' => 'x']],
            [['plugin' => 'none', 'name' => 'supportpage', 'value' => 'https://u:p@example.com']],
        ];
        $renderers = [
            'forced' => fn(array $settings): string => $helper->render_forced_policy($settings, []),
            'initial' => fn(array $settings): string => $helper->render_initial_policy($settings),
        ];
        foreach ($cases as $settings) {
            foreach ($renderers as $kind => $render) {
                try {
                    $render($settings);
                    $this->fail($kind . ' rendered ' . $settings[0]['name']);
                } catch (\moodle_exception $e) {
                    $this->assertSame('invalidgeneratedpolicy', $e->errorcode);
                }
            }
        }
        $this->expectException(\moodle_exception::class);
        $helper->render_initial_policy([['plugin' => 'moodle', 'name' => 'forcelogin', 'value' => '1']]);
    }

    /**
     * A denylist entry that is no component stops the forced text; the control renders.
     */
    public function test_forced_renderer_refuses_a_denylist_entry_that_is_no_component(): void {
        $this->resetAfterTest();
        $helper = new presetshelper('unused.xml');
        $this->assertStringContainsString("\$denylist[] = 'mod_forum';", $helper->render_forced_policy([], ['mod_forum']));

        $this->expectException(\moodle_exception::class);
        $helper->render_forced_policy([], ["mod_forum']; echo 1; //"]);
    }

    /**
     * The initial file's own token check refuses what an emitter that writes values raw lets through; the control, the
     * real emitter, writes the same value as a string literal.
     *
     * @param string $value A value that is PHP code when written raw.
     */
    #[DataProvider('raw_initial_value_provider')]
    public function test_initial_token_check_refuses_what_the_emitter_lets_through(string $value): void {
        $this->resetAfterTest();
        $settings = [['plugin' => 'none', 'name' => 'testsetting', 'value' => $value]];
        $this->assertStringContainsString(
            "\$defaults['moodle']['testsetting'] = " . var_export($value, true) . ';',
            (new presetshelper('unused.xml'))->render_initial_policy($settings)
        );

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidgeneratedpolicy', 'tool_configascode'));
        (new testable_presetshelper_unsafe('unused.xml'))->render_initial_policy($settings);
    }

    /**
     * Values each one rule of the initial token check refuses when written raw.
     *
     * @return array
     */
    public static function raw_initial_value_provider(): array {
        return [
            'a call' => ["1; system('id')"],
            'another variable' => ['$x'],
            'an assignment to the whole array' => ['1; $defaults = 2'],
            'a bracket that opens no call' => ['(1)'],
            'a call inside an array' => ["[system('id')]"],
            'a constant' => ['PHP_EOL'],
            'a second require' => ["1; require(__DIR__ . '/x.php')"],
            'a property' => ['$defaults->x'],
            'a backtick' => [chr(96) . 'id' . chr(96)],
            'the initial allowlist, which no export writes' => ['1; $initialallowlist = []'],
            'the forced denylist' => ['1; $denylist = []'],
            'a call into the initial denylist' => ["1; \$initialdenylist[] = system('id')"],
        ];
    }

    /**
     * The initial renderer writes the initial denylist's block after the settings, through its token check; an entry
     * that is no component stops the text.
     */
    public function test_initial_renderer_writes_the_denylist_block(): void {
        $this->resetAfterTest();
        $helper = new presetshelper('unused.xml');

        $text = $helper->render_initial_policy([['plugin' => 'none', 'name' => 'forcelogin', 'value' => '1']], ['mod_forum']);

        $this->assertStringContainsString(
            "\$defaults['moodle']['forcelogin'] = 1;\n\n// Plugins disabled when the site is installed, editable afterwards; "
                . "never enforced.\n\$initialdenylist = [];\n\$initialdenylist[] = 'mod_forum';\n",
            $text
        );
        $this->assertStringNotContainsString('$initialdenylist', $helper->render_initial_policy([]));

        $this->expectException(\moodle_exception::class);
        $helper->render_initial_policy([], ["mod_forum'; echo 1; //"]);
    }

    /**
     * The initial renderer writes an array as a short array of literals; the forced renderer takes none, and neither a
     * nested array nor one holding a secret is written.
     */
    public function test_initial_renderer_writes_arrays_and_refuses_what_they_may_not_hold(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $helper = new presetshelper('unused.xml');
        $one = fn(mixed $value): array => [['plugin' => 'none', 'name' => 'testsetting', 'value' => $value]];

        foreach (
            [
                "['a', 'it\\'s']" => ['a', "it's"],
                "['email' => 1, 5 => 1]" => ['email' => 1, 5 => 1],
                "['v' => 2, 'u' => 86400]" => ['v' => 2, 'u' => 86400],
                '[]' => [],
            ] as $literal => $value
        ) {
            $this->assertStringContainsString(
                "\$defaults['moodle']['testsetting'] = " . $literal . ';',
                $helper->render_initial_policy($one($value))
            );
        }

        $refused = [
            'forced' => fn() => $helper->render_forced_policy($one(['a']), []),
            'nested' => fn() => $helper->render_initial_policy($one([['a']])),
            'secret' => fn() => $helper->render_initial_policy($one(['https://user:pass@host'])),
        ];
        foreach ($refused as $case => $render) {
            try {
                $render();
                $this->fail($case . ' rendered');
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidgeneratedpolicy', $e->errorcode, $case);
                // The renderer's own refusal, not the token check behind it.
                if ($case !== 'secret') {
                    $this->assertSame('array', $e->debuginfo, $case);
                }
            }
        }
    }

    /**
     * A time of day is two settings: the admin tree lists the hour, and a preset holds the minutes in an attribute of
     * the hour's element named after them. Both are written; the minutes of an element of their own are written once,
     * and no other attribute adds a line.
     */
    public function test_a_time_setting_keeps_its_minutes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $hour = "\$CFG->forced_plugin_settings['backup']['backup_auto_hour'] = 2;";
        $minute = "\$CFG->forced_plugin_settings['backup']['backup_auto_minute'] = ";
        $policy = static fn(string $settings): string => (new presetshelper(self::preset(
            '<BACKUP><SETTINGS>' . $settings . '</SETTINGS></BACKUP>'
        )))->get_policy_content();

        $with = $policy('<BACKUP_AUTO_HOUR backup_auto_minute="30" other="1">2</BACKUP_AUTO_HOUR>');
        $own = $policy('<BACKUP_AUTO_HOUR backup_auto_minute="30">2</BACKUP_AUTO_HOUR><BACKUP_AUTO_MINUTE>45</BACKUP_AUTO_MINUTE>');
        $without = $policy('<BACKUP_AUTO_HOUR>2</BACKUP_AUTO_HOUR>');

        $this->assertStringContainsString($hour, $with);
        $this->assertStringContainsString($minute . '30;', $with);
        $this->assertStringNotContainsString("'other'", $with);
        $this->assertSame(1, substr_count($own, $minute));
        $this->assertStringContainsString($minute . '45;', $own);
        $this->assertStringContainsString($hour, $without);
        $this->assertStringNotContainsString($minute, $without);
    }

    /**
     * The flags of a setting (locked, advanced, the grade aggregation's own) are settings of their own, which a preset
     * holds in attributes of the setting's element named after them. Each is written; a flag with an element of its own
     * is written once, no other attribute adds a line, and without the admin tree there is none.
     */
    public function test_a_setting_keeps_its_flags(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $xml = '<NONE><SETTINGS><GRADE_AGGREGATION grade_aggregation_flag="1">13</GRADE_AGGREGATION></SETTINGS></NONE>'
            . '<BACKUP><SETTINGS><BACKUP_GENERAL_USERS backup_general_users_locked="1" other="1">0</BACKUP_GENERAL_USERS>'
            . '<BACKUP_GENERAL_ANONYMIZE backup_general_anonymize_adv="1">0</BACKUP_GENERAL_ANONYMIZE></SETTINGS></BACKUP>'
            . '<MOD_LESSON><SETTINGS><PROGRESSBAR progressbar_adv="1">1</PROGRESSBAR></SETTINGS></MOD_LESSON>';
        $policy = static fn(string $settings): string => (new presetshelper(self::preset($settings)))->get_policy_content();
        $locked = "\$CFG->forced_plugin_settings['backup']['backup_general_users_locked'] = ";

        $content = $policy($xml);
        $this->assertStringContainsString('$CFG->grade_aggregation_flag = 1;', $content);
        $this->assertStringContainsString($locked . '1;', $content);
        $this->assertStringContainsString("['mod_lesson']['progressbar_adv'] = 1;", $content);
        // A checkbox with a lock has no advanced flag, and no other attribute is a setting.
        $this->assertStringContainsString("['backup']['backup_general_anonymize'] = 0;", $content);
        $this->assertStringNotContainsString('backup_general_anonymize_adv', $content);
        $this->assertStringNotContainsString("'other'", $content);

        $own = $policy('<BACKUP><SETTINGS><BACKUP_GENERAL_USERS backup_general_users_locked="1">0</BACKUP_GENERAL_USERS>'
            . '<BACKUP_GENERAL_USERS_LOCKED>0</BACKUP_GENERAL_USERS_LOCKED></SETTINGS></BACKUP>');
        $this->assertSame(1, substr_count($own, $locked));
        $this->assertStringContainsString($locked . '0;', $own);

        // A flag is judged by its own name, like any setting.
        set_config('sensiblesettings', 'backup_general_users_locked@@backup', 'adminpresets');
        $sensible = $policy($xml);
        $this->assertStringContainsString("['backup']['backup_general_users'] = 0;", $sensible);
        $this->assertStringNotContainsString($locked, $sensible);

        $this->setUser($this->getDataGenerator()->create_user());
        $without = $policy($xml);
        $this->assertStringContainsString("['backup']['backup_general_users'] = 0;", $without);
        $this->assertStringNotContainsString($locked, $without);
    }
}
