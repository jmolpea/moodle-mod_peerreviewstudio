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

    /**
     * The check as the dashboard gives it to one user.
     *
     * @param \stdClass $course Course.
     * @param \stdClass $instance Activity as the generator returns it.
     * @param \stdClass $user Who looks at the dashboard.
     * @return array|null
     */
    protected function dashboard_check(\stdClass $course, \stdClass $instance, \stdClass $user): ?array {
        $this->setUser($user);
        $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
        return matching_check::for_dashboard(
            $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio')->get_activity($instance),
            $cm,
            \context_module::instance($cm->id)
        );
    }

    /**
     * Create a group with new learners in it.
     *
     * @param \stdClass $course Course.
     * @param string $name Name of the group.
     * @param int $learners How many learners to enrol and add.
     * @return array The group and the list of its learners.
     */
    protected function group_with_learners(\stdClass $course, string $name, int $learners): array {
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
        $members = [];
        for ($number = 0; $number < $learners; $number++) {
            $members[] = $generator->create_and_enrol($course, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => end($members)->id]);
        }
        return [$group, $members];
    }

    public function test_a_tutor_limited_to_some_groups_gets_the_check_of_their_groups_alone(): void {
        global $PAGE;

        $this->resetAfterTest();
        set_config('matchingcheck', 1, 'mod_peerreviewstudio');
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('mod_peerreviewstudio');
        $course = $generator->create_course();
        $instance = $plugingenerator->create_instance([
            'course' => $course->id,
            'groupmode' => SEPARATEGROUPS,
            'reviewsreceivedtarget' => 2,
            'reviewcountrequired' => 2,
        ]);
        // Three learners in one group, two in another and one in none.
        [$alpha, $alphalearners] = $this->group_with_learners($course, 'Alpha team', 3);
        [$beta, $betalearners] = $this->group_with_learners($course, 'Beta team', 2);
        $generator->create_and_enrol($course, 'student');
        // A non-editing teacher cannot see every group in separate groups mode.
        $alphatutor = $generator->create_and_enrol($course, 'teacher');
        $generator->create_group_member(['groupid' => $alpha->id, 'userid' => $alphatutor->id]);
        $betatutor = $generator->create_and_enrol($course, 'teacher');
        $generator->create_group_member(['groupid' => $beta->id, 'userid' => $betatutor->id]);
        $bothtutor = $generator->create_and_enrol($course, 'teacher');
        $generator->create_group_member(['groupid' => $alpha->id, 'userid' => $bothtutor->id]);
        $generator->create_group_member(['groupid' => $beta->id, 'userid' => $bothtutor->id]);
        $editor = $generator->create_and_enrol($course, 'editingteacher');

        // Whoever sees every group gets the whole activity, as before: the small group and the learner alone fall short.
        $whole = $this->dashboard_check($course, $instance, $editor);
        $this->assertArrayNotHasKey('owngroups', $whole);
        $this->assertSame(6, $whole['enrolled']['participants']);
        $this->assertSame(['shortofreviewers'], array_column($whole['enrolled']['problems'], 'key'));
        $this->assertEquals(3, $whole['enrolled']['problems'][0]['a']->learners);

        // The tutor of the first group gets its three learners and nothing of the rest.
        $own = $this->dashboard_check($course, $instance, $alphatutor);
        $this->assertSame(['Alpha team'], $own['owngroups']);
        $this->assertSame(3, $own['enrolled']['participants']);
        $this->assertTrue($own['enrolled']['viable']);
        $this->assertSame([], $own['enrolled']['problems']);
        $this->assertNull($own['submitted']);

        // The tutor of the second group gets its two learners, who are too few.
        $other = $this->dashboard_check($course, $instance, $betatutor);
        $this->assertSame(['Beta team'], $other['owngroups']);
        $this->assertSame(2, $other['enrolled']['participants']);
        $this->assertSame(['toofew'], array_column($other['enrolled']['problems'], 'key'));
        $this->assertEquals(2, $other['enrolled']['problems'][0]['a']->learners);

        // A tutor of both groups gets both, and still not the learner in no group.
        $both = $this->dashboard_check($course, $instance, $bothtutor);
        $this->assertEqualsCanonicalizing(['Alpha team', 'Beta team'], $both['owngroups']);
        $this->assertSame(5, $both['enrolled']['participants']);
        $this->assertEquals(2, $both['enrolled']['problems'][0]['a']->learners);

        // Submissions are counted the same way: one of the first group and the two of the second.
        $plugingenerator->create_submission($instance, $alphalearners[0]->id);
        $plugingenerator->create_submission($instance, $betalearners[0]->id);
        $plugingenerator->create_submission($instance, $betalearners[1]->id);
        $this->assertSame(3, $this->dashboard_check($course, $instance, $editor)['submitted']['participants']);
        $own = $this->dashboard_check($course, $instance, $alphatutor);
        $this->assertSame(1, $own['submitted']['participants']);
        $this->assertEquals(1, $own['submitted']['problems'][0]['a']->learners);

        // The card says first that it is about the tutor's groups, and names no other group.
        $PAGE->set_url('/mod/peerreviewstudio/view.php', ['id' => $instance->cmid]);
        $renderer = $PAGE->get_renderer('mod_peerreviewstudio');
        $html = $renderer->matching_check($own);
        $note = get_string('matchingcheck_owngroups', 'mod_peerreviewstudio', 'Alpha team');
        $this->assertStringContainsString($note, $html);
        $this->assertLessThan(strpos($html, get_string('matchingcheck_viable', 'mod_peerreviewstudio')), strpos($html, $note));
        $counted = (object)['learners' => 3, 'target' => 2, 'required' => 2];
        $this->assertStringContainsString(get_string('matchingcheck_enrolled_owngroups', 'mod_peerreviewstudio', $counted), $html);
        $this->assertStringContainsString(
            get_string('matchingcheck_submitted_owngroups', 'mod_peerreviewstudio', (object)['learners' => 1]),
            $html
        );
        $this->assertStringNotContainsString('Beta team', $html);
        $this->assertStringNotContainsString(get_string('matchingcheck_enrolled', 'mod_peerreviewstudio', $counted), $html);

        // The card of the whole activity has no such note.
        $html = $renderer->matching_check($this->dashboard_check($course, $instance, $editor));
        $this->assertStringNotContainsString('Alpha team', $html);
        $this->assertStringContainsString(
            get_string('matchingcheck_enrolled', 'mod_peerreviewstudio', (object)['learners' => 6, 'target' => 2, 'required' => 2]),
            $html
        );
    }

    public function test_a_group_the_tutor_cannot_see_adds_no_reviewers_to_the_check_of_their_groups(): void {
        $this->resetAfterTest();
        set_config('matchingcheck', 1, 'mod_peerreviewstudio');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $instance = $generator->get_plugin_generator('mod_peerreviewstudio')->create_instance([
            'course' => $course->id,
            'groupmode' => SEPARATEGROUPS,
            'reviewsreceivedtarget' => 2,
            'reviewcountrequired' => 2,
        ]);
        [$alpha, $alphalearners] = $this->group_with_learners($course, 'Alpha team', 2);
        [$gamma, $gammalearners] = $this->group_with_learners($course, 'Gamma team', 2);
        // One learner of each also meets in a third group, with two more learners.
        [$beta] = $this->group_with_learners($course, 'Beta team', 2);
        $generator->create_group_member(['groupid' => $beta->id, 'userid' => $alphalearners[0]->id]);
        $generator->create_group_member(['groupid' => $beta->id, 'userid' => $gammalearners[0]->id]);
        $tutor = $generator->create_and_enrol($course, 'teacher');
        $generator->create_group_member(['groupid' => $alpha->id, 'userid' => $tutor->id]);
        $generator->create_group_member(['groupid' => $gamma->id, 'userid' => $tutor->id]);
        $editor = $generator->create_and_enrol($course, 'editingteacher');

        // In the whole activity the two learners of the third group have enough classmates there.
        $whole = $this->dashboard_check($course, $instance, $editor);
        $this->assertSame(6, $whole['enrolled']['participants']);
        $this->assertEquals(2, $whole['enrolled']['problems'][0]['a']->learners);

        // The tutor's check counts four learners with one classmate each: the third group is not in it.
        $own = $this->dashboard_check($course, $instance, $tutor);
        $this->assertEqualsCanonicalizing(['Alpha team', 'Gamma team'], $own['owngroups']);
        $this->assertSame(4, $own['enrolled']['participants']);
        $this->assertSame(['shortofreviewers'], array_column($own['enrolled']['problems'], 'key'));
        $this->assertEquals(4, $own['enrolled']['problems'][0]['a']->learners);
        $this->assertEquals(1, $own['enrolled']['problems'][0]['a']->fewest);
    }

    public function test_a_tutor_limited_to_some_groups_gets_no_check_without_a_group_or_across_groups(): void {
        $this->resetAfterTest();
        set_config('matchingcheck', 1, 'mod_peerreviewstudio');
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('mod_peerreviewstudio');
        $course = $generator->create_course();
        $separate = $plugingenerator->create_instance(['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $across = $plugingenerator->create_instance([
            'course' => $course->id,
            'groupmode' => SEPARATEGROUPS,
            'reviewpoolmode' => 'differentgroup',
        ]);
        $visible = $plugingenerator->create_instance(['course' => $course->id, 'groupmode' => VISIBLEGROUPS]);
        [$alpha] = $this->group_with_learners($course, 'Alpha team', 3);
        $this->group_with_learners($course, 'Beta team', 3);
        $tutor = $generator->create_and_enrol($course, 'teacher');
        $editor = $generator->create_and_enrol($course, 'editingteacher');

        // In no group the tutor sees no learner, and gets no check.
        $this->assertNull($this->dashboard_check($course, $separate, $tutor));

        $generator->create_group_member(['groupid' => $alpha->id, 'userid' => $tutor->id]);
        $this->assertSame(3, $this->dashboard_check($course, $separate, $tutor)['enrolled']['participants']);
        // With reviewers from a different group the answer depends on groups the tutor cannot see.
        $this->assertNull($this->dashboard_check($course, $across, $tutor));
        // Visible groups hide nothing: the whole activity.
        $whole = $this->dashboard_check($course, $visible, $tutor);
        $this->assertArrayNotHasKey('owngroups', $whole);
        $this->assertSame(6, $whole['enrolled']['participants']);

        // Whoever sees all the groups gets the whole activity in every case.
        foreach ([$separate, $across, $visible] as $instance) {
            $whole = $this->dashboard_check($course, $instance, $editor);
            $this->assertArrayNotHasKey('owngroups', $whole);
            $this->assertSame(6, $whole['enrolled']['participants']);
        }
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
