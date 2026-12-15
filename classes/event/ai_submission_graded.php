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
 * AI submission graded event: the AI grade and feedback of a submission were stored.
 *
 * The 'fallback' value in other tells whether the AI grade stands in for
 * missing peer reviews (fallback review) or is blended with them (second review).
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_submission_graded extends \core\event\base {
    /**
     * Initialise event metadata.
     *
     * @return void
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'peerreviewstudio_submissions';
    }

    /**
     * Return the event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventaisubmissiongraded', 'mod_peerreviewstudio');
    }

    /**
     * Return the event description.
     *
     * @return string
     */
    public function get_description(): string {
        $kind = !empty($this->other['fallback']) ? 'fallback review' : 'second review';
        return "The AI {$kind} graded submission with id '{$this->objectid}' of the user with id " .
            "'{$this->relateduserid}' in the peerreviewstudio activity with course module id '{$this->contextinstanceid}'.";
    }

    /**
     * Return the event url.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/peerreviewstudio/submission.php', [
            'id' => $this->contextinstanceid,
            'sid' => $this->objectid,
        ]);
    }

    /**
     * Check the data the event needs.
     *
     * @return void
     */
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
    }

    /**
     * Return objectid mapping for backup/restore.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'peerreviewstudio_submissions', 'restore' => 'peerreviewstudio_submission'];
    }
}
