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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\presetshelper;
use tool_configascode\testable_policy_sync;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_policy_sync.php');
require_once(__DIR__ . '/../fixtures/testable_policy_reader.php');

/**
 * Tests of what the apply page posts, shows and refuses.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(initial_apply_page::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class initial_apply_page_test extends advanced_testcase {
    /** @var string The directory the test's policy files are in. */
    private string $directory;

    /**
     * An administrator on a node whose environment 'prod' the database accepted, and an initial file.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->directory = make_request_directory();
        declared_policy::reset();
        testable_policy_sync::reset();
        declared_policy::record([], [], 'prod', false, true);
        set_config('configenv', 'prod', 'tool_configascode');
        file_put_contents($this->directory . '/prod.initial.php', "<?php\n\$defaults['moodle']['forcelogin'] = 1;\n");
        set_config('forcelogin', '0');
        $_POST = [];
    }

    /**
     * Forgets the policy record and the posted fields.
     */
    protected function tearDown(): void {
        $_POST = [];
        $_GET = [];
        declared_policy::reset();
        testable_policy_sync::reset();
        parent::tearDown();
    }

    /**
     * The apply reading the test's files.
     *
     * @return initial_apply
     */
    private function applier(): initial_apply {
        $reader = new testable_policy_reader(new presetshelper(''));
        $reader->directory = $this->directory;
        return new initial_apply($reader, testable_policy_sync::class);
    }

    /**
     * The stored value of forcelogin.
     *
     * @return string
     */
    private function forcelogin(): string {
        global $DB;
        return $DB->get_field('config', 'value', ['name' => 'forcelogin']);
    }

    /**
     * Nothing is written without the session key, from a link, or without the plan's hash; the confirmation posted with
     * both writes.
     */
    public function test_only_a_confirmed_post_writes(): void {
        $hash = $this->applier()->plan(initial_apply::MODE_RESET)['hash'];
        $fields = ['apply' => '1', 'mode' => initial_apply::MODE_RESET, 'hash' => $hash];

        $_GET = $fields + ['sesskey' => sesskey()];
        $state = initial_apply_page::handle($this->applier());
        $this->assertNull($state['result']);
        $this->assertSame('0', $this->forcelogin());
        $_GET = [];

        $_POST = $fields + ['sesskey' => 'wrong'];
        $state = initial_apply_page::handle($this->applier());
        $this->assertNotNull($state['error']);
        $this->assertSame('0', $this->forcelogin());

        $_POST = ['hash' => str_repeat('0', 64), 'sesskey' => sesskey()] + $fields;
        $state = initial_apply_page::handle($this->applier());
        $this->assertSame(get_string('applyrefused_changed', 'tool_configascode'), $state['error']);
        $this->assertSame('0', $this->forcelogin());

        $_POST = $fields + ['sesskey' => sesskey()];
        $state = initial_apply_page::handle($this->applier());
        $this->assertNull($state['error']);
        $this->assertSame(['none/forcelogin'], array_keys($state['result']['written']));
        $this->assertSame(initial_apply::ACTION_SAME, $state['plan']['rows']['none/forcelogin']['action']);
        $this->assertSame('1', $this->forcelogin());
    }

    /**
     * Without the right to configure the site the page does nothing, posted or not.
     */
    public function test_needs_the_right_to_configure_the_site(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $_POST = ['apply' => '1', 'mode' => initial_apply::MODE_RESET, 'hash' => 'a', 'sesskey' => sesskey()];

        try {
            initial_apply_page::handle($this->applier());
            $this->fail('Not refused');
        } catch (\required_capability_exception $e) {
            $this->assertSame('0', $this->forcelogin());
        }
    }

    /**
     * The page renders its tables and button, escaping a value of the files and never showing a refused one.
     */
    public function test_renders_the_plan(): void {
        global $OUTPUT, $PAGE;
        $PAGE->set_url('/admin/tool/configascode/applyinitial.php');
        file_put_contents($this->directory . '/prod.initial.php', implode("\n", [
            '<?php',
            "\$defaults['moodle']['forcelogin'] = 1;",
            "\$defaults['moodle']['supportname'] = '<script>x</script>';",
            "\$defaults['moodle']['smtppass'] = 'Hunter2';",
            '',
        ]));
        $_GET = ['mode' => initial_apply::MODE_RESET];

        $context = initial_apply_page::context(
            initial_apply_page::handle($this->applier()),
            new \moodle_url('/admin/tool/configascode/applyinitial.php')
        );
        $html = $OUTPUT->render_from_template('tool_configascode/applyinitial', $context);

        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringNotContainsString('Hunter2', $html);
        $this->assertStringContainsString('moodle/smtppass', $html);
        $this->assertStringContainsString('value="reset"', $html);
        $this->assertStringContainsString('name="hash" value="' . $context['hash'] . '"', $html);
        $this->assertTrue($context['canapply']);
    }

    /**
     * On a node the synchronisation refuses, the page says why and offers no button.
     */
    public function test_says_why_it_cannot_apply(): void {
        global $OUTPUT, $PAGE;
        $PAGE->set_url('/admin/tool/configascode/applyinitial.php');
        set_config('configenv', 'staging', 'tool_configascode');

        $context = initial_apply_page::context(
            initial_apply_page::handle($this->applier()),
            new \moodle_url('/admin/tool/configascode/applyinitial.php')
        );
        $html = $OUTPUT->render_from_template('tool_configascode/applyinitial', $context);

        $this->assertNotNull($context['refusal']);
        $this->assertFalse($context['canapply']);
        $this->assertStringNotContainsString('name="hash"', $html);
        $this->assertStringNotContainsString('name="mode"', $html);
    }

    /**
     * A value cut in the table can be read whole before it is written, escaped like the rest.
     */
    public function test_a_long_value_can_be_read_whole(): void {
        global $OUTPUT, $PAGE;
        $PAGE->set_url('/admin/tool/configascode/applyinitial.php');
        file_put_contents(
            $this->directory . '/prod.initial.php',
            "<?php\n\$defaults['moodle']['additionalhtmlhead'] = '" . str_repeat('x', 100) . "<tail>';\n"
        );

        $context = initial_apply_page::context(
            initial_apply_page::handle($this->applier()),
            new \moodle_url('/admin/tool/configascode/applyinitial.php')
        );
        $html = $OUTPUT->render_from_template('tool_configascode/applyinitial', $context);

        $this->assertStringContainsString(str_repeat('x', 100) . '&lt;tail&gt;', $html);
        $this->assertNull(initial_apply_page::full_value('short'));
        $this->assertNull(initial_apply_page::full_value(str_repeat('x', 100), true));
        $this->assertSame(str_repeat('x', 100) . "\nz y", initial_apply_page::full_value(str_repeat('x', 100) . "\nz\x1by"));
    }

    /**
     * Values are shown on one line, cut when long, and without characters a terminal would act on.
     */
    public function test_displays_values_plainly(): void {
        $this->assertSame('a b [31mc', initial_apply_page::display_value("a\nb\x1b[31mc"));
        $this->assertSame(str_repeat('x', 80) . '…', initial_apply_page::display_value(str_repeat('x', 81)));
        $this->assertSame(get_string('apply_value_empty', 'tool_configascode'), initial_apply_page::display_value(''));
        $this->assertSame(get_string('apply_value_none', 'tool_configascode'), initial_apply_page::display_value(null));
        $this->assertSame(
            get_string('apply_value_hidden', 'tool_configascode'),
            initial_apply_page::display_value('Hunter2', true)
        );
    }
}
