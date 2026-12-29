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

#[\PHPUnit\Framework\Attributes\CoversClass(matching_check::class)]
/**
 * Tests of the check that says whether the reviewer matching can work out.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \mod_peerreviewstudio\local\matching_check
 */
final class matching_check_test extends \advanced_testcase {
    /**
     * Sets of learners and rules, with the problems the check must find.
     *
     * Groups are written as user id => group ids.
     *
     * @return array[]
     */
    public static function check_provider(): array {
        $any = ['target' => 2, 'required' => 2, 'poolmode' => 'any', 'avoidreciprocal' => false];
        return [
            'enough learners, one open pool' => [[1, 2, 3], [], $any, []],
            'nobody enrolled' => [[], [], $any, ['toofew']],
            'as many learners as reviews' => [[1, 2], [], $any, ['toofew']],
            'more reviews to complete than each submission receives' => [
                [1, 2, 3, 4],
                [],
                ['required' => 3] + $any,
                ['requiredabovetarget'],
            ],
            'fewer reviews to complete than each submission receives' => [[1, 2, 3, 4], [], ['required' => 1] + $any, []],
            // Five learners and two reviews each: a round where everybody reviews the next two works.
            'reciprocal avoided, just enough learners' => [[1, 2, 3, 4, 5], [], ['avoidreciprocal' => true] + $any, []],
            // Four learners have six pairs, and eight reviews need eight different pairs.
            'reciprocal avoided, one learner short' => [
                [1, 2, 3, 4],
                [],
                ['avoidreciprocal' => true] + $any,
                ['reciprocal'],
            ],
            'same group, groups big enough' => [
                [1, 2, 3, 4, 5, 6],
                [1 => [10], 2 => [10], 3 => [10], 4 => [20], 5 => [20], 6 => [20]],
                ['poolmode' => 'samegroup'] + $any,
                [],
            ],
            'same group, one group too small and one learner in no group' => [
                [1, 2, 3, 4, 5, 6],
                [1 => [10], 2 => [10], 3 => [10], 4 => [20], 5 => [20]],
                ['poolmode' => 'samegroup'] + $any,
                ['shortofreviewers'],
            ],
            'different group, one group holds almost everybody' => [
                [1, 2, 3, 4, 5],
                [1 => [10], 2 => [10], 3 => [10], 4 => [10], 5 => [20]],
                ['poolmode' => 'differentgroup'] + $any,
                ['shortofreviewers'],
            ],
            'different group, balanced groups' => [
                [1, 2, 3, 4],
                [1 => [10], 2 => [10], 3 => [20], 4 => [20]],
                ['poolmode' => 'differentgroup'] + $any,
                [],
            ],
            // Separate groups: learners in no group review each other.
            'separate groups, learners in no group are enough' => [
                [1, 2, 3, 4, 5, 6],
                [1 => [10], 2 => [10], 3 => [10]],
                ['poolmode' => 'samebucket'] + $any,
                [],
            ],
            'separate groups, a single learner in no group' => [
                [1, 2, 3, 4],
                [1 => [10], 2 => [10], 3 => [10]],
                ['poolmode' => 'samebucket'] + $any,
                ['shortofreviewers'],
            ],
            // In a group of four, each learner has three partners: two to be reviewed by, two to review.
            'same group and reciprocal avoided, groups too small' => [
                [1, 2, 3, 4],
                [1 => [10], 2 => [10], 3 => [10], 4 => [10]],
                ['poolmode' => 'samegroup', 'avoidreciprocal' => true] + $any,
                ['reciprocal'],
            ],
            // Each learner has three partners, enough for two reviewers and one review to give, but
            // a group of four has six pairs and needs eight reviews.
            'same group and reciprocal avoided, enough partners each and too few pairs' => [
                [1, 2, 3, 4, 5, 6, 7, 8],
                [1 => [10], 2 => [10], 3 => [10], 4 => [10], 5 => [20], 6 => [20], 7 => [20], 8 => [20]],
                ['poolmode' => 'samegroup', 'avoidreciprocal' => true, 'required' => 1] + $any,
                ['reciprocalpairs'],
            ],
            // A group of five has ten pairs for its ten reviews.
            'same group and reciprocal avoided, just enough pairs' => [
                [1, 2, 3, 4, 5],
                [1 => [10], 2 => [10], 3 => [10], 4 => [10], 5 => [10]],
                ['poolmode' => 'samegroup', 'avoidreciprocal' => true, 'required' => 1] + $any,
                [],
            ],
            // Two groups joined by a learner who is in both are one set: seven learners, fourteen
            // reviews, and twelve pairs that share a group.
            'same group and reciprocal avoided, groups joined by a shared learner' => [
                [1, 2, 3, 4, 5, 6, 7],
                [1 => [10], 2 => [10], 3 => [10], 4 => [10, 20], 5 => [20], 6 => [20], 7 => [20]],
                ['poolmode' => 'samegroup', 'avoidreciprocal' => true, 'required' => 1] + $any,
                ['reciprocalpairs'],
            ],
            // Three against three: nine pairs between the groups for twelve reviews.
            'different group and reciprocal avoided, too few pairs between the groups' => [
                [1, 2, 3, 4, 5, 6],
                [1 => [10], 2 => [10], 3 => [10], 4 => [20], 5 => [20], 6 => [20]],
                ['poolmode' => 'differentgroup', 'avoidreciprocal' => true, 'required' => 1] + $any,
                ['reciprocalpairs'],
            ],
            // Separate groups: the four learners in no group only review each other.
            'separate groups and reciprocal avoided, too few pairs among those in no group' => [
                [1, 2, 3, 4, 5, 6, 7, 8, 9],
                [1 => [10], 2 => [10], 3 => [10], 4 => [10], 5 => [10]],
                ['poolmode' => 'samebucket', 'avoidreciprocal' => true, 'required' => 1] + $any,
                ['reciprocalpairs'],
            ],
            'several problems at once' => [
                [1, 2],
                [],
                ['required' => 5] + $any,
                ['toofew', 'requiredabovetarget'],
            ],
        ];
    }

    /**
     * The check finds each condition under which the matching cannot work out, and no other.
     *
     * @dataProvider check_provider
     * @param int[] $userids Learners who take part.
     * @param array $memberships User id => group ids.
     * @param array $rules Matching rules.
     * @param string[] $expected Keys of the problems that must be found.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('check_provider')]
    public function test_check_finds_what_prevents_the_matching(
        array $userids,
        array $memberships,
        array $rules,
        array $expected
    ): void {
        $result = matching_check::check($userids, $memberships, $rules);

        $this->assertSame($expected, array_column($result['problems'], 'key'));
        $this->assertSame(!$expected, $result['viable']);
        $this->assertSame(count($userids), $result['participants']);
        // Every problem can be explained with its string.
        foreach ($result['problems'] as $problem) {
            $text = get_string('matchingcheck_problem_' . $problem['key'], 'mod_peerreviewstudio', $problem['a']);
            $this->assertStringNotContainsString('{$a', $text);
            $this->assertStringNotContainsString('[[', $text);
        }
    }

    public function test_the_numbers_given_with_each_problem(): void {
        $result = matching_check::check(
            [1, 2, 3, 4, 5, 6],
            [1 => [10], 2 => [10], 3 => [10], 4 => [20], 5 => [20]],
            ['target' => 2, 'required' => 2, 'poolmode' => 'samegroup', 'avoidreciprocal' => false]
        );

        // Learners 4 and 5 have one possible reviewer each, and learner 6 none.
        $this->assertEquals(
            [['key' => 'shortofreviewers', 'a' => (object)['learners' => 3, 'target' => 2, 'fewest' => 0]]],
            $result['problems']
        );
        $this->assertTrue($result['grouprule']);

        // Two groups of four that cannot give their eight reviews with six pairs each.
        $result = matching_check::check(
            [1, 2, 3, 4, 5, 6, 7, 8],
            [1 => [10], 2 => [10], 3 => [10], 4 => [10], 5 => [20], 6 => [20], 7 => [20], 8 => [20]],
            ['target' => 2, 'required' => 1, 'poolmode' => 'samegroup', 'avoidreciprocal' => true]
        );
        $this->assertEquals(
            [['key' => 'reciprocalpairs', 'a' => (object)['groups' => 2, 'learners' => 4, 'reviews' => 8, 'pairs' => 6]]],
            $result['problems']
        );
        $this->assertFalse($result['viable']);
    }

    public function test_the_dashboard_gets_nothing_while_the_site_setting_is_off(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio')
            ->create_instance(['course' => $course->id]);
        $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
        $context = \context_module::instance($cm->id);
        $activity = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio')->get_activity($instance);

        // Off on a new site and after an upgrade.
        $this->assertFalse(matching_check::is_enabled());
        $this->assertNull(matching_check::for_dashboard($activity, $cm, $context));

        set_config('matchingcheck', 1, 'mod_peerreviewstudio');
        $this->assertTrue(matching_check::is_enabled());
        $this->assertIsArray(matching_check::for_dashboard($activity, $cm, $context));
    }

    public function test_a_tutor_limited_to_some_groups_is_not_shown_figures_of_the_whole_activity(): void {
        $this->resetAfterTest();
        set_config('matchingcheck', 1, 'mod_peerreviewstudio');
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('mod_peerreviewstudio');
        $course = $generator->create_course();
        $separate = $plugingenerator->create_instance(['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $visible = $plugingenerator->create_instance(['course' => $course->id, 'groupmode' => VISIBLEGROUPS]);
        $tutor = $generator->create_and_enrol($course, 'teacher');
        $editor = $generator->create_and_enrol($course, 'editingteacher');
        $check = static function (\stdClass $instance) use ($course, $plugingenerator): ?array {
            $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
            return matching_check::for_dashboard(
                $plugingenerator->get_activity($instance),
                $cm,
                \context_module::instance($cm->id)
            );
        };

        // A non-editing teacher cannot see every group in separate groups mode.
        $this->setUser($tutor);
        $this->assertNull($check($separate));
        $this->assertIsArray($check($visible));

        // Whoever sees all the groups gets the card.
        $this->setUser($editor);
        $this->assertIsArray($check($separate));
    }

    public function test_an_activity_is_checked_with_its_learners_its_settings_and_its_groups(): void {
        global $DB, $PAGE;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('mod_peerreviewstudio');
        $course = $generator->create_course();
        $instance = $plugingenerator->create_instance([
            'course' => $course->id,
            'reviewsreceivedtarget' => 2,
            'reviewcountrequired' => 2,
            'reviewpoolmode' => 'samegroup',
        ]);
        $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
        $context = \context_module::instance($cm->id);
        $activity = $plugingenerator->get_activity($instance);

        // A teacher and a suspended learner do not count; three learners in one group and one alone do.
        $generator->create_and_enrol($course, 'editingteacher');
        $suspended = $generator->create_and_enrol($course, 'student');
        $enrolment = $DB->get_record('user_enrolments', ['userid' => $suspended->id], '*', MUST_EXIST);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['id' => $enrolment->id]);
        $group = $generator->create_group(['courseid' => $course->id]);
        $learners = [];
        foreach ([1, 2, 3] as $number) {
            $learners[$number] = $generator->create_and_enrol($course, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $learners[$number]->id]);
        }
        $alone = $generator->create_and_enrol($course, 'student');
        $before = [
            $DB->count_records('peerreviewstudio_assignments'),
            $DB->count_records('peerreviewstudio_queue'),
            $DB->count_records('peerreviewstudio_submissions'),
        ];

        $check = matching_check::for_activity($activity, $cm, $context);

        $this->assertSame(4, $check['enrolled']['participants']);
        $this->assertSame(['shortofreviewers'], array_column($check['enrolled']['problems'], 'key'));
        $this->assertEquals(1, $check['enrolled']['problems'][0]['a']->learners);
        // Nobody has submitted yet.
        $this->assertNull($check['submitted']);
        // It matched nobody and stored nothing.
        $this->assertSame($before, [
            $DB->count_records('peerreviewstudio_assignments'),
            $DB->count_records('peerreviewstudio_queue'),
            $DB->count_records('peerreviewstudio_submissions'),
        ]);

        // Once two of the group have submitted, they are also checked on their own: two cannot give two reviews each.
        $plugingenerator->create_submission($instance, $learners[1]->id);
        $plugingenerator->create_submission($instance, $learners[2]->id);
        $check = matching_check::for_activity($activity, $cm, $context);
        $this->assertSame(2, $check['submitted']['participants']);
        $this->assertSame(['toofew'], array_column($check['submitted']['problems'], 'key'));

        // The tutor reads both results, each with its reason.
        $PAGE->set_url('/mod/peerreviewstudio/view.php', ['id' => $cm->id]);
        $html = $PAGE->get_renderer('mod_peerreviewstudio')->matching_check($check);
        $this->assertStringContainsString(get_string('matchingcheck_notviable', 'mod_peerreviewstudio'), $html);
        $this->assertStringContainsString(
            get_string('matchingcheck_problem_toofew', 'mod_peerreviewstudio', $check['submitted']['problems'][0]['a']),
            $html
        );
        $this->assertStringContainsString(get_string('matchingcheck_limits', 'mod_peerreviewstudio'), $html);
        $this->assertNotEmpty($alone->id);
    }
}
