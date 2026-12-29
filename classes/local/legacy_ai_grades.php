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
 * AI grades stored before version 1.1.1 that sit at either end of the scale.
 *
 * Until 1.1.1 an AI answer outside the 0 to 100 scale was moved to its
 * nearest end: 140 was stored as 100 and -5 as 0. The plugin never kept the
 * answer itself, so nobody can tell which of the old 100s and 0s were
 * really given by the AI. This class only lists them for the teacher to
 * look at. It changes no grade.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legacy_ai_grades {
    /** Rows shown at most; the total is always reported. */
    const MAX_ROWS = 100;

    /** First version that rejects an AI grade outside the scale. */
    const FIXED_IN_VERSION = 2026122800;

    /**
     * When this site started rejecting AI grades outside the scale.
     *
     * It is written once, when the plugin is installed or upgraded. A site
     * where it was never written lists nothing.
     *
     * @return int Unix time, or 0 when unknown.
     */
    public static function fixed_since(): int {
        return max(0, (int)get_config('mod_peerreviewstudio', 'aiscalefixtime'));
    }

    /**
     * The part of the query shared by the count and the list.
     *
     * @param int $activityid Activity id.
     * @param int|null $groupid Group to restrict to; 0 for everybody, null for nobody.
     * @return array [where clause, params]
     */
    protected static function where(int $activityid, ?int $groupid): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

        ['where' => $where, 'params' => $params] = \peerreviewstudio_tutor_rows_where($activityid, '', '', $groupid);
        $where .= ' AND s.userid > 0
                    AND s.aigrade IS NOT NULL
                    AND (s.aigrade >= 100 OR s.aigrade <= 0)
                    AND s.aitimegraded > 0
                    AND s.aitimegraded < :fixedsince';
        $params['fixedsince'] = self::fixed_since();

        return [$where, $params];
    }

    /**
     * How many submissions of the activity have such a grade.
     *
     * @param int $activityid Activity id.
     * @param int|null $groupid Group to restrict to; 0 for everybody, null for nobody.
     * @return int
     */
    public static function count(int $activityid, ?int $groupid = 0): int {
        global $DB;

        if (self::fixed_since() === 0) {
            return 0;
        }
        [$where, $params] = self::where($activityid, $groupid);

        return (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {peerreviewstudio_submissions} s
               JOIN {user} u ON u.id = s.userid
              WHERE {$where}",
            $params
        );
    }

    /**
     * The submissions of the activity with such a grade, oldest AI grade first.
     *
     * @param int $activityid Activity id.
     * @param int|null $groupid Group to restrict to; 0 for everybody, null for nobody.
     * @return \stdClass[] Rows with id, userid, name fields, aigrade, aitimegraded, finalgrade and teachergradeoverride.
     */
    public static function rows(int $activityid, ?int $groupid = 0): array {
        global $DB;

        if (self::fixed_since() === 0) {
            return [];
        }
        [$where, $params] = self::where($activityid, $groupid);
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;

        return array_values($DB->get_records_sql(
            "SELECT s.id, s.userid, s.aigrade, s.aitimegraded, s.finalgrade, s.teachergradeoverride, {$namefields}
               FROM {peerreviewstudio_submissions} s
               JOIN {user} u ON u.id = s.userid
              WHERE {$where}
           ORDER BY s.aitimegraded ASC, s.id ASC",
            $params,
            0,
            self::MAX_ROWS
        ));
    }
}
