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

use lang_string;
use mod_peerreviewstudio\local\ai\client;

/**
 * Validation of the activity settings, shared by the activity form and by Pluginia Connect.
 *
 * The data is shaped like the activity form (the same field names), so the
 * form and any other way of creating or updating an activity apply exactly
 * the same rules. Errors are returned as language strings keyed by form
 * field, so each caller can show them in the language it needs.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class instance_settings {
    /** @var int Number of rubric criteria the activity can hold. */
    public const MAX_CRITERIA = 5;

    /** @var int Number of levels a rubric criterion can hold. */
    public const MAX_LEVELS = 4;

    /**
     * Language string key that says whether AI review can be used in a course.
     *
     * @param int $courseid Course id.
     * @return string String key: available, turned off for the course, or no provider.
     */
    public static function ai_status_key(int $courseid): string {
        $client = client::instance();
        if (!$client->is_allowed_in_course($courseid)) {
            return 'aidisabledincourse';
        }

        return $client->is_available() ? 'aiavailablestatus' : 'ainotconfigured';
    }

    /**
     * Validate the activity settings.
     *
     * @param array $data Settings shaped like the activity form data ('instance' set when updating).
     * @param int $courseid Course the activity belongs to.
     * @return lang_string[] Errors keyed by form field; empty when the settings are valid.
     */
    public static function validate(array $data, int $courseid): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        $errors = [];

        if ((int)($data['reviewcountrequired'] ?? 0) < 1) {
            $errors['reviewcountrequired'] = new lang_string('reviewcountrequiredmin', 'mod_peerreviewstudio');
        }
        if ((int)($data['reviewsreceivedtarget'] ?? 0) < 1) {
            $errors['reviewsreceivedtarget'] = new lang_string('reviewsreceivedtargetmin', 'mod_peerreviewstudio');
        }

        $reminderdays = (int)($data['reviewreminderdays'] ?? 0);
        $reassigndays = (int)($data['reviewreassigndays'] ?? 0);
        if ($reminderdays < 0) {
            $errors['reviewreminderdays'] = new lang_string('followupdaysnonnegative', 'mod_peerreviewstudio');
        }
        if ($reassigndays < 0) {
            $errors['reviewreassigndays'] = new lang_string('followupdaysnonnegative', 'mod_peerreviewstudio');
        }
        if ($reminderdays > 0 && $reassigndays > 0 && $reassigndays <= $reminderdays) {
            $errors['reviewreassigndays'] = new lang_string('reassignafterreminder', 'mod_peerreviewstudio');
        }

        $submissionmax = (float)($data['grademaxsubmission'] ?? 0);
        $reviewmax = (float)($data['grademaxreview'] ?? 0);
        if ($submissionmax < 0) {
            $errors['grademaxsubmission'] = new lang_string('gradecannotbenegative', 'mod_peerreviewstudio');
        }
        if ($reviewmax < 0) {
            $errors['grademaxreview'] = new lang_string('gradecannotbenegative', 'mod_peerreviewstudio');
        }
        if ((float)($data['gradepass'] ?? 0) > $submissionmax + $reviewmax) {
            $errors['gradepass'] = new lang_string('gradepassgreaterthangrade', 'grades', $submissionmax + $reviewmax);
        }

        if (!empty($data['aireviewenabled'])) {
            $aistatus = self::ai_status_key($courseid);
            if ($aistatus !== 'aiavailablestatus') {
                $errors['aireviewenabled'] = new lang_string($aistatus, 'mod_peerreviewstudio');
            }
            $weight = (float)($data['aigradeweight'] ?? 0);
            if ($weight < 0 || $weight > 100) {
                $errors['aigradeweight'] = new lang_string('aigradeweightrange', 'mod_peerreviewstudio');
            }
        }

        if (($data['workflowmode'] ?? 'scheduled') === 'scheduled') {
            // Scheduled mode derives the phases from the dates: without a
            // close date the review phase never starts, and without a review
            // due date feedback is never released to authors.
            if (empty($data['timeclose'])) {
                $errors['timeclose'] = new lang_string('scheduledrequiresclose', 'mod_peerreviewstudio');
            } else if (!empty($data['timeopen']) && (int)$data['timeclose'] <= (int)$data['timeopen']) {
                $errors['timeclose'] = new lang_string('timecloseafteropen', 'mod_peerreviewstudio');
            }
            if (empty($data['timereviewdue'])) {
                $errors['timereviewdue'] = new lang_string('scheduledrequiresreviewdue', 'mod_peerreviewstudio');
            } else if (!empty($data['timeclose']) && (int)$data['timereviewdue'] <= (int)$data['timeclose']) {
                $errors['timereviewdue'] = new lang_string('timereviewdueafterclose', 'mod_peerreviewstudio');
            }
        }

        return $errors + self::validate_rubric($data);
    }

    /**
     * Validate the rubric part of the settings.
     *
     * @param array $data Settings shaped like the activity form data.
     * @return lang_string[] Errors keyed by form field.
     */
    public static function validate_rubric(array $data): array {
        $errors = [];

        // A criterion with a label and no level at all is not part of the
        // extracted definition, so it is reported here instead of being
        // dropped without a word.
        for ($criterionslot = 1; $criterionslot <= self::MAX_CRITERIA; $criterionslot++) {
            if (trim((string)($data['rubriccriterionlabel_' . $criterionslot] ?? '')) === '') {
                continue;
            }
            $haslevel = false;
            for ($levelslot = 1; $levelslot <= self::MAX_LEVELS; $levelslot++) {
                if (trim((string)($data['rubriclevellabel_' . $criterionslot . '_' . $levelslot] ?? '')) !== '') {
                    $haslevel = true;
                }
            }
            if (!$haslevel) {
                $errors['rubriccriterionlabel_' . $criterionslot] =
                    new lang_string('rubriccriterionminlevels', 'mod_peerreviewstudio');
            }
        }

        $rubricdefinition = peerreviewstudio_extract_rubric_definition_from_form($data);
        if (!$rubricdefinition) {
            if (!$errors) {
                $errors['rubriccriterionlabel_1'] = new lang_string('rubricmusthavecriterion', 'mod_peerreviewstudio');
            }
            return $errors;
        }

        foreach ($rubricdefinition as $criterion) {
            $field = 'rubriccriterionlabel_' . $criterion['slot'];
            // The weight is stored with a minimum of 0.1: a smaller value is
            // rejected rather than raised without telling the teacher.
            $weightfield = 'rubriccriterionweight_' . $criterion['slot'];
            if (isset($data[$weightfield]) && (float)$data[$weightfield] < 0.1) {
                $errors[$weightfield] = new lang_string('rubriccriterionweightmin', 'mod_peerreviewstudio');
            }
            if (count($criterion['levels']) < 2) {
                $errors[$field] = new lang_string('rubriccriterionminlevels', 'mod_peerreviewstudio');
                continue;
            }
            $scores = array_column($criterion['levels'], 'score');
            if (min($scores) < 0 || max($scores) <= 0) {
                // A criterion nobody can score points on would never count.
                $errors[$field] = new lang_string('rubriccriterionneedsscore', 'mod_peerreviewstudio');
            }
        }

        // Once peer reviews store rubric answers, the rubric structure is
        // locked: labels and scores may change but criteria and levels
        // cannot be removed without orphaning existing feedback.
        if (!empty($data['instance']) && peerreviewstudio_activity_has_rubric_answers((int)$data['instance'])) {
            $current = peerreviewstudio_get_activity_rubric((int)$data['instance']);
            if (count($rubricdefinition) < count($current)) {
                $errors['rubriccriterionlabel_1'] = new lang_string('rubriclockedstructure', 'mod_peerreviewstudio');
            } else {
                foreach (array_values($current) as $index => $existingcriterion) {
                    if (count($rubricdefinition[$index]['levels']) < count($existingcriterion['levels'])) {
                        $errors['rubriccriterionlabel_' . $rubricdefinition[$index]['slot']] =
                            new lang_string('rubriclockedstructure', 'mod_peerreviewstudio');
                    }
                }
            }
        }

        return $errors;
    }
}
