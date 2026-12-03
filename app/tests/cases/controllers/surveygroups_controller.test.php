<?php
/******************
 * If got Maximum function nesting level of '100' reached
 * Change xdebug.max_nesting_level=200 and max_input_nesting_level=200 in
 * php.ini
 *
 * Details about ExtendedTestCase:
 * http://42pixels.com/blog/testing-controllers-the-slightly-less-hard-way
 */

App::import('Controller', 'Surveygroups');
App::import('Lib', 'ExtendedAuthTestCase');

// mock instead of needing to create a new controller for every test
Mock::generatePartial('SurveyGroupsController',
    'MockSurveyGroupsController',
    array('isAuthorized', 'render', 'redirect', '_stop', 'header'));

class SurveygroupsControllerTest extends ExtendedAuthTestCase {
    public $controller = null;

    public $fixtures = array(
        'app.course', 'app.role', 'app.user', 'app.group',
        'app.roles_user', 'app.event', 'app.event_template_type',
        'app.group_event', 'app.evaluation_submission',
        'app.survey_group_set', 'app.survey_group',
        'app.survey_group_member', 'app.question',
        'app.response', 'app.survey_question', 'app.user_course',
        'app.user_enrol', 'app.groups_member', 'app.survey',
        'app.personalize', 'app.penalty', 'app.evaluation_simple',
        'app.faculty', 'app.user_tutor', 'app.course_department',
        'app.evaluation_rubric', 'app.evaluation_rubric_detail',
        'app.evaluation_mixeval', 'app.evaluation_mixeval_detail',
        'app.user_faculty', 'app.department', 'app.sys_parameter',
        'app.rubric', 'app.rubrics_criteria',
        'app.rubrics_criteria_comment', 'app.rubrics_lom',
        'app.simple_evaluation', 'app.survey_input', 'app.mixeval_question',
        'app.mixeval_question_desc', 'app.mixeval'
    );

    function startCase() {
        echo "Start SurveyGroup controller test.\n";
        $this->defaultLogin = array(
            'User' => array(
                'username' => 'root',
                'password' => md5('ipeeripeer')
            )
        );
    }

    function endCase() {
    }

    function startTest($method) {
        echo $method.TEST_LB;
        $this->controller = new MockSurveyGroupsController();
    }

    public function endTest($method)
    {
        // defer logout to end of the test as some of the test need check flash
        // message. After logging out, message is destoryed.
        if (isset($this->controller->Auth)) {
            $this->controller->Auth->logout();
        }
        $this->controller = null;
        ClassRegistry::flush();
    }

    public function getController()
    {
        return $this->controller;
    }

    function testIndex() {
        $result = $this->testAction('/surveygroups/index/1', array('return' => 'contents'));
    }

    private function surveyGroupOf(int $userId)
    {
        return ClassRegistry::init('SurveyGroupMember')->field('group_id', ['user_id' => $userId, 'group_set_id' => 3]);
    }

    // Group set 3 has the survey groups 5, 6 and 7. User 17 is in group 5.
    function testChangeGroupSetMovesAMember()
    {
        $this->testAction('/surveygroups/changegroupset', [
            'fixturize' => true, 'method' => 'post',
            'data' => ['group_set_id' => 3, 'move' => ['17_5_6']],
        ]);

        $this->assertEqual($this->surveyGroupOf(17), 6);
    }

    // A move to a group outside the group set, or a value that is not three
    // ids, changes nothing.
    function testChangeGroupSetRefusesABadMove()
    {
        foreach (['17_5_1', '17_5_x', '17_5', '21_5_6_7'] as $move) {
            $this->controller = new MockSurveyGroupsController();
            $this->testAction('/surveygroups/changegroupset', [
                'fixturize' => true, 'method' => 'post',
                'data' => ['group_set_id' => 3, 'move' => ['17_5_6', $move]],
            ]);

            $message = $this->controller->Session->read('Message.flash');
            $this->assertEqual($message['message'], 'Group set change failed.', $move);
            $this->assertEqual($this->surveyGroupOf(17), 5, $move);
        }
    }

    // A group set made before 2013 holds a survey template id, so it can
    // point to an event of another type: event 1 is a simple evaluation. The
    // set actions refuse it, and the set stays.
    function testSetOfANonSurveyEventIsRefused()
    {
        $db = ConnectionManager::getDataSource('test_suite');
        $db->execute('INSERT INTO ' . $db->fullTableName('survey_group_sets')
            . " (survey_id, set_description, num_groups, date, released) VALUES (1, 'old set', 0, 0, 0)");
        $setId = (int) $db->lastInsertId();

        $this->testAction('/surveygroups/delete/' . $setId, ['fixturize' => true]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], "Error: That event does not exist or you don't have access to it");
        $this->assertTrue(ClassRegistry::init('SurveyGroupSet')->hasAny(['SurveyGroupSet.id' => $setId]));
    }

    // Event 1 is a simple evaluation, not a survey.
    function testMakeTeamMakerGroupsRefusesANonSurveyEvent()
    {
        $this->testAction('/surveygroups/maketmgroups', [
            'fixturize' => true, 'method' => 'post',
            'data' => ['event_id' => 1, 'group_config' => 2],
        ]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], "Error: That event does not exist or you don't have access to it");
    }

    function testTeamMakerCommandQuotesEachArgument()
    {
        $command = $this->controller->_teamMakerCommand('1357520601');

        $this->assertEqual($command, "'/var/www/html/app/controllers/components/TeamMaker'"
            . " '/var/www/html/app/tmp/1357520601.xml' '/var/www/html/app/tmp/1357520601.txt' 2>&1");
    }

    function testTeamMakerCommandRefusesAFileNameThatIsNotATimeStamp()
    {
        foreach (['', '../1357520601', '1357520601; ls', '1357520601 x', '-1', '1.5'] as $time) {
            $this->assertNull($this->controller->_teamMakerCommand($time), $time);
        }
    }

    // The file name must be a time stamp. Event 4 is a survey.
    function testSaveGroupsRefusesAFileNameThatIsNotATimeStamp()
    {
        $sets = ClassRegistry::init('SurveyGroupSet')->find('count');

        $this->testAction('/surveygroups/savegroups', [
            'fixturize' => true, 'method' => 'post',
            'data' => ['filename' => '../1357520601', 'team_set_name' => 'x', 'event_id' => 4],
        ]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'The group set saving failed.');
        $this->assertEqual(ClassRegistry::init('SurveyGroupSet')->find('count'), $sets);
    }
}
