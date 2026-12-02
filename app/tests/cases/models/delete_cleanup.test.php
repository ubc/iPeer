<?php
/**
 * Tests that a delete in the UI (Course, Event, Group) also removes the rows
 * that no model association reaches: survey group sets, scheduled emails, and
 * the rubric and mixed evaluations of a deleted group.
 *
 * Seed data used: event 4 is a survey with survey group set 3 (groups 5, 6
 * and 7). Groups 1 and 2 of course 1 are in event 2 (rubric; group events 3
 * and 4) and event 3 (mixed; group events 5 and 6), with evaluations: group 1
 * has rubrics 3, 4 and mixed evaluations 1, 2, 5; group 2 has rubrics 1, 2
 * and mixed evaluations 3, 4.
 *
 * Each test also checks that rows of other events, groups or courses stay,
 * so that a condition that deletes too much fails.
 *
 * @package app.tests.cases.models
 */
class DeleteCleanupTestCase extends CakeTestCase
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

    private function db()
    {
        return ConnectionManager::getDataSource('test_suite');
    }

    private function countRows(string $table, string $where): int
    {
        $rows = $this->db()->fetchAll(
            'SELECT COUNT(*) AS n FROM ' . $this->db()->fullTableName($table) . " WHERE $where", false
        );
        return (int) $rows[0][0]['n'];
    }

    private function ids(string $table, string $where): array
    {
        $rows = $this->db()->fetchAll(
            'SELECT t.id FROM ' . $this->db()->fullTableName($table) . " t WHERE t.$where", false
        );
        return array_map(fn ($row) => (int) $row['t']['id'], $rows);
    }

    private function addEmailSchedule(string $links): void
    {
        $this->db()->execute(
            'INSERT INTO ' . $this->db()->fullTableName('email_schedules')
            . ' (subject, content, `date`, `from`, `to`, course_id, event_id, grp_id, sent, creator_id, created)'
            . " VALUES ('Test', 'Hello', NOW(), '1', '5', $links, 0, 1, NOW())"
        );
    }

    function testEventDeleteRemovesSurveyGroupSetsAndScheduledEmails()
    {
        $this->addEmailSchedule('1, 4, NULL');
        $this->addEmailSchedule('1, 1, NULL');
        $this->assertEqual($this->countRows('survey_group_sets', 'survey_id = 4'), 1);
        $this->assertTrue($this->countRows('survey_group_members', 'group_set_id = 3') > 0);

        $this->assertTrue(ClassRegistry::init('Event')->delete(4));

        $this->assertEqual($this->countRows('survey_group_sets', 'survey_id = 4'), 0);
        $this->assertEqual($this->countRows('survey_groups', 'group_set_id = 3'), 0);
        $this->assertEqual($this->countRows('survey_group_members', 'group_set_id = 3'), 0);
        $this->assertEqual($this->countRows('email_schedules', 'event_id = 4'), 0);
        $this->assertEqual($this->countRows('email_schedules', 'event_id = 1'), 1);
    }

    function testDeletingAnEventThatIsNotASurveyKeepsSurveyGroupSets()
    {
        // A set made before 2013 holds a survey template id, here 2, the same
        // number as rubric event 2.
        $this->db()->execute(
            'INSERT INTO ' . $this->db()->fullTableName('survey_group_sets')
            . " (survey_id, set_description, num_groups, `date`, released) VALUES (2, 'Old set', 1, 0, 0)"
        );
        $this->addEmailSchedule('1, 2, NULL');

        $this->assertTrue(ClassRegistry::init('Event')->delete(2));

        $this->assertEqual($this->countRows('survey_group_sets', 'survey_id = 2'), 1);
        $this->assertEqual($this->countRows('email_schedules', 'event_id = 2'), 0);
    }

    function testEventDeleteWithAListOfIdsSkipsTheCleanUp()
    {
        // delete() takes a list of ids. The callbacks clean up after one event
        // only, so with a list they skip it and log a warning. A cast to int
        // would make the list 1 (event 1's email), and core find() makes it
        // its first id (event 6's email).
        $this->addEmailSchedule('1, 1, NULL');
        $this->addEmailSchedule('1, 6, NULL');
        $this->addEmailSchedule('1, 7, NULL');

        $this->assertTrue(ClassRegistry::init('Event')->delete(array(6, 7)));

        $this->assertEqual($this->countRows('events', 'id IN (6, 7)'), 0);
        $this->assertEqual($this->countRows('email_schedules', 'event_id IN (1, 6, 7)'), 3);
    }

    function testGroupEventDeleteWithAListOfIdsSkipsTheCleanUp()
    {
        // Group events 3 and 4 of rubric event 2. GroupEvent has belongsTo,
        // so core delete() runs a find() that makes the list its first id.
        $rubrics = $this->countRows('evaluation_rubrics', 'grp_event_id IN (3, 4)');
        $this->assertTrue($rubrics > 0);

        $this->assertTrue(ClassRegistry::init('GroupEvent')->delete(array(3, 4)));

        $this->assertEqual($this->countRows('group_events', 'id IN (3, 4)'), 0);
        $this->assertEqual($this->countRows('evaluation_rubrics', 'grp_event_id IN (3, 4)'), $rubrics);
    }

    function testEventDeleteWithoutCascadeAlsoRemovesThem()
    {
        // With the event gone, nothing can use these rows, so they go even
        // when the delete does not cascade.
        $this->addEmailSchedule('1, 4, NULL');
        $this->assertTrue(ClassRegistry::init('Event')->delete(4, false));
        $this->assertEqual($this->countRows('survey_group_sets', 'survey_id = 4'), 0);
        $this->assertEqual($this->countRows('email_schedules', 'event_id = 4'), 0);
    }

    function testUpdateGroupsWithNoGroupsRemovesTheGroupEventsAndTheirEvaluations()
    {
        // As the event edit does when no group is selected: the form sends '',
        // which EventsController::_limitPostedEvent() makes an empty list.
        // Event 2 is a rubric event with evaluations; event 3 (mixed) stays.
        $rubricIds = $this->ids('evaluation_rubrics', 'event_id = 2');
        $this->assertEqual(count($rubricIds), 4);
        $rubricDetails = 'evaluation_rubric_id IN (' . implode(',', $rubricIds) . ')';
        $this->assertTrue($this->countRows('evaluation_rubric_details', $rubricDetails) > 0);
        $event3GroupEvents = $this->countRows('group_events', 'event_id = 3');
        $event3Mixevals = $this->countRows('evaluation_mixevals', 'event_id = 3');

        $this->assertTrue(ClassRegistry::init('GroupEvent')->updateGroups(2, array()));

        $this->assertEqual($this->countRows('group_events', 'event_id = 2'), 0);
        $this->assertEqual($this->countRows('evaluation_rubrics', 'id IN (' . implode(',', $rubricIds) . ')'), 0);
        $this->assertEqual($this->countRows('evaluation_rubric_details', $rubricDetails), 0);
        $this->assertEqual($this->countRows('group_events', 'event_id = 3'), $event3GroupEvents);
        $this->assertEqual($this->countRows('evaluation_mixevals', 'event_id = 3'), $event3Mixevals);
    }

    function testUpdateGroupsLeavesOutValuesThatAreNotGroupIds()
    {
        // Event 2 has groups 1 and 2: '' and 0 are no group, so group 2 goes
        // and no group event with group 0 is added.
        $this->assertTrue(ClassRegistry::init('GroupEvent')->updateGroups(2, array('', 0, '1')));
        $this->assertEqual($this->countRows('group_events', 'event_id = 2'), 1);
        $this->assertEqual($this->countRows('group_events', 'event_id = 2 AND group_id = 1'), 1);
        $this->assertEqual($this->countRows('group_events', 'group_id = 0'), 0);
    }

    function testUpdateGroupsWithNullChangesNothing()
    {
        $groupEvents = $this->countRows('group_events', 'event_id = 2');
        $this->assertFalse(ClassRegistry::init('GroupEvent')->updateGroups(2, null));
        $this->assertEqual($this->countRows('group_events', 'event_id = 2'), $groupEvents);
    }

    function testCourseDeleteRemovesItsScheduledEmailsOnly()
    {
        $this->addEmailSchedule('2, NULL, NULL');
        $this->addEmailSchedule('1, NULL, NULL');
        $course1 = $this->countRows('email_schedules', 'course_id = 1');

        $this->assertTrue(ClassRegistry::init('Course')->delete(2));

        $this->assertEqual($this->countRows('email_schedules', 'course_id = 2'), 0);
        $this->assertEqual($this->countRows('email_schedules', 'course_id = 1'), $course1);
    }

    function testCourseDeleteRemovesEmailsToItsGroups()
    {
        // An email to group 1 of course 1, with no course id, and one to a
        // group of course 2.
        $this->db()->execute(
            'INSERT INTO ' . $this->db()->fullTableName('groups')
            . " (group_num, group_name, course_id, record_status, creator_id, created) VALUES (1, 'Other', 2, 'A', 1, NOW())"
        );
        $otherGroupId = (int) $this->db()->lastInsertId();
        $this->addEmailSchedule('NULL, NULL, 1');
        $this->addEmailSchedule("NULL, NULL, $otherGroupId");

        $this->assertTrue(ClassRegistry::init('Course')->delete(1));

        $this->assertEqual($this->countRows('email_schedules', 'grp_id = 1'), 0);
        $this->assertEqual($this->countRows('email_schedules', "grp_id = $otherGroupId"), 1);
    }

    function testGroupDeleteRemovesRubricAndMixedEvaluations()
    {
        // The ids are read before the delete: after it, group 1 has no
        // group events to find them by.
        $ofGroup1 = 'grp_event_id IN (SELECT id FROM ' . $this->db()->fullTableName('group_events') . ' WHERE group_id = 1)';
        $rubricIds = $this->ids('evaluation_rubrics', $ofGroup1);
        $mixevalIds = $this->ids('evaluation_mixevals', $ofGroup1);
        $this->assertTrue(count($rubricIds) > 0);
        $this->assertTrue(count($mixevalIds) > 0);
        $rubricDetails = 'evaluation_rubric_id IN (' . implode(',', $rubricIds) . ')';
        $mixevalDetails = 'evaluation_mixeval_id IN (' . implode(',', $mixevalIds) . ')';
        $this->assertTrue($this->countRows('evaluation_rubric_details', $rubricDetails) > 0);
        $this->assertTrue($this->countRows('evaluation_mixeval_details', $mixevalDetails) > 0);

        $this->assertTrue(ClassRegistry::init('Group')->delete(1));

        $this->assertEqual($this->countRows('group_events', 'group_id = 1'), 0);
        $this->assertEqual($this->countRows('evaluation_rubrics', 'id IN (' . implode(',', $rubricIds) . ')'), 0);
        $this->assertEqual($this->countRows('evaluation_rubric_details', $rubricDetails), 0);
        $this->assertEqual($this->countRows('evaluation_mixevals', 'id IN (' . implode(',', $mixevalIds) . ')'), 0);
        $this->assertEqual($this->countRows('evaluation_mixeval_details', $mixevalDetails), 0);
        // Group 2's evaluations stay.
        $this->assertEqual($this->countRows('evaluation_rubrics', 'id IN (1, 2)'), 2);
        $this->assertEqual($this->countRows('evaluation_mixevals', 'id IN (3, 4)'), 2);
    }
}
