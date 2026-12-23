<?php
App::import('Lib', 'CoursePurge');
require_once dirname(__FILE__) . '/audit_recorder.php';

/**
 * Tests for CoursePurge, the delete of old courses.
 *
 * The seed has four courses. Course 1 has all the events and groups, with
 * due and release dates from the current year up to 3 years ahead, so it
 * is still open. Courses 2, 3 and 4 have no events, so they closed when last
 * changed: 2006 (2, 3) and 2014 (4). Course 2 has later activity, an
 * instructor added in 2014, which is still long before NOW.
 *
 * @package app.tests.cases.libs
 */
class CoursePurgeTestCase extends CakeTestCase
{
    public $fixtures = array(
        'app.course', 'app.course_department', 'app.department', 'app.email_merge', 'app.email_schedule',
        'app.email_template', 'app.evaluation_mixeval', 'app.evaluation_mixeval_detail', 'app.evaluation_rubric',
        'app.evaluation_rubric_detail', 'app.evaluation_simple', 'app.evaluation_submission', 'app.event',
        'app.event_template_type', 'app.faculty', 'app.group', 'app.group_event', 'app.groups_member',
        'app.mixeval', 'app.mixeval_question', 'app.mixeval_question_type', 'app.penalty', 'app.question',
        'app.response', 'app.role', 'app.roles_user', 'app.rubric', 'app.rubrics_criteria',
        'app.rubrics_criteria_comment', 'app.rubrics_lom', 'app.simple_evaluation', 'app.survey',
        'app.survey_group', 'app.survey_group_member', 'app.survey_group_set', 'app.survey_input',
        'app.survey_question', 'app.sys_parameter', 'app.user', 'app.user_course', 'app.user_enrol',
        'app.user_faculty', 'app.user_tutor',
    );

    // A date for "now" in the tests. Course 1 is active then.
    const NOW = '2026-12-02 12:00:00';

    // The newest year allowed as the cutoff at NOW: the end of the year after
    // it is less than CUTOFF_MIN_YEARS_AGO years before NOW (2026-12-02).
    private function lastAllowedYear(): int
    {
        return 2026 - CoursePurge::CUTOFF_MIN_YEARS_AGO - 1;
    }

    // The seed adds the tutors of courses 2 and 3 with today's date, which
    // counts as activity. Date them back to when the courses were made.
    function startTest($method)
    {
        parent::startTest($method);
        $db = ConnectionManager::getDataSource('test_suite');
        $db->execute('UPDATE ' . $db->fullTableName('user_tutors')
            . " SET created = '2006-06-20 14:39:31', modified = '2006-06-20 14:39:31' WHERE course_id IN (2, 3)");
    }

    private function purge(string $now = self::NOW): CoursePurge
    {
        return new CoursePurge(new DateTimeImmutable($now));
    }

    private function countRows(string $table, string $where = '1 = 1'): int
    {
        $db = ConnectionManager::getDataSource('test_suite');
        $rows = $db->fetchAll('SELECT COUNT(*) AS n FROM ' . $db->fullTableName($table) . " WHERE $where", false);
        return (int) $rows[0][0]['n'];
    }

    function testCutoffMustBeOldEnough()
    {
        $purge = $this->purge();
        $year = $this->lastAllowedYear();
        $this->assertEqual($purge->cutoff($year), "$year-12-31 23:59:59");
        $this->assertNull($purge->cutoff($year + 1));
        $this->assertNull($purge->cutoff(2026));
    }

    function testRecentYearIsRefusedAndNothingChanges()
    {
        $courses = $this->countRows('courses');
        $summary = $this->purge()->run($this->lastAllowedYear() + 1, true);
        $this->assertPattern('/too recent/', $summary['refused']);
        $this->assertEqual($summary['done'], array());
        $this->assertEqual($this->countRows('courses'), $courses);
    }

    function testLimitOutsideTheRangeIsRefused()
    {
        $this->assertPattern('/limit/', $this->purge()->run($this->lastAllowedYear(), false, 0)['refused']);
        $this->assertPattern('/limit/', $this->purge()->run($this->lastAllowedYear(), false, CoursePurge::MAX_COURSES_PER_RUN + 1)['refused']);
    }

    function testCandidatesAreTheOldCoursesOnly()
    {
        $ids = array_column($this->purge()->candidates('2018-12-31 23:59:59'), 'id');
        sort($ids);
        $this->assertEqual($ids, array(2, 3, 4));
        // Courses 2 and 3 closed in 2006, course 4 in 2014 (none has events,
        // so they closed when last changed). Course 1 has events still open.
        $ids = array_column($this->purge()->candidates('2013-12-31 23:59:59'), 'id');
        sort($ids);
        $this->assertEqual($ids, array(2, 3));
    }

    function testDryRunChangesNothing()
    {
        $before = array(
            $this->countRows('courses'), $this->countRows('user_enrols'), $this->countRows('user_courses'),
        );
        $summary = $this->purge()->run($this->lastAllowedYear(), false);
        $this->assertNull($summary['refused']);
        $this->assertEqual(count($summary['done']), 3);
        foreach ($summary['done'] as $result) {
            $this->assertEqual($result['status'], 'would delete');
        }
        $this->assertEqual(array(
            $this->countRows('courses'), $this->countRows('user_enrols'), $this->countRows('user_courses'),
        ), $before);
    }

    function testLimitStopsTheRun()
    {
        $summary = $this->purge()->run($this->lastAllowedYear(), false, 1);
        $this->assertEqual(count($summary['done']), 1);
    }

    function testExecuteDeletesTheOldCoursesOnly()
    {
        $course1Events = $this->countRows('events', 'course_id = 1');

        AuditRecorder::start();
        $summary = $this->purge()->run($this->lastAllowedYear(), true);
        $lines = AuditRecorder::stop();
        sort($lines);
        $this->assertEqual($lines, array_map(fn($id) => "course.delete success, course $id", [2, 3, 4]));

        $this->assertEqual(count($summary['done']), 3);
        $this->assertEqual($summary['failed'], array());
        foreach (array(2, 3, 4) as $id) {
            $this->assertEqual($this->countRows('courses', "id = $id"), 0, "course $id: %s");
        }
        // Course 1 is active and stays as it was.
        $this->assertEqual($this->countRows('courses', 'id = 1'), 1);
        $this->assertEqual($this->countRows('events', 'course_id = 1'), $course1Events);
    }

    function testOpenCourseIsSkippedWithItsDataIntact()
    {
        $events = $this->countRows('events', 'course_id = 1');
        $result = $this->purge()->purgeCourse(1, '2018-12-31 23:59:59', true);
        $this->assertEqual($result['status'], 'skipped');
        $this->assertEqual($result['reason'], 'closed after the cutoff');
        $this->assertFalse($result['needsReview']);
        $this->assertEqual($this->countRows('courses', 'id = 1'), 1);
        $this->assertEqual($this->countRows('events', 'course_id = 1'), $events);
    }

    // Course 2 closed in 2006, and an instructor was added in 2014: after a
    // 2013 cutoff, but long before now. That does not stop the delete.
    function testOldActivityAfterTheCutoffDoesNotStopTheDelete()
    {
        $summary = $this->purge()->run(2013, true);

        $this->assertEqual(array_column($summary['done'], 'id'), array(3, 2));
        $this->assertEqual($summary['skipped'], array());
        $this->assertEqual($this->countRows('courses', 'id IN (2, 3)'), 0);
    }

    // Course 3 closed in 2006, but its tutor changed this year: it is skipped
    // for review, and course 2 still goes.
    function testRecentActivityIsSkippedForReview()
    {
        $db = ConnectionManager::getDataSource('test_suite');
        $db->execute('UPDATE ' . $db->fullTableName('user_tutors')
            . " SET modified = '2026-01-01 00:00:00' WHERE course_id = 3");

        $summary = $this->purge()->run(2013, true);

        $this->assertEqual(array_column($summary['done'], 'id'), array(2));
        $this->assertEqual(array_column($summary['skipped'], 'id'), array(3));
        $this->assertPattern(
            '/activity in the last ' . CoursePurge::SKIP_IF_ACTIVE_WITHIN_YEARS . ' years; review it in the UI/',
            $summary['skipped'][0]['reason']
        );
        $this->assertTrue($summary['skipped'][0]['needsReview']);
        $this->assertEqual($this->countRows('courses', 'id = 3'), 1);
    }
}
