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
 * The converter's secret list: the site's adminpresets/sensiblesettings, or core's default when it is absent or empty.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testable_presetshelper_tree.php');

/**
 * Secrets named by the list only (smtpuser, recaptchaprivatekey carry no secret word), each beside a control.
 */
#[CoversClass(presetshelper::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class preset_sensible_list_db_test extends advanced_testcase {
    /**
     * Converts a preset holding two settings only core's list names, and an ordinary one.
     *
     * @return array{0: string, 1: string[]} The policy and the messages.
     */
    private function convert(): array {
        $xml = '<NONE><SETTINGS><smtpuser>mailer</smtpuser><recaptchaprivatekey>k3y</recaptchaprivatekey>'
            . '<enablebadges>1</enablebadges></SETTINGS></NONE>';
        $path = make_request_directory() . '/preset.xml';
        file_put_contents($path, '<?xml version="1.0"?><PRESET><ADMIN_SETTINGS>' . $xml . '</ADMIN_SETTINGS></PRESET>');
        $helper = new testable_presetshelper_tree($path);
        return [$helper->get_policy_content(), $helper->get_messages()];
    }

    /**
     * With no list, or an empty one, core's default list still keeps its secrets out of the policy.
     */
    public function test_default_list_applies_when_the_site_list_is_absent_or_empty(): void {
        $this->resetAfterTest();

        unset_config('sensiblesettings', 'adminpresets');
        [$policy, $messages] = $this->convert();
        $this->assertStringNotContainsString('mailer', $policy);
        $this->assertStringNotContainsString('k3y', $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertCount(2, $messages);

        set_config('sensiblesettings', ' ', 'adminpresets');
        [$policy, $messages] = $this->convert();
        $this->assertStringNotContainsString('mailer', $policy);
        $this->assertCount(2, $messages);
    }

    /**
     * A list the site sets is the one used, not core's default: what it does not name converts (the control that
     * proves the default is a fallback, not an addition).
     */
    public function test_the_site_list_replaces_the_default(): void {
        $this->resetAfterTest();
        set_config('sensiblesettings', 'enablebadges@@none', 'adminpresets');

        [$policy, $messages] = $this->convert();

        $this->assertStringContainsString("\$CFG->smtpuser = 'mailer';", $policy);
        $this->assertStringNotContainsString('$CFG->enablebadges', $policy);
        $this->assertCount(1, $messages);
    }
}
