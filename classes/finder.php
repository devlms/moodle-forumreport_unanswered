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

namespace forumreport_unanswered;

use cm_info;

/**
 * Finds students' discussions still waiting for an answer.
 *
 * @package    forumreport_unanswered
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class finder {
    /** @var string no reply from anyone who can see this report (teachers) */
    public const NO_TEACHER_REPLY = 'noteacher';

    /** @var string no reply at all */
    public const NO_REPLY = 'noreply';

    /**
     * Discussions started by students that are open and unanswered, oldest first.
     *
     * Teachers are the users who can view this report in the forum. Deleted replies do not count. Locked discussions,
     * discussions not shown yet, and discussions teachers started are left out. In separate groups, a user who cannot
     * access all groups sees their groups' discussions and those for all participants.
     *
     * @param cm_info $cm the forum
     * @param string $mode NO_TEACHER_REPLY or NO_REPLY
     * @param int $now
     * @return \stdClass[] id, name, userid, groupid, created, replies, lastreply
     */
    public static function find(cm_info $cm, string $mode, int $now): array {
        global $DB;

        $staff = array_keys(get_users_by_capability($cm->context, 'forumreport/unanswered:view', 'u.id'));
        [$staffsql, $staffparams] = $DB->get_in_or_equal($staff ?: [0], SQL_PARAMS_NAMED, 'staff', false);
        $params = $staffparams + ['forum' => $cm->instance, 'now1' => $now, 'now2' => $now, 'now3' => $now];

        $answered = 'SELECT 1 FROM {forum_posts} a WHERE a.discussion = d.id AND a.id <> d.firstpost AND a.deleted = 0';
        if ($mode === self::NO_TEACHER_REPLY) {
            [$insql, $inparams] = $DB->get_in_or_equal($staff ?: [0], SQL_PARAMS_NAMED, 'answerer');
            $answered .= " AND a.userid $insql";
            $params += $inparams;
        }

        $groupsql = '';
        if (
            groups_get_activity_groupmode($cm) == SEPARATEGROUPS
                && !has_capability('moodle/site:accessallgroups', $cm->context)
        ) {
            $groups = array_keys(groups_get_activity_allowed_groups($cm));
            [$insql, $inparams] = $DB->get_in_or_equal(array_merge($groups, [-1]), SQL_PARAMS_NAMED, 'group');
            $groupsql = "AND d.groupid $insql";
            $params += $inparams;
        }

        $sql = "SELECT d.id, d.name, d.userid, d.groupid, p.created,
                       (SELECT COUNT(1) FROM {forum_posts} r
                         WHERE r.discussion = d.id AND r.id <> d.firstpost AND r.deleted = 0) AS replies,
                       (SELECT MAX(r.created) FROM {forum_posts} r
                         WHERE r.discussion = d.id AND r.id <> d.firstpost AND r.deleted = 0) AS lastreply
                  FROM {forum_discussions} d
                  JOIN {forum_posts} p ON p.id = d.firstpost
                 WHERE d.forum = :forum
                   AND (d.timestart = 0 OR d.timestart <= :now1)
                   AND (d.timeend = 0 OR d.timeend > :now2)
                   AND (d.timelocked = 0 OR d.timelocked > :now3)
                   AND d.userid $staffsql
                   $groupsql
                   AND NOT EXISTS ($answered)
              ORDER BY p.created, d.id";
        return array_values($DB->get_records_sql($sql, $params));
    }
}
