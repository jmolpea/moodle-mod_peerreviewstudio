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
 * Installation steps for mod_peerreviewstudio.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs once, after the tables are created.
 *
 * @return bool
 */
function xmldb_peerreviewstudio_install(): bool {
    // A new site rejects AI grades outside the 0 to 100 scale from its
    // first day. AI grades that arrive later in restored backups and are
    // older than this may have been cut by an earlier version elsewhere.
    set_config('aiscalefixtime', time(), 'mod_peerreviewstudio');

    return true;
}
