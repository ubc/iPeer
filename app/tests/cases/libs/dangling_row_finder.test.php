<?php
App::import('Lib', 'DanglingRowFinder');

/**
 * Tests for DanglingRowFinder. Only some tables have fixtures here: the links of
 * the other tables are skipped, as on a database without those tables.
 *
 * @package app.tests.cases.libs
 */
class DanglingRowFinderTestCase extends CakeTestCase
{
    public $fixtures = array(
        'app.course', 'app.event', 'app.event_template_type', 'app.group', 'app.groups_member',
        'app.user', 'app.role', 'app.roles_user', 'app.sys_parameter',
        'app.survey_group_set', 'app.survey_group', 'app.survey_group_member', 'app.email_schedule',
    );

    const SETS = 'survey_group_sets.survey_id -> survey events';

    private function result(array $results, string $link): ?array
    {
        foreach ($results as $result) {
            if ($result['link'] === $link) {
                return $result;
            }
        }
        return null;
    }

    function testFindsADanglingRowAndItsId()
    {
        $finder = new DanglingRowFinder();
        $before = $this->result($finder->find(), 'groups_members.group_id -> groups')['count'];

        $db = ConnectionManager::getDataSource('test_suite');
        // groups_members has no foreign key, so a real database can hold this.
        $db->execute('INSERT INTO ' . $db->fullTableName('groups_members') . ' (group_id, user_id) VALUES (99999, 5)');
        $danglingId = (int) $db->lastInsertId();

        $result = $this->result($finder->find(1000), 'groups_members.group_id -> groups');
        $this->assertNull($result['skipped']);
        $this->assertEqual($result['count'], $before + 1);
        $this->assertTrue(in_array($danglingId, $result['ids']));
    }

    function testAnEventWithItsCourseIsNotDangling()
    {
        $result = $this->result((new DanglingRowFinder())->find(), 'events.course_id -> courses');
        $this->assertEqual($result['count'], 0);
    }

    private function insert(string $table, string $columns, string $values): int
    {
        $db = ConnectionManager::getDataSource('test_suite');
        $db->execute(sprintf('INSERT INTO %s (%s) VALUES (%s)', $db->fullTableName($table), $columns, $values));
        return (int) $db->lastInsertId();
    }

    private function countRows(string $table, string $where): int
    {
        $db = ConnectionManager::getDataSource('test_suite');
        $rows = $db->fetchAll('SELECT COUNT(*) AS n FROM ' . $db->fullTableName($table) . " WHERE $where", false);
        return (int) $rows[0][0]['n'];
    }

    // A set made before 2013 holds a survey template id: it points to no
    // event, or to an event of another type (event 1 is a simple
    // evaluation). Both are dangling. Seed set 3 is on survey event 4.
    private function insertOldSets(): array
    {
        $columns = 'survey_id, set_description, num_groups, date, released';
        return [
            $this->insert('survey_group_sets', $columns, "1, 'old set', 1, 0, 0"),
            $this->insert('survey_group_sets', $columns, "99999, 'old set', 0, 0, 0"),
        ];
    }

    function testSetsOfNoSurveyEventAreDangling()
    {
        $setIds = $this->insertOldSets();

        $result = $this->result((new DanglingRowFinder())->find(10), self::SETS);
        $this->assertEqual($result['kind'], DanglingRowFinder::CLEAN);
        $this->assertEqual($result['ids'], $setIds);
    }

    function testCleanDeletesTheCleanDanglingRowsWithTheirChildrenOnly()
    {
        [$setId] = $this->insertOldSets();
        $groupId = $this->insert('survey_groups', 'group_set_id, group_number', "$setId, 1");
        $this->insert('survey_group_members', 'group_set_id, group_id, user_id', "$setId, $groupId, 5");
        $emailId = $this->insert('email_schedules', 'subject, content, `from`, `to`, course_id, sent, creator_id',
            "'s', 'c', '1', '5', 99999, 0, 1");
        // A report link: found, not deleted.
        $memberId = $this->insert('groups_members', 'group_id, user_id', '99999, 5');
        $seedSet3 = [$this->countRows('survey_groups', 'group_set_id = 3'),
            $this->countRows('survey_group_members', 'group_set_id = 3')];

        $deleted = (new DanglingRowFinder())->clean();

        $this->assertEqual($deleted, 5);
        $this->assertEqual($this->countRows('survey_group_sets', "id = $setId"), 0);
        $this->assertEqual($this->countRows('survey_groups', "id = $groupId"), 0);
        $this->assertEqual($this->countRows('survey_group_members', "group_set_id = $setId"), 0);
        $this->assertEqual($this->countRows('email_schedules', "id = $emailId"), 0);
        $this->assertEqual($this->countRows('groups_members', "id = $memberId"), 1);
        $this->assertEqual($this->countRows('survey_group_sets', 'id = 3'), 1);
        $this->assertEqual([$this->countRows('survey_groups', 'group_set_id = 3'),
            $this->countRows('survey_group_members', 'group_set_id = 3')], $seedSet3);
        $this->assertEqual($this->result((new DanglingRowFinder())->find(), self::SETS)['count'], 0);
    }

    function testEmptySetsAndGroupEmailsAreInfo()
    {
        [, $emptySetId] = $this->insertOldSets();
        $result = $this->result((new DanglingRowFinder())->find(10), 'survey_group_sets with no members');
        $this->assertEqual($result['kind'], DanglingRowFinder::INFO);
        $this->assertTrue(in_array($emptySetId, $result['ids']));
        $this->assertFalse(in_array(3, $result['ids']));
        $this->assertEqual(
            $this->result((new DanglingRowFinder())->find(), 'email_schedules.grp_id -> groups')['kind'], DanglingRowFinder::INFO
        );
    }

    function testLinksOfMissingTablesAreSkipped()
    {
        // No fixture for evaluation_rubric_details in this test case.
        $result = $this->result(
            (new DanglingRowFinder())->find(), 'evaluation_rubric_details.evaluation_rubric_id -> evaluation_rubrics'
        );
        $this->assertPattern('/^no table/', $result['skipped']);
        $this->assertNull($result['count']);
    }
}
