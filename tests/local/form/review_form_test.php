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

namespace mod_peerreviewstudio\local\form;

#[\PHPUnit\Framework\Attributes\CoversClass(review_form::class)]
/**
 * Unit tests for the peer review form.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \mod_peerreviewstudio\local\form\review_form
 */
final class review_form_test extends \advanced_testcase {
    public function test_comments_are_stored_as_written_and_shown_escaped(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        $this->resetAfterTest();
        $this->redirectMessages();
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('mod_peerreviewstudio');
        $course = $generator->create_course();
        $instance = $plugingenerator->create_instance(['course' => $course->id]);
        $activity = $plugingenerator->get_activity($instance);
        $a = $generator->create_and_enrol($course, 'student');
        $b = $generator->create_and_enrol($course, 'student');
        $suba = $plugingenerator->create_submission($instance, $a->id);
        $plugingenerator->create_submission($instance, $b->id);
        $assignment = $plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id);
        $rubric = peerreviewstudio_get_activity_rubric((int)$activity->id);

        // Comments about code or maths contain "<": nothing after it may be lost.
        $general = 'The loop must stop when i<n and the test a<b is missing. Also <script>alert(1)</script> is shown as text.';
        $criterion = 'Use x<y here, not x>y.';
        $submitted = ['generalcomment' => "  $general  ", 'assignmentid' => $assignment->id];
        foreach ($rubric as $item) {
            $submitted['criterion_' . $item['id']] = (int)end($item['levels'])['id'];
            $submitted['criterioncomment_' . $item['id']] = $criterion;
        }

        $this->setUser($b);
        review_form::mock_submit($submitted);
        $form = new review_form(null, ['assignmentid' => $assignment->id, 'rubric' => $rubric]);
        $data = $form->get_data();
        $this->assertNotNull($data);
        $this->assertSame($general, $data->generalcomment);

        $result = peerreviewstudio_calculate_rubric_result($rubric, (array)$data, (float)$activity->grademaxsubmission);
        $review = peerreviewstudio_save_review(
            $activity,
            $assignment,
            (int)$b->id,
            (string)$data->generalcomment,
            (float)$result['grade'],
            $result['answers']
        );
        $this->assertSame($general, $review->generalcomment);
        $answers = peerreviewstudio_get_rubric_answers_by_review([(int)$review->id]);
        foreach ($answers[(int)$review->id] as $answer) {
            $this->assertSame($criterion, $answer->commenttext);
        }

        // What the author reads is the whole text, escaped.
        $html = $PAGE->get_renderer('mod_peerreviewstudio')->learner_feedback(
            $activity,
            peerreviewstudio_get_user_submission((int)$activity->id, (int)$a->id),
            true,
            peerreviewstudio_get_received_reviews((int)$suba->id),
            $answers
        );
        $this->assertStringContainsString('i&lt;n and the test a&lt;b is missing', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; is shown as text.', $html);
        $this->assertStringContainsString('Use x&lt;y here, not x&gt;y.', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);

        // A comment made only of spaces is still refused.
        review_form::mock_submit(['generalcomment' => '   '] + $submitted);
        $form = new review_form(null, ['assignmentid' => $assignment->id, 'rubric' => $rubric]);
        $this->assertNull($form->get_data());
    }
}
