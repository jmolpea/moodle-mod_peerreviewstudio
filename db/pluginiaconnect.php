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

/**
 * What this plugin offers to AI assistants through Pluginia Connect (local_pluginiaconnect).
 *
 * Only data: Pluginia Connect reads this file when it is installed, checks every entry and
 * runs everything through its own permission chain and approval steps. Without Pluginia
 * Connect nothing reads it and nothing in classes/pluginiaconnect/ is ever loaded.
 *
 * The activity type lets the course-building connection create and edit Peer Review Studio
 * activities with the same rules as the activity form. It never reads or writes anything
 * configured at site level.
 *
 * @package     mod_peerreviewstudio
 * @copyright   2026 Julio Molpeceres
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$extension = [
    // Version of the extension point of Pluginia Connect this file follows.
    'contract' => 2,
    // Version of this plugin's own catalogue: it goes up whenever a definition changes.
    'catalog' => 2026121400,
    // No tools of its own.
    'tools' => [],
    'activity_types' => [
        'peerreviewstudio' => \mod_peerreviewstudio\pluginiaconnect\activity_type::class,
    ],
];
