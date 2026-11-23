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
 * Behat page for the unanswered discussions report.
 *
 * @package    forumreport_unanswered
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.
require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

/**
 * Lets features open the report with: I am on the "Forum name" "forumreport_unanswered > Report" page.
 */
class behat_forumreport_unanswered extends behat_base {
    /**
     * The report page of the forum with that name.
     *
     * @param string $type only "Report"
     * @param string $identifier forum name
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        if (strtolower($type) !== 'report') {
            throw new Exception("Unknown page type '$type' for forumreport_unanswered");
        }
        $forum = $DB->get_record('forum', ['name' => $identifier], 'id, course', MUST_EXIST);
        return new moodle_url('/mod/forum/report/unanswered/index.php', ['courseid' => $forum->course, 'forumid' => $forum->id]);
    }
}
