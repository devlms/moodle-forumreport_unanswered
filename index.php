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
 * Unanswered discussions in a forum.
 *
 * @package    forumreport_unanswered
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use forumreport_unanswered\finder;

require_once(__DIR__ . '/../../../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$forumid = required_param('forumid', PARAM_INT);
$mode = optional_param('mode', finder::NO_TEACHER_REPLY, PARAM_ALPHA);
if (!in_array($mode, [finder::NO_TEACHER_REPLY, finder::NO_REPLY], true)) {
    $mode = finder::NO_TEACHER_REPLY;
}

$cm = get_fast_modinfo($courseid)->instances['forum'][$forumid] ?? null;
if (!$cm) {
    throw new moodle_exception('invalidcoursemodule');
}
require_login($courseid, false, $cm);
require_capability('forumreport/unanswered:view', $cm->context);

$url = new moodle_url('/mod/forum/report/unanswered/index.php', ['courseid' => $courseid, 'forumid' => $forumid]);
$PAGE->set_url(new moodle_url($url, ['mode' => $mode]));
$PAGE->set_pagelayout('report');
$title = get_string('pluginname', 'forumreport_unanswered');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . $cm->get_formatted_name());
$PAGE->set_heading($cm->get_course()->fullname);
$PAGE->set_secondary_active_tab('modulepage');

$rows = finder::find($cm, $mode, time());

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::tag('p', get_string('intro', 'forumreport_unanswered'), ['class' => 'text-muted']);

$select = new single_select($url, 'mode', [
    finder::NO_TEACHER_REPLY => get_string('modenoteacher', 'forumreport_unanswered'),
    finder::NO_REPLY => get_string('modenoreply', 'forumreport_unanswered'),
], $mode, null);
$select->set_label(get_string('show', 'forumreport_unanswered'));
echo html_writer::div($OUTPUT->render($select), 'mb-3');

if (!$rows) {
    $empty = $mode === finder::NO_REPLY ? 'allansweredany' : 'allanswered';
    echo $OUTPUT->notification(get_string($empty, 'forumreport_unanswered'), \core\output\notification::NOTIFY_SUCCESS, false);
} else {
    echo html_writer::tag('p', get_string('waitingcount', 'forumreport_unanswered', count($rows)), ['class' => 'fw-bold']);
    $now = time();
    $namefields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
    $users = $DB->get_records_list('user', 'id', array_unique(array_column($rows, 'userid')), '', 'id, ' . $namefields);
    $table = new html_table();
    $table->attributes['class'] = 'table generaltable forumreport_unanswered';
    $table->head = [
        get_string('discussion', 'forumreport_unanswered'),
        get_string('startedby', 'forumreport_unanswered'),
        get_string('waiting', 'forumreport_unanswered'),
        get_string('replies', 'forumreport_unanswered'),
        get_string('lastreply', 'forumreport_unanswered'),
    ];
    foreach ($rows as $row) {
        $user = $users[$row->userid] ?? null;
        $table->data[] = [
            html_writer::link(
                new moodle_url('/mod/forum/discuss.php', ['d' => $row->id]),
                format_string($row->name, true, ['context' => $cm->context])
            ),
            $user ? html_writer::link(
                new moodle_url('/user/view.php', ['id' => $user->id, 'course' => $courseid]),
                fullname($user)
            ) : '',
            format_time($now - $row->created),
            (int)$row->replies,
            $row->lastreply ? userdate($row->lastreply, get_string('strftimedatetimeshort', 'langconfig')) : '-',
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
