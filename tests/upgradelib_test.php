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

use mod_peerreviewstudio\task\ai_fallback_review_task;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/peerreviewstudio/db/upgradelib.php');
require_once($CFG->dirroot . '/mod/peerreviewstudio/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversFunction('mod_peerreviewstudio_upgrade_show_reviewed_work_in_existing_activities')]
#[\PHPUnit\Framework\Attributes\CoversFunction('mod_peerreviewstudio_upgrade_ai_scale_fix_time')]
#[\PHPUnit\Framework\Attributes\CoversFunction('mod_peerreviewstudio_upgrade_keep_fallback_without_daily_retries')]
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_peerreviewstudio_upgrade')]
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_peerreviewstudio_install')]
/**
 * Tests for the upgrade helpers.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      ::mod_peerreviewstudio_upgrade_show_reviewed_work_in_existing_activities
 * @covers      ::mod_peerreviewstudio_upgrade_ai_scale_fix_time
 * @covers      ::mod_peerreviewstudio_upgrade_keep_fallback_without_daily_retries
 * @covers      ::xmldb_peerreviewstudio_upgrade
 * @covers      ::xmldb_peerreviewstudio_install
 */
final class upgradelib_test extends \advanced_testcase {
    public function test_the_upgrade_keeps_the_option_only_where_ai_review_was_on_and_the_site_decides(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_peerreviewstudio');
        $withai = $generator->create_instance(['course' => $course->id, 'aireviewenabled' => 1]);
        $withoutai = $generator->create_instance(['course' => $course->id]);
        // As the field is right after the upgrade step adds it.
        $DB->set_field('peerreviewstudio', 'aishowreviewedwork', 0);

        mod_peerreviewstudio_upgrade_show_reviewed_work_in_existing_activities();

        // Only the activity that already sent the reviewed work to the AI keeps the option.
        $this->assertSame(1, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $withai->id]));
        $this->assertSame(0, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $withoutai->id]));

        // Activities created from now on start with the option off.
        $columns = $DB->get_columns('peerreviewstudio');
        $this->assertSame('0', (string)$columns['aishowreviewedwork']->default_value);
        $new = $generator->create_instance(['course' => $course->id, 'aireviewenabled' => 1]);
        $this->assertSame(0, (int)$DB->get_field('peerreviewstudio', 'aishowreviewedwork', ['id' => $new->id]));

        // The option has no effect until the administrator allows it; the site setting is off by default.
        $this->assertEmpty(get_config('mod_peerreviewstudio', 'allowshowreviewedwork'));
        $activity = $DB->get_record('peerreviewstudio', ['id' => $withai->id]);
        $this->assertFalse(peerreviewstudio_ai_sees_reviewed_work($activity));
        set_config('allowshowreviewedwork', 1, 'mod_peerreviewstudio');
        $this->assertTrue(peerreviewstudio_ai_sees_reviewed_work($activity));
        $this->assertFalse(peerreviewstudio_ai_sees_reviewed_work($DB->get_record('peerreviewstudio', ['id' => $withoutai->id])));
    }

    /**
     * Write one line of the upgrade log of the plugin.
     *
     * @param int $version Version the plugin had.
     * @param int $targetversion Version it was going to.
     * @param int $time When.
     */
    protected function log_upgrade(int $version, int $targetversion, int $time): void {
        global $DB, $USER;

        $DB->insert_record('upgrade_log', (object)[
            'type' => 0,
            'plugin' => 'mod_peerreviewstudio',
            'version' => $version,
            'targetversion' => $targetversion,
            'info' => 'Plugin upgraded',
            'userid' => (int)$USER->id,
            'timemodified' => $time,
        ]);
    }

    public function test_a_site_older_than_the_scale_fix_starts_rejecting_now(): void {
        $this->resetAfterTest();
        $this->log_upgrade(2026121403, 2026121403, time() - 30 * DAYSECS);

        $this->assertEqualsWithDelta(time(), mod_peerreviewstudio_upgrade_ai_scale_fix_time(2026121403, 2026122800), 5);
    }

    public function test_a_site_that_already_ran_the_scale_fix_takes_the_day_it_reached_it(): void {
        global $DB;

        $this->resetAfterTest();
        $DB->delete_records('upgrade_log', ['plugin' => 'mod_peerreviewstudio']);
        $reached = time() - 3 * DAYSECS;
        $this->log_upgrade(2026121403, 2026121403, time() - 30 * DAYSECS);
        // The log is written with the new version once the upgrade is done.
        $this->log_upgrade(2026122800, 2026122800, $reached);
        $this->log_upgrade(2026122800, 2026122800, $reached + DAYSECS);
        // Another plugin does not count.
        $DB->insert_record('upgrade_log', (object)[
            'type' => 0,
            'plugin' => 'mod_forum',
            'version' => 2099010100,
            'targetversion' => 2099010100,
            'info' => 'Plugin upgraded',
            'userid' => 0,
            'timemodified' => time() - 20 * DAYSECS,
        ]);

        $this->assertSame($reached, mod_peerreviewstudio_upgrade_ai_scale_fix_time(2026122800, 2026122800));
    }

    public function test_without_a_usable_upgrade_log_the_scale_fix_starts_now(): void {
        global $DB;

        $this->resetAfterTest();
        $DB->delete_records('upgrade_log', ['plugin' => 'mod_peerreviewstudio']);

        $this->assertEqualsWithDelta(time(), mod_peerreviewstudio_upgrade_ai_scale_fix_time(2026122800, 2026122800), 5);
    }

    public function test_a_new_site_records_that_it_rejects_grades_outside_the_scale_from_the_start(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerreviewstudio/db/install.php');

        $this->resetAfterTest();
        // The test site was installed with this code.
        $this->assertGreaterThan(0, (int)get_config('mod_peerreviewstudio', 'aiscalefixtime'));

        unset_config('aiscalefixtime', 'mod_peerreviewstudio');
        $this->assertTrue(xmldb_peerreviewstudio_install());
        $this->assertEqualsWithDelta(time(), (int)get_config('mod_peerreviewstudio', 'aiscalefixtime'), 5);
    }

    public function test_the_new_site_settings_are_off_and_three_days_of_retries_by_default(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        $defaults = [];
        foreach (admin_get_root(true, true)->locate('modsettingpeerreviewstudio')->settings as $setting) {
            $defaults[$setting->name] = $setting->get_defaultsetting();
        }

        $this->assertSame(0, (int)$defaults['matchingcheck']);
        $this->assertSame(0, (int)$defaults['airesumeabandoned']);
        $this->assertSame(0, (int)$defaults['rubriccopy']);
        $this->assertSame(3, (int)$defaults['aifallbackdailyretries']);
        // What existed before keeps its name and its default.
        $this->assertSame(0, (int)$defaults['allowshowreviewedwork']);
    }

    public function test_a_new_site_starts_with_three_days_of_fallback_retries(): void {
        $this->resetAfterTest();

        // The test site was installed with this code: Moodle wrote the default of the setting.
        $this->assertSame('3', get_config('mod_peerreviewstudio', 'aifallbackdailyretries'));
        $this->assertSame(3, ai_fallback_review_task::daily_retries());
    }

    public function test_a_site_that_upgrades_from_1_1_1_keeps_the_fallback_without_daily_retries(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/peerreviewstudio/db/upgrade.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        // The site as 1.1.1 left it: the setting does not exist.
        unset_config('aifallbackdailyretries', 'mod_peerreviewstudio');
        set_config('version', 2026122800, 'mod_peerreviewstudio');

        $this->assertTrue(xmldb_peerreviewstudio_upgrade(2026122800));

        // The tutors are told as soon as the fallback gives up, as in 1.1.1.
        $this->assertSame('0', get_config('mod_peerreviewstudio', 'aifallbackdailyretries'));
        $this->assertSame(0, ai_fallback_review_task::daily_retries());
        $this->assertGreaterThanOrEqual(2026122901, (int)get_config('mod_peerreviewstudio', 'version'));

        // After the upgrade Moodle writes the default of every setting that has no value: this one has it.
        $page = admin_get_root(true, true)->locate('modsettingpeerreviewstudio');
        admin_apply_default_settings($page, false);
        $this->assertSame('0', get_config('mod_peerreviewstudio', 'aifallbackdailyretries'));
        $this->assertSame(0, ai_fallback_review_task::daily_retries());
        // The default the page offers is still the one of a new site.
        $defaults = [];
        foreach ($page->settings as $setting) {
            $defaults[$setting->name] = $setting->get_defaultsetting();
        }
        $this->assertSame(3, (int)$defaults['aifallbackdailyretries']);
    }

    public function test_the_upgrade_keeps_a_number_of_daily_retries_that_is_already_stored(): void {
        $this->resetAfterTest();

        foreach ([0, 3, 5] as $days) {
            set_config('aifallbackdailyretries', $days, 'mod_peerreviewstudio');
            $this->assertFalse(mod_peerreviewstudio_upgrade_keep_fallback_without_daily_retries());
            $this->assertSame((string)$days, get_config('mod_peerreviewstudio', 'aifallbackdailyretries'));
        }

        unset_config('aifallbackdailyretries', 'mod_peerreviewstudio');
        $this->assertTrue(mod_peerreviewstudio_upgrade_keep_fallback_without_daily_retries());
        $this->assertSame('0', get_config('mod_peerreviewstudio', 'aifallbackdailyretries'));
    }
}
