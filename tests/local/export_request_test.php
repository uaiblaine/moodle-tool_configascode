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
use tool_configascode\form\export_form;

/**
 * What a request of the export page may name: its own source read again on every step, the current user's own upload
 * only, a stored preset that exists, a valid environment checked before anything is read, and a bounded choices field.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(export_request::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class export_request_test extends advanced_testcase {
    /** A preset holding one setting. */
    private const XML = '<?xml version="1.0"?><PRESET><NAME>x</NAME><ADMIN_SETTINGS><NONE><SETTINGS>'
        . '<FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE></ADMIN_SETTINGS><PLUGINS></PLUGINS></PRESET>';

    /**
     * Stores a file in a user's draft area.
     *
     * @param \stdClass $user The owner.
     * @param string $content The file's content.
     * @return int The draft item id.
     */
    private static function upload(\stdClass $user, string $content): int {
        $draftitemid = random_int(1, 999999999);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($user->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'site-preset.xml',
        ], $content);
        return $draftitemid;
    }

    /**
     * The error code a call ends with, or null.
     *
     * @param callable $call The call.
     * @return ?string
     */
    private static function error(callable $call): ?string {
        try {
            $call();
        } catch (moodle_exception $e) {
            return $e->errorcode;
        }
        return null;
    }

    /**
     * An uploaded preset is read from the current user's own draft area: another user's draft item id, a draft that is
     * gone and no id at all give one answer; the owner's own id reads the file.
     */
    public function test_upload_is_read_from_the_users_own_draft_area_only(): void {
        $this->resetAfterTest();
        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $draftitemid = self::upload($owner, self::XML);
        $request = new export_request(export_form::SOURCE_UPLOAD, 0, $draftitemid, 'prod');

        $this->setUser($other);
        $this->assertSame('export_uploadgone', self::error(fn() => $request->source_xml()));
        $this->assertSame('export_uploadgone', self::error(fn() => (new export_request('upload', 0, 0, 'prod'))->source_xml()));

        $this->setUser($owner);
        $this->assertSame([self::XML, 'site-preset.xml'], $request->source_xml());
        $this->assertSame('site-preset.xml', $request->source_label());

        get_file_storage()->delete_area_files(\context_user::instance($owner->id)->id, 'user', 'draft', $draftitemid);
        $this->assertSame('export_uploadgone', self::error(fn() => $request->source_xml()));
    }

    /**
     * An upload over the form's limit is refused when it is read again, whatever the file picker let through; the
     * control, a file at the limit, is read.
     */
    public function test_upload_over_the_limit_is_refused(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $atlimit = self::upload($user, str_pad(self::XML, export_form::MAX_BYTES, ' '));
        $over = self::upload($user, str_pad(self::XML, export_form::MAX_BYTES + 1, ' '));

        $this->assertSame('export_toolarge', self::error(fn() => (new export_request('upload', 0, $over, 'prod'))->source_xml()));
        $this->assertNull(self::error(fn() => (new export_request('upload', 0, $atlimit, 'prod'))->source_xml()));
    }

    /**
     * A stored preset must exist; the control, one that does, is read.
     */
    public function test_preset_must_exist(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $presetid = $this->getDataGenerator()->get_plugin_generator('core_adminpresets')->create_preset(['name' => 'Kept']);

        $missing = new export_request('preset', $presetid + 100, 0, 'prod');
        $this->assertSame('export_nopreset', self::error(fn() => $missing->source_xml()));
        [$xml, $name] = (new export_request('preset', $presetid, 0, 'prod'))->source_xml();
        $this->assertStringContainsString('<ADMIN_SETTINGS>', $xml);
        $this->assertSame('Kept', $name);
    }

    /**
     * An unknown source is refused; the control, the current site, builds a table.
     */
    public function test_unknown_source_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertSame('export_nosource', self::error(fn() => (new export_request('file', 0, 0, 'prod'))->table()));
        $this->assertSame('prod', (new export_request('site', 0, 0, 'prod'))->table()->get_environment());
    }

    /**
     * The environment is checked before the source is read: an invalid one is refused even with a source that would
     * be refused too, and the control, a valid one, reaches the source's own refusal.
     *
     * @param string $environment An environment no file may be named after.
     */
    #[DataProvider('invalid_environment_provider')]
    public function test_environment_is_checked_before_the_source(string $environment): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertSame('export_invalidenvironment', self::error(fn() => (new export_request('x', 0, 0, $environment))->table()));
        $this->assertSame('export_nosource', self::error(fn() => (new export_request('x', 0, 0, 'qa'))->table()));
    }

    /**
     * Environments the page refuses.
     *
     * @return array
     */
    public static function invalid_environment_provider(): array {
        return [
            'common' => ['common'],
            'traversal' => ['../prod'],
            'empty' => [''],
            'initial layer' => ['qa.initial'],
        ];
    }

    /**
     * The choices field is a JSON list within its size: anything else is refused before the table is asked; an empty
     * field is no choice, and a list is handed on whole for the table to check.
     */
    public function test_choices_field_is_bounded_and_a_list(): void {
        $list = [['key' => 's:none/forcelogin', 'kind' => 'forced'], ['key' => 'd:mod_forum', 'kind' => 'forced', 'keep' => true]];

        $this->assertSame([], export_request::decode_choices(''));
        $this->assertSame($list, export_request::decode_choices(json_encode($list)));

        $refused = [
            'an object' => '{"key": "s:none/forcelogin", "kind": "forced"}',
            'not JSON' => '[{"key": ',
            'a scalar' => '"forced"',
            'too deep' => '[{"key": {"a": ["b"]}}]',
            'too large' => json_encode(array_fill(0, 60000, ['key' => 's:none/forcelogin', 'kind' => 'forced'])),
        ];
        $this->assertGreaterThan(export_request::MAX_CHOICES_BYTES, strlen($refused['too large']));
        foreach ($refused as $case => $json) {
            $this->assertSame('export_invalidchoice', self::error(fn() => export_request::decode_choices($json)), $case);
        }
    }

    /**
     * Every later step posts the source again with the session key; the event data names the source and the file,
     * never a value.
     */
    public function test_hidden_fields_and_event_data(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $request = new export_request('preset', 7, 0, 'Production');

        $fields = array_column($request->hidden_fields(), 'value', 'name');
        $this->assertSame(
            ['sesskey' => sesskey(), 'source' => 'preset', 'presetid' => '7', 'draftitemid' => '0', 'environment' => 'Production'],
            $fields
        );
        $this->assertSame(
            ['source' => 'preset', 'presetid' => 7, 'environment' => 'prod', 'download' => true, 'file' => 'initial'],
            $request->event_other('prod', 'initial')
        );
        $event = \tool_configascode\event\policy_exported::create([
            'context' => \context_system::instance(),
            'other' => (new export_request('site', 0, 0, 'prod'))->event_other('prod', null),
        ]);
        $this->assertSame(null, $event->other['presetid']);
        $this->assertFalse($event->other['download']);
        $this->assertStringContainsString("previewed the 'prod' policy", $event->get_description());
    }

    /**
     * Posts a step of the page as the current user, from an upload of a preset with one exportable setting and a secret.
     *
     * @param array $choices The choices field.
     * @param array $override Fields to replace.
     * @return void
     */
    private static function post_step(array $choices, array $override = []): void {
        global $USER;
        $xml = str_replace(
            '</FORCELOGIN>',
            '</FORCELOGIN><ENABLEBADGES>1</ENABLEBADGES><SMTPPASS>Hunter2</SMTPPASS>',
            self::XML
        );
        $_POST = array_merge([
            'sesskey' => sesskey(),
            'source' => export_form::SOURCE_UPLOAD,
            'draftitemid' => (string)self::upload($USER, $xml),
            'environment' => 'prod',
            'choices' => json_encode($choices),
            'usefiles' => '0',
        ], $override);
    }

    /**
     * A refused preview, download or return, with a source that can still be read, goes back to the table with the
     * posted choices that can be restored, the number dropped and the reason; the control, good choices, builds.
     */
    public function test_a_refused_step_returns_to_the_table_with_the_choices(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $good = ['key' => 's:none/forcelogin', 'kind' => 'forced'];
        $restored = [['key' => 's:none/forcelogin', 'kind' => 'forced', 'keep' => false]];
        $bad = [$good, ['key' => 's:none/gone', 'kind' => 'forced'], ['key' => 's:none/smtppass', 'kind' => 'forced']];

        self::post_step([$good]);
        $state = export_request::handle(export_request::STEP_PREVIEW);
        $this->assertNull($state['error']);
        $this->assertNotNull($state['result']);

        foreach ([export_request::STEP_PREVIEW, export_request::STEP_DOWNLOAD, export_request::STEP_TABLE] as $step) {
            self::post_step($bad, ['file' => 'forced']);
            $state = export_request::handle($step);
            $this->assertNotNull($state['table'], $step);
            $this->assertNull($state['result'], $step);
            $this->assertSame($restored, $state['choices'], $step);
            $this->assertSame(2, $state['dropped'], $step);
            $this->assertSame(get_string('export_unknownsetting', 'tool_configascode'), $state['error'], $step);
            $this->assertFalse($state['usefiles'], $step);
        }

        // A file that was not generated, and a step the page does not have, keep every choice.
        foreach ([[export_request::STEP_DOWNLOAD, 'initial'], ['other', 'forced']] as [$step, $file]) {
            self::post_step([$good], ['file' => $file]);
            $state = export_request::handle($step);
            $this->assertNull($state['result'], $step);
            $this->assertSame($restored, $state['choices'], $step);
            $this->assertSame(0, $state['dropped'], $step);
            $this->assertSame(get_string('export_invalidchoice', 'tool_configascode'), $state['error'], $step);
        }

        // A choices field that cannot be read leaves the table to start from the deployed files.
        self::post_step([], ['choices' => '{']);
        $state = export_request::handle(export_request::STEP_PREVIEW);
        $this->assertNotNull($state['table']);
        $this->assertNull($state['choices']);
        $this->assertNotNull($state['error']);
    }

    /**
     * A later step runs only from a POST: the same fields in a link, its session key valid, show the source form, send
     * no file and log no export; the control, the same fields posted, downloads the file and logs it.
     */
    public function test_a_later_step_runs_only_from_a_post(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $choices = [['key' => 's:none/forcelogin', 'kind' => 'forced']];
        self::post_step($choices, ['file' => 'forced']);
        $fields = $_POST;
        $sink = $this->redirectEvents();

        $_GET = $fields;
        $_POST = [];
        $state = export_request::handle(export_request::STEP_DOWNLOAD);
        export_request::log_export($state);
        $this->assertNull($state['request']);
        $this->assertNull($state['table']);
        $this->assertNull($state['result']);
        $this->assertNull($state['file']);
        $this->assertSame([], $sink->get_events());

        $_GET = [];
        $_POST = $fields;
        $state = export_request::handle(export_request::STEP_DOWNLOAD);
        export_request::log_export($state);
        $this->assertSame('forced', $state['file']);
        $this->assertStringContainsString('$CFG->forcelogin = 1;', $state['result']['forced']['content']);
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\tool_configascode\event\policy_exported::class, $events[0]);
        $_POST = [];
    }

    /**
     * Nothing is restored on a bad session key or from a source that can no longer be read: both go to the source
     * form. The control, the same post with its own key, returns the table.
     */
    public function test_nothing_is_restored_without_a_session_key_or_a_source(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $choices = [['key' => 's:none/forcelogin', 'kind' => 'forced']];

        self::post_step($choices);
        $this->assertNotNull(export_request::handle(export_request::STEP_TABLE)['table']);

        foreach ([['sesskey' => 'wrong'], ['draftitemid' => '1'], ['environment' => 'common']] as $override) {
            self::post_step($choices, $override);
            $state = export_request::handle(export_request::STEP_PREVIEW);
            $case = json_encode($override);
            $this->assertNull($state['request'], $case);
            $this->assertNull($state['table'], $case);
            $this->assertNull($state['choices'], $case);
            $this->assertNull($state['result'], $case);
            $this->assertNotNull($state['error'], $case);
        }
    }
}
