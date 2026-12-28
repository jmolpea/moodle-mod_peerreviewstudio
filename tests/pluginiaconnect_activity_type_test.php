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

use mod_peerreviewstudio\local\instance_settings;

#[\PHPUnit\Framework\Attributes\CoversClass(instance_settings::class)]
/**
 * Tests of the activity type declared to Pluginia Connect (skipped when it is not installed).
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \mod_peerreviewstudio\pluginiaconnect\activity_type
 * @covers      \mod_peerreviewstudio\local\instance_settings
 */
final class pluginiaconnect_activity_type_test extends \advanced_testcase {
    /**
     * Common set-up.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();

        if (!class_exists(\local_pluginiaconnect\extension\activity_type::class)) {
            $this->markTestSkipped('Pluginia Connect (local_pluginiaconnect) with activity types is not installed.');
        }
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/peerreviewstudio/lib.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
    }

    /**
     * The activity type under test.
     *
     * @return \mod_peerreviewstudio\pluginiaconnect\activity_type
     */
    private function type(): \mod_peerreviewstudio\pluginiaconnect\activity_type {
        return new \mod_peerreviewstudio\pluginiaconnect\activity_type();
    }

    /**
     * ISO 8601 date-time some days from now.
     *
     * @param int $days Days from now.
     * @return string
     */
    private static function date_in(int $days): string {
        return gmdate('Y-m-d\TH:i:s\Z', time() + $days * DAYSECS);
    }

    /**
     * Settings of a complete scheduled activity with a two-criterion rubric.
     *
     * @return array
     */
    private static function scheduled_settings(): array {
        return [
            'submission_type' => 'online_text',
            'workflow_mode' => 'scheduled',
            'submissions_open' => self::date_in(1),
            'submissions_close' => self::date_in(8),
            'reviews_due' => self::date_in(15),
            'reviews_per_learner' => 3,
            'reviews_per_submission' => 3,
            'reviewer_pool' => 'same_group',
            'reminder_after_days' => 1,
            'reassign_after_days' => 3,
            'max_submission_grade' => 80,
            'max_review_grade' => 20,
            'grade_to_pass' => 50,
            'completion_submit' => true,
            'ai_reviewer_instructions' => 'Grade the argument first.',
            'rubric' => [
                [
                    'criterion' => 'Argument',
                    'description' => 'Is the thesis clear and supported?',
                    'weight' => 2,
                    'levels' => [
                        ['label' => 'Weak', 'score' => 0],
                        ['label' => 'Adequate', 'score' => 1],
                        ['label' => 'Strong', 'score' => 2],
                    ],
                ],
                [
                    'criterion' => 'Sources',
                    'levels' => [
                        ['label' => 'Missing', 'score' => 0],
                        ['label' => 'Cited', 'score' => 1],
                    ],
                ],
            ],
        ];
    }

    /**
     * Module information as the connector builds it before calling to_moduleinfo().
     *
     * @param \stdClass $course Course.
     * @return \stdClass
     */
    private static function new_moduleinfo(\stdClass $course): \stdClass {
        global $DB;

        return (object)[
            'modulename' => 'peerreviewstudio',
            'module' => (int)$DB->get_field('modules', 'id', ['name' => 'peerreviewstudio'], MUST_EXIST),
            'course' => (int)$course->id,
            'section' => 1,
            'name' => 'Essay peer review',
            'introeditor' => ['text' => '<p>Write an essay and review three.</p>', 'format' => FORMAT_HTML,
                'itemid' => file_get_unused_draft_itemid()],
            'visible' => 1,
            'cmidnumber' => '',
        ];
    }

    /**
     * Creates an activity through the type and add_moduleinfo().
     *
     * @param \stdClass $course Course.
     * @param array $settings Settings.
     * @return \cm_info
     */
    private function create_activity(\stdClass $course, array $settings): \cm_info {
        $type = $this->type();
        $type->validate($settings, $course);
        $moduleinfo = self::new_moduleinfo($course);
        $type->to_moduleinfo($settings, $moduleinfo, $course, null);
        $moduleinfo = add_moduleinfo($moduleinfo, $course);
        $cm = get_fast_modinfo($course->id)->get_cm((int)$moduleinfo->coursemodule);
        $type->after_save($settings, $cm, true);
        return $cm;
    }

    /**
     * Updates an activity through the type and update_moduleinfo(), sending only some settings.
     *
     * @param \stdClass $course Course.
     * @param \cm_info $cm Course module.
     * @param array $settings Settings that change.
     * @return \cm_info
     */
    private function update_activity(\stdClass $course, \cm_info $cm, array $settings): \cm_info {
        $type = $this->type();
        $type->validate($settings, $course);
        $moduleinfo = (object)[
            'modulename' => 'peerreviewstudio',
            'coursemodule' => (int)$cm->id,
            'instance' => (int)$cm->instance,
            'name' => $cm->name,
            'introeditor' => ['text' => '<p>Updated.</p>', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'visible' => 1,
            'cmidnumber' => '',
        ];
        $type->to_moduleinfo($settings, $moduleinfo, $course, $cm);
        update_moduleinfo(get_coursemodule_from_id('peerreviewstudio', $cm->id, 0, false, MUST_EXIST), $moduleinfo, $course);
        $cm = get_fast_modinfo($course->id)->get_cm($cm->id);
        $type->after_save($settings, $cm, false);
        return $cm;
    }

    public function test_declaration_follows_contract_2(): void {
        global $CFG;

        $extension = null;
        require($CFG->dirroot . '/mod/peerreviewstudio/db/pluginiaconnect.php');
        $this->assertSame(2, $extension['contract']);
        $this->assertSame([], $extension['tools']);
        $this->assertSame(
            ['peerreviewstudio' => \mod_peerreviewstudio\pluginiaconnect\activity_type::class],
            $extension['activity_types']
        );

        $class = $extension['activity_types']['peerreviewstudio'];
        $this->assertTrue(is_subclass_of($class, \local_pluginiaconnect\extension\activity_type::class));
        $this->assertSame('peerreviewstudio', $class::modname());
        $this->assertNotEmpty($class::title());
        $this->assertNotEmpty($class::purpose());

        $schema = $class::settings_schema();
        $this->assertSame('object', $schema['type']);
        $this->assertFalse($schema['additionalProperties']);
        foreach ($class::required_settings() as $name) {
            $this->assertArrayHasKey($name, $schema['properties']);
        }
        foreach (\local_pluginiaconnect\extension\rules::property_names($schema) as $property) {
            $this->assertFalse(\local_pluginiaconnect\extension\rules::is_sensitive_name($property), $property);
        }
    }

    public function test_create_and_read_back(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $settings = self::scheduled_settings();
        $cm = $this->create_activity($course, $settings);

        $record = $DB->get_record('peerreviewstudio', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertSame('onlinetext', $record->submissiontype);
        $this->assertSame('samegroup', $record->reviewpoolmode);
        $this->assertEquals(3, $record->reviewcountrequired);
        $this->assertSame('', (string)$record->aipromptsubmission);
        $this->assertSame('Grade the argument first.', (string)$record->aipromptreviewer);

        $current = $this->type()->current($cm);
        $this->assertSame('online_text', $current['submission_type']);
        $this->assertSame('scheduled', $current['workflow_mode']);
        $this->assertSame($settings['submissions_close'], $current['submissions_close']);
        $this->assertSame($settings['reviews_due'], $current['reviews_due']);
        $this->assertSame(3, $current['reviews_per_learner']);
        $this->assertSame('same_group', $current['reviewer_pool']);
        $this->assertEquals(80, $current['max_submission_grade']);
        $this->assertEquals(20, $current['max_review_grade']);
        $this->assertEquals(50, $current['grade_to_pass']);
        $this->assertTrue($current['completion_submit']);
        $this->assertFalse($current['ai_second_review']);
        // New activities do not show the reviewed work to the AI.
        $this->assertFalse($current['ai_show_reviewed_work']);
        $this->assertSame(0, (int)$record->aishowreviewedwork);
        $this->assertSame('', $current['ai_review_instructions']);
        $this->assertSame('Grade the argument first.', $current['ai_reviewer_instructions']);
        $this->assertCount(2, $current['rubric']);
        $this->assertSame('Argument', $current['rubric'][0]['criterion']);
        $this->assertEquals(2, $current['rubric'][0]['weight']);
        $this->assertCount(3, $current['rubric'][0]['levels']);
        $this->assertSame('Cited', $current['rubric'][1]['levels'][1]['label']);
        foreach (array_keys($current) as $key) {
            $this->assertStringNotContainsString('prompt', $key);
        }

        $this->assertNotEmpty($this->type()->describe($settings));

        // The summary says when the AI will see the reviewed work: the option and the site setting must both allow it.
        $this->assertContains(
            'The AI assesses each review without seeing the reviewed work.',
            $this->type()->describe(['ai_show_reviewed_work' => false])
        );
        $blocked = implode(' ', $this->type()->describe(['ai_second_review' => true, 'ai_show_reviewed_work' => true]));
        $this->assertStringContainsString('the site does not allow it', $blocked);
        $this->assertStringNotContainsString('WILL SEE THE REVIEWED WORK', $blocked);
        set_config('allowshowreviewedwork', 1, 'mod_peerreviewstudio');
        $allowed = implode(' ', $this->type()->describe(['ai_show_reviewed_work' => true]));
        $this->assertStringContainsString('WILL SEE THE REVIEWED WORK', $allowed);
        $kept = implode(' ', $this->type()->describe(['ai_second_review' => true]));
        $this->assertStringContainsString('If this activity already has ai_show_reviewed_work on', $kept);
        $this->assertFalse($this->type()->has_user_data($cm));
    }

    public function test_update_keeps_what_is_not_sent(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $cm = $this->create_activity($course, self::scheduled_settings());
        $DB->set_field('peerreviewstudio', 'aipromptreviewer', 'Teacher instructions', ['id' => $cm->instance]);

        $cm = $this->update_activity($course, $cm, ['reviews_per_learner' => 2]);

        $current = $this->type()->current($cm);
        $this->assertSame(2, $current['reviews_per_learner']);
        $this->assertSame('scheduled', $current['workflow_mode']);
        $this->assertSame('same_group', $current['reviewer_pool']);
        $this->assertEquals(50, $current['grade_to_pass']);
        // The rubric is not replaced by the default one, and the AI instructions stay.
        $this->assertCount(2, $current['rubric']);
        $this->assertSame('Argument', $current['rubric'][0]['criterion']);
        $this->assertSame('Teacher instructions', $DB->get_field('peerreviewstudio', 'aipromptreviewer', ['id' => $cm->instance]));

        $cm = $this->update_activity($course, $cm, ['workflow_mode' => 'open', 'rubric' => [[
            'criterion' => 'Overall quality',
            'levels' => [['label' => 'Low', 'score' => 0], ['label' => 'High', 'score' => 5]],
        ]]]);
        $current = $this->type()->current($cm);
        $this->assertSame('open', $current['workflow_mode']);
        $this->assertCount(1, $current['rubric']);
        $this->assertSame('Overall quality', $current['rubric'][0]['criterion']);
    }

    public function test_validation_follows_the_form_rules(): void {
        $course = $this->getDataGenerator()->create_course();
        $type = $this->type();

        // A partial update is not checked against the defaults of fields it does not send.
        $type->validate(['reviews_per_learner' => 1], $course);
        $type->validate(['submissions_close' => self::date_in(3)], $course);

        $invalid = [
            'scheduled without dates' => ['workflow_mode' => 'scheduled', 'rubric' => self::scheduled_settings()['rubric']],
            'review due before close' => ['workflow_mode' => 'scheduled', 'submissions_close' => self::date_in(5),
                'reviews_due' => self::date_in(2)],
            'reassignment before reminder' => ['reminder_after_days' => 3, 'reassign_after_days' => 2],
            'pass grade above maximum' => ['grade_to_pass' => 30, 'max_submission_grade' => 20, 'max_review_grade' => 0],
            'criterion without points' => ['rubric' => [['criterion' => 'Style', 'levels' => [
                ['label' => 'A', 'score' => 0], ['label' => 'B', 'score' => 0],
            ]]]],
            'date without time zone' => ['submissions_open' => '2027-03-01 10:00'],
            'AI not available' => ['ai_second_review' => true],
        ];
        foreach ($invalid as $case => $settings) {
            try {
                $type->validate($settings, $course);
                $this->fail("No error for: {$case}");
            } catch (\local_pluginiaconnect\local\tool\tool_exception $e) {
                $this->assertSame('validation_error', $e->error_code(), $case);
            }
        }
    }

    public function test_update_is_checked_against_the_stored_activity(): void {
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $cm = $this->create_activity($course, self::scheduled_settings());

        // Alone it looks valid; with the stored close date it is not.
        $settings = ['reviews_due' => self::date_in(4)];
        $this->type()->validate($settings, $course);
        $this->expectException(\local_pluginiaconnect\local\tool\tool_exception::class);
        $this->type()->to_moduleinfo($settings, new \stdClass(), $course, $cm);
    }

    public function test_has_user_data_with_a_submission(): void {
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $settings = self::scheduled_settings();
        $settings['workflow_mode'] = 'open';
        $cm = $this->create_activity($course, $settings);
        $this->assertFalse($this->type()->has_user_data($cm));

        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio');
        $generator->create_submission((object)['id' => $cm->instance], (int)$learner->id);

        $this->assertTrue($this->type()->has_user_data($cm));
    }
}
