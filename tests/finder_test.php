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

#[\PHPUnit\Framework\Attributes\CoversClass(\forumreport_unanswered\finder::class)]
/**
 * Tests for finding unanswered discussions.
 *
 * @package    forumreport_unanswered
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \forumreport_unanswered\finder
 */
final class finder_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;

    /** @var \stdClass forum record */
    private \stdClass $forum;

    /** @var \stdClass */
    private \stdClass $teacher;

    /** @var \stdClass */
    private \stdClass $student;

    /** @var \stdClass */
    private \stdClass $classmate;

    /** @var \mod_forum_generator */
    private \mod_forum_generator $generator;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->classmate = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_forum');
    }

    /**
     * Start a discussion.
     *
     * @param \stdClass $user
     * @param string $name
     * @param int $created
     * @param array $extra
     * @return \stdClass discussion
     */
    private function discussion(\stdClass $user, string $name, int $created = 1000, array $extra = []): \stdClass {
        global $DB;
        $discussion = $this->generator->create_discussion($extra + ['course' => $this->course->id,
            'forum' => $this->forum->id, 'userid' => $user->id, 'name' => $name]);
        $DB->set_field('forum_posts', 'created', $created, ['id' => $discussion->firstpost]);
        return $discussion;
    }

    /**
     * Reply to a discussion.
     *
     * @param \stdClass $discussion
     * @param \stdClass $user
     * @param array $extra
     */
    private function reply(\stdClass $discussion, \stdClass $user, array $extra = []): void {
        $this->generator->create_post($extra + ['discussion' => $discussion->id, 'userid' => $user->id,
            'parent' => $discussion->firstpost]);
    }

    /**
     * Names of the discussions found, for the teacher.
     *
     * @param string $mode
     * @param \stdClass|null $viewer
     * @return string[]
     */
    private function found(string $mode, ?\stdClass $viewer = null): array {
        $this->setUser($viewer ?? $this->teacher);
        $cm = get_fast_modinfo($this->course)->instances['forum'][$this->forum->id];
        return array_column(finder::find($cm, $mode, 5000), 'name');
    }

    public function test_teachers_can_view_the_report_and_students_cannot(): void {
        $context = \context_module::instance($this->forum->cmid);
        $this->assertTrue(has_capability('forumreport/unanswered:view', $context, $this->teacher));
        $this->assertFalse(has_capability('forumreport/unanswered:view', $context, $this->student));
    }

    public function test_question_nobody_answered_is_listed_in_both_modes(): void {
        $this->discussion($this->student, 'How do I cite a website?');
        $this->assertSame(['How do I cite a website?'], $this->found(finder::NO_TEACHER_REPLY));
        $this->assertSame(['How do I cite a website?'], $this->found(finder::NO_REPLY));
    }

    public function test_a_classmate_reply_still_waits_for_a_teacher(): void {
        $discussion = $this->discussion($this->student, 'Deadline moved?');
        $this->reply($discussion, $this->classmate);
        $this->assertSame(['Deadline moved?'], $this->found(finder::NO_TEACHER_REPLY));
        $this->assertSame([], $this->found(finder::NO_REPLY));
    }

    public function test_a_teacher_reply_answers_it(): void {
        $discussion = $this->discussion($this->student, 'Deadline moved?');
        $this->reply($discussion, $this->teacher);
        $this->assertSame([], $this->found(finder::NO_TEACHER_REPLY));
    }

    public function test_a_deleted_reply_does_not_count(): void {
        $discussion = $this->discussion($this->student, 'Lost my password');
        $this->reply($discussion, $this->teacher, ['deleted' => 1]);
        $this->assertSame(['Lost my password'], $this->found(finder::NO_TEACHER_REPLY));
    }

    public function test_teacher_announcements_locked_and_scheduled_discussions_are_left_out(): void {
        $this->discussion($this->teacher, 'Welcome');
        $this->discussion($this->student, 'Locked one', 1000, ['timelocked' => 2000]);
        $this->discussion($this->student, 'Not shown yet', 1000, ['timestart' => 9000]);
        $this->assertSame([], $this->found(finder::NO_TEACHER_REPLY));
        $this->assertSame([], $this->found(finder::NO_REPLY));
    }

    public function test_oldest_question_first_with_its_reply_count(): void {
        $new = $this->discussion($this->student, 'Newer', 3000);
        $this->discussion($this->classmate, 'Older', 2000);
        $this->reply($new, $this->classmate);
        $this->reply($new, $this->student);
        $this->setUser($this->teacher);
        $cm = get_fast_modinfo($this->course)->instances['forum'][$this->forum->id];
        $rows = finder::find($cm, finder::NO_TEACHER_REPLY, 5000);
        $this->assertSame(['Older', 'Newer'], array_column($rows, 'name'));
        $this->assertEquals([0, 2], array_column($rows, 'replies'));
        $this->assertEquals([2000, 3000], array_column($rows, 'created'));
    }

    public function test_separate_groups_limit_what_a_non_editing_teacher_sees(): void {
        global $DB;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->forum->cmid]);
        $red = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => 'Red']);
        $blue = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => 'Blue']);
        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $red->id, 'userid' => $tutor->id]);
        $this->discussion($this->student, 'Red question', 1000, ['groupid' => $red->id]);
        $this->discussion($this->student, 'Blue question', 1001, ['groupid' => $blue->id]);
        $this->discussion($this->student, 'Everyone question', 1002);
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, \context_course::instance($this->course->id));
        rebuild_course_cache($this->course->id, true);

        $this->assertSame(['Red question', 'Everyone question'], $this->found(finder::NO_TEACHER_REPLY, $tutor));
        $this->assertCount(3, $this->found(finder::NO_TEACHER_REPLY));
    }
}
