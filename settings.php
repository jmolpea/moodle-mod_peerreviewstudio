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
 * Admin settings for mod_peerreviewstudio.
 *
 * AI review uses the site's AI providers: the page says whether AI review is
 * available and links to the places where it is set up and tested. The AI
 * settings decide whether teachers may let the AI see the reviewed work when
 * it assesses a peer review, and how many days the AI fallback tries again
 * by itself. The optional functions at the end are all off by default.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $available = \mod_peerreviewstudio\local\ai\client::instance()->is_available();
    $links = (object) [
        'providers' => (new moodle_url('/admin/settings.php', ['section' => 'aiprovider']))->out(),
        'test' => (new moodle_url('/mod/peerreviewstudio/aitest.php'))->out(),
    ];

    $settings->add(new admin_setting_heading(
        'mod_peerreviewstudio/manualheading',
        get_string('manuallink', 'mod_peerreviewstudio'),
        \mod_peerreviewstudio\local\manual::link()
    ));

    $settings->add(new admin_setting_heading(
        'mod_peerreviewstudio/aiheading',
        get_string('setting_aiheading', 'mod_peerreviewstudio'),
        get_string('setting_aiheading_desc', 'mod_peerreviewstudio', $links)
            . html_writer::empty_tag('br') . html_writer::empty_tag('br')
            . get_string($available ? 'setting_aistatus_available' : 'setting_aistatus_unavailable', 'mod_peerreviewstudio', $links)
    ));

    // AI requests that carry the reviewed submission are recorded under the
    // reviewer's name; they belong to the AI subsystem.
    $settings->add(new admin_setting_heading(
        'mod_peerreviewstudio/ailegacyheading',
        get_string('setting_ailegacy', 'mod_peerreviewstudio'),
        get_string('setting_ailegacy_desc', 'mod_peerreviewstudio')
    ));

    // Which activities have the per-activity option on, so the administrator
    // knows what this setting would allow. Only names and courses are shown.
    $optionlist = '';
    try {
        $shown = 20;
        $total = $DB->count_records('peerreviewstudio', ['aishowreviewedwork' => 1]);
        if ($total === 0) {
            $optionlist = get_string('setting_allowshowreviewedwork_none', 'mod_peerreviewstudio');
        } else {
            $rows = $DB->get_records_sql(
                "SELECT p.id, p.name, c.id AS courseid, c.fullname
                   FROM {peerreviewstudio} p
                   JOIN {course} c ON c.id = p.course
                  WHERE p.aishowreviewedwork = 1
               ORDER BY c.fullname, p.name, p.id",
                [],
                0,
                $shown
            );
            $items = [];
            foreach ($rows as $row) {
                $coursecontext = context_course::instance((int)$row->courseid);
                $items[] = html_writer::tag('li', format_string($row->name, true, ['context' => $coursecontext]) . ' · '
                    . html_writer::link(
                        new moodle_url('/course/view.php', ['id' => $row->courseid]),
                        format_string($row->fullname, true, ['context' => $coursecontext])
                    ));
            }
            if ($total > $shown) {
                $more = get_string('setting_allowshowreviewedwork_more', 'mod_peerreviewstudio', $total - $shown);
                $items[] = html_writer::tag('li', $more);
            }
            $optionlist = get_string('setting_allowshowreviewedwork_list', 'mod_peerreviewstudio', $total)
                . html_writer::tag('ul', implode('', $items));
        }
    } catch (dml_exception $e) {
        // The column does not exist until the plugin upgrade has run.
        $optionlist = '';
    }

    $settings->add(new admin_setting_configcheckbox(
        'mod_peerreviewstudio/allowshowreviewedwork',
        get_string('setting_allowshowreviewedwork', 'mod_peerreviewstudio'),
        get_string('setting_allowshowreviewedwork_desc', 'mod_peerreviewstudio') . $optionlist,
        0
    ));

    // How many days the AI fallback tries again by itself before the tutors
    // are told that a submission is still without a grade.
    $retrydays = [0 => get_string('setting_aifallbackdailyretries_none', 'mod_peerreviewstudio')];
    for ($days = 1; $days <= \mod_peerreviewstudio\task\ai_fallback_review_task::MAX_DAILY_RETRIES; $days++) {
        $retrydays[$days] = get_string($days === 1 ? 'numday' : 'numdays', 'moodle', $days);
    }
    $settings->add(new admin_setting_configselect(
        'mod_peerreviewstudio/aifallbackdailyretries',
        get_string('setting_aifallbackdailyretries', 'mod_peerreviewstudio'),
        get_string('setting_aifallbackdailyretries_desc', 'mod_peerreviewstudio'),
        \mod_peerreviewstudio\task\ai_fallback_review_task::DEFAULT_DAILY_RETRIES,
        $retrydays
    ));

    // Optional functions: each one is off until the administrator turns it on.
    $settings->add(new admin_setting_heading(
        'mod_peerreviewstudio/optionalheading',
        get_string('setting_optionalheading', 'mod_peerreviewstudio'),
        get_string('setting_optionalheading_desc', 'mod_peerreviewstudio')
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_peerreviewstudio/matchingcheck',
        get_string('setting_matchingcheck', 'mod_peerreviewstudio'),
        get_string('setting_matchingcheck_desc', 'mod_peerreviewstudio'),
        0
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_peerreviewstudio/airesumeabandoned',
        get_string('setting_airesumeabandoned', 'mod_peerreviewstudio'),
        get_string('setting_airesumeabandoned_desc', 'mod_peerreviewstudio'),
        0
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_peerreviewstudio/rubriccopy',
        get_string('setting_rubriccopy', 'mod_peerreviewstudio'),
        get_string('setting_rubriccopy_desc', 'mod_peerreviewstudio'),
        0
    ));
}
