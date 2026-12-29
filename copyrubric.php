<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Copy the rubric of another Peer Review Studio activity, after a preview.
 *
 * Optional: the page only works while the site setting "Copy the rubric of
 * another activity" is on (it is off by default).
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_once(__DIR__ . '/locallib.php');

use mod_peerreviewstudio\local\rubric_copy;

$id = required_param('id', PARAM_INT);
$sourceid = optional_param('source', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'peerreviewstudio');
$activity = $DB->get_record('peerreviewstudio', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability(rubric_copy::CAPABILITY, $context);
if (!rubric_copy::is_enabled()) {
    throw new moodle_exception('rubriccopy_disabled', 'mod_peerreviewstudio');
}

$pageurl = new moodle_url('/mod/peerreviewstudio/copyrubric.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($activity->name) . ': ' . get_string('rubriccopy_heading', 'mod_peerreviewstudio'));
$PAGE->set_heading(format_string($course->fullname));

$source = $sourceid ? rubric_copy::source($activity, $sourceid) : null;
if ($sourceid && !$source) {
    throw new moodle_exception('rubriccopy_invalidsource', 'mod_peerreviewstudio');
}

if ($confirm && $source) {
    require_sesskey();
    rubric_copy::copy($activity, $cm, $sourceid);
    redirect(
        new moodle_url('/mod/peerreviewstudio/view.php', ['id' => $cm->id]),
        get_string('rubriccopy_done', 'mod_peerreviewstudio', $source->name),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// The list to choose from; the one being previewed is always in it.
$sources = rubric_copy::sources($activity);
if ($source) {
    $sources[$sourceid] = $source;
}

/** @var \mod_peerreviewstudio\output\renderer $renderer */
$renderer = $PAGE->get_renderer('mod_peerreviewstudio');

echo $OUTPUT->header();
echo $renderer->rubric_copy_page(
    $cm,
    $sources,
    $sourceid,
    $sourceid ? rubric_copy::definition($sourceid) : [],
    rubric_copy::definition((int)$activity->id),
    rubric_copy::blocked_reason((int)$activity->id)
);
echo $OUTPUT->footer();
