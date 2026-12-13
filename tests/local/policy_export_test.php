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
use tool_configascode\form\export_form;

/**
 * Tests of the export page: its conversion, its form and who reaches it.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(policy_export::class)]
#[CoversClass(export_form::class)]
#[CoversClass(\tool_configascode\event\policy_exported::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class policy_export_test extends advanced_testcase {
    /** @var string A preset with one core setting and one plugin setting. */
    private const PRESET = '<?xml version="1.0" encoding="UTF-8"?>
<PRESET>
  <NAME>Small</NAME>
  <ADMIN_SETTINGS>
    <NONE><SETTINGS><ALLOWEMOJIPICKER>1</ALLOWEMOJIPICKER></SETTINGS></NONE>
    <MOD_LESSON><SETTINGS><MAXANSWERS>2</MAXANSWERS></SETTINGS></MOD_LESSON>
  </ADMIN_SETTINGS>
</PRESET>';

    /**
     * A stored preset becomes a policy named after the environment, citing the preset, with nothing written.
     *
     * @return void
     */
    public function test_generate_from_stored_preset(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $presetid = $DB->insert_record('adminpresets', (object)[
            'userid' => 2, 'name' => 'Stored & checked', 'comments' => '', 'site' => $CFG->wwwroot,
            'author' => '', 'moodleversion' => $CFG->version, 'moodlerelease' => $CFG->release,
            'iscore' => 0, 'timecreated' => time(), 'timeimported' => 0,
        ]);
        $DB->insert_record('adminpresets_it', (object)[
            'adminpresetid' => $presetid, 'plugin' => 'none', 'name' => 'allowemojipicker', 'value' => '1',
        ]);
        $policies = glob($CFG->dirroot . '/admin/tool/configascode/policy/*.php');

        $this->assertSame('Stored & checked', policy_export::preset_options()[$presetid]);
        [$xml, $name] = policy_export::preset_xml($presetid);
        $result = policy_export::generate($xml, $name, 'Production');

        $this->assertSame('prod.php', $result['filename']);
        $this->assertSame('prod', $result['environment']);
        $this->assertStringContainsString("require_once(__DIR__ . '/common.php');", $result['content']);
        $this->assertStringContainsString('$CFG->allowemojipicker = ', $result['content']);
        $this->assertStringContainsString(' * Source preset: Stored  checked.xml', $result['content']);
        $this->assertSame($policies, glob($CFG->dirroot . '/admin/tool/configascode/policy/*.php'));
    }

    /**
     * An uploaded preset keeps its file name in the docblock and gets the converter's messages.
     *
     * @return void
     */
    public function test_generate_from_uploaded_xml(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $xml = str_replace(
            '</NONE>',
            '</NONE><TOOL_CONFIGASCODE><SETTINGS><PLUGINALLOWLIST>auth_none</PLUGINALLOWLIST></SETTINGS></TOOL_CONFIGASCODE>',
            self::PRESET
        );

        $result = policy_export::generate($xml, 'site-a.xml', 'QA');

        $this->assertSame('qa.php', $result['filename']);
        $this->assertStringContainsString(' * Source preset: site-a.xml', $result['content']);
        $this->assertStringContainsString("\$CFG->forced_plugin_settings['mod_lesson']['maxanswers'] = ", $result['content']);
        $this->assertStringNotContainsString('pluginallowlist', $result['content']);
        $this->assertNotEmpty(preg_grep('/tool_configascode/', $result['messages']));
    }

    /**
     * Names that would replace default.php or common.php are refused; 'default' and a built-in prefix are not.
     *
     * @return void
     */
    public function test_generate_refuses_invalid_environment(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (['', '  ', 'common', 'COMMON', 'qa.eu', 'prod;x', 'dev.a.b', '../prod'] as $environment) {
            try {
                policy_export::generate(self::PRESET, 'small.xml', $environment);
                $this->fail("The environment '{$environment}' was accepted.");
            } catch (moodle_exception $e) {
                $this->assertSame('export_invalidenvironment', $e->errorcode, $environment);
            }
        }

        $this->assertSame('default.php', policy_export::generate(self::PRESET, 'small.xml', 'default')['filename']);
        $this->assertSame('dev.php', policy_export::generate(self::PRESET, 'small.xml', 'DEV.local')['filename']);
    }

    /**
     * A preset declaring a document type is refused through the page's door too; without it, it converts.
     *
     * @return void
     */
    public function test_generate_refuses_document_type(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $withdoctype = str_replace('<PRESET>', '<!DOCTYPE PRESET [<!ENTITY a "1">]><PRESET>', self::PRESET);

        try {
            policy_export::generate($withdoctype, 'small.xml', 'prod');
            $this->fail('A preset with a document type was converted.');
        } catch (moodle_exception $e) {
            $this->assertSame('invalidpresetxml', $e->errorcode);
        }

        $result = policy_export::generate(self::PRESET, 'small.xml', 'prod');
        $this->assertStringContainsString('allowemojipicker', $result['content']);
    }

    /**
     * A preset id the site does not hold is refused by the form, and by the export itself.
     *
     * @return void
     */
    public function test_form_refuses_unknown_preset(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $presetid = (int)$DB->get_field_sql('SELECT MIN(id) FROM {adminpresets}');
        $this->assertGreaterThan(0, $presetid);
        $unknown = (int)$DB->get_field_sql('SELECT MAX(id) FROM {adminpresets}') + 1;

        export_form::mock_submit(['source' => 'preset', 'presetid' => $unknown, 'environment' => 'prod', 'preview' => 1]);
        $this->assertNull((new export_form())->get_data());

        export_form::mock_submit(['source' => 'preset', 'presetid' => $presetid, 'environment' => 'prod', 'preview' => 1]);
        $data = (new export_form())->get_data();
        $this->assertSame($presetid, (int)$data->presetid);

        $this->expectException(\dml_missing_record_exception::class);
        policy_export::preset_xml($unknown);
    }

    /**
     * An upload is required when the upload source is chosen, and an invalid environment is refused by the form.
     *
     * @return void
     */
    public function test_form_upload_and_environment(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $draftid = file_get_unused_draft_itemid();

        export_form::mock_submit(['source' => 'upload', 'presetfile' => $draftid, 'environment' => 'prod', 'preview' => 1]);
        $this->assertNull((new export_form())->get_data());

        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $draftid, 'filepath' => '/', 'filename' => 'small.xml',
        ], self::PRESET);

        export_form::mock_submit(['source' => 'upload', 'presetfile' => $draftid, 'environment' => 'common', 'preview' => 1]);
        $this->assertNull((new export_form())->get_data());

        export_form::mock_submit(['source' => 'upload', 'presetfile' => $draftid, 'environment' => 'prod', 'download' => 1]);
        $form = new export_form();
        $data = $form->get_data();
        $this->assertSame('upload', $data->source);
        $this->assertSame(self::PRESET, $form->get_file_content('presetfile'));
    }

    /**
     * The site's own settings become the policy: a core setting, a plugin setting and the disabled plugins, without
     * core's sensible settings and without plugins of types that cannot be disabled.
     *
     * @return void
     */
    public function test_generate_from_site_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('allowemojipicker', 1);
        set_config('maxanswers', 7, 'mod_lesson');
        set_config('smtppass', 'not-in-the-file');
        \core\plugininfo\mod::enable_plugin('feedback', 0);

        [$xml] = policy_export::site_settings_xml();
        $result = policy_export::generate_from(policy_export::site_settings_source(), 'stage');

        $this->assertStringNotContainsString('not-in-the-file', $xml);
        $this->assertStringContainsString(' * Source preset: current-site-settings.xml', $result['content']);
        $this->assertStringContainsString('$CFG->allowemojipicker = 1;', $result['content']);
        $this->assertStringContainsString("\$CFG->forced_plugin_settings['mod_lesson']['maxanswers'] = 7;", $result['content']);
        $this->assertStringNotContainsString('$CFG->smtppass', $result['content']);
        $this->assertStringContainsString("\$denylist[] = 'mod_feedback';", $result['content']);
        $this->assertStringNotContainsString("\$denylist[] = 'mod_forum';", $result['content']);
        $this->assertDoesNotMatchRegularExpression("/\\\$denylist\\[\\] = '(local|tool|report)_/", $result['content']);
        $this->assertGreaterThan(300, substr_count($result['content'], "\n\$CFG->"));

        set_config('allowemojipicker', 0);
        $this->assertStringContainsString(
            '$CFG->allowemojipicker = 0;',
            policy_export::generate_from(policy_export::site_settings_source(), 'stage')['content']
        );
    }

    /**
     * A document type in UTF-16, which hides the plain spelling from a byte search, is refused after parsing; the same
     * UTF-16 preset without it converts.
     *
     * @return void
     */
    public function test_generate_refuses_utf16_document_type(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $body = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', self::PRESET);
        $encode = fn(string $text): string => "\xFF\xFE" . mb_convert_encoding(
            '<?xml version="1.0" encoding="UTF-16"?>' . $text,
            'UTF-16LE',
            'UTF-8'
        );
        $refused = $encode('<!DOCTYPE PRESET [<!ENTITY a "1">]>' . $body);
        $this->assertFalse(stripos($refused, '<!DOCTYPE'));

        try {
            policy_export::generate($refused, 'small.xml', 'prod');
            $this->fail('A UTF-16 preset with a document type was converted.');
        } catch (moodle_exception $e) {
            $this->assertSame('invalidpresetxml', $e->errorcode);
        }

        $result = policy_export::generate($encode($body), 'small.xml', 'prod');
        $this->assertStringContainsString('$CFG->allowemojipicker = 1;', $result['content']);
    }

    /**
     * An upload above the page's limit is refused for an administrator, whom the file picker exempts; a small one is not.
     *
     * @return void
     */
    public function test_form_refuses_large_upload(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertTrue(has_capability('moodle/course:ignorefilesizelimits', \context_system::instance()));
        $record = ['contextid' => \context_user::instance($USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'filepath' => '/', 'filename' => 'large.xml'];
        $large = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['itemid' => $large] + $record, str_repeat(' ', export_form::MAX_BYTES + 1));
        $small = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['itemid' => $small] + $record, self::PRESET);

        export_form::mock_submit(['source' => 'upload', 'presetfile' => $large, 'environment' => 'prod', 'preview' => 1]);
        $this->assertNull((new export_form())->get_data());

        export_form::mock_submit(['source' => 'upload', 'presetfile' => $small, 'environment' => 'prod', 'preview' => 1]);
        $this->assertNotNull((new export_form())->get_data());
    }

    /**
     * The site source needs nothing chosen, and is the default.
     *
     * @return void
     */
    public function test_form_site_source(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        export_form::mock_submit(['source' => 'site', 'environment' => 'prod', 'download' => 1]);
        $this->assertSame('site', (new export_form())->get_data()->source);

        export_form::mock_submit(['source' => 'elsewhere', 'environment' => 'prod', 'download' => 1]);
        $this->assertNull((new export_form())->get_data());
    }

    /**
     * The export event describes what was exported and refuses to be built without the environment.
     *
     * @return void
     */
    public function test_policy_exported_event(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sink = $this->redirectEvents();

        \tool_configascode\event\policy_exported::create([
            'context' => \context_system::instance(),
            'other' => ['source' => 'preset', 'presetid' => 3, 'environment' => 'prod', 'download' => true],
        ])->trigger();

        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertStringContainsString(
            "downloaded the 'prod' policy generated from the preset with id 3",
            $events[0]->get_description()
        );

        $this->expectException(\coding_exception::class);
        \tool_configascode\event\policy_exported::create([
            'context' => \context_system::instance(),
            'other' => ['source' => 'site'],
        ]);
    }

    /**
     * The page is in the admin tree for site configuration only: a manager does not reach it, an administrator does.
     *
     * @return void
     */
    public function test_page_requires_site_config(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_system::instance()->id);

        $this->setUser($manager);
        $this->assertTrue(has_capability('moodle/site:configview', \context_system::instance()));
        $page = admin_get_root(true, true)->locate('tool_configascode_export');
        $this->assertTrue($page === null || !$page->check_access());

        $this->setAdminUser();
        $page = admin_get_root(true, true)->locate('tool_configascode_export');
        $this->assertInstanceOf(\admin_externalpage::class, $page);
        $this->assertTrue($page->check_access());
        $this->assertSame(['moodle/site:config'], $page->req_capability);
        $this->assertInstanceOf(\admin_settingpage::class, admin_get_root()->locate('tool_configascode'));
    }
}
