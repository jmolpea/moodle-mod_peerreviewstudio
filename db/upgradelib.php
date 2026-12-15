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
 * Helpers for the upgrade script of mod_peerreviewstudio.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Keep the activity option on where the AI already assessed reviews with the reviewed work.
 *
 * Before the option "Show the reviewed work to the AI when assessing reviews"
 * existed, the AI assessment of a peer review always received the reviewed
 * submission, but only in activities with AI review enabled. Those keep the
 * option on; every other activity, and every new one, has it off. The option
 * only has effect while the site setting "Allow the AI to see the reviewed
 * work when assessing reviews" is on, which is off by default.
 *
 * @return void
 */
function mod_peerreviewstudio_upgrade_show_reviewed_work_in_existing_activities(): void {
    global $DB;

    $DB->set_field('peerreviewstudio', 'aishowreviewedwork', 1, ['aireviewenabled' => 1]);
}
