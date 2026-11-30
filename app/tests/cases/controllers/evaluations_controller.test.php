<?php
/******************
 * If got Maximum function nesting level of '100' reached
 * Change xdebug.max_nesting_level=200 and max_input_nesting_level=200 in
 * php.ini
 *
 * Details about ExtendedTestCase:
 * http://42pixels.com/blog/testing-controllers-the-slightly-less-hard-way
 */
App::import('Lib', 'ExtendedAuthTestCase');
App::import('Controller', 'Evaluations');

Mock::generatePartial(
    'EvaluationsController',
    'MockEvaluationsController',
    array('isAuthorized', 'render', 'redirect', '_stop', 'header')
);

class EvaluationControllerTest extends ExtendedAuthTestCase
{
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
        'app.mixeval_question_desc', 'app.mixeval', 'app.mixeval_question_type',
    );

    public function getController()
    {
        return $this->controller;
    }

    function startCase()
    {
        echo "Start Evaluation controller test.\n";
        $this->defaultLogin = array(
            'User' => array(
                'username' => 'root',
                'password' => md5('ipeeripeer')
            )
        );
    }

    function endCase()
    {
    }

    function startTest($method)
    {
        echo $method.TEST_LB;
        $this->controller = new MockEvaluationsController();
    }

    function endTest($method)
    {
        // defer logout to end of the test as some of the test need check flash
        // message. After logging out, message is destoryed.
        $this->controller->Auth->logout();
        $this->controller = null;
        ClassRegistry::flush();
    }

    function testMakeEvaluationSimpleForStudent()
    {
        $this->login = array(
            'User' => array(
                'username' => 'redshirt0001',
                'password' => md5('ipeeripeer')
            )
        );

        // simple evaluation
        $result = $this->testAction('/evaluations/makeEvaluation/1/1', array('return' => 'vars'));
        $this->assertEqual($result['courseId'], 1);
        $this->assertEqual($result['evaluateeCount'], 2);
        $this->assertEqual($result['remaining'], 200);
        $this->assertEqual(count($result['groupMembers']), 2);
        $this->assertEqual($result['fullName'], 'Ed Student');
        $this->assertEqual($result['userId'], 5);
        $this->assertEqual(count($result['penalty']), 4);
        $this->assertEqual(Set::extract($result['penalty'], '/Penalty/id'), array(1,2,3,4));
        $this->assertEqual($result['penaltyDays'], 3);
        $this->assertEqual($result['penaltyFinal']['Penalty']['id'], 4);
        $this->assertEqual($result['event']['Event']['id'], 1);
        $this->assertEqual($result['event']['GroupEvent']['id'], 1);
        $this->assertEqual($result['event']['Group']['id'], 1);
        $message = $this->controller->Session->read('Message.flash');
        $this->assertNull($message);
    }

    function testMakeEvaluationRubricForStudent()
    {
        $this->login = array(
            'User' => array(
                'username' => 'redshirt0001',
                'password' => md5('ipeeripeer')
            )
        );

        // rubric evaluation
        $result = $this->testAction('/evaluations/makeEvaluation/2/1', array('return' => 'vars'));
        $this->assertEqual($result['evaluateeCount'], 2);
        $this->assertEqual(count($result['groupMembers']), 2);
        $this->assertEqual($result['viewData']['id'], 1);
        $this->assertEqual(count($result['penalty']), 4);
        $this->assertEqual(Set::extract($result['penalty'], '/Penalty/id'), array(5,6,7,8));
        $this->assertEqual($result['penaltyDays'], 3);
        $this->assertEqual($result['penaltyFinal']['Penalty']['id'], 8);
        $this->assertEqual($result['event']['Event']['id'], 2);
        $this->assertEqual($result['event']['GroupEvent']['id'], 3);
        $this->assertEqual($result['event']['Group']['id'], 1);
        $message = $this->controller->Session->read('Message.flash');
        $this->assertNull($message);
    }

    function testMakeEvaluationMixevalForStudent()
    {
        $this->login = array(
            'User' => array(
                'username' => 'redshirt0001',
                'password' => md5('ipeeripeer')
            )
        );

        // rubric evaluation
        $result = $this->testAction('/evaluations/makeEvaluation/3/1', array('return' => 'vars'));
        $this->assertEqual(count($result['groupMembers']), 2);
        $this->assertEqual(count($result['groupMembers']), 2);
        $this->assertEqual($result['mixeval']['Mixeval']['id'], 1);
        $this->assertFalse($result['penalty']);
        $this->assertEqual(Set::extract($result['penalty'], '/Penalty/id'), array());
        $this->assertEqual($result['penaltyDays'], 0);
        $this->assertEqual($result['event']['Event']['id'], 3);
        $this->assertEqual($result['event']['GroupEvent']['id'], 5);
        $this->assertEqual($result['event']['Group']['id'], 1);
        $message = $this->controller->Session->read('Message.flash');
        $this->assertNull($message);
    }

    // Regression test: viewEvaluationResults for mixeval events previously used
    // recursive=>2 which failed to load MixevalQuestionType and MixevalQuestionDesc.
    // The view accesses $ques['MixevalQuestionType']['type'] so those nested
    // associations must always be present in the data passed to the view.
    function testViewMixevalEvaluationResultsIncludesQuestionTypeAssociation()
    {
        $this->login = array(
            'User' => array(
                'username' => 'root',
                'password' => md5('ipeeripeer')
            )
        );

        // event 3 is the mixeval event (template_id=1), group 1 (group_event_id=5)
        $result = $this->testAction('/evaluations/viewEvaluationResults/3/1', array('return' => 'vars'));

        $questions = $result['mixeval']['MixevalQuestion'];
        $this->assertFalse(empty($questions));
        foreach ($questions as $question) {
            $this->assertFalse(
                empty($question['MixevalQuestionType']['type']),
                'MixevalQuestionType must be loaded for question ' . $question['question_num']
            );
            $this->assertTrue(
                isset($question['MixevalQuestionDesc']),
                'MixevalQuestionDesc must be loaded for question ' . $question['question_num']
            );
        }
        // Question 1 is Likert and has descriptors in the fixture — verify they loaded
        $this->assertFalse(empty($questions[0]['MixevalQuestionDesc']));
    }

    function testMakeEvaluationSurveyForStudent()
    {
        $this->login = array(
            'User' => array(
                'username' => 'redshirt0001',
                'password' => md5('ipeeripeer')
            )
        );

        $result = $this->testAction('/evaluations/makeEvaluation/4', array('return' => 'vars'));
        $this->assertEqual($result['eventId'], 4);
        $this->assertEqual(count($result['questions']), 2);
        $this->assertEqual($result['questions'][0]['Question']['prompt'], 
            'What was your GPA last term?');
        $this->assertEqual($result['questions'][1]['Question']['prompt'], 
            'Do you own a laptop?');
        $this->assertEqual(count($result['questions'][0]['ResponseOptions']), 
            4);
        $this->assertEqual(count($result['questions'][1]['ResponseOptions']), 
            2);
        $message = $this->controller->Session->read('Message.flash');
        $this->assertNull($message);
    }

    // Seed data: event 2 is a rubric event; group event 3 (group 1) has
    // the rubric evaluations 3 and 4, with grades and comments unreleased.
    private function rubricRelease(string $field): array
    {
        return array_values(ClassRegistry::init('EvaluationRubric')->find('list', [
            'conditions' => ['EvaluationRubric.id' => [3, 4]],
            'fields' => ['EvaluationRubric.id', 'EvaluationRubric.'.$field],
        ]));
    }

    function testMarkGradeReleaseReleasesTheRubricGrades()
    {
        $this->testAction('/evaluations/markGradeRelease/3/1', ['fixturize' => true]);

        $this->assertEqual($this->rubricRelease('grade_release'), [1, 1]);
        $this->assertEqual(ClassRegistry::init('GroupEvent')->field('grade_release_status', ['id' => 3]), 'All');
    }

    function testChangeAllGradeReleaseReleasesTheRubricGrades()
    {
        $this->testAction('/evaluations/changeAllGradeRelease/2;1', ['fixturize' => true]);

        $this->assertEqual($this->rubricRelease('grade_release'), [1, 1]);
    }

    function testMarkCommentReleaseReleasesAllRubricComments()
    {
        $this->testAction('/evaluations/markCommentRelease', [
            'fixturize' => true,
            'form' => ['group_event_id' => 3, 'submit' => 'Release All Comments'],
        ]);

        $this->assertEqual($this->rubricRelease('comment_release'), [1, 1]);
    }

    // A group event that does not exist shows an error, not a PHP error.
    function testMarkGradeReleaseUnknownGroupEventFails()
    {
        $this->testAction('/evaluations/markGradeRelease/999/1', ['fixturize' => true]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: That group event does not exist.');
    }

    // A survey (event 4) has no grades to release: an error, not a PHP error.
    function testChangeAllGradeReleaseForASurveyFails()
    {
        $this->testAction('/evaluations/changeAllGradeRelease/4;1', ['fixturize' => true]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: You can release grades only for simple, rubric and mixed evaluations.');
    }

    function testChangeAllGradeReleaseUnknownEventFails()
    {
        $this->testAction('/evaluations/changeAllGradeRelease/9999;1', ['fixturize' => true]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], "Error: That event does not exist or you don't have access to it");
    }

    function testMarkCommentReleaseUnknownGroupEventFails()
    {
        $this->testAction('/evaluations/markCommentRelease', [
            'fixturize' => true,
            'form' => ['group_event_id' => 999, 'submit' => 'Release All Comments'],
        ]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: That group event does not exist.');
    }

    function testChangeAllCommentReleaseReleasesTheRubricComments()
    {
        $this->testAction('/evaluations/changeAllCommentRelease/2;1', ['fixturize' => true]);

        $this->assertEqual($this->rubricRelease('comment_release'), [1, 1]);
    }

    // The release status must be 0 or 1. Anything else changes nothing.
    function testReleaseActionsRefuseABadStatus()
    {
        $grades = $this->rubricRelease('grade_release');
        $comments = $this->rubricRelease('comment_release');
        foreach ([
            '/evaluations/markGradeRelease/3/2',
            '/evaluations/changeAllGradeRelease/2;x',
            '/evaluations/changeAllCommentRelease/2;1x',
            '/evaluations/changeAllGradeRelease/2',
        ] as $url) {
            $this->controller = new MockEvaluationsController();
            $this->testAction($url, ['fixturize' => true]);

            $message = $this->controller->Session->read('Message.flash');
            $this->assertEqual($message['message'], 'Error: The release status must be 0 or 1.', $url);
            $this->assertEqual($this->rubricRelease('grade_release'), $grades, $url);
            $this->assertEqual($this->rubricRelease('comment_release'), $comments, $url);
        }
    }

    // instructor2 does not teach course 1, the course of event 2.
    function testReleaseActionsRefuseAnEventOfAnotherCourse()
    {
        $grades = $this->rubricRelease('grade_release');
        $comments = $this->rubricRelease('comment_release');
        foreach ([
            '/evaluations/markGradeRelease/3/1',
            '/evaluations/changeAllGradeRelease/2;1',
            '/evaluations/changeAllCommentRelease/2;1',
        ] as $url) {
            $this->controller = new MockEvaluationsController();
            $this->login = [
                'User' => ['username' => 'instructor2', 'password' => md5('ipeeripeer')],
            ];
            $this->testAction($url, ['fixturize' => true]);

            $message = $this->controller->Session->read('Message.flash');
            $this->assertEqual($message['message'], "Error: That event does not exist or you don't have access to it", $url);
            $this->assertEqual($this->rubricRelease('grade_release'), $grades, $url);
            $this->assertEqual($this->rubricRelease('comment_release'), $comments, $url);
        }
    }

    private function field(string $model, string $field, int $id)
    {
        return ClassRegistry::init($model)->field($field, [$model.'.id' => $id]);
    }

    function testMarkEventReviewedMarksTheGroupEvent()
    {
        $this->testAction('/evaluations/markEventReviewed', [
            'fixturize' => true,
            'form' => ['group_event_id' => 3, 'mark_reviewed' => 1],
        ]);

        $this->assertEqual($this->field('GroupEvent', 'marked', 3), 'reviewed');
    }

    // instructor2 does not teach course 1, the course of group event 3.
    function testMarkEventReviewedRefusesAGroupEventOfAnotherCourse()
    {
        $this->login = [
            'User' => ['username' => 'instructor2', 'password' => md5('ipeeripeer')],
        ];
        $this->testAction('/evaluations/markEventReviewed', [
            'fixturize' => true,
            'form' => ['group_event_id' => 3, 'mark_reviewed' => 1],
        ]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], "Error: That event does not exist or you don't have access to it");
        $this->assertEqual($this->field('GroupEvent', 'marked', 3), 'not reviewed');
    }

    function testMarkEventReviewedUnknownGroupEventFails()
    {
        $this->testAction('/evaluations/markEventReviewed', [
            'fixturize' => true,
            'form' => ['group_event_id' => 999, 'mark_reviewed' => 1],
        ]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: That group event does not exist.');
    }

    // Save Changes on the Detail page of group event 3 releases only comments
    // of that group event. Rubric evaluation 3 (evaluator 7, evaluatee 5) and
    // its detail 7 are in group event 3; rubric evaluation 1 and its detail 1
    // are in group event 4.
    function testSaveChangesReleasesOnlyCommentsOfTheGroupEvent()
    {
        $this->testAction('/evaluations/markCommentRelease', [
            'fixturize' => true,
            'form' => [
                'group_event_id' => 3, 'evaluatee' => 5, 'submit' => 'Save Changes',
                'releaseGeneralCom' => [7], 'releaseComments' => [7, 1],
            ],
        ]);

        $this->assertEqual($this->field('EvaluationRubric', 'comment_release', 3), 1);
        $this->assertEqual($this->field('EvaluationRubricDetail', 'comment_release', 7), 1);
        $this->assertEqual($this->field('EvaluationRubricDetail', 'comment_release', 1), 0);
    }

    // Rubric evaluation 1 (evaluator 31, evaluatee 32) is in group event 4,
    // not in group event 3.
    function testSaveChangesDoesNotReleaseAGeneralCommentOfAnotherGroupEvent()
    {
        $this->testAction('/evaluations/markCommentRelease', [
            'fixturize' => true,
            'form' => [
                'group_event_id' => 3, 'evaluatee' => 32, 'submit' => 'Save Changes',
                'releaseGeneralCom' => [31],
            ],
        ]);

        $this->assertEqual($this->field('EvaluationRubric', 'comment_release', 1), 0);
    }

    // Simple event 6 has evaluations in group event 7 and none in group
    // event 8.
    function testChangeAllGradeReleaseSetsNoneForAGroupEventWithoutEvaluations()
    {
        $this->testAction('/evaluations/changeAllGradeRelease/6;1', ['fixturize' => true]);

        $this->assertEqual($this->field('GroupEvent', 'grade_release_status', 7), 'All');
        $this->assertEqual($this->field('GroupEvent', 'grade_release_status', 8), 'None');
    }

    // A list of group event ids reaches only the first one, the one that was
    // checked. Detail 1 is in group event 4.
    function testSaveChangesUsesOnlyTheCheckedGroupEvent()
    {
        $this->testAction('/evaluations/markCommentRelease', [
            'fixturize' => true,
            'form' => [
                'group_event_id' => [3, 4], 'evaluatee' => 5, 'submit' => 'Save Changes',
                'releaseComments' => [7, 1],
            ],
        ]);

        $this->assertEqual($this->field('EvaluationRubricDetail', 'comment_release', 7), 1);
        $this->assertEqual($this->field('EvaluationRubricDetail', 'comment_release', 1), 0);
    }

    // Mixed event 3: evaluation 1 (evaluatee 5) is in group event 5,
    // evaluation 3 in group event 6. Detail 1 belongs to evaluation 1,
    // detail 13 to evaluation 3.
    function testMixedSaveChangesReleasesOnlyCommentsOfTheGroupEvent()
    {
        $this->testAction('/evaluations/markCommentRelease', [
            'fixturize' => true,
            'form' => [
                'group_event_id' => 5, 'evaluatee' => 5, 'submit' => 'Save Changes',
                'releaseComments' => [1, 13],
            ],
        ]);

        $this->assertEqual($this->field('EvaluationMixevalDetail', 'comment_release', 1), 1);
        $this->assertEqual($this->field('EvaluationMixevalDetail', 'comment_release', 13), 0);
    }

    // The Self-Evaluation panel posts evaluatee 0.
    function testMixedSaveChangesOfTheSelfEvaluationPanelReleasesTheComments()
    {
        $this->testAction('/evaluations/markCommentRelease', [
            'fixturize' => true,
            'form' => [
                'group_event_id' => 5, 'evaluatee' => 0, 'submit' => 'Save Changes',
                'releaseComments' => [6],
            ],
        ]);

        $this->assertEqual($this->field('EvaluationMixevalDetail', 'comment_release', 6), 1);
    }

    function testMarkEventNotReviewedUnmarksTheGroupEvent()
    {
        ClassRegistry::init('GroupEvent')->updateAll(['marked' => "'reviewed'"], ['GroupEvent.id' => 3]);

        $this->testAction('/evaluations/markEventReviewed', [
            'fixturize' => true,
            'form' => ['group_event_id' => 3],
        ]);

        // Group 1 has 4 members, and only member 7 submitted.
        $this->assertEqual($this->field('GroupEvent', 'marked', 3), 'not reviewed');
    }

    // When all 4 members of group 1 submitted, Mark Not Reviewed gives
    // 'to review'. With one submission missing, it does not.
    function testMarkEventNotReviewedWithAllSubmissionsGivesToReview()
    {
        $submission = ClassRegistry::init('EvaluationSubmission');
        foreach ([5, 6, 35] as $userId) {
            $submission->create();
            $submission->save(['EvaluationSubmission' => [
                'event_id' => 2, 'grp_event_id' => 3, 'submitter_id' => $userId,
                'submitted' => 1, 'date_submitted' => '2012-07-13 11:00:00', 'record_status' => 'A',
            ]]);
        }

        $this->testAction('/evaluations/markEventReviewed', [
            'fixturize' => true,
            'form' => ['group_event_id' => 3],
        ]);

        $this->assertEqual($this->field('GroupEvent', 'marked', 3), 'to review');
    }

    function testMarkEventNotReviewedWithASubmissionMissingGivesNotReviewed()
    {
        $submission = ClassRegistry::init('EvaluationSubmission');
        foreach ([5, 6] as $userId) {
            $submission->create();
            $submission->save(['EvaluationSubmission' => [
                'event_id' => 2, 'grp_event_id' => 3, 'submitter_id' => $userId,
                'submitted' => 1, 'date_submitted' => '2012-07-13 11:00:00', 'record_status' => 'A',
            ]]);
        }

        $this->testAction('/evaluations/markEventReviewed', [
            'fixturize' => true,
            'form' => ['group_event_id' => 3],
        ]);

        $this->assertEqual($this->field('GroupEvent', 'marked', 3), 'not reviewed');
    }

    // A survey (event 4) has no comments to release. The seed has no group
    // event for a survey, so the test adds one.
    function testMarkCommentReleaseForASurveyFails()
    {
        $groupEvent = ClassRegistry::init('GroupEvent');
        $groupEvent->create();
        $groupEvent->save(['GroupEvent' => ['group_id' => 1, 'event_id' => 4, 'marked' => 'not reviewed']]);
        $groupEventId = $groupEvent->id;
        $this->testAction('/evaluations/markCommentRelease', [
            'fixturize' => true,
            'form' => ['group_event_id' => $groupEventId, 'submit' => 'Release All Comments'],
        ]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: You can release comments only for simple, rubric and mixed evaluations.');
    }

    // Evaluation saves. In the fixtures, student 5 (redshirt0001) is in
    // group 1 with 6, 7 and the tutor 35; group 2 has 31, 32, 33 and 7.
    // Events 1 (simple), 2 (rubric) and 3 (mixed) are open, have both
    // groups (group events 1-2, 3-4, 5-6) and no self-evaluation.

    private function loginAsStudent()
    {
        $this->login = ['User' => ['username' => 'redshirt0001', 'password' => md5('ipeeripeer')]];
    }

    private function rowCount(string $model): int
    {
        return ClassRegistry::init($model)->find('count', ['recursive' => -1]);
    }

    private function simplePost(array $form = [], int $evaluator = 5): array
    {
        return [
            'fixturize' => true,
            'method' => 'post',
            'form' => $form + [
                'event_id' => 1, 'group_id' => 1, 'course_id' => 1,
                'memberIDs' => [6, 7], 'points' => [150, 50], 'comments' => ['good', 'ok'],
            ],
            'data' => ['Evaluation' => ['evaluator_id' => $evaluator]],
        ];
    }

    private function assertRefused(string $model, int $before)
    {
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Invalid Id');
        $this->assertEqual($this->rowCount($model), $before);
    }

    function testSimpleSaveSavesTheOwnEvaluation()
    {
        $this->loginAsStudent();
        $this->testAction('/evaluations/makeEvaluation/1/1', $this->simplePost());

        $score = ClassRegistry::init('EvaluationSimple')->field('score', [
            'grp_event_id' => 1, 'evaluator' => 5, 'evaluatee' => 6,
        ]);
        $this->assertEqual($score, 150);
    }

    function testSimpleSaveRefusesPostedIdsThatDoNotMatch()
    {
        $cases = [
            'another evaluator' => ['/evaluations/makeEvaluation/1/1', $this->simplePost([], 6)],
            'an evaluatee of another group' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['memberIDs' => [6, 31]])],
            'self without self-evaluation' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['memberIDs' => [5, 6]])],
            'a non-integer evaluatee id' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['memberIDs' => [6, '7.5']])],
            'the tutor of the group' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['memberIDs' => [6, 35]])],
            'another event in the form' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['event_id' => 2])],
            'a group the user is not in' => ['/evaluations/makeEvaluation/1/2', $this->simplePost(['group_id' => 2, 'memberIDs' => [31, 32]])],
            'one evaluatee twice' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['memberIDs' => [6, 6], 'points' => [0, 200]])],
            'an evaluatee left out' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['memberIDs' => [6], 'points' => [200], 'comments' => ['good']])],
            'no evaluatees' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['memberIDs' => [], 'points' => [], 'comments' => []])],
            'more points than evaluatees' => ['/evaluations/makeEvaluation/1/1', $this->simplePost(['points' => [100, 50, 50]])],
        ];
        foreach ($cases as $name => [$url, $post]) {
            $before = $this->rowCount('EvaluationSimple');
            $this->loginAsStudent();
            $this->testAction($url, $post);
            $message = $this->controller->Session->read('Message.flash');
            $this->assertEqual($message['message'], 'Error: Invalid Id', $name);
            $this->assertEqual($this->rowCount('EvaluationSimple'), $before, $name);
        }
    }

    function testMakeEvaluationIgnoresAStudentIdFromAStudent()
    {
        $this->loginAsStudent();
        $result = $this->testAction('/evaluations/makeEvaluation/1/1/6', ['return' => 'vars']);

        $this->assertEqual($result['userId'], 5);
        $memberIds = Set::extract('/User/id', $result['groupMembers']);
        $this->assertFalse(in_array(5, array_map('intval', $memberIds), true));
        $this->assertTrue(in_array(6, array_map('intval', $memberIds), true));
    }

    function testRubricSaveRefusesAGroupEventOfAnotherGroup()
    {
        $before = $this->rowCount('EvaluationRubric');
        $this->loginAsStudent();
        $this->testAction('/evaluations/makeEvaluation/2/1', [
            'fixturize' => true,
            'method' => 'post',
            'form' => [
                'event_id' => 2, 'group_id' => 1, 'group_event_id' => 4, 'rubric_id' => 1,
                'memberIDs' => [6, 7], '6' => 'Submit',
                'selected_lom_6_1' => 1, 'selected_lom_6_2' => 1, 'selected_lom_6_3' => 1,
                '6comments' => ['', '', ''],
            ],
            'data' => ['Evaluation' => ['evaluator_id' => 5]],
        ]);

        $this->assertRefused('EvaluationRubric', $before);
    }

    function testCompleteRubricRefusesAnotherEvaluator()
    {
        $before = $this->rowCount('EvaluationSubmission');
        $this->loginAsStudent();
        $this->testAction('/evaluations/completeEvaluationRubric', [
            'fixturize' => true,
            'method' => 'post',
            'form' => ['event_id' => 2, 'group_id' => 1, 'group_event_id' => 3, 'rubric_id' => 1],
            'data' => ['Evaluation' => ['evaluator_id' => 6]],
        ]);

        $this->assertRefused('EvaluationSubmission', $before);
        $this->assertEqual($this->field('GroupEvent', 'marked', 3), 'not reviewed');
    }

    function testMixevalSaveRefusesARowOfAnotherEvaluator()
    {
        $before = $this->rowCount('EvaluationMixeval');
        $row = ['event_id' => 3, 'group_id' => 1, 'group_event_id' => 5, 'evaluatee_id' => 6, 'evaluator_id' => 6];
        $this->loginAsStudent();
        $this->testAction('/evaluations/makeEvaluation/3/1', [
            'fixturize' => true,
            'method' => 'post',
            'data' => [
                'data' => ['submitter_id' => 5, 'event_id' => 3, 'template_id' => 1, 'grp_event_id' => 5, 'members' => 3],
                6 => ['Evaluation' => $row, 'EvaluationMixeval' => [1 => ['selected_lom' => 1, 'grade' => 1]]],
            ],
        ]);

        $this->assertRefused('EvaluationMixeval', $before);
    }

    private function closeEvent(int $eventId, int $secondsAgo)
    {
        ClassRegistry::init('Event')->updateAll(
            ['Event.release_date_end' => "'".date('Y-m-d H:i:s', time() - $secondsAgo)."'"],
            ['Event.id' => $eventId]
        );
    }

    // A form that was open before the close can be saved for
    // SAVE_GRACE_SECONDS (30 minutes).
    function testSimpleSaveIsAcceptedInTheGraceTimeAfterTheClose()
    {
        $this->closeEvent(1, 15 * 60);
        $this->loginAsStudent();
        $this->testAction('/evaluations/makeEvaluation/1/1', $this->simplePost());

        $score = ClassRegistry::init('EvaluationSimple')->field('score', [
            'grp_event_id' => 1, 'evaluator' => 5, 'evaluatee' => 6,
        ]);
        $this->assertEqual($score, 150);
    }

    function testSimpleSaveIsRefusedAfterTheGraceTime()
    {
        $this->closeEvent(1, 45 * 60);
        $before = $this->rowCount('EvaluationSimple');
        $this->loginAsStudent();
        $this->testAction('/evaluations/makeEvaluation/1/1', $this->simplePost());

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Evaluation is unavailable');
        $this->assertEqual($this->rowCount('EvaluationSimple'), $before);
    }

    // Staff cannot fill in an evaluation for a student either.
    // instructor1 (user 2) teaches course 1; root is a superadmin.
    private function loginAs(string $username)
    {
        $this->login = ['User' => ['username' => $username, 'password' => md5('ipeeripeer')]];
    }

    function testStaffCannotOpenTheFormOfAStudent()
    {
        foreach (['instructor1', 'root'] as $username) {
            $this->loginAs($username);
            $result = $this->testAction('/evaluations/makeEvaluation/1/1/5', ['return' => 'vars']);

            $message = $this->controller->Session->read('Message.flash');
            $this->assertEqual($message['message'], 'Error: Invalid Id', $username);
            $this->assertFalse(isset($result['groupMembers']), $username);
        }
    }

    function testStaffCannotSaveForAStudent()
    {
        $cases = [
            'instructor, student id in the URL' => ['instructor1', '/evaluations/makeEvaluation/1/1/5'],
            'superadmin, student id in the URL' => ['root', '/evaluations/makeEvaluation/1/1/5'],
            'instructor, student only as the posted evaluator' => ['instructor1', '/evaluations/makeEvaluation/1/1'],
        ];
        foreach ($cases as $name => [$username, $url]) {
            $before = $this->rowCount('EvaluationSimple');
            $this->loginAs($username);
            $this->testAction($url, $this->simplePost());
            $message = $this->controller->Session->read('Message.flash');
            $this->assertEqual($message['message'], 'Error: Invalid Id', $name);
            $this->assertEqual($this->rowCount('EvaluationSimple'), $before, $name);
        }
    }

    function testStaffCannotCompleteARubricForAStudent()
    {
        $before = $this->rowCount('EvaluationSubmission');
        $this->loginAs('instructor1');
        $this->testAction('/evaluations/completeEvaluationRubric', [
            'fixturize' => true,
            'method' => 'post',
            'form' => ['event_id' => 2, 'group_id' => 1, 'group_event_id' => 3, 'rubric_id' => 1, 'student_id' => 5],
            'data' => ['Evaluation' => ['evaluator_id' => 5]],
        ]);

        $this->assertRefused('EvaluationSubmission', $before);
    }

    function testCompleteRubricRefusesAStudentIdFromAStudent()
    {
        $before = $this->rowCount('EvaluationSubmission');
        $this->loginAsStudent();
        $this->testAction('/evaluations/completeEvaluationRubric', [
            'fixturize' => true,
            'method' => 'post',
            'form' => ['event_id' => 2, 'group_id' => 1, 'group_event_id' => 3, 'rubric_id' => 1, 'student_id' => 6],
            'data' => ['Evaluation' => ['evaluator_id' => 6]],
        ]);

        $this->assertRefused('EvaluationSubmission', $before);
    }

    function testStudentCannotSaveForAClassmate()
    {
        $before = $this->rowCount('EvaluationSimple');
        $this->loginAsStudent();
        $this->testAction('/evaluations/makeEvaluation/1/1/6', $this->simplePost(['memberIDs' => [5, 7]], 6));

        $this->assertRefused('EvaluationSimple', $before);
    }
}
