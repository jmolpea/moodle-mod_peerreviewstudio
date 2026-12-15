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

namespace mod_peerreviewstudio\event;

/**
 * Assignment queue processed event: a tutor ran the reviewer matching by hand.
 *
 * The number of reviewer assignments created is in other['created'].
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignment_queue_processed extends \core\event\base {
    /**
     * Initialise event metadata.
     *
     * @return void
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'peerreviewstudio';
    }

    /**
     * Return the event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventassignmentqueueprocessed', 'mod_peerreviewstudio');
    }

    /**
     * Return the event description.
     *
     * @return string
     */
    public function get_description(): string {
        $created = (int)($this->other['created'] ?? 0);
        return "The user with id '{$this->userid}' ran the reviewer matching, which created {$created} " .
            "reviewer assignments, in the peerreviewstudio activity with course module id '{$this->contextinstanceid}'.";
    }

    /**
     * Return the event url.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/peerreviewstudio/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Return objectid mapping for backup/restore.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'peerreviewstudio', 'restore' => 'peerreviewstudio'];
    }
}
