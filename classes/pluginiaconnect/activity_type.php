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

namespace mod_peerreviewstudio\pluginiaconnect;

use local_pluginiaconnect\local\tool\tool_exception;
use mod_peerreviewstudio\local\instance_settings;

/**
 * Peer Review Studio as an activity type of the course-building connection of Pluginia Connect.
 *
 * Only loaded by Pluginia Connect (contract 2 of its extension point). The settings are
 * turned into the same data the activity form produces, checked with the same rules
 * ({@see instance_settings}) and saved by add_moduleinfo()/update_moduleinfo(), so the
 * activity ends up exactly as if a teacher had filled in the form. The rubric is part of
 * that data: peerreviewstudio_add_instance() and peerreviewstudio_update_instance() store
 * it and regrade when it changes, so nothing is left for after_save().
 *
 * The teacher's AI instructions of the activity are settings (empty means the plugin default;
 * an update that does not send them keeps the stored ones). Site-level settings, such as the
 * AI provider, stay out of reach.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_type extends \local_pluginiaconnect\extension\activity_type {
    /** @var int Longest text accepted for a rubric criterion or level name. */
    private const NAME_LENGTH = 255;

    /** @var int Longest text accepted for a rubric criterion description. */
    private const DESCRIPTION_LENGTH = 2000;

    /** @var array<string, string> Setting name => field of the activity form, for the plain settings. */
    private const FIELDS = [
        'submission_type' => 'submissiontype',
        'workflow_mode' => 'workflowmode',
        'manual_phase' => 'manualphase',
        'submissions_open' => 'timeopen',
        'submissions_close' => 'timeclose',
        'reviews_due' => 'timereviewdue',
        'reviews_per_learner' => 'reviewcountrequired',
        'reviews_per_submission' => 'reviewsreceivedtarget',
        'auto_assign_reviewers' => 'autoassignenabled',
        'reviewer_pool' => 'reviewpoolmode',
        'avoid_reciprocal_reviews' => 'avoidreciprocalreviews',
        'reminder_after_days' => 'reviewreminderdays',
        'reassign_after_days' => 'reviewreassigndays',
        'max_submission_grade' => 'grademaxsubmission',
        'max_review_grade' => 'grademaxreview',
        'grade_to_pass' => 'gradepass',
        'ai_second_review' => 'aireviewenabled',
        'ai_fallback_review' => 'aifallbackenabled',
        'ai_show_reviewed_work' => 'aishowreviewedwork',
        'ai_grade_weight' => 'aigradeweight',
        'ai_review_instructions' => 'aipromptsubmission',
        'ai_reviewer_instructions' => 'aipromptreviewer',
        'completion_submit' => 'completionsubmit',
        'completion_reviews' => 'completionreviews',
    ];

    /** @var string[] Settings that hold a date. */
    private const DATES = ['submissions_open', 'submissions_close', 'reviews_due'];

    /** @var string[] Settings that hold a yes or no. */
    private const BOOLEANS = ['auto_assign_reviewers', 'avoid_reciprocal_reviews', 'ai_second_review', 'ai_fallback_review',
        'ai_show_reviewed_work', 'completion_submit', 'completion_reviews'];

    /** @var string[] Settings that hold a whole number. */
    private const INTEGERS = ['reviews_per_learner', 'reviews_per_submission', 'reminder_after_days', 'reassign_after_days'];

    /** @var string[] Settings that hold a decimal number. */
    private const NUMBERS = ['max_submission_grade', 'max_review_grade', 'grade_to_pass', 'ai_grade_weight'];

    /** @var string[] Settings that hold the teacher's AI instructions (plain text, empty for the plugin default). */
    private const INSTRUCTIONS = ['ai_review_instructions', 'ai_reviewer_instructions'];

    /** @var int Longest text accepted for the AI instructions of an activity. */
    private const INSTRUCTIONS_LENGTH = 8000;

    /** @var array<string, string> Value of 'submission_type' => stored value. */
    private const SUBMISSION_TYPES = ['file' => 'file', 'online_text' => 'onlinetext', 'both' => 'both'];

    /** @var array<string, string> Value of 'reviewer_pool' => stored value. */
    private const POOLS = ['any' => 'any', 'same_group' => 'samegroup', 'different_group' => 'differentgroup'];

    /**
     * @var array<string, string[]> Form field => settings that must all be sent before validate() reports an error
     *      on it, when the settings are not complete (an update sends only what changes).
     */
    private const ERROR_INPUTS = [
        'reviewcountrequired' => ['reviews_per_learner'],
        'reviewsreceivedtarget' => ['reviews_per_submission'],
        'reviewreminderdays' => ['reminder_after_days'],
        'reviewreassigndays' => ['reassign_after_days', 'reminder_after_days'],
        'grademaxsubmission' => ['max_submission_grade'],
        'grademaxreview' => ['max_review_grade'],
        'gradepass' => ['grade_to_pass', 'max_submission_grade', 'max_review_grade'],
        'aireviewenabled' => ['ai_second_review'],
        'aigradeweight' => ['ai_second_review', 'ai_grade_weight'],
        'timeclose' => ['workflow_mode'],
        'timereviewdue' => ['workflow_mode'],
    ];

    /**
     * Module name.
     *
     * @return string
     */
    public static function modname(): string {
        return 'peerreviewstudio';
    }

    /**
     * Short English title shown to the assistant.
     *
     * @return string
     */
    public static function title(): string {
        return 'Peer Review Studio (anonymous peer assessment with a rubric)';
    }

    /**
     * English guidance for an instructional designer.
     *
     * @return string
     */
    public static function purpose(): string {
        return 'Each learner submits a piece of work (online text, files or both), then assesses a set number of '
            . 'anonymous peers\' submissions with a rubric of up to 5 criteria, and receives anonymous feedback and a grade '
            . 'that averages the peer scores (optionally blended with an AI second review) plus an optional grade for '
            . 'reviewing. Choose it over the workshop when you want reviewers matched, reminded and replaced '
            . 'automatically and a simple flow: phases by dates, switched by the teacher, or self-paced. Choose a forum '
            . 'instead for open, named discussion without a rubric or a peer grade.';
    }

    /**
     * JSON schema of the fields under 'settings'.
     *
     * @return array
     */
    public static function settings_schema(): array {
        $date = static fn(string $what): array => [
            'type' => 'string', 'format' => 'date-time', 'maxLength' => 40,
            'description' => "{$what} ISO 8601 date-time with a time zone, for example 2027-03-01T23:59:00+01:00. "
                . 'An empty string means no date.',
        ];
        $flag = static fn(string $what): array => ['type' => 'boolean', 'description' => $what];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'submission_type' => [
                    'type' => 'string', 'enum' => array_keys(self::SUBMISSION_TYPES),
                    'description' => 'How learners hand in their work: uploaded files, text typed online, or both. '
                        . 'Default file. The AI second review can only read online text, plain-text files and word '
                        . 'processor documents.',
                ],
                'workflow_mode' => [
                    'type' => 'string', 'enum' => ['scheduled', 'manual', 'open'],
                    'description' => 'scheduled: the phases follow the dates (submission until submissions_close, review '
                        . 'until reviews_due, then feedback and grades are released); submissions_close and reviews_due '
                        . 'are then required and must be sent together with it. manual: the teacher switches the phase '
                        . '(see manual_phase). open: no dates, submissions always accepted and each learner reviews and '
                        . 'gets feedback at their own pace (self-paced courses).',
                ],
                'manual_phase' => [
                    'type' => 'string', 'enum' => ['submission', 'allocation', 'review', 'feedback', 'closed'],
                    'description' => 'Only for workflow_mode manual: the phase that is active now. Default submission.',
                ],
                'submissions_open' => $date('Only for workflow_mode scheduled, optional: when learners can start '
                    . 'submitting, as an'),
                'submissions_close' => $date('Only for workflow_mode scheduled, required there: when submissions close '
                    . 'and reviewers are matched, as an'),
                'reviews_due' => $date('Only for workflow_mode scheduled, required there, after submissions_close: when '
                    . 'reviews are due and feedback and grades are released, as an'),
                'reviews_per_learner' => [
                    'type' => 'integer', 'minimum' => 1, 'maximum' => 20,
                    'description' => 'How many peer reviews each learner must complete. Default 2.',
                ],
                'reviews_per_submission' => [
                    'type' => 'integer', 'minimum' => 1, 'maximum' => 20,
                    'description' => 'How many peer reviews each submission should receive. Default 2.',
                ],
                'auto_assign_reviewers' => $flag('Whether reviewers are matched automatically. If false, a tutor '
                    . 'assigns every reviewer by hand. Default true.'),
                'reviewer_pool' => [
                    'type' => 'string', 'enum' => array_keys(self::POOLS),
                    'description' => 'Where reviewers come from: any learner, only the same course group, or only a '
                        . 'different course group. Default any.',
                ],
                'avoid_reciprocal_reviews' => $flag('Whether a learner is never matched to review someone who is '
                    . 'reviewing them. Only for large groups. Default false.'),
                'reminder_after_days' => [
                    'type' => 'integer', 'minimum' => 0, 'maximum' => 365,
                    'description' => 'Days after which an inactive reviewer is reminded once; 0 turns reminders off. '
                        . 'Default 2.',
                ],
                'reassign_after_days' => [
                    'type' => 'integer', 'minimum' => 0, 'maximum' => 365,
                    'description' => 'Days after which an unfinished review is withdrawn and given to another reviewer; '
                        . '0 turns it off. When both are on it must be greater than reminder_after_days. Default 4.',
                ],
                'max_submission_grade' => [
                    'type' => 'number', 'minimum' => 0, 'maximum' => 1000,
                    'description' => 'Maximum points for the work itself, from the peer rubric scores. Default 100.',
                ],
                'max_review_grade' => [
                    'type' => 'number', 'minimum' => 0, 'maximum' => 1000,
                    'description' => 'Maximum points for completing the required reviews; 0 means no reviewing grade. '
                        . 'The activity grade is the sum of both maxima. Default 0.',
                ],
                'grade_to_pass' => [
                    'type' => 'number', 'minimum' => 0, 'maximum' => 2000,
                    'description' => 'Grade to pass, at most max_submission_grade + max_review_grade. 0 means none.',
                ],
                'ai_second_review' => $flag('Whether the site AI also grades each submission and the quality of each '
                    . 'review, only for learners who accepted the site AI policy. Rejected when AI is not available in '
                    . 'the course. Default false.'),
                'ai_fallback_review' => $flag('With ai_second_review: whether a submission that gets no peer review at '
                    . 'all is graded by the AI instead. Default false.'),
                'ai_show_reviewed_work' => $flag('With ai_second_review: whether the AI also receives the reviewed '
                    . 'submission when it assesses the quality of a peer review, so it can judge whether the review '
                    . 'matches the work. The request is recorded under the reviewer\'s name, so a copy of the '
                    . 'author\'s work is then kept in the site AI request log outside the author\'s data export and '
                    . 'deletion requests. It only has effect while the site administrator allows it in the plugin '
                    . 'settings. Default false.'),
                'ai_grade_weight' => [
                    'type' => 'number', 'minimum' => 0, 'maximum' => 100,
                    'description' => 'With ai_second_review: weight in percent of the AI grade in the submission grade. '
                        . 'Default 30.',
                ],
                'ai_review_instructions' => [
                    'type' => 'string', 'maxLength' => self::INSTRUCTIONS_LENGTH,
                    'description' => 'With ai_second_review: the teacher\'s instructions the AI follows to grade each '
                        . 'submission against the rubric (plain text). The AI also receives the activity description, the '
                        . 'rubric and the submission. An empty string uses the plugin default.',
                ],
                'ai_reviewer_instructions' => [
                    'type' => 'string', 'maxLength' => self::INSTRUCTIONS_LENGTH,
                    'description' => 'With ai_second_review: the teacher\'s instructions the AI follows to assess the '
                        . 'quality of each peer review, which scales the reviewing grade (plain text). An empty string uses '
                        . 'the plugin default.',
                ],
                'completion_submit' => $flag('Completion condition (with automatic completion): the learner has '
                    . 'submitted work.'),
                'completion_reviews' => $flag('Completion condition (with automatic completion): the learner has '
                    . 'completed reviews_per_learner reviews.'),
                'rubric' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => instance_settings::MAX_CRITERIA,
                    'description' => 'The rubric reviewers score with, replacing the whole current rubric. Once reviews '
                        . 'exist, criteria and levels can be renamed and rescored but not removed.',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['criterion', 'levels'],
                        'properties' => [
                            'criterion' => [
                                'type' => 'string', 'minLength' => 1, 'maxLength' => self::NAME_LENGTH,
                                'description' => 'Name of the criterion.',
                            ],
                            'description' => [
                                'type' => 'string', 'maxLength' => self::DESCRIPTION_LENGTH,
                                'description' => 'What reviewers look at for this criterion (plain text).',
                            ],
                            'weight' => [
                                'type' => 'number', 'minimum' => 0.1, 'maximum' => 100,
                                'description' => 'Relative weight of the criterion. Default 1.',
                            ],
                            'levels' => [
                                'type' => 'array', 'minItems' => 2, 'maxItems' => instance_settings::MAX_LEVELS,
                                'description' => 'Performance levels, usually from lowest to highest.',
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'required' => ['label', 'score'],
                                    'properties' => [
                                        'label' => [
                                            'type' => 'string', 'minLength' => 1, 'maxLength' => self::NAME_LENGTH,
                                            'description' => 'What this level means.',
                                        ],
                                        'score' => [
                                            'type' => 'number', 'minimum' => 0, 'maximum' => 1000,
                                            'description' => 'Points of this level; at least one level must score '
                                                . 'above 0.',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Names of the required settings.
     *
     * @return string[]
     */
    public static function required_settings(): array {
        return ['workflow_mode', 'rubric'];
    }

    /**
     * Validation beyond the schema, with the rules of the activity form.
     *
     * When the required settings are present the settings are checked as a whole, over the
     * defaults of the form. Otherwise (an update sends only what changes) an error is only
     * reported when every setting it depends on was sent; to_moduleinfo() checks the complete
     * result against the stored activity before anything is saved.
     *
     * @param array $settings Settings sent.
     * @param \stdClass $course Course.
     * @return void
     * @throws tool_exception validation_error
     */
    public function validate(array $settings, \stdClass $course): void {
        self::load_library();
        $data = self::defaults();
        self::apply($settings, $data);

        $complete = !array_diff(self::required_settings(), array_keys($settings));
        $errors = [];
        foreach (instance_settings::validate($data, (int)$course->id) as $field => $error) {
            if (!$complete && !self::error_applies($field, $settings)) {
                continue;
            }
            $errors[$field] = $error;
        }
        self::throw_errors($errors);
    }

    /**
     * Writes the activity form fields into the module information.
     *
     * @param array $settings Settings sent.
     * @param \stdClass $moduleinfo Module information for add_moduleinfo()/update_moduleinfo().
     * @param \stdClass $course Course.
     * @param \cm_info|null $cm Existing module when updating.
     * @return void
     * @throws tool_exception validation_error when the resulting activity would break a rule of the form.
     */
    public function to_moduleinfo(array $settings, \stdClass $moduleinfo, \stdClass $course, ?\cm_info $cm): void {
        self::load_library();

        // Every field is written, the stored value when it is not sent: the module callbacks
        // normalise a missing field to its default, and a missing rubric to the default one.
        if ($cm) {
            $data = self::stored((int)$cm->instance);
            $data['instance'] = (int)$cm->instance;
        } else {
            $data = self::defaults();
        }
        self::apply($settings, $data);
        self::throw_errors(instance_settings::validate($data, (int)$course->id));

        unset($data['instance']);
        if (!array_key_exists('grade_to_pass', $settings)) {
            // Core keeps the pass grade of the grade item when it is not given.
            unset($data['gradepass']);
        }
        foreach ($data as $field => $value) {
            $moduleinfo->{$field} = $value;
        }
    }

    /**
     * Plain-text lines for the summary shown before confirming or approving.
     *
     * @param array $settings Settings sent.
     * @return string[]
     */
    public function describe(array $settings): array {
        $lines = [];
        if (isset($settings['submission_type'])) {
            $types = ['file' => 'uploaded files', 'online_text' => 'online text', 'both' => 'online text and files'];
            $lines[] = 'Learners submit: ' . ($types[$settings['submission_type']] ?? $settings['submission_type']) . '.';
        }
        if (isset($settings['workflow_mode'])) {
            $modes = [
                'scheduled' => 'phases follow the dates',
                'manual' => 'the teacher switches the phase',
                'open' => 'self-paced, always open',
            ];
            $lines[] = 'Workflow: ' . ($modes[$settings['workflow_mode']] ?? $settings['workflow_mode']) . '.';
        }
        if (isset($settings['manual_phase'])) {
            $lines[] = 'Current phase (manual workflow): ' . $settings['manual_phase'] . '.';
        }
        $dates = [
            'submissions_open' => 'Submissions open',
            'submissions_close' => 'Submissions close',
            'reviews_due' => 'Reviews due',
        ];
        foreach ($dates as $name => $label) {
            if (array_key_exists($name, $settings)) {
                $lines[] = $label . ': ' . self::shown_date(self::timestamp_or_zero($settings[$name])) . '.';
            }
        }
        if (isset($settings['reviews_per_learner'])) {
            $lines[] = 'Each learner reviews ' . (int)$settings['reviews_per_learner'] . ' peer submission(s).';
        }
        if (isset($settings['reviews_per_submission'])) {
            $lines[] = 'Each submission receives ' . (int)$settings['reviews_per_submission'] . ' review(s).';
        }
        if (isset($settings['auto_assign_reviewers'])) {
            $lines[] = $settings['auto_assign_reviewers'] ? 'Reviewers are matched automatically.'
                : 'A tutor assigns every reviewer by hand.';
        }
        if (isset($settings['reviewer_pool'])) {
            $pools = ['any' => 'any learner', 'same_group' => 'the same group', 'different_group' => 'a different group'];
            $lines[] = 'Reviewers come from ' . ($pools[$settings['reviewer_pool']] ?? $settings['reviewer_pool']) . '.';
        }
        if (isset($settings['avoid_reciprocal_reviews'])) {
            $lines[] = 'Reciprocal reviews: ' . ($settings['avoid_reciprocal_reviews'] ? 'avoided' : 'allowed') . '.';
        }
        $followups = [
            'reminder_after_days' => 'Reminder to inactive reviewers',
            'reassign_after_days' => 'Reassignment of unfinished reviews',
        ];
        foreach ($followups as $name => $label) {
            if (isset($settings[$name])) {
                $days = (int)$settings[$name];
                $lines[] = $label . ': ' . ($days ? "after {$days} day(s)" : 'off') . '.';
            }
        }
        $grades = [
            'max_submission_grade' => 'Maximum grade for the work',
            'max_review_grade' => 'Maximum grade for reviewing',
            'grade_to_pass' => 'Grade to pass',
        ];
        foreach ($grades as $name => $label) {
            if (isset($settings[$name])) {
                $lines[] = $label . ': ' . format_float((float)$settings[$name], 2, false, true) . '.';
            }
        }
        if (isset($settings['ai_second_review'])) {
            $lines[] = $settings['ai_second_review']
                ? 'AI second review: on. Learner work is sent to the site AI, only for learners who accepted the AI policy.'
                : 'AI second review: off.';
        }
        if (isset($settings['ai_fallback_review'])) {
            $lines[] = 'AI grades submissions that get no peer review: ' . ($settings['ai_fallback_review'] ? 'yes' : 'no')
                . '.';
        }
        // Whether the AI will see the reviewed work: the activity option and the site setting must both allow it.
        $siteallows = !empty(get_config('mod_peerreviewstudio', 'allowshowreviewedwork'));
        if (isset($settings['ai_show_reviewed_work'])) {
            if (!$settings['ai_show_reviewed_work']) {
                $lines[] = 'The AI assesses each review without seeing the reviewed work.';
            } else if ($siteallows) {
                $lines[] = 'The AI WILL SEE THE REVIEWED WORK when it assesses a review: a copy of the author\'s work '
                    . 'is logged under the reviewer\'s name, outside the author\'s data requests.';
            } else {
                $lines[] = 'Show the reviewed work to the AI: on, but the site does not allow it, so the AI assesses '
                    . 'each review without seeing the reviewed work.';
            }
        } else if (!empty($settings['ai_second_review'])) {
            $lines[] = $siteallows
                ? 'If this activity already has ai_show_reviewed_work on, the AI WILL SEE THE REVIEWED WORK when it '
                    . 'assesses a review (a copy is logged under the reviewer\'s name); send ai_show_reviewed_work '
                    . 'false to prevent it. New activities have it off.'
                : 'The AI assesses each review without seeing the reviewed work (the site does not allow it).';
        }
        if (isset($settings['ai_grade_weight'])) {
            $lines[] = 'Weight of the AI grade: ' . format_float((float)$settings['ai_grade_weight'], 2, false, true) . '%.';
        }
        $instructions = [
            'ai_review_instructions' => 'AI instructions to grade submissions',
            'ai_reviewer_instructions' => 'AI instructions to assess reviews',
        ];
        foreach ($instructions as $name => $label) {
            if (isset($settings[$name])) {
                // Only the length: the text itself is not shown in the summary.
                $length = \core_text::strlen(trim((string)$settings[$name]));
                $lines[] = $label . ': ' . ($length ? "custom text of {$length} characters" : 'plugin default') . '.';
            }
        }
        if (isset($settings['completion_submit'])) {
            $lines[] = 'Completion requires submitting work: ' . ($settings['completion_submit'] ? 'yes' : 'no') . '.';
        }
        if (isset($settings['completion_reviews'])) {
            $lines[] = 'Completion requires the required reviews: ' . ($settings['completion_reviews'] ? 'yes' : 'no') . '.';
        }
        if (isset($settings['rubric']) && is_array($settings['rubric'])) {
            $criteria = [];
            foreach ($settings['rubric'] as $criterion) {
                $name = \core_text::substr(self::plain((string)($criterion['criterion'] ?? ''), false), 0, 60);
                $criteria[] = $name . ' (' . count($criterion['levels'] ?? []) . ' levels)';
            }
            $lines[] = 'Rubric with ' . count($criteria) . ' criteria: ' . implode('; ', $criteria) . '.';
        }
        return $lines;
    }

    /**
     * Current values of the settings, with the keys of the schema.
     *
     * @param \cm_info $cm Course module.
     * @return array
     */
    public function current(\cm_info $cm): array {
        global $CFG, $DB;
        self::load_library();
        require_once($CFG->libdir . '/gradelib.php');

        $record = $DB->get_record('peerreviewstudio', ['id' => $cm->instance], '*', MUST_EXIST);
        $values = [
            'submission_type' => (string)(array_search($record->submissiontype, self::SUBMISSION_TYPES, true) ?: 'file'),
            'workflow_mode' => (string)$record->workflowmode,
            'manual_phase' => (string)$record->manualphase,
            'submissions_open' => self::iso((int)$record->timeopen),
            'submissions_close' => self::iso((int)$record->timeclose),
            'reviews_due' => self::iso((int)$record->timereviewdue),
            'reviews_per_learner' => (int)$record->reviewcountrequired,
            'reviews_per_submission' => (int)$record->reviewsreceivedtarget,
            'auto_assign_reviewers' => !empty($record->autoassignenabled),
            'reviewer_pool' => (string)(array_search($record->reviewpoolmode, self::POOLS, true) ?: 'any'),
            'avoid_reciprocal_reviews' => !empty($record->avoidreciprocalreviews),
            'reminder_after_days' => (int)$record->reviewreminderdays,
            'reassign_after_days' => (int)$record->reviewreassigndays,
            'max_submission_grade' => (float)$record->grademaxsubmission,
            'max_review_grade' => (float)$record->grademaxreview,
            'grade_to_pass' => self::stored_pass_grade($record),
            'ai_second_review' => !empty($record->aireviewenabled),
            'ai_fallback_review' => !empty($record->aifallbackenabled),
            'ai_show_reviewed_work' => !empty($record->aishowreviewedwork),
            'ai_grade_weight' => (float)$record->aigradeweight,
            // Empty means the plugin default.
            'ai_review_instructions' => (string)($record->aipromptsubmission ?? ''),
            'ai_reviewer_instructions' => (string)($record->aipromptreviewer ?? ''),
            'completion_submit' => !empty($record->completionsubmit),
            'completion_reviews' => !empty($record->completionreviews),
            'rubric' => [],
        ];
        foreach (peerreviewstudio_get_activity_rubric((int)$record->id) as $criterion) {
            $levels = [];
            foreach ($criterion['levels'] as $level) {
                $levels[] = ['label' => (string)$level['label'], 'score' => (float)$level['score']];
            }
            $values['rubric'][] = [
                'criterion' => (string)$criterion['label'],
                'description' => (string)$criterion['description'],
                'weight' => (float)$criterion['weight'],
                'levels' => $levels,
            ];
        }
        return $values;
    }

    /**
     * Whether the activity holds data of users: submissions, reviews or grades.
     *
     * @param \cm_info $cm Course module.
     * @return bool
     */
    public function has_user_data(\cm_info $cm): bool {
        global $DB;

        $params = ['peerreviewstudioid' => $cm->instance];
        if (
            $DB->record_exists('peerreviewstudio_submissions', $params)
            || $DB->record_exists('peerreviewstudio_assignments', $params)
        ) {
            // Every review belongs to an assignment, so reviews are covered too.
            return true;
        }

        $sql = "SELECT 1
                  FROM {grade_items} gi
                  JOIN {grade_grades} gg ON gg.itemid = gi.id
                 WHERE gi.itemtype = 'mod' AND gi.itemmodule = :modname AND gi.iteminstance = :instance
                       AND gi.courseid = :courseid AND (gg.finalgrade IS NOT NULL OR gg.rawgrade IS NOT NULL)";
        return $DB->record_exists_sql($sql, [
            'modname' => 'peerreviewstudio',
            'instance' => $cm->instance,
            'courseid' => $cm->course,
        ]);
    }

    /**
     * Loads the module library.
     *
     * @return void
     */
    private static function load_library(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');
    }

    /**
     * Form data of a new activity, with the defaults of the activity form.
     *
     * @return array
     */
    private static function defaults(): array {
        return [
            'submissiontype' => 'file',
            'workflowmode' => 'scheduled',
            'manualphase' => 'submission',
            'timeopen' => 0,
            'timeclose' => 0,
            'timereviewdue' => 0,
            'reviewcountrequired' => 2,
            'reviewsreceivedtarget' => 2,
            'autoassignenabled' => 1,
            'reviewpoolmode' => 'any',
            'avoidreciprocalreviews' => 0,
            'reviewreminderdays' => 2,
            'reviewreassigndays' => 4,
            'grademaxsubmission' => 100.0,
            'grademaxreview' => 0.0,
            'aireviewenabled' => 0,
            'aifallbackenabled' => 0,
            // Off for new activities: see the help of the activity form.
            'aishowreviewedwork' => 0,
            'aigradeweight' => 30.0,
            // Empty: the activity follows the plugin's default AI instructions.
            'aipromptsubmission' => '',
            'aipromptreviewer' => '',
            'completionsubmit' => 0,
            'completionreviews' => 0,
        ] + self::rubric_fields(peerreviewstudio_default_rubric_definition());
    }

    /**
     * Form data of an existing activity, as stored.
     *
     * @param int $instanceid Activity id.
     * @return array
     */
    private static function stored(int $instanceid): array {
        global $DB;

        $record = $DB->get_record('peerreviewstudio', ['id' => $instanceid], '*', MUST_EXIST);
        $data = [];
        foreach (array_keys(self::defaults()) as $field) {
            if (property_exists($record, $field)) {
                $data[$field] = $record->{$field};
            }
        }
        foreach (['grademaxsubmission', 'grademaxreview', 'aigradeweight'] as $field) {
            $data[$field] = (float)$data[$field];
        }
        // The stored AI instructions are kept as they are.
        $data['aipromptsubmission'] = (string)($record->aipromptsubmission ?? '');
        $data['aipromptreviewer'] = (string)($record->aipromptreviewer ?? '');
        $data['gradepass'] = self::stored_pass_grade($record);

        return self::rubric_fields(peerreviewstudio_get_activity_rubric($instanceid)) + $data;
    }

    /**
     * Pass grade of the grade item of an activity.
     *
     * @param \stdClass $record Activity record.
     * @return float 0 when there is none.
     */
    private static function stored_pass_grade(\stdClass $record): float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $item = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'peerreviewstudio',
            'iteminstance' => (int)$record->id,
            'itemnumber' => 0,
            'courseid' => (int)$record->course,
        ]);
        return $item ? (float)$item->gradepass : 0.0;
    }

    /**
     * Rubric fields of the activity form for a rubric definition, every slot included.
     *
     * @param array $definition Criteria with label, description, weight and levels (label, score).
     * @return array
     */
    private static function rubric_fields(array $definition): array {
        $fields = [];
        for ($criterionslot = 1; $criterionslot <= instance_settings::MAX_CRITERIA; $criterionslot++) {
            $fields['rubriccriterionlabel_' . $criterionslot] = '';
            $fields['rubriccriteriondescription_' . $criterionslot] = '';
            $fields['rubriccriterionweight_' . $criterionslot] = 1;
            for ($levelslot = 1; $levelslot <= instance_settings::MAX_LEVELS; $levelslot++) {
                $fields['rubriclevellabel_' . $criterionslot . '_' . $levelslot] = '';
                $fields['rubriclevelscore_' . $criterionslot . '_' . $levelslot] = $levelslot;
            }
        }
        $definition = array_slice(array_values($definition), 0, instance_settings::MAX_CRITERIA);
        foreach ($definition as $index => $criterion) {
            $criterion['levels'] = array_slice(array_values($criterion['levels'] ?? []), 0, instance_settings::MAX_LEVELS);
            $definition[$index] = $criterion;
        }
        return peerreviewstudio_rubric_definition_to_form_defaults($definition) + $fields;
    }

    /**
     * Writes the settings sent over form data.
     *
     * @param array $settings Settings sent.
     * @param array $data Form data, changed in place.
     * @return void
     * @throws tool_exception validation_error for a date that cannot be read.
     */
    private static function apply(array $settings, array &$data): void {
        foreach (self::FIELDS as $name => $field) {
            if (!array_key_exists($name, $settings)) {
                continue;
            }
            $value = $settings[$name];
            if (in_array($name, self::DATES, true)) {
                $data[$field] = self::timestamp((string)$value, $name);
            } else if (in_array($name, self::BOOLEANS, true)) {
                $data[$field] = $value ? 1 : 0;
            } else if (in_array($name, self::INTEGERS, true)) {
                $data[$field] = (int)$value;
            } else if (in_array($name, self::NUMBERS, true)) {
                $data[$field] = (float)$value;
            } else if (in_array($name, self::INSTRUCTIONS, true)) {
                // The module callbacks store a text equal to the plugin default as empty.
                $data[$field] = \core_text::substr(self::plain((string)$value, true), 0, self::INSTRUCTIONS_LENGTH);
            } else if ($name === 'submission_type') {
                $data[$field] = self::SUBMISSION_TYPES[$value] ?? 'file';
            } else if ($name === 'reviewer_pool') {
                $data[$field] = self::POOLS[$value] ?? 'any';
            } else {
                $data[$field] = (string)$value;
            }
        }

        if (array_key_exists('rubric', $settings)) {
            $definition = [];
            foreach ((array)$settings['rubric'] as $criterion) {
                $levels = [];
                foreach ((array)($criterion['levels'] ?? []) as $level) {
                    $levels[] = [
                        'label' => self::plain((string)($level['label'] ?? ''), false),
                        'score' => (float)($level['score'] ?? 0),
                    ];
                }
                $definition[] = [
                    'label' => self::plain((string)($criterion['criterion'] ?? ''), false),
                    'description' => self::plain((string)($criterion['description'] ?? ''), true),
                    'weight' => (float)($criterion['weight'] ?? 1),
                    'levels' => $levels,
                ];
            }
            $data = self::rubric_fields($definition) + $data;
        }
    }

    /**
     * Whether validate() reports an error on a form field for settings that may be partial.
     *
     * @param string $field Form field.
     * @param array $settings Settings sent.
     * @return bool
     */
    private static function error_applies(string $field, array $settings): bool {
        if (str_starts_with($field, 'rubric')) {
            return array_key_exists('rubric', $settings);
        }
        $inputs = self::ERROR_INPUTS[$field] ?? null;
        if ($inputs === null) {
            return true;
        }
        return !array_diff($inputs, array_keys($settings));
    }

    /**
     * Throws the validation errors, if any, in English and named by setting.
     *
     * @param \lang_string[] $errors Errors keyed by form field.
     * @return void
     * @throws tool_exception validation_error
     */
    private static function throw_errors(array $errors): void {
        if (!$errors) {
            return;
        }
        $messages = [];
        foreach ($errors as $field => $error) {
            $messages[] = self::setting_path($field) . ': ' . $error->out('en');
        }
        throw new tool_exception('validation_error', implode(' ', $messages));
    }

    /**
     * Name of the setting behind a form field, for error messages.
     *
     * @param string $field Form field.
     * @return string
     */
    private static function setting_path(string $field): string {
        if (preg_match('/^rubric(criterionlabel|criterionweight|criteriondescription)_(\d+)$/', $field, $matches)) {
            $suffix = ['criterionlabel' => '', 'criterionweight' => '.weight', 'criteriondescription' => '.description'];
            return 'rubric[' . ((int)$matches[2] - 1) . ']' . $suffix[$matches[1]];
        }
        if (preg_match('/^rubriclevel(label|score)_(\d+)_(\d+)$/', $field, $matches)) {
            return 'rubric[' . ((int)$matches[2] - 1) . '].levels[' . ((int)$matches[3] - 1) . ']';
        }
        $name = array_search($field, self::FIELDS, true);
        return $name === false ? 'settings' : (string)$name;
    }

    /**
     * Timestamp of a date setting.
     *
     * @param string $value Value sent: an ISO 8601 date-time with a time zone, or empty for no date.
     * @param string $name Setting name, for the error message.
     * @return int 0 for no date.
     * @throws tool_exception validation_error when the value is not such a date.
     */
    private static function timestamp(string $value, string $name): int {
        if (trim($value) === '') {
            return 0;
        }
        $pattern = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';
        $date = preg_match($pattern, $value) ? date_create_immutable($value) : false;
        $problems = \DateTimeImmutable::getLastErrors();
        if (!$date || ($problems && ($problems['warning_count'] || $problems['error_count']))) {
            throw new tool_exception(
                'validation_error',
                "{$name}: must be an ISO 8601 date-time with a time zone, for example 2027-03-01T23:59:00+01:00, or empty."
            );
        }
        $timestamp = $date->getTimestamp();
        if ($timestamp < 946684800 || $timestamp > 4102444800) {
            throw new tool_exception('validation_error', "{$name}: the date is outside the accepted range.");
        }
        return $timestamp;
    }

    /**
     * Timestamp of a date setting for a summary, 0 when it cannot be read.
     *
     * @param mixed $value Value sent.
     * @return int
     */
    private static function timestamp_or_zero($value): int {
        try {
            return self::timestamp((string)$value, 'date');
        } catch (tool_exception $e) {
            return 0;
        }
    }

    /**
     * ISO 8601 date-time in UTC, or an empty string for no date.
     *
     * @param int $timestamp Timestamp.
     * @return string
     */
    private static function iso(int $timestamp): string {
        return $timestamp ? gmdate('Y-m-d\TH:i:s\Z', $timestamp) : '';
    }

    /**
     * Date shown in summaries, in the time zone of the current user.
     *
     * @param int $timestamp Timestamp; 0 means not set.
     * @return string
     */
    private static function shown_date(int $timestamp): string {
        return $timestamp ? userdate($timestamp, get_string('strftimedatetimeshort', 'langconfig')) : 'none';
    }

    /**
     * Plain text written by the caller, as the activity form would store it.
     *
     * @param string $text Text sent.
     * @param bool $multiline Whether line breaks are kept.
     * @return string
     */
    private static function plain(string $text, bool $multiline): string {
        $text = clean_param($text, PARAM_TEXT);
        $text = preg_replace($multiline ? '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', ' ', $text) ?? '';
        return trim($text);
    }
}
