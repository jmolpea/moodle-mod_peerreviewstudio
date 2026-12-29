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

namespace mod_peerreviewstudio\task;

use mod_peerreviewstudio\local\ai\client;

#[\PHPUnit\Framework\Attributes\CoversClass(ai_review_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(ai_fallback_review_task::class)]
/**
 * Unit tests for the AI review tasks.
 *
 * No test here talks to an AI provider: the client is replaced by one that
 * answers from memory.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \mod_peerreviewstudio\task\ai_review_task
 * @covers      \mod_peerreviewstudio\task\ai_fallback_review_task
 */
final class ai_review_task_test extends \advanced_testcase {
    /** @var \stdClass Course used by the test. */
    protected \stdClass $course;

    /** @var \mod_peerreviewstudio_generator Plugin generator. */
    protected \mod_peerreviewstudio_generator $plugingenerator;

    /** @var \phpunit_message_sink Sink collecting the notifications sent. */
    protected \phpunit_message_sink $sink;

    /** @var \mod_peerreviewstudio\local\ai\fake_client AI client answering from memory. */
    protected \mod_peerreviewstudio\local\ai\fake_client $ai;

    /**
     * Common set-up.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/peerreviewstudio/lib.php');

        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->plugingenerator = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio');
        $this->sink = $this->redirectMessages();
        $this->ai = $this->plugingenerator->use_fake_ai();
        // The daily retries of the AI fallback have their own tests, which set
        // them; everywhere else the fallback tells the tutors when it gives up.
        set_config('aifallbackdailyretries', 0, 'mod_peerreviewstudio');
    }

    /**
     * Create a student who has accepted the site AI policy.
     *
     * @return \stdClass
     */
    protected function create_student(): \stdClass {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->plugingenerator->accept_ai_policy((int)$student->id);
        return $student;
    }

    /**
     * Run one task, discarding what it traces.
     *
     * @param \core\task\adhoc_task $task Task to run.
     * @param array $customdata Task custom data.
     */
    protected function run_task(\core\task\adhoc_task $task, array $customdata): void {
        $task->set_custom_data($customdata);
        ob_start();
        try {
            $task->execute();
        } finally {
            ob_end_clean();
        }
    }

    public function test_second_review_grades_the_submission_and_the_reviewer(): void {
        global $DB;

        $this->ai->answer_with(60.0);
        $instance = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'aireviewenabled' => 1,
            'aigradeweight' => 50,
            'grademaxreview' => 20,
            'name' => 'Essay on tides',
        ]);
        $a = $this->create_student();
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'The moon pulls the sea');
        $this->plugingenerator->create_submission($instance, $b->id);
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3,
            'Solid explanation'
        );

        // Saving the review queued the AI task.
        $queued = \core\task\manager::get_adhoc_tasks(ai_review_task::class);
        $this->assertCount(1, $queued);
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertEqualsWithDelta(60.0, (float)$submission->aigrade, 0.0001);
        $this->assertSame('AI feedback', $submission->aifeedback);
        // Peers proposed 100, the AI 60, weighted half and half.
        $this->assertEqualsWithDelta(80.0, (float)$submission->submissiongrade, 0.0001);

        $review = $DB->get_record('peerreviewstudio_reviews', ['id' => $review->id]);
        $this->assertEqualsWithDelta(60.0, (float)$review->aireviewergrade, 0.0001);
        // The reviewer's participation credit (20) is scaled by the AI assessment of the review.
        $this->assertEqualsWithDelta(
            12.0,
            (float)$DB->get_field('peerreviewstudio_submissions', 'reviewgrade', ['userid' => $b->id]),
            0.0001
        );

        // What was sent: the work and the review, wrapped as untrusted, and no identities.
        $requests = $this->ai->requests;
        $this->assertCount(2, $requests);
        $this->assertStringContainsString('Essay on tides', $requests[0]->prompt);
        $this->assertStringContainsString(client::wrap_untrusted('The moon pulls the sea'), $requests[0]->prompt);
        $this->assertStringContainsString('Solid explanation', $requests[1]->prompt);
        // The assessment of the review is recorded for the reviewer: it never carries the author's work.
        $this->assertStringNotContainsString('The moon pulls the sea', $requests[1]->prompt);
        $this->assertStringContainsString(ai_review_task::REVIEWED_WORK_NOT_SHOWN, $requests[1]->prompt);
        foreach ($requests as $request) {
            foreach ([$a, $b] as $user) {
                $this->assertStringNotContainsString($user->email, $request->prompt);
                $this->assertStringNotContainsString(fullname($user), $request->prompt);
            }
            $this->assertEquals(\context_module::instance($instance->cmid)->id, $request->contextid);
        }
        // Each request is made for the person who wrote the content: the author, then the reviewer.
        $this->assertEquals($a->id, $requests[0]->userid);
        $this->assertEquals($b->id, $requests[1]->userid);

        // Running the task again asks nothing: both assessments are stored.
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
        $this->assertCount(2, $this->ai->requests);
    }

    public function test_the_reviewed_work_reaches_the_ai_only_with_the_site_setting_the_option_and_the_author(): void {
        global $DB;

        $this->ai->answer_with(70.0);

        // Option on and the author agreed, but the site setting is off (its default): the work stays out.
        $this->assertEmpty(get_config('mod_peerreviewstudio', 'allowshowreviewedwork'));
        $instance = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'aireviewenabled' => 1,
            'aishowreviewedwork' => 1,
        ]);
        $this->assertSame(1, (int)$this->plugingenerator->get_activity($instance)->aishowreviewedwork);
        $a = $this->create_student();
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'Essay about coral reefs');
        $this->plugingenerator->create_submission($instance, $b->id);
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3,
            'Good sources'
        );
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        $this->assertCount(2, $this->ai->requests);
        $this->assertEquals($b->id, $this->ai->requests[1]->userid);
        $this->assertStringContainsString(ai_review_task::REVIEWED_WORK_NOT_SHOWN, $this->ai->requests[1]->prompt);
        $this->assertStringNotContainsString('coral reefs', $this->ai->requests[1]->prompt);
        $this->assertFalse(peerreviewstudio_ai_sees_reviewed_work($this->plugingenerator->get_activity($instance)));

        // Once the administrator allows it, the assessment of the review carries the work, as untrusted content.
        set_config('allowshowreviewedwork', 1, 'mod_peerreviewstudio');
        $this->assertTrue(peerreviewstudio_ai_sees_reviewed_work($this->plugingenerator->get_activity($instance)));
        $DB->set_field('peerreviewstudio_reviews', 'aireviewergrade', null, ['id' => $review->id]);
        $DB->set_field('peerreviewstudio_reviews', 'aitimegraded', 0, ['id' => $review->id]);
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        // Only the review is assessed again: the submission already has its AI grade.
        $this->assertCount(3, $this->ai->requests);
        $reviewerrequest = $this->ai->requests[2];
        $this->assertEquals($b->id, $reviewerrequest->userid);
        $this->assertStringContainsString('Good sources', $reviewerrequest->prompt);
        $this->assertStringContainsString('SUBMISSION THAT WAS REVIEWED', $reviewerrequest->prompt);
        $this->assertStringContainsString(client::wrap_untrusted('Essay about coral reefs'), $reviewerrequest->prompt);
        $this->assertStringNotContainsString(ai_review_task::REVIEWED_WORK_NOT_SHOWN, $reviewerrequest->prompt);
        $this->assertStringNotContainsString(fullname($a), $reviewerrequest->prompt);

        // Site setting and option on, but the author has not accepted the AI policy: the work stays out.
        $instance2 = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'aireviewenabled' => 1,
            'aishowreviewedwork' => 1,
        ]);
        $c = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $d = $this->create_student();
        $subc = $this->plugingenerator->create_submission($instance2, $c->id, 'Essay about deserts');
        $this->plugingenerator->create_submission($instance2, $d->id);
        $review2 = $this->plugingenerator->create_review(
            $instance2,
            $this->plugingenerator->get_open_assignment((int)$subc->id, (int)$d->id),
            2,
            'Needs examples'
        );
        $this->run_task(new ai_review_task(), ['reviewid' => $review2->id]);

        // Only the review was sent: nothing for the author, and the placeholder instead of the work.
        $this->assertCount(4, $this->ai->requests);
        $request = $this->ai->requests[3];
        $this->assertEquals($d->id, $request->userid);
        $this->assertStringContainsString('Needs examples', $request->prompt);
        $this->assertStringNotContainsString('deserts', $request->prompt);
        $this->assertStringContainsString(ai_review_task::REVIEWED_WORK_NOT_SHOWN, $request->prompt);
    }

    public function test_each_ai_request_only_carries_content_of_the_user_it_is_recorded_for(): void {
        $this->ai->answer_with(55.0);
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'aireviewenabled' => 1]);
        $a = $this->create_student();
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'Author paragraph about volcanoes');
        $this->plugingenerator->create_submission($instance, $b->id, 'Reviewer paragraph about rivers');
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($instance->cmid)->id,
            'component' => 'mod_peerreviewstudio',
            'filearea' => 'submission_files',
            'itemid' => $suba->id,
            'filepath' => '/',
            'filename' => 'author-notes.txt',
        ], 'Magma chamber notes');
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            2,
            'Clear structure'
        );

        $sink = $this->redirectEvents();
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
        $events = $sink->get_events();
        $sink->close();

        [$authorrequest, $reviewerrequest] = $this->ai->requests;
        // The author's request: their text and the text of their file, but not its name.
        $this->assertEquals($a->id, $authorrequest->userid);
        $this->assertStringContainsString('volcanoes', $authorrequest->prompt);
        $this->assertStringNotContainsString('author-notes.txt', $authorrequest->prompt);
        $this->assertStringContainsString("ATTACHED FILE 1 (txt):\nMagma chamber notes", $authorrequest->prompt);
        // The reviewer's request: the review, and nothing of the author's work.
        $this->assertEquals($b->id, $reviewerrequest->userid);
        $this->assertStringContainsString('Clear structure', $reviewerrequest->prompt);
        foreach (['volcanoes', 'author-notes.txt', 'Magma chamber notes'] as $authorcontent) {
            $this->assertStringNotContainsString($authorcontent, $reviewerrequest->prompt);
        }

        // Both stored AI results are logged, each about the learner concerned.
        $logged = [];
        foreach ($events as $event) {
            $logged[get_class($event)] = $event;
        }
        $graded = $logged[\mod_peerreviewstudio\event\ai_submission_graded::class];
        $this->assertEquals($suba->id, $graded->objectid);
        $this->assertEquals($a->id, $graded->relateduserid);
        $this->assertFalse($graded->other['fallback']);
        $this->assertSame('u', $graded->crud);
        $this->assertNotEmpty($graded->get_description());
        $this->assertNotEmpty($graded->get_name());
        $assessed = $logged[\mod_peerreviewstudio\event\ai_review_assessed::class];
        $this->assertEquals($review->id, $assessed->objectid);
        $this->assertEquals($b->id, $assessed->relateduserid);
        $this->assertSame('u', $assessed->crud);
        $this->assertInstanceOf(\moodle_url::class, $assessed->get_url());
    }

    public function test_a_failing_provider_fails_the_task_so_it_is_retried(): void {
        $this->ai->answer_with(null);
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'aireviewenabled' => 1]);
        $a = $this->create_student();
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id);
        $this->plugingenerator->create_submission($instance, $b->id);
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3
        );

        try {
            $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
            $this->fail('The task must fail while the provider fails.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aireviewfailed', $e->errorcode);
        }

        // After retrying for long enough it gives up instead of failing forever.
        $task = new ai_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['reviewid' => $review->id]);
    }

    public function test_work_the_ai_cannot_read_is_not_graded_by_it(): void {
        global $DB;

        $this->ai->answer_with(90.0);
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'aireviewenabled' => 1]);
        $a = $this->create_student();
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'See the attached scan');
        $this->plugingenerator->create_submission($instance, $b->id);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($instance->cmid)->id,
            'component' => 'mod_peerreviewstudio',
            'filearea' => 'submission_files',
            'itemid' => $suba->id,
            'filepath' => '/',
            'filename' => 'scan.pdf',
        ], '%PDF-1.7');
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3
        );

        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        // Only the review itself was assessed.
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
        $this->assertEqualsWithDelta(90.0, (float)$DB->get_field('peerreviewstudio_reviews', 'aireviewergrade', []), 0.0001);
        $this->assertCount(1, $this->ai->requests);
    }

    public function test_fallback_review_grades_and_closes_an_unreviewed_submission(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        $this->ai->answer_with(70.0);
        $instance = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'aireviewenabled' => 1,
            'aifallbackenabled' => 1,
        ]);
        $activity = $this->plugingenerator->get_activity($instance);
        $a = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'Lonely essay');

        // Waiting for a reviewer for longer than the reassignment threshold.
        $DB->set_field('peerreviewstudio_queue', 'timecreated', time() - 5 * DAYSECS, ['submissionid' => $suba->id]);
        $this->sink->clear();
        $this->assertSame(1, peerreviewstudio_escalate_unresolved_submissions($activity));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(ai_fallback_review_task::class));

        $eventsink = $this->redirectEvents();
        $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);
        $graded = array_values(array_filter(
            $eventsink->get_events(),
            static fn($event) => $event instanceof \mod_peerreviewstudio\event\ai_submission_graded
        ));
        $eventsink->close();
        // The fallback grade is logged as such.
        $this->assertCount(1, $graded);
        $this->assertTrue($graded[0]->other['fallback']);
        $this->assertEquals($a->id, $graded[0]->relateduserid);

        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertSame('closed', $submission->status);
        $this->assertEqualsWithDelta(70.0, (float)$submission->finalgrade, 0.0001);
        $this->assertSame(0, $DB->count_records('peerreviewstudio_queue', ['status' => 'pending']));
        $grades = grade_get_grades($this->course->id, 'mod', 'peerreviewstudio', $instance->id, $a->id);
        $this->assertEqualsWithDelta(70.0, (float)$grades->items[0]->grades[$a->id]->grade, 0.0001);
        $names = array_map(static fn($message) => $message->eventtype, $this->sink->get_messages());
        $this->assertSame(['gradereceived'], array_values($names));
        $this->assertSame([], peerreviewstudio_get_tutor_incident_rows($activity));
    }

    public function test_fallback_hands_over_to_tutors_when_the_ai_cannot_help(): void {
        global $DB;

        $this->ai->answer_with(null);
        $instance = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'aireviewenabled' => 1,
            'aifallbackenabled' => 1,
        ]);
        $activity = $this->plugingenerator->get_activity($instance);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $a = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id);
        $DB->set_field('peerreviewstudio_queue', 'timecreated', time() - 5 * DAYSECS, ['submissionid' => $suba->id]);
        peerreviewstudio_escalate_unresolved_submissions($activity);
        $this->sink->clear();

        // First failures are retried.
        try {
            $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);
            $this->fail('The task must fail while the provider fails.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aifallbackfailed', $e->errorcode);
        }
        $this->assertSame([], $this->sink->get_messages());

        // Once it gives up, the tutors hear about it and the learner stays visible as an incident.
        $task = new ai_fallback_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['submissionid' => $suba->id]);

        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('tutorescalation', reset($messages)->eventtype);
        $this->assertEquals($teacher->id, reset($messages)->useridto);
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'finalgrade', ['id' => $suba->id]));
        $incidents = peerreviewstudio_get_tutor_incident_rows($activity);
        $this->assertSame('escalated', reset($incidents)->incidenttype);
    }

    public function test_content_is_only_sent_once_its_author_accepts_the_ai_policy(): void {
        global $DB;

        $this->ai->answer_with(75.0);
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'aireviewenabled' => 1]);
        $activity = $this->plugingenerator->get_activity($instance);
        // The author has not accepted the AI policy; the reviewer has.
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'Private essay about glaciers');
        $this->plugingenerator->create_submission($instance, $b->id);
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3,
            'Well argued'
        );
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        // Only the review was assessed, and the author's work was not shown to the AI.
        $this->assertCount(1, $this->ai->requests);
        $this->assertEquals($b->id, $this->ai->requests[0]->userid);
        $this->assertStringContainsString('Well argued', $this->ai->requests[0]->prompt);
        $this->assertStringNotContainsString('glaciers', $this->ai->requests[0]->prompt);
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertNull($submission->aigrade);
        $this->assertEquals(0, $submission->aitimegraded);

        // Nothing is waiting for the reviewer, and nothing can be queued for the author yet.
        $DB->delete_records('task_adhoc');
        $this->assertSame(0, peerreviewstudio_queue_pending_ai_reviews($activity, (int)$b->id));
        $this->assertSame(0, peerreviewstudio_queue_pending_ai_reviews($activity, (int)$a->id));

        // Once the author accepts the policy, the evaluation that was waiting is queued and done.
        $this->plugingenerator->accept_ai_policy((int)$a->id);
        $this->assertSame(1, peerreviewstudio_queue_pending_ai_reviews($activity, (int)$a->id));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(ai_review_task::class));
        // Asking again does not queue the same review twice.
        peerreviewstudio_queue_pending_ai_reviews($activity, (int)$a->id);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(ai_review_task::class));

        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
        $this->assertCount(2, $this->ai->requests);
        $this->assertEquals($a->id, $this->ai->requests[1]->userid);
        $this->assertStringContainsString('glaciers', $this->ai->requests[1]->prompt);
        $this->assertEqualsWithDelta(
            75.0,
            (float)$DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]),
            0.0001
        );
        $this->assertSame(0, peerreviewstudio_queue_pending_ai_reviews($activity, (int)$a->id));
    }

    public function test_a_request_limit_is_retried_for_longer_and_giving_up_is_final(): void {
        global $DB;

        $this->ai->answer_with(null, 429);
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'aireviewenabled' => 1]);
        $activity = $this->plugingenerator->get_activity($instance);
        $a = $this->create_student();
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id);
        $this->plugingenerator->create_submission($instance, $b->id);
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3
        );

        // Where another failure would be abandoned, a request limit is still retried.
        $task = new ai_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        try {
            $this->run_task($task, ['reviewid' => $review->id]);
            $this->fail('The task must keep failing while the request limit is reached.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aireviewfailed', $e->errorcode);
        }
        $this->assertEquals(0, $DB->get_field('peerreviewstudio_reviews', 'aitimegraded', ['id' => $review->id]));

        // Once the task gives up, both evaluations are marked as attempted and are not queued again.
        $task = new ai_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_RATE_LIMIT_FAIL_DELAY);
        $this->run_task($task, ['reviewid' => $review->id]);
        $this->assertGreaterThan(0, $DB->get_field('peerreviewstudio_reviews', 'aitimegraded', ['id' => $review->id]));
        $this->assertGreaterThan(0, $DB->get_field('peerreviewstudio_submissions', 'aitimegraded', ['id' => $suba->id]));
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
        $this->assertSame(0, peerreviewstudio_queue_pending_ai_reviews($activity, (int)$a->id));
        $this->assertSame(0, peerreviewstudio_queue_pending_ai_reviews($activity, (int)$b->id));
    }

    public function test_fallback_hands_over_to_tutors_when_the_author_has_not_accepted_the_ai_policy(): void {
        global $DB;

        $this->ai->answer_with(70.0);
        $instance = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'aireviewenabled' => 1,
            'aifallbackenabled' => 1,
        ]);
        $activity = $this->plugingenerator->get_activity($instance);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $suba = $this->plugingenerator->create_submission($instance, $a->id);
        $DB->set_field('peerreviewstudio_queue', 'timecreated', time() - 5 * DAYSECS, ['submissionid' => $suba->id]);
        peerreviewstudio_escalate_unresolved_submissions($activity);
        $this->sink->clear();

        $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);

        $this->assertSame([], $this->ai->requests);
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('tutorescalation', reset($messages)->eventtype);
        $this->assertEquals($teacher->id, reset($messages)->useridto);
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
    }

    public function test_nothing_is_queued_when_no_ai_provider_is_available(): void {
        $this->ai->available = false;
        $instance = $this->plugingenerator->create_instance(['course' => $this->course->id, 'aireviewenabled' => 1]);
        $a = $this->create_student();
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id);
        $this->plugingenerator->create_submission($instance, $b->id);
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3
        );

        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(ai_review_task::class));
        // A task left over from before the provider was removed does nothing.
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
        $this->assertSame([], $this->ai->requests);
    }

    /**
     * Remove one learner from an activity as an approved data deletion request does.
     *
     * @param \stdClass $instance Activity instance.
     * @param \stdClass $user Learner to remove.
     * @param bool $aslist Whether the request arrives as a list of users of the context.
     */
    protected function erase_learner(\stdClass $instance, \stdClass $user, bool $aslist = false): void {
        $context = \context_module::instance($instance->cmid);
        if ($aslist) {
            \mod_peerreviewstudio\privacy\provider::delete_data_for_users(
                new \core_privacy\local\request\approved_userlist($context, 'mod_peerreviewstudio', [$user->id])
            );
        } else {
            \mod_peerreviewstudio\privacy\provider::delete_data_for_user(
                new \core_privacy\local\request\approved_contextlist($user, 'mod_peerreviewstudio', [$context->id])
            );
        }
    }

    /**
     * The plugin events of the given classes, among those collected by a sink.
     *
     * @param \phpunit_event_sink $eventsink Event sink.
     * @param string ...$classes Event classes to keep.
     * @return \core\event\base[]
     */
    protected function ai_events(\phpunit_event_sink $eventsink, string ...$classes): array {
        return array_values(array_filter(
            $eventsink->get_events(),
            static fn($event) => in_array(get_class($event), $classes, true)
        ));
    }

    /**
     * Two learners with AI review on: B has reviewed the work of A.
     *
     * @param array $settings Extra activity settings.
     * @return array [instance, author, reviewer, author's submission, review]
     */
    protected function reviewed_submission(array $settings = []): array {
        $instance = $this->plugingenerator->create_instance(
            $settings + ['course' => $this->course->id, 'aireviewenabled' => 1, 'aigradeweight' => 50]
        );
        $a = $this->create_student();
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'The moon pulls the sea');
        $this->plugingenerator->create_submission($instance, $b->id);
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3,
            'Solid explanation'
        );
        return [$instance, $a, $b, $suba, $review];
    }

    /**
     * Ways a data deletion request reaches the plugin.
     *
     * @return array[]
     */
    public static function erasure_route_provider(): array {
        return ['one user' => [false], 'list of users' => [true]];
    }

    /**
     * An AI grade that comes back after its author was erased must not fill the emptied row again.
     *
     * @dataProvider erasure_route_provider
     * @param bool $aslist Whether the deletion request arrives as a list of users.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('erasure_route_provider')]
    public function test_an_ai_grade_that_arrives_after_the_author_was_erased_is_discarded(bool $aslist): void {
        global $DB;

        [$instance, $a, $b, $suba, $review] = $this->reviewed_submission(['aishowreviewedwork' => 1]);
        set_config('allowshowreviewedwork', 1, 'mod_peerreviewstudio');
        $this->ai->answer = json_encode(['grade' => 60, 'feedback' => 'It quotes: The moon pulls the sea']);
        // The author is erased while the provider is answering the first request, which grades their work.
        $this->ai->whilewaiting = function (int $request) use ($instance, $a, $aslist): void {
            if ($request === 1) {
                $this->erase_learner($instance, $a, $aslist);
            }
        };

        $eventsink = $this->redirectEvents();
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
        $graded = $this->ai_events($eventsink, \mod_peerreviewstudio\event\ai_submission_graded::class);
        $assessed = $this->ai_events($eventsink, \mod_peerreviewstudio\event\ai_review_assessed::class);
        $eventsink->close();

        // The row stays as the deletion left it, and nothing is attributed to the former author.
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertSame(0, (int)$submission->userid);
        $this->assertNull($submission->aigrade);
        $this->assertSame('', (string)$submission->aifeedback);
        $this->assertNull($submission->submissiongrade);
        $this->assertNull($submission->finalgrade);
        $this->assertSame([], $graded);
        $this->assertSame([], \mod_peerreviewstudio\privacy\provider::get_contexts_for_userid((int)$a->id)->get_contextids());

        // The reviewer is still there: their review is assessed, without the erased work.
        $this->assertCount(2, $this->ai->requests);
        $this->assertEquals($b->id, $this->ai->requests[1]->userid);
        $this->assertStringNotContainsString('The moon pulls the sea', $this->ai->requests[1]->prompt);
        $this->assertStringContainsString(ai_review_task::REVIEWED_WORK_NOT_SHOWN, $this->ai->requests[1]->prompt);
        $this->assertCount(1, $assessed);
        $this->assertEqualsWithDelta(
            60.0,
            (float)$DB->get_field('peerreviewstudio_reviews', 'aireviewergrade', ['id' => $review->id]),
            0.0001
        );
    }

    /**
     * An AI assessment that comes back after its reviewer was erased must not fill the emptied review again.
     *
     * @dataProvider erasure_route_provider
     * @param bool $aslist Whether the deletion request arrives as a list of users.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('erasure_route_provider')]
    public function test_an_ai_assessment_that_arrives_after_the_reviewer_was_erased_is_discarded(bool $aslist): void {
        global $DB;

        [$instance, $a, $b, $suba, $review] = $this->reviewed_submission();
        $this->ai->answer = json_encode(['grade' => 60, 'feedback' => 'It quotes: Solid explanation']);
        // The reviewer is erased while the provider is answering the second request, which assesses their review.
        $this->ai->whilewaiting = function (int $request) use ($instance, $b, $aslist): void {
            if ($request === 2) {
                $this->erase_learner($instance, $b, $aslist);
            }
        };

        $eventsink = $this->redirectEvents();
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
        $graded = $this->ai_events($eventsink, \mod_peerreviewstudio\event\ai_submission_graded::class);
        $assessed = $this->ai_events($eventsink, \mod_peerreviewstudio\event\ai_review_assessed::class);
        $eventsink->close();

        $stored = $DB->get_record('peerreviewstudio_reviews', ['id' => $review->id]);
        $this->assertSame(0, (int)$stored->reviewerid);
        $this->assertNull($stored->aireviewergrade);
        $this->assertSame('', (string)$stored->aireviewerfeedback);
        $this->assertSame('', (string)$stored->generalcomment);
        $this->assertSame([], $assessed);

        // The author was not erased: their one AI grade is stored and blended with the grade the review proposed.
        $this->assertCount(1, $graded);
        $this->assertEquals($a->id, $graded[0]->relateduserid);
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertEqualsWithDelta(60.0, (float)$submission->aigrade, 0.0001);
        $this->assertEqualsWithDelta(80.0, (float)$submission->submissiongrade, 0.0001);
    }

    public function test_nothing_a_reviewer_wrote_is_sent_to_the_ai_once_they_were_erased(): void {
        global $DB;

        [$instance, $a, $b, $suba, $review] = $this->reviewed_submission();
        $this->ai->answer_with(60.0);
        // The reviewer is erased while the provider is still grading the author's work.
        $this->ai->whilewaiting = function (int $request) use ($instance, $b): void {
            if ($request === 1) {
                $this->erase_learner($instance, $b);
            }
        };

        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        // The review, read before the deletion, never leaves the site.
        $this->assertCount(1, $this->ai->requests);
        $this->assertEquals($a->id, $this->ai->requests[0]->userid);
        $this->assertNull($DB->get_field('peerreviewstudio_reviews', 'aireviewergrade', ['id' => $review->id]));
        // The author's grade is still worked out with the AI grade that did arrive in time.
        $this->assertEqualsWithDelta(
            80.0,
            (float)$DB->get_field('peerreviewstudio_submissions', 'submissiongrade', ['id' => $suba->id]),
            0.0001
        );
    }

    public function test_an_ai_answer_that_arrives_after_the_activity_was_emptied_is_discarded(): void {
        global $DB;

        [$instance, , , , $review] = $this->reviewed_submission();
        $this->ai->answer_with(60.0);
        // Every learner's data in the context is deleted (expired context, course reset) during the first request.
        $this->ai->whilewaiting = function (int $request) use ($instance): void {
            if ($request === 1) {
                \mod_peerreviewstudio\privacy\provider::delete_data_for_all_users_in_context(
                    \context_module::instance($instance->cmid)
                );
            }
        };

        // The task ends quietly: it neither fails nor brings any row back.
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        $this->assertCount(1, $this->ai->requests);
        $this->assertSame(0, $DB->count_records('peerreviewstudio_submissions'));
        $this->assertSame(0, $DB->count_records('peerreviewstudio_reviews'));
    }

    /**
     * Create an escalated, unreviewed submission waiting for the AI fallback review.
     *
     * @param array $settings Extra activity settings.
     * @return array [instance, activity record, author, submission]
     */
    protected function escalated_submission(array $settings = []): array {
        global $DB;

        $instance = $this->plugingenerator->create_instance($settings + [
            'course' => $this->course->id,
            'aireviewenabled' => 1,
            'aifallbackenabled' => 1,
        ]);
        $activity = $this->plugingenerator->get_activity($instance);
        $a = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'Lonely essay');
        $DB->set_field('peerreviewstudio_queue', 'timecreated', time() - 5 * DAYSECS, ['submissionid' => $suba->id]);
        $this->assertSame(1, peerreviewstudio_escalate_unresolved_submissions($activity));
        $this->sink->clear();

        return [$instance, $activity, $a, $suba];
    }

    /**
     * Whether the AI answers the fallback request or keeps failing until the task gives up.
     *
     * @return array[]
     */
    public static function fallback_erasure_provider(): array {
        return [
            'answered, one user' => [70.0, false],
            'answered, list of users' => [70.0, true],
            'provider failed for good, one user' => [null, false],
        ];
    }

    /**
     * A fallback answer that comes back after the author was erased grades nobody and names nobody.
     *
     * @dataProvider fallback_erasure_provider
     * @param float|null $answer Grade the AI answers with; null when the provider fails.
     * @param bool $aslist Whether the deletion request arrives as a list of users.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('fallback_erasure_provider')]
    public function test_a_fallback_answer_that_arrives_after_the_author_was_erased_is_discarded(
        ?float $answer,
        bool $aslist
    ): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        [$instance, $activity, $a, $suba] = $this->escalated_submission();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->ai->answer_with($answer);
        $this->ai->whilewaiting = function () use ($instance, $a, $aslist): void {
            $this->erase_learner($instance, $a, $aslist);
        };

        $eventsink = $this->redirectEvents();
        $task = new ai_fallback_review_task();
        // A failing provider is at the point where the task stops retrying and would tell the tutors.
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['submissionid' => $suba->id]);
        $graded = $this->ai_events($eventsink, \mod_peerreviewstudio\event\ai_submission_graded::class);
        $eventsink->close();

        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertSame(0, (int)$submission->userid);
        $this->assertNull($submission->aigrade);
        $this->assertSame('', (string)$submission->aifeedback);
        $this->assertNull($submission->finalgrade);
        $this->assertSame([], $graded);
        // Neither the former author nor the tutors are told anything about the erased work.
        $this->assertSame([], $this->sink->get_messages());
        $grades = grade_get_grades($this->course->id, 'mod', 'peerreviewstudio', $instance->id, $a->id);
        $this->assertNull($grades->items[0]->grades[$a->id]->grade);
        $this->assertSame([], peerreviewstudio_get_tutor_incident_rows($activity));
    }

    public function test_fallback_grades_the_new_version_when_the_work_changed_meanwhile(): void {
        global $DB;

        [$instance, $activity, $a, $suba] = $this->escalated_submission(['workflowmode' => 'open']);
        $this->ai->answer_with(70.0);
        // The author replaces the work while the AI is reading the previous version.
        $this->ai->whilewaiting = static function (int $request) use ($DB, $suba): void {
            if ($request === 1) {
                $DB->update_record('peerreviewstudio_submissions', (object) [
                    'id' => $suba->id,
                    'onlinetext' => 'A better essay',
                    'timesubmitted' => time() + 60,
                ]);
            }
        };

        // The grade of the old version is not kept: the task fails so the new version is graded on the next run.
        try {
            $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);
            $this->fail('The task must be retried when the work changed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aifallbackfailed', $e->errorcode);
        }
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
        $this->assertSame([], $this->sink->get_messages());

        $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);
        $this->assertStringContainsString('A better essay', end($this->ai->requests)->prompt);
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertEqualsWithDelta(70.0, (float)$submission->finalgrade, 0.0001);
        $this->assertSame('closed', $submission->status);
        $this->assertNotEmpty($activity);
    }

    /**
     * Answers that are not a grade from 0 to 100.
     *
     * @return array[]
     */
    public static function out_of_scale_provider(): array {
        return ['above the scale' => [140.0], 'below the scale' => [-5.0]];
    }

    /**
     * An answer outside the 0-100 scale is a failed evaluation, not the highest or the lowest grade.
     *
     * @dataProvider out_of_scale_provider
     * @param float $answer Grade the AI answers with.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('out_of_scale_provider')]
    public function test_fallback_never_turns_an_out_of_scale_answer_into_a_grade(float $answer): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        [$instance, $activity, $a, $suba] = $this->escalated_submission(['grademaxsubmission' => 80]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->ai->answer_with($answer);

        // The answer is asked again later, like any other failure of the provider.
        try {
            $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);
            $this->fail('An answer outside the scale must fail the task so it is retried.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aifallbackfailed', $e->errorcode);
        }
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertNull($submission->aigrade);
        $this->assertNull($submission->finalgrade);
        $this->assertNotSame('closed', $submission->status);
        $grades = grade_get_grades($this->course->id, 'mod', 'peerreviewstudio', $instance->id, $a->id);
        $this->assertNull($grades->items[0]->grades[$a->id]->grade);
        $this->assertSame([], $this->sink->get_messages());

        // If the provider never answers properly, the learner is left ungraded and visible, not graded 80 out of 80.
        $task = new ai_fallback_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['submissionid' => $suba->id]);
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'finalgrade', ['id' => $suba->id]));
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('tutorescalation', reset($messages)->eventtype);
        $this->assertEquals($teacher->id, reset($messages)->useridto);
        $incidents = peerreviewstudio_get_tutor_incident_rows($activity);
        $this->assertSame('escalated', reset($incidents)->incidenttype);

        // A proper answer on a later run is used as it is: a justified zero is a zero.
        $this->ai->answer_with(0.0);
        $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertEqualsWithDelta(0.0, (float)$submission->aigrade, 0.0001);
        $this->assertNotNull($submission->finalgrade);
        $this->assertEqualsWithDelta(0.0, (float)$submission->finalgrade, 0.0001);
        $this->assertSame('closed', $submission->status);
    }

    public function test_an_out_of_scale_answer_does_not_change_a_peer_grade_or_a_teacher_grade(): void {
        global $DB;

        [$instance, $a, $b, $suba, $review] = $this->reviewed_submission(['grademaxsubmission' => 80, 'grademaxreview' => 20]);
        $activity = $this->plugingenerator->get_activity($instance);
        peerreviewstudio_set_teacher_grade_override($activity, (int)$suba->id, 55.0);
        $this->ai->answer_with(140.0);

        try {
            $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
            $this->fail('An answer outside the scale must fail the task so it is retried.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aireviewfailed', $e->errorcode);
        }
        // Once the task gives up, the peers' grade stands alone and the reviewer keeps the full credit.
        $task = new ai_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['reviewid' => $review->id]);

        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertNull($submission->aigrade);
        $this->assertGreaterThan(0, (int)$submission->aitimegraded);
        $this->assertEqualsWithDelta(80.0, (float)$submission->submissiongrade, 0.0001);
        $this->assertEqualsWithDelta(55.0, (float)$submission->finalgrade, 0.0001);
        $this->assertNull($DB->get_field('peerreviewstudio_reviews', 'aireviewergrade', ['id' => $review->id]));
        $this->assertEqualsWithDelta(
            20.0,
            (float)$DB->get_field('peerreviewstudio_submissions', 'reviewgrade', ['userid' => $b->id]),
            0.0001
        );
        $this->assertNotEmpty($a);
    }

    /**
     * AI answers that carry a valid grade and no usable comment.
     *
     * @return array[]
     */
    public static function answer_without_feedback_provider(): array {
        return [
            'no feedback' => ['{"grade": 70}'],
            'blank feedback' => ['{"grade": 70, "feedback": "   "}'],
        ];
    }

    /**
     * A grade that comes without a comment is asked again, and abandoned like any other failure.
     *
     * @dataProvider answer_without_feedback_provider
     * @param string $answer What the AI answers.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('answer_without_feedback_provider')]
    public function test_an_answer_without_feedback_is_retried_and_never_stored(string $answer): void {
        global $DB;

        [, , , $suba, $review] = $this->reviewed_submission();
        $this->ai->answer = $answer;

        try {
            $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
            $this->fail('The task must fail so that the answer is asked again.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aireviewfailed', $e->errorcode);
        }
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
        $this->assertNull($DB->get_field('peerreviewstudio_reviews', 'aireviewergrade', ['id' => $review->id]));

        // The retries are bounded: after the usual waits the evaluation is abandoned, with no grade.
        $task = new ai_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['reviewid' => $review->id]);
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertNull($submission->aigrade);
        $this->assertGreaterThan(0, (int)$submission->aitimegraded);
        // The grade of the peers stands on its own.
        $this->assertEqualsWithDelta(100.0, (float)$submission->submissiongrade, 0.0001);
    }

    public function test_fallback_asks_again_when_the_answer_has_no_feedback(): void {
        global $DB;

        [, , , $suba] = $this->escalated_submission();
        $this->ai->answer = '{"grade": 70}';

        try {
            $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);
            $this->fail('The task must fail so that the answer is asked again.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aifallbackfailed', $e->errorcode);
        }
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
        $this->assertSame([], $this->sink->get_messages());
    }

    /**
     * The fallback tasks waiting to run, oldest first.
     *
     * @return ai_fallback_review_task[]
     */
    protected function queued_fallback_tasks(): array {
        return array_values(\core\task\manager::get_adhoc_tasks(ai_fallback_review_task::class));
    }

    public function test_the_number_of_daily_retries_comes_from_the_site_setting_within_its_limits(): void {
        // The admin setting applies its default on install and upgrade.
        unset_config('aifallbackdailyretries', 'mod_peerreviewstudio');
        $this->assertSame(ai_fallback_review_task::DEFAULT_DAILY_RETRIES, ai_fallback_review_task::daily_retries());
        $this->assertSame(3, ai_fallback_review_task::DEFAULT_DAILY_RETRIES);

        set_config('aifallbackdailyretries', 0, 'mod_peerreviewstudio');
        $this->assertSame(0, ai_fallback_review_task::daily_retries());
        set_config('aifallbackdailyretries', 5, 'mod_peerreviewstudio');
        $this->assertSame(5, ai_fallback_review_task::daily_retries());
        set_config('aifallbackdailyretries', 99, 'mod_peerreviewstudio');
        $this->assertSame(ai_fallback_review_task::MAX_DAILY_RETRIES, ai_fallback_review_task::daily_retries());
        set_config('aifallbackdailyretries', -4, 'mod_peerreviewstudio');
        $this->assertSame(0, ai_fallback_review_task::daily_retries());
    }

    public function test_fallback_tries_again_every_day_and_only_then_tells_the_tutors(): void {
        global $DB;

        set_config('aifallbackdailyretries', 2, 'mod_peerreviewstudio');
        [, $activity, , $suba] = $this->escalated_submission();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $escalated = (int)$DB->get_field('peerreviewstudio_submissions', 'timeescalated', ['id' => $suba->id]);
        $this->ai->answer_with(null);
        // The escalation queued the first task; it is run by hand below.
        $DB->delete_records('task_adhoc');

        // The day of the escalation: the short retries are used up. Nobody is told; tomorrow it is tried again.
        $task = new ai_fallback_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['submissionid' => $suba->id]);
        $this->assertSame([], $this->sink->get_messages());
        $queued = $this->queued_fallback_tasks();
        $this->assertCount(1, $queued);
        $this->assertEquals(
            (object)['submissionid' => (int)$suba->id, 'dailyattempt' => 1, 'escalated' => $escalated],
            $queued[0]->get_custom_data()
        );
        $this->assertEqualsWithDelta(time() + DAYSECS, $queued[0]->get_next_run_time(), 5);
        // Meanwhile the submission is still ungraded and listed for the tutor who opens the dashboard.
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
        $this->assertCount(1, peerreviewstudio_get_tutor_incident_rows($activity));

        // Each day starts with its own short retries.
        try {
            $this->run_task(new ai_fallback_review_task(), (array)$queued[0]->get_custom_data());
            $this->fail('A daily retry must fail while the provider fails, so that it is retried shortly.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aifallbackfailed', $e->errorcode);
        }

        // First daily retry gives up: one more day.
        $DB->delete_records('task_adhoc');
        $task = new ai_fallback_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['submissionid' => $suba->id, 'dailyattempt' => 1, 'escalated' => $escalated]);
        $this->assertSame([], $this->sink->get_messages());
        $queued = $this->queued_fallback_tasks();
        $this->assertCount(1, $queued);
        $this->assertSame(2, (int)$queued[0]->get_custom_data()->dailyattempt);

        // Second and last daily retry gives up: now the tutors are told, once, and nothing else is queued.
        $DB->delete_records('task_adhoc');
        $task = new ai_fallback_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['submissionid' => $suba->id, 'dailyattempt' => 2, 'escalated' => $escalated]);
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('tutorescalation', reset($messages)->eventtype);
        $this->assertEquals($teacher->id, reset($messages)->useridto);
        $this->assertSame([], $this->queued_fallback_tasks());
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
    }

    public function test_a_daily_retry_that_works_grades_the_submission_and_tells_no_tutor(): void {
        global $DB;

        set_config('aifallbackdailyretries', 3, 'mod_peerreviewstudio');
        [, $activity, $a, $suba] = $this->escalated_submission();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $escalated = (int)$DB->get_field('peerreviewstudio_submissions', 'timeescalated', ['id' => $suba->id]);
        $DB->delete_records('task_adhoc');
        $this->ai->answer_with(70.0);

        $this->run_task(
            new ai_fallback_review_task(),
            ['submissionid' => $suba->id, 'dailyattempt' => 1, 'escalated' => $escalated]
        );

        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertSame('closed', $submission->status);
        $this->assertEqualsWithDelta(70.0, (float)$submission->finalgrade, 0.0001);
        $names = array_map(static fn($message) => $message->eventtype, $this->sink->get_messages());
        $this->assertSame(['gradereceived'], array_values($names));
        $this->assertEquals($a->id, $this->sink->get_messages()[0]->useridto);
        $this->assertSame([], $this->queued_fallback_tasks());
        $this->assertSame([], peerreviewstudio_get_tutor_incident_rows($activity));
    }

    public function test_with_no_daily_retries_the_tutors_are_told_when_the_first_day_gives_up(): void {
        global $DB;

        set_config('aifallbackdailyretries', 0, 'mod_peerreviewstudio');
        [, , , $suba] = $this->escalated_submission();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $DB->delete_records('task_adhoc');
        $this->ai->answer_with(null);

        $task = new ai_fallback_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['submissionid' => $suba->id]);

        $this->assertCount(1, $this->sink->get_messages());
        $this->assertSame([], $this->queued_fallback_tasks());
    }

    public function test_a_daily_retry_of_an_earlier_escalation_does_nothing(): void {
        global $DB;

        set_config('aifallbackdailyretries', 3, 'mod_peerreviewstudio');
        [, , , $suba] = $this->escalated_submission();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $escalated = (int)$DB->get_field('peerreviewstudio_submissions', 'timeescalated', ['id' => $suba->id]);
        $DB->delete_records('task_adhoc');
        $this->ai->answer_with(70.0);

        // The submission was matched again and escalated again later: that escalation has its own task.
        $this->run_task(
            new ai_fallback_review_task(),
            ['submissionid' => $suba->id, 'dailyattempt' => 1, 'escalated' => $escalated - 100]
        );

        $this->assertSame([], $this->ai->requests);
        $this->assertSame([], $this->sink->get_messages());
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
    }

    public function test_what_the_ai_can_never_grade_is_not_retried_daily(): void {
        global $DB;

        set_config('aifallbackdailyretries', 3, 'mod_peerreviewstudio');
        $instance = $this->plugingenerator->create_instance([
            'course' => $this->course->id,
            'aireviewenabled' => 1,
            'aifallbackenabled' => 1,
        ]);
        $activity = $this->plugingenerator->get_activity($instance);
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        // This author has not accepted the AI policy.
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $suba = $this->plugingenerator->create_submission($instance, $a->id);
        $DB->set_field('peerreviewstudio_queue', 'timecreated', time() - 5 * DAYSECS, ['submissionid' => $suba->id]);
        peerreviewstudio_escalate_unresolved_submissions($activity);
        $DB->delete_records('task_adhoc');
        $this->sink->clear();

        $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id]);

        $this->assertSame([], $this->ai->requests);
        $this->assertCount(1, $this->sink->get_messages());
        $this->assertSame([], $this->queued_fallback_tasks());
    }

    /**
     * A submission whose AI grading was abandoned an hour ago, and a review of it handed in before or after that.
     *
     * @param bool $reviewisnew Whether the review arrived after the grading was abandoned.
     * @return array [submission, review]
     */
    protected function abandoned_grading(bool $reviewisnew): array {
        global $DB;

        [, , , $suba, $review] = $this->reviewed_submission();
        $abandoned = time() - HOURSECS;
        $DB->set_field('peerreviewstudio_submissions', 'aitimegraded', $abandoned, ['id' => $suba->id]);
        $DB->set_field(
            'peerreviewstudio_reviews',
            'timesubmitted',
            $reviewisnew ? $abandoned + 60 : $abandoned - 60,
            ['id' => $review->id]
        );
        return [$suba, $review];
    }

    public function test_an_abandoned_grading_stays_abandoned_while_the_site_setting_is_off(): void {
        global $DB;

        $this->assertEmpty(get_config('mod_peerreviewstudio', 'airesumeabandoned'));
        [$suba, $review] = $this->abandoned_grading(true);
        $this->ai->answer_with(60.0);

        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        // Only the review was assessed: the grading of the submission is not asked again.
        $this->assertCount(1, $this->ai->requests);
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
        $this->assertEqualsWithDelta(
            60.0,
            (float)$DB->get_field('peerreviewstudio_reviews', 'aireviewergrade', ['id' => $review->id]),
            0.0001
        );
    }

    public function test_a_new_review_resumes_an_abandoned_grading_when_the_site_allows_it(): void {
        global $DB;

        set_config('airesumeabandoned', 1, 'mod_peerreviewstudio');
        [$suba, $review] = $this->abandoned_grading(true);
        $this->ai->answer_with(60.0);

        $eventsink = $this->redirectEvents();
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
        $graded = $this->ai_events($eventsink, \mod_peerreviewstudio\event\ai_submission_graded::class);
        $eventsink->close();

        $this->assertCount(2, $this->ai->requests);
        $this->assertCount(1, $graded);
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertEqualsWithDelta(60.0, (float)$submission->aigrade, 0.0001);
        // The AI part is back in the grade: peers 100 and AI 60, half each.
        $this->assertEqualsWithDelta(80.0, (float)$submission->submissiongrade, 0.0001);
    }

    public function test_the_review_that_was_there_when_the_grading_was_abandoned_does_not_resume_it(): void {
        global $DB;

        set_config('airesumeabandoned', 1, 'mod_peerreviewstudio');
        [$suba, $review] = $this->abandoned_grading(false);
        $this->ai->answer_with(60.0);

        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        $this->assertCount(1, $this->ai->requests);
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
    }

    public function test_a_resumed_grading_that_fails_again_is_abandoned_again(): void {
        global $DB;

        set_config('airesumeabandoned', 1, 'mod_peerreviewstudio');
        [$suba, $review] = $this->abandoned_grading(true);
        $this->ai->answer_with(null);

        // It is retried shortly, like any failed evaluation...
        try {
            $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
            $this->fail('The task must fail while the provider fails.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aireviewfailed', $e->errorcode);
        }
        // ... and abandoned again, from now.
        $task = new ai_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['reviewid' => $review->id]);
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertNull($submission->aigrade);
        $this->assertEqualsWithDelta(time(), (int)$submission->aitimegraded, 5);

        // The same review does not ask a third time: only a later one would.
        $asked = count($this->ai->requests);
        $this->ai->answer_with(60.0);
        $DB->set_field('peerreviewstudio_reviews', 'aitimegraded', 0, ['id' => $review->id]);
        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);
        $this->assertCount($asked + 1, $this->ai->requests);
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
    }

    public function test_a_resumed_grading_sends_nothing_while_the_author_has_not_accepted_the_ai_policy(): void {
        global $DB;

        set_config('airesumeabandoned', 1, 'mod_peerreviewstudio');
        $instance = $this->plugingenerator->create_instance(
            ['course' => $this->course->id, 'aireviewenabled' => 1, 'aigradeweight' => 50]
        );
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $b = $this->create_student();
        $suba = $this->plugingenerator->create_submission($instance, $a->id, 'The moon pulls the sea');
        $this->plugingenerator->create_submission($instance, $b->id);
        $review = $this->plugingenerator->create_review(
            $instance,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            3
        );
        $DB->set_field('peerreviewstudio_submissions', 'aitimegraded', time() - HOURSECS, ['id' => $suba->id]);
        $this->ai->answer_with(60.0);

        $this->run_task(new ai_review_task(), ['reviewid' => $review->id]);

        // Only the reviewer, who accepted the policy, had anything sent.
        $this->assertCount(1, $this->ai->requests);
        $this->assertEquals($b->id, $this->ai->requests[0]->userid);
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
    }

    /**
     * Ways in which the fallback stops being usable days after the escalation.
     *
     * @return array[]
     */
    public static function fallback_no_longer_usable_provider(): array {
        return [
            'the teacher unticked the fallback' => ['aifallbackenabled'],
            'the teacher unticked the AI review' => ['aireviewenabled'],
            'the site has no AI provider any more' => ['provider'],
        ];
    }

    /**
     * A daily retry that finds the fallback gone tells the tutors: the submission is never escalated twice.
     *
     * @dataProvider fallback_no_longer_usable_provider
     * @param string $what What changed since the escalation.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('fallback_no_longer_usable_provider')]
    public function test_a_daily_retry_tells_the_tutors_when_the_fallback_is_no_longer_usable(string $what): void {
        global $DB;

        set_config('aifallbackdailyretries', 3, 'mod_peerreviewstudio');
        [, $activity, , $suba] = $this->escalated_submission();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $escalated = (int)$DB->get_field('peerreviewstudio_submissions', 'timeescalated', ['id' => $suba->id]);
        $DB->delete_records('task_adhoc');
        $this->ai->answer_with(70.0);
        if ($what === 'provider') {
            $this->ai->available = false;
        } else {
            $DB->set_field('peerreviewstudio', $what, 0, ['id' => $activity->id]);
        }

        $this->run_task(
            new ai_fallback_review_task(),
            ['submissionid' => $suba->id, 'dailyattempt' => 2, 'escalated' => $escalated]
        );

        $this->assertSame([], $this->ai->requests);
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('tutorescalation', reset($messages)->eventtype);
        $this->assertEquals($teacher->id, reset($messages)->useridto);
        // Nothing else is queued, and the submission is still there for whoever opens the dashboard.
        $this->assertSame([], $this->queued_fallback_tasks());
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
        $this->assertCount(1, peerreviewstudio_get_tutor_incident_rows($this->plugingenerator->get_activity($activity)));
    }

    /**
     * The task of the first day tells the tutors too, and once: no daily retry is left to tell them again.
     *
     * @dataProvider fallback_no_longer_usable_provider
     * @param string $what What changed since the escalation.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('fallback_no_longer_usable_provider')]
    public function test_the_first_day_task_tells_the_tutors_once_when_the_fallback_is_no_longer_usable(string $what): void {
        global $DB;

        set_config('aifallbackdailyretries', 3, 'mod_peerreviewstudio');
        [, $activity, , $suba] = $this->escalated_submission();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        // The task as the escalation queued it, on one of its short retries of the first day.
        $queued = $this->queued_fallback_tasks();
        $this->assertCount(1, $queued);
        $data = (array)$queued[0]->get_custom_data();
        $this->assertArrayNotHasKey('dailyattempt', $data);
        $DB->delete_records('task_adhoc');
        $this->ai->answer_with(70.0);
        if ($what === 'provider') {
            $this->ai->available = false;
        } else {
            $DB->set_field('peerreviewstudio', $what, 0, ['id' => $activity->id]);
        }

        $task = new ai_fallback_review_task();
        $task->set_fail_delay(120);
        $this->run_task($task, $data);

        $this->assertSame([], $this->ai->requests);
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('tutorescalation', reset($messages)->eventtype);
        $this->assertEquals($teacher->id, reset($messages)->useridto);
        // It ends there: no daily retry is queued that would tell them a second time.
        $this->assertSame([], $this->queued_fallback_tasks());
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));
    }

    public function test_the_fallback_leaves_alone_a_submission_the_teacher_already_graded(): void {
        global $DB;

        set_config('aifallbackdailyretries', 3, 'mod_peerreviewstudio');
        [, $activity, , $suba] = $this->escalated_submission();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $escalated = (int)$DB->get_field('peerreviewstudio_submissions', 'timeescalated', ['id' => $suba->id]);
        $DB->delete_records('task_adhoc');
        peerreviewstudio_set_teacher_grade_override($activity, (int)$suba->id, 55.0);
        $before = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        // The teacher's grade has its own notice; what matters here is what the task sends.
        $this->sink->clear();
        $this->ai->answer_with(90.0);

        // Neither the task of the first day nor a daily retry touches it.
        $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id, 'escalated' => $escalated]);
        $this->run_task(
            new ai_fallback_review_task(),
            ['submissionid' => $suba->id, 'dailyattempt' => 1, 'escalated' => $escalated]
        );

        $this->assertSame([], $this->ai->requests);
        $this->assertSame([], $this->sink->get_messages());
        $this->assertEquals($before, $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]));
        $this->assertSame([], $this->queued_fallback_tasks());
    }

    /**
     * What the AI answers while the teacher sets the grade.
     *
     * @return array[]
     */
    public static function answer_while_the_teacher_grades_provider(): array {
        return [
            'a grade' => [90.0],
            'a failure, on the run that gives up' => [null],
        ];
    }

    /**
     * A fallback answer that comes back after the teacher graded is not stored, released or retried.
     *
     * @dataProvider answer_while_the_teacher_grades_provider
     * @param float|null $answer Grade the AI answers with; null when the provider fails.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('answer_while_the_teacher_grades_provider')]
    public function test_a_fallback_answer_that_arrives_after_the_teacher_graded_is_discarded(?float $answer): void {
        global $DB;

        set_config('aifallbackdailyretries', 3, 'mod_peerreviewstudio');
        [, $activity, , $suba] = $this->escalated_submission();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $DB->delete_records('task_adhoc');
        $this->ai->answer_with($answer);
        $this->ai->whilewaiting = function () use ($activity, $suba): void {
            peerreviewstudio_set_teacher_grade_override($activity, (int)$suba->id, 55.0);
            $this->sink->clear();
        };

        $task = new ai_fallback_review_task();
        $task->set_fail_delay(ai_review_task::GIVE_UP_FAIL_DELAY);
        $this->run_task($task, ['submissionid' => $suba->id]);

        $this->assertCount(1, $this->ai->requests);
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => $suba->id]);
        $this->assertNull($submission->aigrade);
        $this->assertSame('', (string)$submission->aifeedback);
        $this->assertEqualsWithDelta(55.0, (float)$submission->finalgrade, 0.0001);
        $this->assertNotSame('closed', $submission->status);
        // The learner is not told a second time, the tutors are not told, and no retry is left behind.
        $this->assertSame([], $this->sink->get_messages());
        $this->assertSame([], $this->queued_fallback_tasks());
    }

    public function test_the_first_fallback_task_belongs_to_its_escalation(): void {
        global $DB;

        [, $activity, , $suba] = $this->escalated_submission();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $first = (int)$DB->get_field('peerreviewstudio_submissions', 'timeescalated', ['id' => $suba->id]);

        // The escalation queued the task with its own time.
        $queued = $this->queued_fallback_tasks();
        $this->assertCount(1, $queued);
        $this->assertEquals(
            (object)['submissionid' => (int)$suba->id, 'escalated' => $first],
            $queued[0]->get_custom_data()
        );

        // A tutor sends the submission back to matching and it is escalated again later.
        $second = $first + 600;
        $DB->set_field('peerreviewstudio_submissions', 'timeescalated', $second, ['id' => $suba->id]);
        $this->ai->answer_with(70.0);

        // The task of the first escalation, still waiting for a retry, stops.
        $this->run_task(new ai_fallback_review_task(), (array)$queued[0]->get_custom_data());
        $this->assertSame([], $this->ai->requests);
        $this->assertNull($DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]));

        // The task of the second one grades it, once.
        $this->run_task(new ai_fallback_review_task(), ['submissionid' => $suba->id, 'escalated' => $second]);
        $this->assertCount(1, $this->ai->requests);
        $this->assertEqualsWithDelta(
            70.0,
            (float)$DB->get_field('peerreviewstudio_submissions', 'aigrade', ['id' => $suba->id]),
            0.0001
        );
        $this->assertNotEmpty($activity->id);
    }
}
