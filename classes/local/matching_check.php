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

/**
 * Checks whether the reviewer matching of an activity can work out.
 *
 * The check is arithmetic: it takes the learners who could take part, the
 * reviews each submission must receive, the reviews each learner must
 * complete and the group and reciprocal rules, and looks for conditions
 * under which the matching cannot give everybody what the settings ask
 * for. It matches nobody and stores nothing.
 *
 * The conditions are necessary, not sufficient: when none fails the
 * matching can still fall short, because not everybody submits and because
 * with group or reciprocal rules submissions are matched one by one.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matching_check {
    /**
     * Whether the site shows the check to tutors.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool)get_config('mod_peerreviewstudio', 'matchingcheck');
    }

    /**
     * The check as the tutor dashboard shows it to the current user.
     *
     * Null while the site setting is off. Whoever sees every group gets the
     * check of the whole activity. In separate groups mode a tutor who only
     * sees their own groups gets the check of those groups alone, with their
     * names for the note that says so; nothing about the other groups goes
     * into it. That tutor gets null when they are in no group, and when the
     * reviewers must come from a different group: the answer then depends
     * on groups the tutor cannot see.
     *
     * @param \stdClass $activity Activity record.
     * @param \stdClass|\cm_info $cm Course module.
     * @param \context_module $context Module context.
     * @return array|null As returned by {@see self::for_activity()}, with the names of the tutor's groups,
     *         ready to print, in 'owngroups' when the check is limited to them.
     */
    public static function for_dashboard(\stdClass $activity, $cm, \context_module $context): ?array {
        if (!self::is_enabled()) {
            return null;
        }
        if (groups_get_activity_groupmode($cm) != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context)) {
            return self::for_activity($activity, $cm, $context);
        }
        if ((string)($activity->reviewpoolmode ?? 'any') === 'differentgroup') {
            return null;
        }
        $groups = groups_get_activity_allowed_groups($cm);
        if (!$groups) {
            return null;
        }
        $check = self::for_activity($activity, $cm, $context, array_map('intval', array_keys($groups)));
        $check['owngroups'] = array_values(array_map(
            static fn(\stdClass $group): string => format_string($group->name, true, ['context' => $context]),
            $groups
        ));
        return $check;
    }

    /**
     * Run the check for one activity, with the enrolled learners and with those who have submitted.
     *
     * With a list of groups the check is run as if only those groups
     * existed: learners outside them are not counted, not even as possible
     * reviewers, and a learner who is also in another group is counted as a
     * member of the listed ones alone.
     *
     * @param \stdClass $activity Activity record.
     * @param \stdClass|\cm_info $cm Course module.
     * @param \context_module $context Module context.
     * @param int[]|null $onlygroups Ids of the only groups to count; null for the whole activity.
     * @return array{enrolled: array, submitted: array|null} Each as returned by {@see self::check()};
     *         'submitted' is null while nobody has submitted.
     */
    public static function for_activity(\stdClass $activity, $cm, \context_module $context, ?array $onlygroups = null): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        // Who takes part: active learners who may both submit and review.
        $cansubmit = get_enrolled_users($context, 'mod/peerreviewstudio:submit', 0, 'u.id', null, 0, 0, true);
        $canreview = get_enrolled_users($context, 'mod/peerreviewstudio:review', 0, 'u.id', null, 0, 0, true);
        $enrolled = array_map('intval', array_keys(array_intersect_key($cansubmit, $canreview)));

        $submitters = $DB->get_fieldset_select(
            'peerreviewstudio_submissions',
            'userid',
            'peerreviewstudioid = :activityid AND userid > 0',
            ['activityid' => (int)$activity->id]
        );
        $submitted = array_values(array_intersect(array_map('intval', $submitters), array_keys($canreview)));

        $poolmode = (string)($activity->reviewpoolmode ?? 'any');
        $separategroups = $poolmode === 'any' && groups_get_activity_groupmode($cm) == SEPARATEGROUPS;
        $memberships = [];
        if ($poolmode !== 'any' || $separategroups || $onlygroups !== null) {
            $memberships = \peerreviewstudio_get_group_memberships((int)$activity->course, (int)$cm->groupingid);
        }
        if ($onlygroups !== null) {
            $memberships = array_filter(array_map(
                static fn(array $groups): array => array_values(array_intersect($groups, $onlygroups)),
                $memberships
            ));
            $enrolled = array_values(array_intersect($enrolled, array_keys($memberships)));
            $submitted = array_values(array_intersect($submitted, array_keys($memberships)));
        }
        $rules = [
            'target' => max(1, (int)$activity->reviewsreceivedtarget),
            'required' => max(1, (int)$activity->reviewcountrequired),
            'poolmode' => $separategroups ? 'samebucket' : $poolmode,
            'avoidreciprocal' => !empty($activity->avoidreciprocalreviews),
        ];

        return [
            'enrolled' => self::check($enrolled, $memberships, $rules),
            'submitted' => $submitted ? self::check($submitted, $memberships, $rules) : null,
        ];
    }

    /**
     * Check one set of learners against the matching rules.
     *
     * Problems found (each makes the matching fall short for somebody):
     * - toofew: there are fewer learners than one submission needs reviewers, plus its author.
     * - shortofreviewers: the group rule leaves some learners with fewer possible reviewers than needed.
     * - reciprocal: with reciprocal reviews avoided, a learner needs more possible partners, because
     *   nobody who reviews them can be reviewed by them.
     * - reciprocalpairs: with reciprocal reviews avoided, two learners are matched once at most, and a set
     *   of learners who can only review each other needs more reviews than it has pairs.
     * - requiredabovetarget: learners must complete more reviews than the matching hands out on average.
     *
     * @param int[] $userids Learners who take part.
     * @param array $memberships User id => list of group ids (only needed with a group rule).
     * @param array $rules target, required, poolmode (any, samegroup, differentgroup, or samebucket for
     *        separate groups, where learners in no group review each other) and avoidreciprocal.
     * @return array{participants: int, target: int, required: int, viable: bool, problems: array, grouprule: bool}
     *         Each problem is ['key' => string, 'a' => \stdClass] for the string 'matchingcheck_problem_<key>'.
     */
    public static function check(array $userids, array $memberships, array $rules): array {
        $userids = array_values(array_unique(array_map('intval', $userids)));
        $count = count($userids);
        $target = max(1, (int)$rules['target']);
        $required = max(1, (int)$rules['required']);
        $poolmode = (string)$rules['poolmode'];
        $avoidreciprocal = !empty($rules['avoidreciprocal']);

        $problems = [];
        if ($count < $target + 1) {
            $problems[] = ['key' => 'toofew', 'a' => (object)['learners' => $count, 'target' => $target, 'needed' => $target + 1]];
        } else {
            $partners = self::possible_partners($userids, $memberships, $poolmode);
            $short = count(array_filter($partners, static fn(int $possible): bool => $possible < $target));
            if ($short > 0) {
                $problems[] = ['key' => 'shortofreviewers', 'a' => (object)[
                    'learners' => $short,
                    'target' => $target,
                    'fewest' => min($partners),
                ]];
            }
            if ($avoidreciprocal) {
                // Nobody who reviews a learner can be reviewed by them, so a
                // learner needs separate partners to receive and to give
                // reviews. With one open pool every pair of learners is used
                // once at most, which asks for twice the target.
                $needed = $poolmode === 'any' ? 2 * $target : $target + min($required, $target);
                $blocked = count(array_filter(
                    $partners,
                    static fn(int $possible): bool => $possible >= $target && $possible < $needed
                ));
                if ($blocked > 0) {
                    $problems[] = ['key' => 'reciprocal', 'a' => (object)[
                        'learners' => $blocked,
                        'target' => $target,
                        'needed' => $needed,
                    ]];
                }
                // Each learner may have partners enough and the whole still
                // not add up: a pair of learners gives one review at most, so
                // learners who can only review each other need as many pairs
                // as reviews. With one open pool that is the rule above.
                $tight = [];
                foreach ($poolmode === 'any' ? [] : self::closed_sets($userids, $memberships, $poolmode) as $set) {
                    $pairs = intdiv(array_sum(array_intersect_key($partners, array_flip($set))), 2);
                    $settled = array_filter($set, static fn(int $userid): bool => $partners[$userid] < $needed);
                    if (count($set) * $target > $pairs && count($settled) < count($set)) {
                        $tight[] = ['learners' => count($set), 'reviews' => count($set) * $target, 'pairs' => $pairs];
                    }
                }
                if ($tight) {
                    $problems[] = ['key' => 'reciprocalpairs', 'a' => (object)(['groups' => count($tight)] + $tight[0])];
                }
            }
        }
        if ($required > $target) {
            $problems[] = ['key' => 'requiredabovetarget', 'a' => (object)['required' => $required, 'target' => $target]];
        }

        return [
            'participants' => $count,
            'target' => $target,
            'required' => $required,
            'viable' => !$problems,
            'problems' => $problems,
            'grouprule' => $poolmode !== 'any' || $avoidreciprocal,
        ];
    }

    /**
     * How many other learners each learner could be matched with under the group rule.
     *
     * The relation is symmetric in every pool mode: whoever may review a
     * learner may also be reviewed by them.
     *
     * @param int[] $userids Learners who take part.
     * @param array $memberships User id => list of group ids.
     * @param string $poolmode any, samegroup, differentgroup or samebucket.
     * @return int[] User id => number of possible partners.
     */
    protected static function possible_partners(array $userids, array $memberships, string $poolmode): array {
        $count = count($userids);
        if ($poolmode === 'any') {
            return array_fill_keys($userids, $count - 1);
        }

        // Members of each group among the learners who take part.
        $members = [];
        $ungrouped = 0;
        foreach ($userids as $userid) {
            $groups = $memberships[$userid] ?? [];
            if (!$groups) {
                $ungrouped++;
            }
            foreach ($groups as $groupid) {
                $members[(int)$groupid][$userid] = true;
            }
        }

        $partners = [];
        foreach ($userids as $userid) {
            $groups = $memberships[$userid] ?? [];
            // Everybody who shares a group with this learner, without the learner.
            if (count($groups) === 1) {
                $shared = count($members[(int)reset($groups)]) - 1;
            } else {
                $sharing = [];
                foreach ($groups as $groupid) {
                    $sharing += $members[(int)$groupid];
                }
                $shared = max(0, count($sharing) - 1);
            }
            if ($poolmode === 'samegroup') {
                $partners[$userid] = $shared;
            } else if ($poolmode === 'differentgroup') {
                $partners[$userid] = $count - 1 - $shared;
            } else {
                // Separate groups: learners in no group review each other.
                $partners[$userid] = $groups ? $shared : $ungrouped - 1;
            }
        }

        return $partners;
    }

    /**
     * The sets of learners who can only be matched among themselves under the group rule.
     *
     * With "same group" (and in separate groups mode) learners joined by a
     * chain of shared groups form one set, and those in no group form
     * another in separate groups mode. With "different group" everybody
     * is one set. Learners who can be matched with nobody are left out.
     *
     * @param int[] $userids Learners who take part.
     * @param array $memberships User id => list of group ids.
     * @param string $poolmode samegroup, differentgroup or samebucket.
     * @return int[][] Lists of user ids.
     */
    protected static function closed_sets(array $userids, array $memberships, string $poolmode): array {
        if ($poolmode === 'differentgroup') {
            return [$userids];
        }
        // Groups that share a learner end in the same set.
        $parent = [];
        $find = static function (int $groupid) use (&$parent): int {
            while ($parent[$groupid] !== $groupid) {
                $parent[$groupid] = $parent[$parent[$groupid]];
                $groupid = $parent[$groupid];
            }
            return $groupid;
        };
        $ungrouped = [];
        foreach ($userids as $userid) {
            $groups = array_map('intval', $memberships[$userid] ?? []);
            if (!$groups) {
                $ungrouped[] = $userid;
                continue;
            }
            foreach ($groups as $groupid) {
                $parent[$groupid] ??= $groupid;
            }
            $first = $find(reset($groups));
            foreach ($groups as $groupid) {
                $parent[$find($groupid)] = $first;
            }
        }
        $sets = [];
        foreach ($userids as $userid) {
            $groups = $memberships[$userid] ?? [];
            if ($groups) {
                $sets[$find((int)reset($groups))][] = $userid;
            }
        }
        // In separate groups mode learners in no group review each other.
        if ($poolmode === 'samebucket' && $ungrouped) {
            $sets[] = $ungrouped;
        }
        return array_values(array_filter($sets, static fn(array $set): bool => count($set) > 1));
    }
}
