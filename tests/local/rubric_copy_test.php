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

#[\PHPUnit\Framework\Attributes\CoversClass(rubric_copy::class)]
/**
 * Tests of the copy of the rubric of another activity.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \mod_peerreviewstudio\local\rubric_copy
 */
final class rubric_copy_test extends \advanced_testcase {
    /** @var \mod_peerreviewstudio_generator Plugin generator. */
    protected \mod_peerreviewstudio_generator $plugingenerator;

    /** @var \stdClass Course of the target activity. */
    protected \stdClass $course;

    /** @var \stdClass Teacher who edits the course of the target. */
    protected \stdClass $teacher;

    /**
     * Common set-up: a teacher in a course.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        $this->resetAfterTest();
        $this->plugingenerator = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio');
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Course of the target']);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * An activity with a rubric of its own.
     *
     * @param \stdClass $course Course.
     * @param string $name Activity name.
     * @return \stdClass Activity record.
     */
    protected function activity_with_rubric(\stdClass $course, string $name): \stdClass {
        $instance = $this->plugingenerator->create_instance(['course' => $course->id, 'name' => $name]);
        peerreviewstudio_sync_activity_rubric((int)$instance->id, [
            [
                'label' => 'Sources of ' . $name,
                'description' => 'Are the sources cited?',
                'weight' => 3,
                'levels' => [
                    ['label' => 'None', 'score' => 0],
                    ['label' => 'Some', 'score' => 2],
                    ['label' => 'All', 'score' => 5],
                ],
            ],
            [
                'label' => 'Clarity',
                'description' => '',
                'weight' => 1,
                'levels' => [['label' => 'Hard to read', 'score' => 0], ['label' => 'Clear', 'score' => 1]],
            ],
        ]);
        return $this->plugingenerator->get_activity($instance);
    }

    public function test_it_is_off_until_the_administrator_turns_it_on(): void {
        $this->assertFalse(rubric_copy::is_enabled());
        set_config('rubriccopy', 1, 'mod_peerreviewstudio');
        $this->assertTrue(rubric_copy::is_enabled());
    }

    public function test_the_menu_of_the_activity_offers_the_copy_only_when_on_and_only_to_who_can_edit(): void {
        $target = $this->plugingenerator->create_instance(['course' => $this->course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $offered = function (\stdClass $user) use ($target): bool {
            global $PAGE;
            $this->setUser($user);
            $PAGE = new \moodle_page();
            $PAGE->set_url('/mod/peerreviewstudio/view.php', ['id' => $target->cmid]);
            $PAGE->set_cm(get_coursemodule_from_id('peerreviewstudio', $target->cmid));
            $node = $PAGE->settingsnav->find('modulesettings', \navigation_node::TYPE_SETTING);
            return $node && (bool)$node->get('peerreviewstudiorubriccopy');
        };

        $this->assertFalse($offered($this->teacher));
        set_config('rubriccopy', 1, 'mod_peerreviewstudio');
        $this->assertTrue($offered($this->teacher));
        $this->assertFalse($offered($student));
    }

    public function test_only_activities_the_user_can_edit_are_offered_and_never_the_target(): void {
        $othercourse = $this->getDataGenerator()->create_course(['fullname' => 'A course that sorts first']);
        $foreigncourse = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $othercourse->id, 'editingteacher');
        // In the third course the teacher is only a learner.
        $this->getDataGenerator()->enrol_user($this->teacher->id, $foreigncourse->id, 'student');
        $target = $this->activity_with_rubric($this->course, 'Target');
        $sibling = $this->activity_with_rubric($this->course, 'Sibling <b>bold</b>');
        $elsewhere = $this->activity_with_rubric($othercourse, 'Elsewhere');
        $notmine = $this->activity_with_rubric($foreigncourse, 'Not mine');

        $this->setUser($this->teacher);
        $sources = rubric_copy::sources($target);

        // The course of the target comes first, whatever its name.
        $this->assertSame([(int)$sibling->id, (int)$elsewhere->id], array_keys($sources));
        $this->assertSame('Course of the target', $sources[$sibling->id]->coursename);
        $this->assertSame((int)$othercourse->id, $sources[$elsewhere->id]->courseid);

        // One activity can be asked for on its own, with the same rules.
        $this->assertEquals($sources[$elsewhere->id], rubric_copy::source($target, (int)$elsewhere->id));
        $this->assertNull(rubric_copy::source($target, (int)$notmine->id));
        $this->assertNull(rubric_copy::source($target, (int)$target->id));
        $this->assertNull(rubric_copy::source($target, 999999));

        // A learner is offered nothing.
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->assertSame([], rubric_copy::sources($target));
        $this->assertNull(rubric_copy::source($target, (int)$sibling->id));
    }

    public function test_courses_of_the_user_come_before_the_rest_of_the_site(): void {
        // A manager edits every course; they are enrolled in the last one by name.
        $manager = $this->getDataGenerator()->create_user();
        role_assign(
            $this->getDataGenerator()->create_role(['archetype' => 'manager']),
            $manager->id,
            \context_system::instance()
        );
        $first = $this->getDataGenerator()->create_course(['fullname' => 'Aardvark course']);
        $last = $this->getDataGenerator()->create_course(['fullname' => 'Zebra course']);
        $this->getDataGenerator()->enrol_user($manager->id, $last->id, 'editingteacher');
        $target = $this->activity_with_rubric($this->course, 'Target');
        $sibling = $this->activity_with_rubric($this->course, 'Sibling');
        $unrelated = $this->activity_with_rubric($first, 'Unrelated');
        $mine = $this->activity_with_rubric($last, 'Mine');

        $this->setUser($manager);

        $this->assertSame(
            [(int)$sibling->id, (int)$mine->id, (int)$unrelated->id],
            array_keys(rubric_copy::sources($target))
        );
    }

    public function test_the_copy_replaces_the_whole_rubric_and_leaves_the_source_alone(): void {
        global $DB;

        $target = $this->activity_with_rubric($this->course, 'Target');
        $source = $this->activity_with_rubric($this->course, 'Source');
        peerreviewstudio_sync_activity_rubric((int)$target->id, [[
            'label' => 'Old criterion',
            'description' => 'Goes away',
            'weight' => 1,
            'levels' => [['label' => 'No', 'score' => 0], ['label' => 'Yes', 'score' => 1]],
        ]]);
        $sourcebefore = peerreviewstudio_get_activity_rubric((int)$source->id);
        $settingsbefore = $DB->get_record('peerreviewstudio', ['id' => $target->id]);
        $cm = get_coursemodule_from_instance('peerreviewstudio', $target->id);

        $this->setUser($this->teacher);
        // What the teacher is shown before confirming is what gets stored.
        $preview = rubric_copy::definition((int)$source->id);
        $this->assertSame('', rubric_copy::blocked_reason((int)$target->id));
        $eventsink = $this->redirectEvents();
        rubric_copy::copy($target, $cm, (int)$source->id);
        $events = $eventsink->get_events();
        $eventsink->close();

        $this->assertSame($preview, rubric_copy::definition((int)$target->id));
        $this->assertSame(['Sources of Source', 'Clarity'], array_column($preview, 'label'));
        $this->assertEquals(5, $preview[0]['levels'][2]['score']);
        // The source keeps its own records, and nothing else of the target changes.
        $this->assertEquals($sourcebefore, peerreviewstudio_get_activity_rubric((int)$source->id));
        $this->assertEquals($settingsbefore, $DB->get_record('peerreviewstudio', ['id' => $target->id]));
        $this->assertCount(1, array_filter(
            $events,
            static fn($event): bool => $event instanceof \core\event\course_module_updated
        ));

        // Later changes to the source do not reach the copy.
        peerreviewstudio_sync_activity_rubric((int)$source->id, [[
            'label' => 'Changed later',
            'description' => '',
            'weight' => 1,
            'levels' => [['label' => 'No', 'score' => 0], ['label' => 'Yes', 'score' => 1]],
        ]]);
        $this->assertSame($preview, rubric_copy::definition((int)$target->id));
    }

    public function test_a_rubric_that_reviews_already_answered_is_not_replaced(): void {
        $target = $this->activity_with_rubric($this->course, 'Target');
        $source = $this->activity_with_rubric($this->course, 'Source');
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $b = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $suba = $this->plugingenerator->create_submission($target, (int)$a->id);
        $this->plugingenerator->create_submission($target, (int)$b->id);
        $this->plugingenerator->create_review(
            $target,
            $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id),
            1
        );
        $before = rubric_copy::definition((int)$target->id);
        $cm = get_coursemodule_from_instance('peerreviewstudio', $target->id);

        $this->setUser($this->teacher);
        $this->assertSame('rubriccopy_blocked_answers', rubric_copy::blocked_reason((int)$target->id));
        try {
            rubric_copy::copy($target, $cm, (int)$source->id);
            $this->fail('The rubric must not be replaced once reviews answered it.');
        } catch (\moodle_exception $e) {
            $this->assertSame('rubriccopy_blocked_answers', $e->errorcode);
        }
        $this->assertSame($before, rubric_copy::definition((int)$target->id));
    }

    public function test_a_review_handed_in_while_the_rubric_is_replaced_undoes_the_copy(): void {
        global $DB;

        // The copy must really be undone, so this test cannot run inside a transaction of its own.
        $this->preventResetByRollback();
        $target = $this->activity_with_rubric($this->course, 'Target');
        $source = $this->activity_with_rubric($this->course, 'Source');
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $b = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $suba = $this->plugingenerator->create_submission($target, (int)$a->id);
        $this->plugingenerator->create_submission($target, (int)$b->id);
        $assignment = $this->plugingenerator->get_open_assignment((int)$suba->id, (int)$b->id);
        $before = rubric_copy::definition((int)$target->id);
        $cm = get_coursemodule_from_instance('peerreviewstudio', $target->id);

        // A copy during which a reviewer hands in a review, after the check that found none.
        $copier = new class extends rubric_copy {
            /** @var \Closure|null What happens on the site while the rubric is being replaced. */
            public static ?\Closure $meanwhile = null;

            /**
             * Replace the rubric, and let the review arrive.
             *
             * @param int $targetid Target activity id.
             * @param array $definition Rubric definition.
             */
            protected static function replace_rubric(int $targetid, array $definition): void {
                parent::replace_rubric($targetid, $definition);
                (self::$meanwhile)();
            }
        };
        $copier::$meanwhile = function () use ($target, $assignment): void {
            $this->plugingenerator->create_review($target, $assignment, 1);
        };

        $this->setUser($this->teacher);
        $this->assertSame('', rubric_copy::blocked_reason((int)$target->id));
        try {
            $copier::copy($target, $cm, (int)$source->id);
            $this->fail('A review that arrived meanwhile must undo the copy.');
        } catch (\moodle_exception $e) {
            $this->assertSame('rubriccopy_blocked_answers', $e->errorcode);
        }

        // The rubric is the one the reviewer saw, and nothing is left half done.
        $this->assertFalse($DB->is_transaction_started());
        $this->assertSame($before, rubric_copy::definition((int)$target->id));
    }

    public function test_the_copy_is_refused_without_permission_on_either_activity(): void {
        $foreigncourse = $this->getDataGenerator()->create_course();
        $target = $this->activity_with_rubric($this->course, 'Target');
        $foreign = $this->activity_with_rubric($foreigncourse, 'Not mine');
        $before = rubric_copy::definition((int)$target->id);
        $cm = get_coursemodule_from_instance('peerreviewstudio', $target->id);

        // A source the teacher cannot edit, one that does not exist, and the target itself.
        $this->setUser($this->teacher);
        foreach ([(int)$foreign->id, 999999, (int)$target->id] as $sourceid) {
            try {
                rubric_copy::copy($target, $cm, $sourceid);
                $this->fail('The copy must be refused.');
            } catch (\moodle_exception $e) {
                $this->assertSame('rubriccopy_invalidsource', $e->errorcode);
            }
        }

        // A target the user cannot edit.
        $source = $this->activity_with_rubric($this->course, 'Source');
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        try {
            rubric_copy::copy($target, $cm, (int)$source->id);
            $this->fail('A learner must not replace the rubric.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->assertSame($before, rubric_copy::definition((int)$target->id));
    }

    public function test_the_page_shows_the_rubric_before_copying_it(): void {
        global $PAGE;

        $target = $this->activity_with_rubric($this->course, 'Target');
        $source = $this->activity_with_rubric($this->course, 'Source <script>');
        $cm = get_fast_modinfo($this->course)->get_cm(get_coursemodule_from_instance('peerreviewstudio', $target->id)->id);
        $this->setUser($this->teacher);
        $PAGE->set_url('/mod/peerreviewstudio/copyrubric.php', ['id' => $cm->id]);
        $renderer = $PAGE->get_renderer('mod_peerreviewstudio');
        $sources = rubric_copy::sources($target);

        // First the list to choose from; nothing to confirm yet.
        $html = $renderer->rubric_copy_page($cm, $sources, 0, [], rubric_copy::definition((int)$target->id), '');
        $this->assertStringContainsString('name="source"', $html);
        $this->assertStringNotContainsString('name="confirm"', $html);
        $this->assertStringNotContainsString('<script>', $html);

        // Then the rubric that would be copied, with the button that confirms it.
        $html = $renderer->rubric_copy_page(
            $cm,
            $sources,
            (int)$source->id,
            rubric_copy::definition((int)$source->id),
            rubric_copy::definition((int)$target->id),
            ''
        );
        $this->assertStringContainsString('Sources of Source &lt;script&gt;', $html);
        $this->assertStringContainsString('name="confirm"', $html);
        $this->assertStringContainsString('name="sesskey"', $html);
        $this->assertStringContainsString(get_string('rubriccopy_previewintro', 'mod_peerreviewstudio'), $html);

        // Once reviews exist the page explains why and offers nothing to confirm.
        $html = $renderer->rubric_copy_page(
            $cm,
            $sources,
            0,
            [],
            rubric_copy::definition((int)$target->id),
            'rubriccopy_blocked_answers'
        );
        $this->assertStringContainsString(get_string('rubriccopy_blocked_answers', 'mod_peerreviewstudio'), $html);
        $this->assertStringNotContainsString('name="confirm"', $html);
        $this->assertStringNotContainsString('name="source"', $html);
    }
}
