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
 * Copies the rubric of another Peer Review Studio activity into one activity.
 *
 * The teacher chooses the source among the activities they can already
 * edit, sees its rubric, and confirms. The copy replaces the whole rubric
 * of the target (criteria, descriptions, weights, levels and scores); it is
 * a copy, so later changes to either rubric do not reach the other.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rubric_copy {
    /** Capability needed on the target, and on every activity offered as a source. */
    const CAPABILITY = 'moodle/course:manageactivities';

    /** Source activities offered at most. */
    const MAX_SOURCES = 200;

    /**
     * Whether the site offers the rubric copy.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool)get_config('mod_peerreviewstudio', 'rubriccopy');
    }

    /**
     * Why the rubric of the target cannot be replaced, if it cannot.
     *
     * @param int $targetid Target activity id.
     * @return string Name of a language string, or '' when the rubric can be replaced.
     */
    public static function blocked_reason(int $targetid): string {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        // Reviews already answered the current criteria and levels:
        // replacing them would delete those answers.
        return \peerreviewstudio_activity_has_rubric_answers($targetid) ? 'rubriccopy_blocked_answers' : '';
    }

    /**
     * Activities whose rubric the current user may copy into the target.
     *
     * Those of the same course come first. Only activities the user may
     * edit are offered, the target is left out, and the list stops at
     * MAX_SOURCES.
     *
     * @param \stdClass $target Target activity record.
     * @return \stdClass[] Activity id => object with id, name, cmid, courseid and coursename (all plain text).
     */
    public static function sources(\stdClass $target): array {
        global $DB;

        $courses = get_user_capability_course(self::CAPABILITY, null, true, 'fullname', 'fullname ASC');
        if (!$courses) {
            return [];
        }
        $coursenames = [];
        foreach ($courses as $course) {
            $coursenames[(int)$course->id] = (string)$course->fullname;
        }
        // The course of the target first.
        $courseids = array_keys($coursenames);
        usort($courseids, static fn(int $a, int $b): int => ($b === (int)$target->course) <=> ($a === (int)$target->course));

        $sources = [];
        foreach (array_chunk($courseids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'course');
            $records = $DB->get_records_sql(
                "SELECT p.id, p.name, p.course, cm.id AS cmid
                   FROM {peerreviewstudio} p
                   JOIN {modules} m ON m.name = 'peerreviewstudio'
                   JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = p.id
                  WHERE p.course {$insql}
                    AND p.id <> :targetid
                    AND cm.deletioninprogress = 0
               ORDER BY p.name ASC, p.id ASC",
                $params + ['targetid' => (int)$target->id]
            );
            // Keep the order of the courses, the target's first.
            $bycourse = [];
            foreach ($records as $record) {
                $bycourse[(int)$record->course][] = $record;
            }
            foreach ($chunk as $courseid) {
                foreach ($bycourse[$courseid] ?? [] as $record) {
                    $context = \context_module::instance((int)$record->cmid, IGNORE_MISSING);
                    if (!$context || !has_capability(self::CAPABILITY, $context)) {
                        continue;
                    }
                    $sources[(int)$record->id] = (object)[
                        'id' => (int)$record->id,
                        'cmid' => (int)$record->cmid,
                        'courseid' => $courseid,
                        'name' => format_string($record->name, true, ['context' => $context]),
                        'coursename' => format_string(
                            $coursenames[$courseid],
                            true,
                            ['context' => \context_course::instance($courseid)]
                        ),
                    ];
                    if (count($sources) >= self::MAX_SOURCES) {
                        return $sources;
                    }
                }
            }
        }

        return $sources;
    }

    /**
     * The rubric of an activity as a definition that can be saved into another one.
     *
     * @param int $activityid Activity id.
     * @return array[] Criteria with label, description, weight and levels (label, score), without record ids.
     */
    public static function definition(int $activityid): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        $definition = [];
        foreach (\peerreviewstudio_get_activity_rubric($activityid) as $criterion) {
            $definition[] = [
                'label' => $criterion['label'],
                'description' => $criterion['description'],
                'weight' => $criterion['weight'],
                'levels' => array_map(
                    static fn(array $level): array => ['label' => $level['label'], 'score' => $level['score']],
                    $criterion['levels']
                ),
            ];
        }

        return $definition;
    }

    /**
     * Replace the rubric of the target with a copy of the rubric of the source.
     *
     * The caller checks that the site setting is on. This method checks
     * everything else again: the capability on both activities, and that
     * no review has answered the current rubric of the target. That last
     * check is repeated inside the transaction, after the rubric was
     * replaced: a review handed in meanwhile undoes the copy, so its
     * answers never end up on levels with another text and another score.
     *
     * @param \stdClass $target Target activity record.
     * @param \cm_info|\stdClass $targetcm Course module of the target.
     * @param int $sourceid Source activity id.
     * @return void
     * @throws \moodle_exception When the copy is not allowed.
     */
    public static function copy(\stdClass $target, $targetcm, int $sourceid): void {
        global $DB;

        $context = \context_module::instance((int)$targetcm->id);
        require_capability(self::CAPABILITY, $context);
        if (!array_key_exists($sourceid, self::sources($target))) {
            throw new \moodle_exception('rubriccopy_invalidsource', 'mod_peerreviewstudio');
        }
        $reason = self::blocked_reason((int)$target->id);
        if ($reason !== '') {
            throw new \moodle_exception($reason, 'mod_peerreviewstudio');
        }
        $definition = self::definition($sourceid);
        if (!$definition) {
            throw new \moodle_exception('rubriccopy_invalidsource', 'mod_peerreviewstudio');
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            static::replace_rubric((int)$target->id, $definition);
            $reason = self::blocked_reason((int)$target->id);
            if ($reason !== '') {
                throw new \moodle_exception($reason, 'mod_peerreviewstudio');
            }
        } catch (\Throwable $e) {
            // Undoes the replacement and throws the exception again.
            $transaction->rollback($e);
        }
        $transaction->allow_commit();

        \core\event\course_module_updated::create_from_cm(
            get_coursemodule_from_id('peerreviewstudio', (int)$targetcm->id, 0, false, MUST_EXIST),
            $context
        )->trigger();
    }

    /**
     * Write the copied definition as the rubric of the target.
     *
     * @param int $targetid Target activity id.
     * @param array $definition Rubric definition, as returned by {@see self::definition()}.
     * @return void
     */
    protected static function replace_rubric(int $targetid, array $definition): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        \peerreviewstudio_sync_activity_rubric($targetid, $definition);
    }
}
