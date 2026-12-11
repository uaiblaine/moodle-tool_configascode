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
 * Apply the initial settings of this node's environment to the site: a table of what would happen, then the run.
 *
 * The preview is a GET and writes nothing. The run is a POST with the session key and the hash of the plan shown, and
 * {@see \tool_configascode\local\initial_apply} computes everything again: no value is taken from the post.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_configascode\local\initial_apply;
use tool_configascode\local\initial_apply_page;

// Requires moodle/site:config, the capability the page is registered with in settings.php.
admin_externalpage_setup('tool_configascode_applyinitial');

$url = new moodle_url('/admin/tool/configascode/applyinitial.php');
$context = initial_apply_page::context(initial_apply_page::handle(new initial_apply()), $url);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('applyinitial', 'tool_configascode'));
echo $OUTPUT->render_from_template('tool_configascode/applyinitial', $context);
echo $OUTPUT->footer();
