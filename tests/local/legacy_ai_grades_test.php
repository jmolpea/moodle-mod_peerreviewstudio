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

namespace mod_peerreviewstudio\local;

#[\PHPUnit\Framework\Attributes\CoversClass(legacy_ai_grades::class)]
/**
 * Tests of the list of AI grades of exactly 100 or 0 stored before version 1.1.1.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \mod_peerreviewstudio\local\legacy_ai_grades
 */
final class legacy_ai_grades_test extends \advanced_testcase {
    /** @var \stdClass Course used by the test. */
    protected \stdClass $course;

    /** @var \stdClass Activity instance. */
    protected \stdClass $instance;

    /** @var int When the site started rejecting AI grades outside the scale, for these tests. */
    protected int $fixedsince;

    /**
     * Common set-up: a site that reached version 1.1.1 ten days ago.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->instance = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio')
            ->create_instance(['course' => $this->course->id, 'workflowmode' => 'manual']);
        $this->fixedsince = time() - 10 * DAYSECS;
        set_config('aiscalefixtime', $this->fixedsince, 'mod_peerreviewstudio');
    }

    /**
     * A learner with a submission that carries the given AI grade.
     *
     * @param float|null $aigrade AI grade stored, or null for none.
     * @param int $aitimegraded When the AI graded it.
     * @return \stdClass Submission record.
     */
    protected function submission_with_ai_grade(?float $aigrade, int $aitimegraded): \stdClass {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio')
            ->create_submission($this->instance, (int)$student->id);
        $DB->set_field('peerreviewstudio_submissions', 'aigrade', $aigrade, ['id' => $submission->id]);
        $DB->set_field('peerreviewstudio_submissions', 'aitimegraded', $aitimegraded, ['id' => $submission->id]);
        return $DB->get_record('peerreviewstudio_submissions', ['id' => $submission->id]);
    }

    public function test_the_cut_off_is_the_moment_the_site_recorded_and_unknown_without_it(): void {
        $this->assertSame($this->fixedsince, legacy_ai_grades::fixed_since());
        unset_config('aiscalefixtime', 'mod_peerreviewstudio');
        $this->assertSame(0, legacy_ai_grades::fixed_since());
    }

    public function test_only_old_ai_grades_at_either_end_of_the_scale_are_listed(): void {
        global $DB;

        $before = $this->fixedsince - DAYSECS;
        $hundred = $this->submission_with_ai_grade(100.0, $before);
        $zero = $this->submission_with_ai_grade(0.0, $before - 60);
        // Not listed: inside the scale, graded after the fix, never graded, abandoned, and erased.
        $this->submission_with_ai_grade(99.99, $before);
        $this->submission_with_ai_grade(0.01, $before);
        $this->submission_with_ai_grade(100.0, $this->fixedsince);
        $this->submission_with_ai_grade(0.0, $this->fixedsince + DAYSECS);
        $this->submission_with_ai_grade(null, 0);
        $this->submission_with_ai_grade(null, $before);
        $erased = $this->submission_with_ai_grade(100.0, $before);
        $DB->set_field('peerreviewstudio_submissions', 'userid', 0, ['id' => $erased->id]);
        $stored = $DB->get_records('peerreviewstudio_submissions', null, 'id', 'id, aigrade, finalgrade, submissiongrade');

        $rows = legacy_ai_grades::rows((int)$this->instance->id);

        // Oldest AI grade first.
        $this->assertSame([(int)$zero->id, (int)$hundred->id], array_map(static fn($row) => (int)$row->id, $rows));
        $this->assertSame(2, legacy_ai_grades::count((int)$this->instance->id));
        $this->assertEqualsWithDelta(100.0, (float)$rows[1]->aigrade, 0.0001);
        $this->assertNotEmpty($rows[0]->firstname);
        // Listing recalculates nothing.
        $this->assertEquals(
            $stored,
            $DB->get_records('peerreviewstudio_submissions', null, 'id', 'id, aigrade, finalgrade, submissiongrade')
        );

        // Another activity has its own list.
        $other = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio')
            ->create_instance(['course' => $this->course->id]);
        $this->assertSame([], legacy_ai_grades::rows((int)$other->id));
        $this->assertSame(0, legacy_ai_grades::count((int)$other->id));
    }

    public function test_nothing_is_listed_on_a_site_that_never_recorded_the_fix(): void {
        $this->submission_with_ai_grade(100.0, $this->fixedsince - DAYSECS);
        unset_config('aiscalefixtime', 'mod_peerreviewstudio');

        $this->assertSame([], legacy_ai_grades::rows((int)$this->instance->id));
        $this->assertSame(0, legacy_ai_grades::count((int)$this->instance->id));
    }

    public function test_a_tutor_only_gets_the_learners_of_the_group_they_may_see(): void {
        $generator = $this->getDataGenerator();
        $ingroup = $this->submission_with_ai_grade(100.0, $this->fixedsince - DAYSECS);
        $this->submission_with_ai_grade(0.0, $this->fixedsince - DAYSECS);
        $group = $generator->create_group(['courseid' => $this->course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $ingroup->userid]);

        $rows = legacy_ai_grades::rows((int)$this->instance->id, (int)$group->id);
        $this->assertSame([(int)$ingroup->id], array_map(static fn($row) => (int)$row->id, $rows));
        $this->assertSame(1, legacy_ai_grades::count((int)$this->instance->id, (int)$group->id));
        // A tutor who may see no group at all.
        $this->assertSame([], legacy_ai_grades::rows((int)$this->instance->id, null));
        $this->assertSame(0, legacy_ai_grades::count((int)$this->instance->id, null));
    }

    public function test_the_list_stops_at_its_limit_and_the_total_is_still_reported(): void {
        global $DB;

        $first = $this->submission_with_ai_grade(100.0, $this->fixedsince - DAYSECS);
        // Many more rows, written directly: only their number matters here.
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $records = [];
        for ($number = 0; $number < legacy_ai_grades::MAX_ROWS + 4; $number++) {
            $record = clone $first;
            unset($record->id);
            $record->userid = $student->id;
            $record->aigrade = 0;
            $records[] = $record;
        }
        $DB->insert_records('peerreviewstudio_submissions', $records);

        $this->assertCount(legacy_ai_grades::MAX_ROWS, legacy_ai_grades::rows((int)$this->instance->id));
        $this->assertSame(legacy_ai_grades::MAX_ROWS + 5, legacy_ai_grades::count((int)$this->instance->id));
    }

    public function test_the_tutor_sees_the_list_closed_and_only_when_there_is_something_to_list(): void {
        global $PAGE;

        $cm = get_fast_modinfo($this->course)->get_cm($this->instance->cmid);
        $activity = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio')->get_activity($this->instance);
        $PAGE->set_url('/mod/peerreviewstudio/view.php', ['id' => $cm->id]);
        $renderer = $PAGE->get_renderer('mod_peerreviewstudio');

        // Nothing to list: nothing is added to the dashboard.
        $this->assertSame('', $renderer->legacy_ai_grades($cm, $activity, [], 0, $this->fixedsince));

        $submission = $this->submission_with_ai_grade(100.0, $this->fixedsince - DAYSECS);
        $rows = legacy_ai_grades::rows((int)$this->instance->id);
        $html = $renderer->legacy_ai_grades($cm, $activity, $rows, 7, $this->fixedsince);

        $this->assertStringContainsString('<details', $html);
        $this->assertStringNotContainsString('<details open', $html);
        $this->assertStringContainsString(get_string('legacyaigrades_heading', 'mod_peerreviewstudio', 7), $html);
        $this->assertStringContainsString(s(fullname(\core_user::get_user($submission->userid))), $html);
        $this->assertStringContainsString('submission.php?id=' . $cm->id . '&amp;sid=' . $submission->id, $html);
        $this->assertStringContainsString(get_string('legacyaigrades_more', 'mod_peerreviewstudio', 6), $html);
    }
}
