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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_peerreviewstudio\event\submission_updated::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_peerreviewstudio\event\review_updated::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_peerreviewstudio\event\assignment_queue_processed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_peerreviewstudio\event\ai_policy_accepted::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_save_submission')]
#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_save_review')]
#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_tutor_process_assignment_queue')]
#[\PHPUnit\Framework\Attributes\CoversFunction('peerreviewstudio_accept_ai_policy')]
/**
 * Unit tests for the log events of the actions that change learner work or grades.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \mod_peerreviewstudio\event\submission_updated
 * @covers      \mod_peerreviewstudio\event\review_updated
 * @covers      \mod_peerreviewstudio\event\assignment_queue_processed
 * @covers      \mod_peerreviewstudio\event\ai_policy_accepted
 * @covers      ::peerreviewstudio_save_submission
 * @covers      ::peerreviewstudio_save_review
 * @covers      ::peerreviewstudio_tutor_process_assignment_queue
 * @covers      ::peerreviewstudio_accept_ai_policy
 */
final class events_test extends \advanced_testcase {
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
     * Events of one class among the ones caught.
     *
     * @param \core\event\base[] $events Caught events.
     * @param string $class Event class.
     * @return \core\event\base[]
     */
    protected function events_of(array $events, string $class): array {
        return array_values(array_filter($events, static fn($event) => $event instanceof $class));
    }

    public function test_editing_a_submission_is_logged_as_an_update(): void {
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'autoassignenabled' => 0]);
        $learner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $sink = $this->redirectEvents();
        $submission = $this->plugingenerator->create_submission($instance, $learner->id, 'First version');
        $this->plugingenerator->create_submission($instance, $learner->id, 'Second version');
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $this->events_of($events, \mod_peerreviewstudio\event\submission_created::class));
        $updated = $this->events_of($events, event\submission_updated::class);
        $this->assertCount(1, $updated);
        $this->assertEquals($submission->id, $updated[0]->objectid);
        $this->assertEquals($learner->id, $updated[0]->userid);
        $this->assertSame('u', $updated[0]->crud);
        $this->assertEquals(\context_module::instance($instance->cmid)->id, $updated[0]->contextid);
        $this->assertNotEmpty($updated[0]->get_name());
        $this->assertStringContainsString((string)$submission->id, $updated[0]->get_description());
        $this->assertInstanceOf(\moodle_url::class, $updated[0]->get_url());
    }

    public function test_a_review_saved_again_is_logged_as_an_update(): void {
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id]);
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $b = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $suba = $this->plugingenerator->create_submission($instance, $a->id);
        $this->plugingenerator->create_submission($instance, $b->id);
        $assignment = $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id);

        $sink = $this->redirectEvents();
        $review = $this->plugingenerator->create_review($instance, $assignment, 1, 'First save');
        // A second save of the same assignment (a double submission) replaces the review.
        $this->plugingenerator->create_review($instance, $assignment, 2, 'Second save');
        $events = $sink->get_events();
        $sink->close();

        $submitted = $this->events_of($events, event\review_submitted::class);
        $this->assertCount(1, $submitted);
        $this->assertSame('c', $submitted[0]->crud);
        $updated = $this->events_of($events, event\review_updated::class);
        $this->assertCount(1, $updated);
        $this->assertEquals($review->id, $updated[0]->objectid);
        $this->assertEquals($b->id, $updated[0]->userid);
        $this->assertSame('u', $updated[0]->crud);
        $this->assertNotEmpty($updated[0]->get_name());
        $this->assertNotEmpty($updated[0]->get_description());
    }

    public function test_a_tutor_running_the_matching_is_logged(): void {
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'autoassignenabled' => 0]);
        $activity = $this->plugingenerator->get_activity($instance);
        $context = \context_module::instance($instance->cmid);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        for ($i = 0; $i < 2; $i++) {
            $learner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $submission = $this->plugingenerator->create_submission($instance, $learner->id);
            peerreviewstudio_queue_submission($activity, (int)$submission->id);
        }
        $this->setUser($teacher);

        $sink = $this->redirectEvents();
        $created = peerreviewstudio_tutor_process_assignment_queue($activity, $context);
        $events = $this->events_of($sink->get_events(), event\assignment_queue_processed::class);
        $sink->close();

        $this->assertSame(2, $created);
        $this->assertCount(1, $events);
        $this->assertEquals($activity->id, $events[0]->objectid);
        $this->assertEquals($teacher->id, $events[0]->userid);
        $this->assertSame(2, $events[0]->other['created']);
        $this->assertSame(\core\event\base::LEVEL_TEACHING, $events[0]->edulevel);
        $this->assertStringContainsString('created 2', $events[0]->get_description());
    }

    public function test_accepting_the_ai_policy_from_the_activity_is_logged_once(): void {
        $this->plugingenerator->use_fake_ai();
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'aireviewenabled' => 1]);
        $activity = $this->plugingenerator->get_activity($instance);
        $context = \context_module::instance($instance->cmid);
        $learner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $sink = $this->redirectEvents();
        $this->assertTrue(peerreviewstudio_accept_ai_policy($activity, $context, (int)$learner->id));
        // Accepting again records nothing new.
        $this->assertTrue(peerreviewstudio_accept_ai_policy($activity, $context, (int)$learner->id));
        $events = $this->events_of($sink->get_events(), event\ai_policy_accepted::class);
        $sink->close();

        $this->assertTrue(\core_ai\manager::get_user_policy_status((int)$learner->id));
        $this->assertCount(1, $events);
        $this->assertEquals($learner->id, $events[0]->userid);
        $this->assertEquals($context->id, $events[0]->contextid);
        $this->assertSame('c', $events[0]->crud);
        $this->assertNotEmpty($events[0]->get_name());
        $this->assertNotEmpty($events[0]->get_description());
    }
}
