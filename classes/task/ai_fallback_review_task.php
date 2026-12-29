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
use mod_peerreviewstudio\local\ai\submission_reader;

/**
 * Ad-hoc task that grades one submission with the AI when no peer review
 * could be obtained for it.
 *
 * This is the automatic last-resort remedy of the review follow-up cycle:
 * the AI grade stands in fully for the missing peer average and the AI
 * feedback is released to the author, so a learner abandoned by their
 * reviewers still receives a grade and feedback without tutor action. When
 * the AI cannot do it (unreadable work, or the provider keeps failing) the
 * tutors are told instead.
 *
 * When it is the provider that keeps failing, the tutors are not told at
 * once: the task queues itself again for the next day, as many days as the
 * site setting says, and only the last failed day reaches the tutors. The
 * setting starts at 3 days on a new site and at 0 on a site that upgrades,
 * where the tutors are told as soon as the first day gives up.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_fallback_review_task extends ai_review_task {
    /**
     * Days the fallback tries again by itself on a new site: the default of
     * the site setting, and what applies until that setting is saved. A site
     * that upgrades to 1.2.0 has 0 stored by its upgrade step instead.
     */
    const DEFAULT_DAILY_RETRIES = 3;

    /** Highest number of daily retries the site setting accepts. */
    const MAX_DAILY_RETRIES = 7;

    /**
     * How many days the fallback tries again by itself before the tutors are told.
     *
     * @return int From 0 (the tutors are told as soon as the first day gives up) to MAX_DAILY_RETRIES.
     */
    public static function daily_retries(): int {
        $configured = get_config('mod_peerreviewstudio', 'aifallbackdailyretries');
        $days = $configured === false ? self::DEFAULT_DAILY_RETRIES : (int)$configured;
        return min(self::MAX_DAILY_RETRIES, max(0, $days));
    }

    /**
     * Queue the same fallback review for tomorrow, if there are daily retries left.
     *
     * The new task starts its own round of short retries, so each day is a
     * full attempt. It carries the time of the escalation it belongs to: if
     * the submission is matched again and escalated again meanwhile, that
     * escalation has its own task and this one stops.
     *
     * @param \stdClass $submission Submission record, still escalated and ungraded.
     * @param int $attempt Daily retries already used (0 on the day of the escalation).
     * @return bool Whether a retry was queued; false means the tutors must be told now.
     */
    protected function queue_daily_retry(\stdClass $submission, int $attempt): bool {
        if ($attempt >= self::daily_retries()) {
            return false;
        }
        $task = new self();
        $task->set_custom_data([
            'submissionid' => (int)$submission->id,
            'dailyattempt' => $attempt + 1,
            'escalated' => (int)$submission->timeescalated,
        ]);
        $task->set_next_run_time(time() + DAYSECS);
        \core\task\manager::queue_adhoc_task($task);
        mtrace('The AI fallback review of submission ' . $submission->id . ' will be tried again tomorrow (daily retry '
            . ($attempt + 1) . ' of ' . self::daily_retries() . ').');
        return true;
    }

    /**
     * Grade the submission in custom data and close its review cycle.
     *
     * @return void
     */
    public function execute(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        $data = $this->get_custom_data();
        $submission = $DB->get_record('peerreviewstudio_submissions', ['id' => (int)($data->submissionid ?? 0)]);
        // A submission that was requeued by a tutor is back in the normal cycle.
        if (!$submission || (int)$submission->userid <= 0 || (int)$submission->timeescalated === 0) {
            return;
        }
        // A task belongs to one escalation; a later one has its own task.
        if (isset($data->escalated) && (int)$data->escalated !== (int)$submission->timeescalated) {
            return;
        }
        // A teacher who set the grade meanwhile has settled the submission:
        // nothing is sent to the AI and the learner is not told again.
        if ($submission->teachergradeoverride !== null) {
            return;
        }
        $dailyattempt = max(0, (int)($data->dailyattempt ?? 0));
        $activity = $DB->get_record('peerreviewstudio', ['id' => $submission->peerreviewstudioid]);
        if (!$activity) {
            return;
        }

        // A real peer review may have arrived between escalation and this
        // run; if so the normal peer-average path applies and the fallback
        // is no longer needed.
        if (\peerreviewstudio_count_received_reviews((int)$submission->id) > 0) {
            return;
        }

        $client = client::instance();
        if (empty($activity->aifallbackenabled) || !$client->is_enabled_for($activity)) {
            // The fallback was usable when the submission was escalated, or
            // this task would not exist. Later it may not be (provider
            // removed, AI turned off in the course, option unticked), and the
            // submission is not escalated twice: the task that finds it so,
            // on the first day or on a daily retry, tells the tutors, or
            // nobody would ever hear about the ungraded work. It queues
            // nothing more, so they are told once.
            if ($submission->aigrade === null) {
                mtrace('The AI fallback is no longer available for submission ' . $submission->id
                    . '; tutors are notified instead.');
                \peerreviewstudio_notify_tutors_of_unresolved($activity, [$submission]);
            }
            return;
        }

        if ($submission->aigrade === null) {
            $context = \peerreviewstudio_get_activity_context((int)$activity->id);
            $authorid = (int)$submission->userid;
            if (!$client->has_accepted_policy($authorid)) {
                mtrace('The author of submission ' . $submission->id
                    . ' has not accepted the AI policy; tutors are notified instead.');
                \peerreviewstudio_notify_tutors_of_unresolved($activity, [$submission]);
                return;
            }
            $work = submission_reader::read($context, $submission);
            if (!$work['readable']) {
                mtrace('Submission ' . $submission->id . ' has content the AI cannot read; tutors are notified instead.');
                \peerreviewstudio_notify_tutors_of_unresolved($activity, [$submission]);
                return;
            }

            $result = $this->evaluate_submission(
                $activity,
                $context,
                $this->describe_activity($context, $activity),
                $work['text'],
                $authorid
            );
            // The answer took a while. If the author was removed meanwhile
            // (data deletion request, course reset, activity deleted) there
            // is nobody left to grade or to tell the tutors about.
            $current = $DB->get_record('peerreviewstudio_submissions', ['id' => $submission->id]);
            if (!$current || (int)$current->userid !== $authorid) {
                mtrace('Submission ' . $submission->id . ' no longer belongs to its author; the AI answer was discarded.');
                return;
            }
            // Or a teacher set the grade while the AI was reading: that grade
            // stands, and the AI answer is not stored, released or retried.
            if ($current->teachergradeoverride !== null) {
                mtrace('A teacher graded submission ' . $submission->id . ' meanwhile; the AI answer was discarded.');
                return;
            }
            if ($result === null) {
                // This covers an answer that is not a valid grade (for example
                // one outside the 0-100 scale): it is asked again later, and
                // never turned into a grade.
                if ($this->should_retry($client->last_error(), $client->is_rate_limited())) {
                    throw new \moodle_exception('aifallbackfailed', 'mod_peerreviewstudio', '', $client->last_error());
                }
                // The provider keeps failing: the submission stays ungraded
                // and visible as an incident. It is tried again tomorrow, and
                // the tutors are told once the daily retries are used up.
                if (!$this->queue_daily_retry($current, $dailyattempt)) {
                    \peerreviewstudio_notify_tutors_of_unresolved($activity, [$current]);
                }
                return;
            }

            if (!$this->store_submission_result($submission, $result, time())) {
                $current = $DB->get_record('peerreviewstudio_submissions', ['id' => $submission->id]);
                if ($current && (int)$current->userid === $authorid && $current->aigrade === null) {
                    // The author replaced the work while the AI was reading
                    // the previous version: grade the new one on the next run.
                    throw new \moodle_exception(
                        'aifallbackfailed',
                        'mod_peerreviewstudio',
                        '',
                        get_string('aierror_stale', 'mod_peerreviewstudio')
                    );
                }
                if (!$current || (int)$current->userid !== $authorid) {
                    mtrace('Submission ' . $submission->id . ' no longer belongs to its author; the AI answer was discarded.');
                    return;
                }
            } else {
                $this->trigger_submission_graded($context, $submission, true);
            }
        }

        // The AI review stands in for the missing peer reviews: the
        // submission is closed (which also releases feedback in open mode)
        // and no longer waits for a reviewer.
        \peerreviewstudio_close_queue_entries((int)$submission->id);
        \peerreviewstudio_update_submission_status($activity, (int)$submission->id);
        \peerreviewstudio_refresh_submission_grade($activity, (int)$submission->id);
        \peerreviewstudio_notify_grade_released($activity, (int)$submission->id);
    }
}
