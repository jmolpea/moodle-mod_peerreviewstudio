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

namespace mod_peerreviewstudio;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/peerreviewstudio/db/upgradelib.php');

#[\PHPUnit\Framework\Attributes\CoversFunction('mod_peerreviewstudio_upgrade_show_reviewed_work_in_existing_activities')]
/**
 * Tests for the upgrade helpers.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      ::mod_peerreviewstudio_upgrade_show_reviewed_work_in_existing_activities
 */
final class upgradelib_test extends \advanced_testcase {
    public function test_existing_activities_keep_showing_the_reviewed_work_and_new_ones_start_without_it(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio');
        $existing = [
            $generator->create_instance(['course' => $course->id, 'aireviewenabled' => 1]),
            $generator->create_instance(['course' => $course->id]),
        ];
        // As the field is right after the upgrade step adds it.
        $DB->set_field('peerreviewstudio', 'aishowreviewedwork', 0);

        mod_peerreviewstudio_upgrade_show_reviewed_work_in_existing_activities();

        foreach ($existing as $instance) {
            $this->assertSame(1, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $instance->id]));
        }

        // Activities created from now on start with the option off.
        $columns = $DB->get_columns('peerreviewstudio');
        $this->assertSame('0', (string)$columns['aishowreviewedwork']->default_value);
        $new = $generator->create_instance(['course' => $course->id, 'aireviewenabled' => 1]);
        $this->assertSame(0, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $new->id]));
        foreach ($existing as $instance) {
            $this->assertSame(1, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $instance->id]));
        }
    }
}
