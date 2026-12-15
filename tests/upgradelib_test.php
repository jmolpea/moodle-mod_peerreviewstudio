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
require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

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
    public function test_the_upgrade_keeps_the_option_only_where_ai_review_was_on_and_the_site_decides(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio');
        $withai = $generator->create_instance(['course' => $course->id, 'aireviewenabled' => 1]);
        $withoutai = $generator->create_instance(['course' => $course->id]);
        // As the field is right after the upgrade step adds it.
        $DB->set_field('peerreviewstudio', 'aishowreviewedwork', 0);

        mod_peerreviewstudio_upgrade_show_reviewed_work_in_existing_activities();

        // Only the activity that already sent the reviewed work to the AI keeps the option.
        $this->assertSame(1, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $withai->id]));
        $this->assertSame(0, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $withoutai->id]));

        // Activities created from now on start with the option off.
        $columns = $DB->get_columns('peerreviewstudio');
        $this->assertSame('0', (string)$columns['aishowreviewedwork']->default_value);
        $new = $generator->create_instance(['course' => $course->id, 'aireviewenabled' => 1]);
        $this->assertSame(0, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $new->id]));

        // The option has no effect until the administrator allows it; the site setting is off by default.
        $this->assertEmpty(get_config('mod_peerreviewstudio', 'allowshowreviewedwork'));
        $activity = $DB->get_record('peerreviewstudio', ['id' => $withai->id]);
        $this->assertFalse(peerreviewstudio_ai_sees_reviewed_work($activity));
        set_config('allowshowreviewedwork', 1, 'mod_peerreviewstudio');
        $this->assertTrue(peerreviewstudio_ai_sees_reviewed_work($activity));
        $this->assertFalse(peerreviewstudio_ai_sees_reviewed_work($DB->get_record('peerreviewstudio', ['id' => $withoutai->id])));
    }
}
