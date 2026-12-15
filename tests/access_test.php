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

#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_pluginfile')]
#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_can_download_submission_files')]
#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_get_reviewer_candidates')]
#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_get_visible_reviewer_candidates')]
#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_get_visible_submission_assignments')]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_peerreviewstudio\output\renderer::class)]
/**
 * Unit tests for who may reach a submission: its files, its reviewers, and
 * the names a tutor sees, including separate groups.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      ::peerreviewstudio_pluginfile
 * @covers      ::peerreviewstudio_can_download_submission_files
 * @covers      ::peerreviewstudio_get_reviewer_candidates
 * @covers      ::peerreviewstudio_get_visible_reviewer_candidates
 * @covers      ::peerreviewstudio_get_visible_submission_assignments
 * @covers      \mod_peerreviewstudio\output\renderer
 */
final class access_test extends \advanced_testcase {
    /** @var \stdClass Course used by the test. */
    protected \stdClass $course;

    /** @var \mod_peerreviewstudio_generator Plugin generator. */
    protected \mod_peerreviewstudio_generator $plugingenerator;

    /**
     * Common set-up: a course, the plugin generator, and no real notifications.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/peerreviewstudio/lib.php');

        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->plugingenerator = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio');
        $this->redirectMessages();
    }

    /**
     * Attach one file to a submission.
     *
     * @param \stdClass $instance Activity instance (with cmid).
     * @param \stdClass $submission Submission record.
     * @return void
     */
    protected function attach_file(\stdClass $instance, \stdClass $submission): void {
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($instance->cmid)->id,
            'component' => 'mod_peerreviewstudio',
            'filearea' => 'submission_files',
            'itemid' => $submission->id,
            'filepath' => '/',
            'filename' => 'work.txt',
        ], 'Work');
    }

    /**
     * Whether the current user may download the files of a submission.
     *
     * @param \stdClass $instance Activity instance (with cmid).
     * @param \stdClass $submission Submission record.
     * @return bool
     */
    protected function can_download(\stdClass $instance, \stdClass $submission): bool {
        $cm = get_fast_modinfo($this->course)->get_cm($instance->cmid);
        return peerreviewstudio_can_download_submission_files($cm, \context_module::instance($cm->id), $submission);
    }

    /**
     * Ask the plugin file handler for a submission file without sending it.
     *
     * @param \stdClass $instance Activity instance (with cmid).
     * @param \stdClass $submission Submission record.
     * @return bool False when access is denied.
     */
    protected function serve(\stdClass $instance, \stdClass $submission): bool {
        global $PAGE;

        // Each file request is a page of its own.
        $PAGE = new \moodle_page();
        $cm = get_fast_modinfo($this->course)->get_cm($instance->cmid);
        return peerreviewstudio_pluginfile(
            $this->course,
            $cm,
            \context_module::instance($cm->id),
            'submission_files',
            [$submission->id, 'work.txt'],
            true,
            ['dontdie' => true]
        );
    }

    public function test_reviewers_reach_the_files_only_once_they_can_review(): void {
        global $DB;

        $instance = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'workflowmode' => 'manual',
            'manualphase' => 'submission',
        ]);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $reviewer = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $stranger = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->plugingenerator->create_submission($instance, $author->id);
        $this->plugingenerator->create_submission($instance, $reviewer->id);
        $this->attach_file($instance, $submission);

        // Allocation phase: the reviewer is matched but cannot see the work yet.
        $DB->set_field('peerreviewstudio', 'manualphase', 'allocation', ['id' => $instance->id]);
        peerreviewstudio_process_assignment_queue($this->plugingenerator->get_activity($instance));
        $this->assertNotFalse($this->plugingenerator->get_open_assignment((int)$submission->id, (int)$reviewer->id));

        $this->setUser($author);
        $this->assertTrue($this->can_download($instance, $submission));
        $this->setUser($reviewer);
        $this->assertFalse($this->can_download($instance, $submission));
        $this->assertFalse($this->serve($instance, $submission));
        $this->setUser($stranger);
        $this->assertFalse($this->can_download($instance, $submission));
        $this->assertFalse($this->serve($instance, $submission));

        // Review phase: the matched reviewer may, a learner who was not matched still may not.
        $DB->set_field('peerreviewstudio', 'manualphase', 'review', ['id' => $instance->id]);
        $this->setUser($reviewer);
        $this->assertTrue($this->can_download($instance, $submission));
        $this->setUser($stranger);
        $this->assertFalse($this->can_download($instance, $submission));

        // After the review the reviewer keeps access, even once the phase closes.
        $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$submission->id, (int)$reviewer->id),
            2
        );
        $DB->set_field('peerreviewstudio', 'manualphase', 'closed', ['id' => $instance->id]);
        $this->setUser($reviewer);
        $this->assertTrue($this->can_download($instance, $submission));

        // A submission of another activity is never served through this one.
        $other = $this->plugingenerator->create_instance(['course' => $this->course->id]);
        $this->setUser($author);
        $this->assertFalse($this->serve($other, $submission));
    }

    public function test_separate_groups_limit_reviewers_files_and_names(): void {
        $generator = $this->getDataGenerator();
        $group1 = $generator->create_group(['courseid' => $this->course->id]);
        $group2 = $generator->create_group(['courseid' => $this->course->id]);
        $a = $generator->create_and_enrol($this->course, 'student');
        $b = $generator->create_and_enrol($this->course, 'student');
        $c = $generator->create_and_enrol($this->course, 'student');
        $nogroup1 = $generator->create_and_enrol($this->course, 'student');
        $nogroup2 = $generator->create_and_enrol($this->course, 'student');
        $tutor1 = $generator->create_and_enrol($this->course, 'teacher');
        $tutor2 = $generator->create_and_enrol($this->course, 'teacher');
        groups_add_member($group1, $a);
        groups_add_member($group1, $b);
        groups_add_member($group1, $tutor1);
        groups_add_member($group2, $c);
        groups_add_member($group2, $tutor2);

        $instance = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'autoassignenabled' => 0,
            'groupmode' => SEPARATEGROUPS,
        ]);
        $activity = $this->plugingenerator->get_activity($instance);
        $cm = get_fast_modinfo($this->course)->get_cm($instance->cmid);
        $context = \context_module::instance($cm->id);
        $suba = $this->plugingenerator->create_submission($instance, $a->id);
        $this->plugingenerator->create_submission($instance, $b->id);
        $this->plugingenerator->create_submission($instance, $c->id);
        $subn1 = $this->plugingenerator->create_submission($instance, $nogroup1->id);
        $this->plugingenerator->create_submission($instance, $nogroup2->id);
        $this->attach_file($instance, $suba);

        // The open pool stays inside the author's groups; learners in no group review each other.
        $ids = static fn(array $list): array => array_map(static fn($x) => (int)$x->userid, $list);
        $candidates = peerreviewstudio_get_reviewer_candidates($activity, $suba);
        $this->assertSame([(int)$b->id], $ids($candidates['eligible']));
        $this->assertCount(3, $candidates['ineligible']);
        foreach ($candidates['ineligible'] as $blocked) {
            $this->assertSame(['groupmismatch'], $blocked->reasons);
        }
        $this->assertSame([(int)$nogroup2->id], $ids(peerreviewstudio_get_reviewer_candidates($activity, $subn1)['eligible']));

        // A pool chosen on purpose is kept: "different groups" crosses them.
        $crossing = clone($activity);
        $crossing->reviewpoolmode = 'differentgroup';
        $this->assertEqualsCanonicalizing(
            [(int)$c->id, (int)$nogroup1->id, (int)$nogroup2->id],
            $ids(peerreviewstudio_get_reviewer_candidates($crossing, $suba)['eligible'])
        );

        // A tutor of group 2 does not see group 1 candidates nor reviewer names, nor its files.
        $assignment = peerreviewstudio_create_assignment($activity, $suba, (int)$c->id);
        $this->setUser($tutor2);
        $this->assertFalse($this->can_download($instance, $suba));
        $this->assertSame([], peerreviewstudio_get_visible_reviewer_candidates($cm, $context, $activity, $suba)['eligible']);
        $this->setUser($tutor1);
        $this->assertTrue($this->can_download($instance, $suba));
        $this->assertSame(
            [(int)$b->id],
            $ids(peerreviewstudio_get_visible_reviewer_candidates($cm, $context, $activity, $suba)['eligible'])
        );
        $rows = peerreviewstudio_get_visible_submission_assignments($cm, $context, (int)$suba->id);
        $this->assertTrue($rows[$assignment->id]->reviewerhidden);
        $this->assertSame('', $rows[$assignment->id]->firstname);
        $this->assertSame('', $rows[$assignment->id]->lastname);

        // A tutor with access to every group sees everybody.
        $this->setAdminUser();
        $rows = peerreviewstudio_get_visible_submission_assignments($cm, $context, (int)$suba->id);
        $this->assertFalse($rows[$assignment->id]->reviewerhidden);
        $this->assertSame($c->firstname, $rows[$assignment->id]->firstname);
    }

    public function test_candidate_names_are_escaped_in_the_manual_assignment_list(): void {
        global $DB, $PAGE;

        $generator = $this->getDataGenerator();
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'autoassignenabled' => 0]);
        $activity = $this->plugingenerator->get_activity($instance);
        $cm = get_fast_modinfo($this->course)->get_cm($instance->cmid);
        $context = \context_module::instance($cm->id);
        $author = $generator->create_and_enrol($this->course, 'student');
        $candidate = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Eve', 'lastname' => 'Doe']);
        // Moodle cleans names typed in its forms; a name stored by another way (an external
        // user source, for example) may still carry markup.
        $DB->set_field('user', 'firstname', '<script>alert(1)</script>Eve', ['id' => $candidate->id]);
        $submission = $this->plugingenerator->create_submission($instance, $author->id);
        $this->plugingenerator->create_submission($instance, $candidate->id);
        $this->setUser($generator->create_and_enrol($this->course, 'editingteacher'));

        $PAGE->set_url(new \moodle_url('/mod/peerreviewstudio/submission.php', ['id' => $cm->id, 'sid' => $submission->id]));
        $PAGE->set_cm($cm, $this->course);
        /** @var \mod_peerreviewstudio\output\renderer $renderer */
        $renderer = $PAGE->get_renderer('mod_peerreviewstudio');
        $html = $renderer->submission_detail(
            $cm,
            $context,
            $activity,
            $submission,
            \core_user::get_user($author->id),
            [],
            [],
            [],
            peerreviewstudio_get_visible_reviewer_candidates($cm, $context, $activity, $submission)
        );

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Eve', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }
}
