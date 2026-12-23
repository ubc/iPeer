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
App::import('Controller', 'Courses');
require_once dirname(__FILE__) . '/../libs/audit_recorder.php';

// mock instead of needing to create a new controller for every test
Mock::generatePartial('CoursesController',
    'MockCoursesController',
    array('isAuthorized', 'render', 'redirect', '_stop', 'header'));

/**
 * CoursesControllerTest Course controller test case
 *
 * @uses ExtendedAuthTestCase
 * @package Tests
 * @author  Pan Luo <pan.luo@ubc.ca>
 */
class CoursesControllerTest extends ExtendedAuthTestCase
{
    public $controller = null;
    private ?string $expectedRedirect = null;
    private ?string $uploadedFile = null;

    // testAction() rebuilds the mock, so an expectation set before it is lost.
    public function afterLogin($controller)
    {
        parent::afterLogin($controller);
        if ($this->expectedRedirect !== null) {
            $controller->expectOnce('redirect', [$this->expectedRedirect]);
        }
        if ($this->uploadedFile !== null) {
            $controller->FileUpload = new class($this->uploadedFile) {
                public bool $success = true;
                public string $uploadDir;
                public string $finalFile;

                public function __construct(string $file)
                {
                    $this->uploadDir = dirname($file);
                    $this->finalFile = basename($file);
                }

                public function removeFile(string $file): void
                {
                    unlink($file);
                }

                // the settings of beforeFilter()
                public function __call($name, $args)
                {
                }
            };
        }
    }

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
        'app.survey_input', 'app.user_oauths', 'app.email_schedule'
    );

    //public $testMethods = array('testIndexNoPermission');

    private $fixtureIndex = array(
        array(
            'Course' => array(
                'id' => 1,
                'course' => 'MECH 328',
                'title' => 'Mechanical Engineering Design Project',
                'term' => null,
                'created' => 'Tue, Jun 20, 2006 2:14 pm',
                'creator_id' => 1,
                'record_status' => 'A',
                'creator' => 'Super Admin'
            ),
            '!Custom' => array('event_count' => 17, 'edit' => '<span class="edit-link">Edit</span>'),
        ),
        array(
            'Course' => array(
                'id' => 2,
                'course' => 'APSC 201',
                'title' => 'Technical Communication',
                'term' => null,
                'created' => 'Tue, Jun 20, 2006 2:15 pm',
                'creator_id' => 1,
                'record_status' => 'A',
                'creator' => 'Super Admin'
            ),
            '!Custom' => array('event_count' => 0, 'edit' => '<span class="edit-link">Edit</span>'),
        ),
        array(
            'Course' => array(
                'id' => 3,
                'course' => 'CPSC 101',
                'title' => 'Connecting with Computer Science',
                'term' => null,
                'created' => 'Tue, Jun 20, 2006 12:00 am',
                'creator_id' => 1,
                'record_status' => 'I',
                'creator' => 'Super Admin'
            ),
            '!Custom' => array('event_count' => 0, 'edit' => '<span class="edit-link">Edit</span>'),
        ),
        array(
            'Course' => array(
                'id' => 4,
                'course' => 'CPSC 404',
                'title' => 'Advanced Software Engineering',
                'term' => null,
                'created' => 'Mon, Dec 15, 2014 12:00 am',
                'creator_id' => 1,
                'record_status' => 'A',
                'creator' => 'Super Admin'
            ),
            '!Custom' => array('event_count' => 0, 'edit' => '<span class="edit-link">Edit</span>'),
        ),
    );

    private $fixtureView = array(
        'Course' => array(
            array(
                'id' => '1',
                'course' => 'MECH 328',
                'title' => 'Mechanical Engineering Design Project',
                'record_status' => 'A',
                'homepage' => 'http://www.mech.ubc.ca',
                'created' => '2006-06-20 14:14:45',
                'modified' => '2006-06-20 14:14:45',
                'creator' => 'Super Admin',
                'updater' => null,
                'student_count' => 13,
            ),
            array (
                'id' => '2',
                'course' => 'APSC 201',
                'title' => 'Technical Communication',
                'record_status' => 'A',
                'homepage' => 'http://www.apsc.ubc.ca',
                'created' => '2006-06-20 14:15:38',
                'modified' => '2006-06-20 14:39:31',
                'creator' => 'Super Admin',
                'updater' => null,
                'student_count' => 15,
            ),
        ),
        'Instructor' => array(
            array(
                'id' => '2',
                'username' => 'instructor1',
                'password' => 'b17c3f638781ecd22648b509e138c00f',
                'first_name' => 'Instructor',
                'last_name' => '1',
                'student_no' => null,
                'title' => 'Instructor',
                'email' => 'instructor1@email',
                'last_login' => null,
                'last_logout' => null,
                'last_accessed' => null,
                'record_status' => 'A',
                'creator_id' => '1',
                'created' => '2006-06-19 16:25:24',
                'updater_id' => null,
                'modified' => '2006-06-19 16:25:24',
                'lti_id' => null,
                'full_name' => 'Instructor 1',
                'student_no_with_full_name' => 'Instructor 1',
                'creator' => 'Super Admin',
                'updater' => null,
                'UserCourse' => array (
                    'id' => '1',
                    'user_id' => '2',
                    'course_id' => '1',
                    'access_right' => 'A',
                    'record_status' => 'A',
                    'creator_id' => '0',
                    'created' => '2006-06-20 14:14:45',
                    'updater_id' => null,
                    'modified' => '2006-06-20 14:14:45',
                ),
            ),
            array (
                'id' => '3',
                'username' => 'instructor2',
                'password' => 'b17c3f638781ecd22648b509e138c00f',
                'first_name' => 'Instructor',
                'last_name' => '2',
                'student_no' => null,
                'title' => 'Professor',
                'email' => '',
                'last_login' => null,
                'last_logout' => null,
                'last_accessed' => null,
                'record_status' => 'A',
                'creator_id' => '1',
                'created' => '2006-06-20 14:17:02',
                'updater_id' => null,
                'modified' => '2006-06-20 14:17:02',
                'lti_id' => null,
                'full_name' => 'Instructor 2',
                'student_no_with_full_name' => 'Instructor 2',
                'creator' => 'Super Admin',
                'updater' => null,
                'UserCourse' =>
                array (
                    'id' => '2',
                    'user_id' => '3',
                    'course_id' => '2',
                    'access_right' => 'A',
                    'record_status' => 'A',
                    'creator_id' => '0',
                    'created' => '2006-06-20 14:39:31',
                    'updater_id' => null,
                    'modified' => '2006-06-20 14:39:31',
                ),
            ),
            array (
                'id' => '4',
                'username' => 'instructor3',
                'password' => 'b17c3f638781ecd22648b509e138c00f',
                'first_name' => 'Instructor',
                'last_name' => '3',
                'student_no' => null,
                'title' => 'Assistant Professor',
                'email' => '',
                'last_login' => null,
                'last_logout' => null,
                'last_accessed' => null,
                'record_status' => 'A',
                'creator_id' => '1',
                'created' => '2006-06-20 14:17:53',
                'updater_id' => null,
                'modified' => '2006-06-20 14:17:53',
                'lti_id' => null,
                'full_name' => 'Instructor 3',
                'student_no_with_full_name' => 'Instructor 3',
                'creator' => 'Super Admin',
                'updater' => null,
                'UserCourse' =>
                array (
                    'id' => '3',
                    'user_id' => '4',
                    'course_id' => '2',
                    'access_right' => 'A',
                    'record_status' => 'A',
                    'creator_id' => '0',
                    'created' => '2006-06-20 14:39:31',
                    'updater_id' => null,
                    'modified' => '2006-06-20 14:39:31',
                ),
            ),
        ),
    );

    /**
     * startCase case startup
     *
     * @access public
     * @return void
     */
    public function startCase()
    {
        echo "Start Course controller test.\n";
        $this->defaultLogin = array(
            'User' => array(
                'username' => 'root',
                'password' => md5('ipeeripeer')
            )
        );
    }

    /**
     * endCase case ending
     *
     * @access public
     * @return void
     */
    public function endCase()
    {
    }

    /**
     * startTest prepare tests
     *
     * @access public
     * @return void
     */
    public function startTest($method)
    {
        echo $method.TEST_LB;
        $this->controller = new MockCoursesController();
    }

    /**
     * endTest clean up
     *
     * @access public
     * @return void
     */
    public function endTest($method)
    {
        // defer logout to end of the test as some of the test need check flash
        // message. After logging out, message is destroyed. A test that sends
        // no request has no components to log out of.
        if (isset($this->controller->Auth)) {
            $this->controller->Auth->logout();
        }
        $this->controller = null;
        $this->expectedRedirect = null;
        ClassRegistry::flush();
    }

    public function getController()
    {
        return $this->controller;
    }

    function testIndex()
    {
        $result = $this->testAction('/courses/index', array('return' => 'vars'));
        $expected = array(
            $this->fixtureIndex[1],
            $this->fixtureIndex[2],
            $this->fixtureIndex[3],
            $this->fixtureIndex[0],
        );
        $this->assertEqual($result['paramsForList']['data']['entries'],
            $expected);
    }

    function testIndexNoPermission()
    {
        // test with student account
        $this->login = array(
            'User' => array(
                'username' => 'redshirt0001',
                'password' => md5('ipeeripeer')
            )
        );
        AuditRecorder::start();
        $this->testAction('/courses/index', array('return' => 'result', 'fixturize' => false));
        $this->controller->expectOnce('redirect', array('/home'));
        $this->assertTrue(in_array('access.refused failure, controllers/Courses/index (no permission)', AuditRecorder::stop()));
        $message = $this->controller->Session->read('Message.flash');
        $this->assertPattern('/Access to this page is limited to authorized users/', $message['message']);
    }

    function testIndexFacultyAdminInstructorRareCase() {
        // test courses admin'd (Fac of AppSci) or taught by admin3
        $this->login = array(
            'User' => array(
                'username' => 'admin3',
                'password' => md5('ipeeripeer')
            )
        );
        $result = $this->testAction('/courses/index', array('return' => 'vars'));
        $expected = array(
            $this->fixtureIndex[1],
            $this->fixtureIndex[2],
            $this->fixtureIndex[3],
            $this->fixtureIndex[0],
        );
        $this->assertEqual($result['paramsForList']['data']['entries'],
            $expected);

        // test courses admin'd (Fac of Sci) or taught by admin4
        $this->login = array(
            'User' => array(
                'username' => 'admin4',
                'password' => md5('ipeeripeer')
            )
        );
        $result = $this->testAction('/courses/index', array('return' => 'vars'));
        $expected = array(
            $this->fixtureIndex[1],
            $this->fixtureIndex[2],
            $this->fixtureIndex[0],
        );
        $this->assertEqual($result['paramsForList']['data']['entries'],
            $expected);
    }

    function testView()
    {
        $result1 = $this->testAction('/courses/view/1', array('return' => 'vars'));
        $result2 = $this->testAction('/courses/view/2', array('return' => 'vars'));

        $result = $result1['data'];
        $this->assertEqual($result['Course']['id'], 1);
        $this->assertEqual($result['Course']['course'], $this->fixtureView['Course'][0]['course']);
        $this->assertEqual($result['Course']['student_count'], $this->fixtureView['Course'][0]['student_count']);
        $this->assertEqual(count($result['Instructor']), 1);
        $this->assertEqual($result['Instructor'][0]['id'], $this->fixtureView['Instructor'][0]['id']);

        $result = $result2['data'];
        $this->assertEqual($result['Course']['id'], 2);
        $this->assertEqual($result['Course']['course'], $this->fixtureView['Course'][1]['course']);
        $this->assertEqual($result['Course']['student_count'], $this->fixtureView['Course'][1]['student_count']);
        $this->assertEqual(count($result['Instructor']), 3);
        $this->assertEqual($result['Instructor'][0]['id'], $this->fixtureView['Instructor'][1]['id']);
        $this->assertEqual($result['Instructor'][1]['id'], $this->fixtureView['Instructor'][2]['id']);
    }

    function testViewInvalidId()
    {
        // test invalid course id
        $this->testAction('/courses/view/9999', array('return' => 'vars'));
        $this->controller->expectOnce('redirect', array('index'));
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course does not exist or you do not have permission to view this course.');
    }

    function testViewNotMyCourse()
    {
        // test with student account
        $this->login = array(
            'User' => array(
                'username' => 'instructor2',
                'password' => md5('ipeeripeer')
            )
        );
        $this->testAction('/courses/view/1', array('return' => 'vars'));
        $this->controller->expectOnce('redirect', array('index'));
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course does not exist or you do not have permission to view this course.');
    }

    function testHome()
    {
        $result = $this->testAction('/courses/home/1', array('return' => 'vars'));

        $this->assertEqual($result['data']['Course']['student_count'], 13);
        $this->assertEqual($result['data']['Course']['id'], $this->fixtureView['Course'][0]['id']);
        $this->assertEqual($result['data']['Course']['id'], $this->fixtureView['Course'][0]['id']);
        $this->assertEqual($result['data']['Course']['course'], $this->fixtureView['Course'][0]['course']);
        $this->assertEqual($result['data']['Course']['title'], $this->fixtureView['Course'][0]['title']);
        $this->assertEqual(count($result['data']['Group']), 2);
        $this->assertEqual(count($result['data']['Event']), 17);
        $this->assertEqual($result['title_for_layout'], $this->fixtureView['Course'][0]['course'].' - '.$this->fixtureView['Course'][0]['title']);
    }

    function testHomeInvalidId()
    {
        // test invalid course id
        $this->testAction('/courses/home/9999', array('return' => 'result'));
        $this->controller->expectOnce('redirect', array('index'));
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course does not exist or you do not have permission to view this course.');
    }

    function testHomeNotMyCourse()
    {
        // test with instructor account
        $this->login = array(
            'User' => array(
                'username' => 'instructor2',
                'password' => md5('ipeeripeer')
            )
        );
        $this->testAction('/courses/home/1', array('return' => 'vars'));
        $this->controller->expectOnce('redirect', array('index'));
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course does not exist or you do not have permission to view this course.');
    }

    function testAdd()
    {
        $result = $this->testAction('/courses/add', array('return' => 'vars'));

        $this->assertEqual(count($result['departments']), 3);
        $this->assertEqual($result['statusOptions'], array( 'A' => 'Active', 'I' => 'Inactive'));
        $this->assertEqual(count($result['instructors']), 3);
        $this->assertEqual($result['title_for_layout'], 'Add Course');
    }

    function testAddWithData()
    {
        $data = array(
            'Course' => array(
                'course' => 'test',
                'title' => 'Some Course',
                'record_status' => 'A',
                'homepage' => 'http://www.ubc.ca'
            ),
            'Instructor' => array(
                'Instructor' => array(2)
            ),
            'Department' => array(
                'Department' => array(2)
            ),
        );

        AuditRecorder::start();
        $this->testAction(
            '/courses/add',
            array('fixturize' => true, 'data' => $data, 'method' => 'post')
        );
        $lines = AuditRecorder::stop();
        $this->controller->expectOnce('redirect', array('index'));

        $courseModel = ClassRegistry::init('Course');
        $found = $courseModel->find('first', array( 'conditions' => array('course' => $data['Course']['course'])));
        $this->assertNotNull($found);
        $id = $found['Course']['id'];
        $this->assertEqual($lines, [
            "course.add success, course $id",
            "course.role.change success, user 2 in course $id: none -> role 3",
        ]);
        $this->assertEqual($found['Course']['title'], $data['Course']['title']);
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Course created!');
    }

    function testAddWithExistingCourse()
    {
        $data = array(
            'Course' => array(
                'course' => 'MECH 328',
                'title' => 'Some Course',
                'record_status' => 'A',
                'homepage' => 'http://www.ubc.ca'
            ),
            'Instructor' => array(
                'Instructor' => array(2)
            ),
            'Department' => array(
                'Department' => array(2)
            ),
        );

        $this->testAction(
            '/courses/add',
            array('fixturize' => true, 'data' => $data, 'method' => 'post')
        );

        $courseModel = ClassRegistry::init('Course');
        $count = $courseModel->find('count', array( 'conditions' => array('course' => $data['Course']['course'])));
        $this->assertEqual($count, 1);
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Add course failed.');
    }

    function testEdit()
    {
        $result = $this->testAction('/courses/edit/1', array('return' => 'vars'));

        $this->assertEqual(count($result['departments']), 3);
        $this->assertEqual($result['statusOptions'], array( 'A' => 'Active', 'I' => 'Inactive'));
        $this->assertEqual(count($result['instructors']), 3);
        $this->assertEqual($this->controller->data['Course']['course'], $this->fixtureView['Course'][0]['course']);
        $this->assertEqual($this->controller->data['Course']['course'], $this->fixtureView['Course'][0]['course']);
        $this->assertEqual(count($this->controller->data['Instructor']['Instructor']), 1);
        $this->assertEqual($this->controller->data['Instructor'][0]['id'], 2);
    }

    function testEditWithData()
    {
        $data = array(
            'Course' => array(
                'id' => 1,
                'course' => 'test',
                'title' => 'Some Course',
                'record_status' => 'A',
                'homepage' => 'http://www.ubc.ca'
            ),
            'Instructor' => array(
                'Instructor' => array(2)
            ),
            'Department' => array(
                'Department' => array(3)
            ),
        );

        $this->expectedRedirect = 'home/1';
        $result = $this->testAction(
            '/courses/edit/1',
            array('fixturize' => true, 'data' => $data, 'method' => 'post')
        );

        $courseModel = ClassRegistry::init('Course');
        $course = $courseModel->find('all', array( 'conditions' => array('course' => $data['Course']['course']), 'contain' => array('Instructor', 'Department')));
        $this->assertEqual(count($course), 1);
        $course = $course[0];
        $this->assertEqual($course['Course']['id'], $data['Course']['id']);
        $this->assertEqual($course['Course']['title'], $data['Course']['title']);
        $this->assertEqual($course['Course']['record_status'], $data['Course']['record_status']);
        $this->assertEqual($course['Course']['homepage'], $data['Course']['homepage']);

        $this->assertEqual(count($course['Department']), 1);
        $this->assertEqual($course['Department'][0]['id'], 3);
        $this->assertEqual(count($course['Instructor']), 1);
        $this->assertEqual($course['Instructor'][0]['id'], 2);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'The course was updated successfully.');
    }

    function testEditSavingToExistingCourse()
    {
        $data = array(
            'Course' => array(
                'id' => 1,
                'course' => 'CPSC 101',
                'title' => 'Some Course',
                'record_status' => 'A',
                'homepage' => 'http://www.ubc.ca'
            ),
            'Instructor' => array(
                'Instructor' => array(2)
            ),
            'Department' => array(
                'Department' => array(3)
            ),
        );
        $result = $this->testAction(
            '/courses/edit/1',
            array('fixturize' => true, 'data' => $data, 'method' => 'post')
        );

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course edits could not be saved.');
    }

    function testEditOthersCourse()
    {
        // test with instructor account
        $this->login = array(
            'User' => array(
                'username' => 'instructor2',
                'password' => md5('ipeeripeer')
            )
        );
        $data = array(
            'Course' => array(
                'id' => 1,
                'course' => 'test',
                'title' => 'Some Course',
                'record_status' => 'A',
                'homepage' => 'http://www.ubc.ca'
            ),
            'Instructor' => array(
                'Instructor' => array(2)
            ),
            'Department' => array(
                'Department' => array(3)
            ),
        );
        $this->controller->expectAt(0, 'redirect', array('index'));
        $result = $this->testAction(
            '/courses/edit/1',
            array('fixturize' => true, 'data' => $data, 'method' => 'post')
        );
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course does not exist or you do not have permission to view this course.');
    }

    private function postCourse(string $url, string $username, array $data): void
    {
        $this->login = ['User' => ['username' => $username, 'password' => md5('ipeeripeer')]];
        $this->testAction($url, ['fixturize' => true, 'method' => 'post', 'data' => $data]);
    }

    private function flashText(): string
    {
        return (string) $this->controller->Session->read('Message.flash')['message'];
    }

    private function courseTitle(int $id): string
    {
        return ClassRegistry::init('Course')->field('title', ['Course.id' => $id]);
    }

    /**
     * The ids linked to a course, sorted: users, or departments.
     */
    private function linked(string $model, int $courseId, string $field = 'user_id'): array
    {
        $ids = ClassRegistry::init($model)->find('list', [
            'conditions' => ["$model.course_id" => $courseId],
            'fields' => [$field],
        ]);
        sort($ids);
        return $ids;
    }

    function testEditSavesOnlyTheFormFieldsOfTheCourseInTheUrl()
    {
        $title = $this->courseTitle(2);
        $instructors = $this->linked('UserCourse', 2);
        $students = $this->linked('UserEnrol', 1);
        $this->assertTrue(count($students) > 1);

        $this->postCourse('/courses/edit/1', 'instructor1', [
            'Course' => ['id' => '2', 'course' => 'MECH 328', 'title' => 'Changed', 'creator_id' => '2'],
            'Instructor' => ['Instructor' => ['2']],
            'Department' => ['Department' => ['1']],
            'Enrol' => ['Enrol' => ['5']],
        ]);
        $this->assertEqual($this->flashText(), 'The course was updated successfully.');
        $this->assertEqual($this->courseTitle(1), 'Changed');
        $this->assertEqual($this->courseTitle(2), $title);
        $this->assertEqual($this->linked('UserCourse', 2), $instructors);
        $this->assertEqual($this->linked('UserEnrol', 1), $students);
        $this->assertEqual(ClassRegistry::init('Course')->field('creator_id', ['Course.id' => 1]), 1);
    }

    // The course page would refuse them, which is not a refused request to log.
    function testEditByAnInstructorWhoLeavesTheCourseGoesToTheList()
    {
        $this->expectedRedirect = 'index';
        AuditRecorder::start();
        $this->postCourse('/courses/edit/1', 'instructor1', [
            'Course' => ['course' => 'MECH 328', 'title' => 'Changed'],
            'Instructor' => ['Instructor' => ['3']],
            'Department' => ['Department' => ['1']],
        ]);
        $this->assertEqual($this->flashText(), 'The course was updated successfully.');
        $this->assertFalse(in_array(2, $this->linked('UserCourse', 1)));
        $refusals = array_filter(AuditRecorder::stop(), fn($line) => str_starts_with($line, 'access.refused'));
        $this->assertEqual($refusals, []);
    }

    function testRefusedCourseIsLogged()
    {
        // instructor1 does not teach course 2
        AuditRecorder::start();
        $this->postCourse('/courses/edit/2', 'instructor1', ['Course' => ['title' => 'Changed']]);
        $this->assertEqual(AuditRecorder::stop(), ['access.refused failure, course 2 (no access, or it does not exist)']);
    }

    function testRefusedCourseIdThatIsNotANumberIsLogged()
    {
        AuditRecorder::start();
        $this->login = ['User' => ['username' => 'instructor1', 'password' => md5('ipeeripeer')]];
        $this->testAction('/courses/home/2abc', ['fixturize' => true, 'method' => 'get']);
        $this->assertEqual(AuditRecorder::stop(), ['access.refused failure, course (not a number) (no access, or it does not exist)']);
    }

    // The dispatcher checks that the action exists only after the
    // permission check, so a refused request can name any action.
    function testRefusedPermissionNamesOnlyActionsThatExist()
    {
        $lines = [];
        foreach (['index', 'nosuchaction/123456789', 'index<b>'] as $action) {
            $this->login = ['User' => ['username' => 'redshirt0001', 'password' => md5('ipeeripeer')]];
            AuditRecorder::start();
            try {
                $this->testAction("/courses/$action", ['fixturize' => false, 'method' => 'get']);
            } catch (Error $e) {
                // the test runner, unlike the dispatcher, calls the missing action
            }
            // the action itself still runs in a test, so keep the permission lines only
            $lines = array_merge($lines, preg_grep('#^access\.refused failure, controllers/#', AuditRecorder::stop()));
        }
        $this->assertEqual($lines, [
            'access.refused failure, controllers/Courses/index (no permission)',
            'access.refused failure, controllers/Courses/(unknown) (no permission)',
            'access.refused failure, controllers/Courses/(unknown) (no permission)',
        ]);
    }

    function testAddAlwaysCreatesACourse()
    {
        $title = $this->courseTitle(2);
        $instructors = $this->linked('UserCourse', 2);

        $this->postCourse('/courses/add', 'instructor1', [
            'Course' => ['id' => '2', 'course' => 'NEW 100', 'title' => 'New'],
        ]);
        $this->assertEqual($this->flashText(), 'Course created!');
        $this->assertEqual($this->courseTitle(2), $title);
        $this->assertEqual($this->linked('UserCourse', 2), $instructors);

        $id = (int) ClassRegistry::init('Course')->field('id', ['course' => 'NEW 100']);
        $this->assertTrue($id > 4);
        $this->assertEqual($this->linked('UserCourse', $id), [2]);
        // Without a selection, the departments come from the instructor's faculty.
        $this->assertEqual($this->linked('CourseDepartment', $id, 'department_id'), [1, 2]);
    }

    /**
     * User 5 is a student of course 1, so neither list offers them.
     */
    function testEditSavesOnlyListedPeople()
    {
        $tutors = $this->linked('UserTutor', 1);
        AuditRecorder::start();
        $this->postCourse('/courses/edit/1', 'instructor1', [
            'Course' => ['course' => 'MECH 328', 'title' => 'Changed'],
            'Instructor' => ['Instructor' => ['2', '3', '5']],
            'Tutor' => ['Tutor' => ['35', '5']],
        ]);
        $lines = AuditRecorder::stop();
        $expected = ['course.role.change success, user 3 in course 1: none -> role 3'];
        foreach (array_diff($tutors, [35]) as $id) {
            $expected[] = "course.role.change success, user $id in course 1: role 4 -> none";
        }
        sort($lines);
        sort($expected);
        $this->assertEqual($lines, $expected);
        $this->assertEqual($this->linked('UserCourse', 1), [2, 3]);
        $this->assertEqual($this->linked('UserTutor', 1), [35]);
    }

    function testEditKeepsThePeopleWhenTheSaveFails()
    {
        $tutors = $this->linked('UserTutor', 1);
        $this->assertTrue(count($tutors) > 0);

        // Another course has this name.
        $this->postCourse('/courses/edit/1', 'root', ['Course' => ['course' => 'CPSC 101']]);
        $this->assertEqual($this->flashText(), 'Error: Course edits could not be saved.');
        $this->assertEqual($this->linked('UserCourse', 1), [2]);
        $this->assertEqual($this->linked('UserTutor', 1), $tutors);
    }

    // The text of a Canvas course can be longer than the columns.
    function testAddNamesTheTextThatIsTooLong()
    {
        foreach (['course' => 80, 'title' => 80, 'term' => 50] as $field => $length) {
            $course = ['course' => 'NEW 100', 'title' => 'Writing: Part 1', 'term' => '2026 W1'];
            $course[$field] = str_repeat('é', $length + 1);
            $this->postCourse('/courses/add', 'root', ['Course' => $course]);
            $this->assertEqual($this->flashText(), 'Add course failed.');
            $errors = $this->controller->Course->validationErrors;
            $this->assertEqual(array_keys($errors), [$field]);
            $this->assertPattern("/at most $length characters/", $errors[$field] ?? '');
        }
        $course = ['course' => str_repeat('é', 80), 'title' => str_repeat('é', 80), 'term' => str_repeat('é', 50)];
        $this->postCourse('/courses/add', 'root', ['Course' => $course]);
        $this->assertEqual($this->flashText(), 'Course created!');
    }

    /**
     * A course from Canvas can have instructors of a faculty that admin2 is
     * not in, so the normal list has only instructor2 (user 3).
     */
    function testAddFromCanvasKeepsInstructorsOfOtherFaculties()
    {
        $data = [
            'Course' => ['course' => 'MECH 328', 'title' => 'New', 'canvas_id' => '777'],
            'Instructor' => ['Instructor' => ['2', '4']],
        ];
        $this->postCourse('/courses/add', 'admin2', $data);
        $this->assertEqual($this->flashText(), 'Add course failed.');
        $listed = array_keys($this->controller->viewVars['instructors']);
        $this->assertEqual(array_diff([2, 4], $listed), []);

        $data['Course']['course'] = 'NEW 100';
        $this->postCourse('/courses/add', 'admin2', $data);
        $this->assertEqual($this->flashText(), 'Course created!');
        $course = ClassRegistry::init('Course')->find('first', [
            'conditions' => ['course' => 'NEW 100'], 'recursive' => -1,
        ])['Course'];
        $this->assertEqual($course['canvas_id'], '777');
        $this->assertEqual($this->linked('UserCourse', (int) $course['id']), [2, 4]);
    }

    /**
     * The Canvas course is not in the list of root, who has no Canvas courses.
     */
    function testEditKeepsTheLinkedCanvasCourse()
    {
        $canvasId = fn() => ClassRegistry::init('Course')->field('canvas_id', ['Course.id' => 1]);
        foreach (['777' => '777', '' => '777', "'-x-'" => '777', '888' => '888'] as $posted => $stored) {
            $this->postCourse('/courses/edit/1', 'root', [
                'Course' => ['course' => 'MECH 328', 'canvas_id' => (string) $posted],
            ]);
            $this->assertEqual($canvasId(), $stored);
        }
    }

    function testEditByAFacultyAdmin()
    {
        $tutors = $this->linked('UserTutor', 1);
        $this->postCourse('/courses/edit/1', 'admin1', [
            'Course' => ['course' => 'MECH 328', 'title' => 'Changed'],
            'Instructor' => ['Instructor' => ['4']],
            'Tutor' => ['Tutor' => $tutors],
            'Department' => ['Department' => ['2']],
        ]);
        $this->assertEqual($this->flashText(), 'The course was updated successfully.');
        $this->assertEqual($this->courseTitle(1), 'Changed');
        $this->assertEqual($this->linked('UserCourse', 1), [4]);
        $this->assertEqual($this->linked('UserTutor', 1), $tutors);
        $this->assertEqual($this->linked('CourseDepartment', 1, 'department_id'), [2]);
    }

    function testEditRemovesTheLastInstructorAndTutor()
    {
        // The form posts no list when it is empty.
        $this->postCourse('/courses/edit/1', 'root', ['Course' => ['course' => 'MECH 328']]);
        $this->assertEqual($this->flashText(), 'The course was updated successfully.');
        $this->assertEqual($this->linked('UserCourse', 1), []);
        $this->assertEqual($this->linked('UserTutor', 1), []);
    }

    /**
     * instructor1 sees the departments of faculty 1 only: 1 and 2.
     */
    function testEditKeepsDepartmentsTheFormDoesNotList()
    {
        ClassRegistry::init('CourseDepartment')->insertCourses(1, [3]);
        $this->assertEqual($this->linked('CourseDepartment', 1, 'department_id'), [1, 3]);

        $this->postCourse('/courses/edit/1', 'instructor1', [
            'Course' => ['course' => 'MECH 328'],
            'Instructor' => ['Instructor' => ['2']],
            'Department' => ['Department' => ['2']],
        ]);
        $this->assertEqual($this->linked('CourseDepartment', 1, 'department_id'), [2, 3]);
    }

    function testDelete()
    {
        $courseModel = ClassRegistry::init('Course');

        AuditRecorder::start();
        $result = $this->testAction(
            '/courses/delete/1',
            array('fixturize' => true, 'method' => 'post', 'data' => array(
                'Course' => array('confirm' => '1'),
            ))
        );

        $found = $courseModel->find('first', array('conditions' => array('id' => 1)));
        $this->assertFalse($found);
        $instructors = $courseModel->UserCourse->find('all', array('conditions' => array('course_id' => 1)));
        $this->assertFalse($instructors);
        $students = $courseModel->UserEnrol->find('all', array('conditions' => array('course_id' => 1)));
        $this->assertFalse($students);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'The course was deleted successfully.');
        $this->assertEqual(AuditRecorder::stop(), ['course.delete success, course 1']);
    }

    /*function testMove()
    {
        //TODO
    }*/

    function testDeleteNonExistingCourse()
    {
        $result = $this->testAction(
            '/courses/delete/999',
            array('fixturize' => true, 'method' => 'get')
        );
        $this->controller->expectOnce('redirect', array('index'));

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course does not exist or you do not have permission to view this course.');
    }

    function testDeleteOthersCourse()
    {
        // test with instructor account
        $this->login = array(
            'User' => array(
                'username' => 'instructor2',
                'password' => md5('ipeeripeer')
            )
        );
        $this->testAction(
            '/courses/delete/1',
            array('fixturize' => true, 'method' => 'get')
        );
        $this->controller->expectOnce('redirect', array('index'));

        // course should not be deleted
        $courseModel = ClassRegistry::init('Course');
        $found = $courseModel->find('first', array( 'conditions' => array('id' => 1)));
        $this->assertTrue(array_key_exists('Course', $found));

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course does not exist or you do not have permission to view this course.');
    }

    private function ajaxOptions(array $get): array|null
    {
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_GET = $get;
        try {
            $result = $this->testAction('/courses/ajax_options', ['fixturize' => true, 'return' => 'vars']);
        } finally {
            unset($_SERVER['HTTP_X_REQUESTED_WITH']);
            $_GET = [];
        }
        return $result['options'];
    }

    // Move Group of Students: the destination list has the other courses,
    // and not the source course.
    function testAjaxOptionsImportDestCoursesLeavesOutTheSourceCourse()
    {
        $options = $this->ajaxOptions(['field' => 'importDestCourses', 'courseId' => 1]);

        $this->assertFalse(isset($options[1]));
        $this->assertTrue(isset($options[2]));
    }

    private function asInstructor2(): void
    {
        $this->login = ['User' => ['username' => 'instructor2', 'password' => md5('ipeeripeer')]];
    }

    // Course 1 has the surveys 4 and 5; 7 and 31 submitted survey 4.
    function testAjaxOptionsListsTheSurveysAndSubmittersOfAnAccessibleCourse()
    {
        $surveys = $this->ajaxOptions(['field' => 'sCourses', 'courseId' => 1]);
        $this->assertTrue(isset($surveys[4]) && isset($surveys[5]));

        $this->controller = new MockCoursesController();
        $submitters = $this->ajaxOptions(['field' => 'sSurveys', 'surveyId' => 4]);
        // The list is sorted by name, so compare the ids in any order.
        $ids = array_keys($submitters);
        sort($ids);
        $this->assertEqual($ids, [7, 31]);
    }

    // instructor2 does not teach course 1: every list for it is empty.
    function testAjaxOptionsGivesNothingForACourseTheUserCannotAccess()
    {
        // A template-1 survey in course 2, so 'submitters' would list course 2
        // for survey 4 without the access check.
        $this->addSurvey(2, 1);
        foreach ([
            ['field' => 'sCourses', 'courseId' => 1],
            ['field' => 'sSurveys', 'surveyId' => 4],
            ['field' => 'submitters', 'surveyId' => 4, 'courseId' => 1],
            ['field' => 'dCourses', 'surveyId' => 4, 'courseId' => 1],
        ] as $get) {
            $this->controller = new MockCoursesController();
            $this->asInstructor2();
            $this->assertIdentical($this->ajaxOptions($get), [], $get['field']);
        }
    }

    // A move needs a survey of the source course that the user can access.
    // instructor2 does not teach course 1, so nothing changes.
    function testMoveRefusesASurveyOfACourseTheUserCannotAccess()
    {
        $destSurvey = $this->addSurvey(2, 1);
        $this->asInstructor2();
        $this->testAction('/courses/move', [
            'fixturize' => true, 'method' => 'post',
            'data' => ['Course' => [
                'action' => 1, 'sourceCourses' => 1, 'sourceSurveys' => 4,
                'submitters' => 7, 'destCourses' => 2, 'destSurveys' => $destSurvey,
            ]],
        ]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Choose the courses, surveys and student from the lists.');
        $this->assertEqual(ClassRegistry::init('EvaluationSubmission')->field('event_id', ['EvaluationSubmission.id' => 7]), 4);
    }

    // Adds a survey to a course, as a copy of survey 4 with the template given.
    private function addSurvey(int $courseId, int $templateId): int
    {
        $event = ClassRegistry::init('Event');
        $survey = $event->find('first', ['conditions' => ['Event.id' => 4], 'recursive' => -1]);
        unset($survey['Event']['id']);
        $survey['Event']['course_id'] = $courseId;
        $survey['Event']['template_id'] = $templateId;
        $event->create();
        $event->save($survey, false);
        return (int) $event->id;
    }

    private function surveyOfSubmission7()
    {
        return ClassRegistry::init('EvaluationSubmission')->field('event_id', ['EvaluationSubmission.id' => 7]);
    }

    // Survey 4 (course 1) has template 1, and student 7 submitted it.
    function testMoveMovesASubmissionToASurveyWithTheSameTemplate()
    {
        $destSurvey = $this->addSurvey(2, 1);
        ClassRegistry::init('UserEnrol')->deleteAll(['UserEnrol.user_id' => 7, 'UserEnrol.course_id' => 2]);
        AuditRecorder::start();
        $this->testAction('/courses/move', [
            'fixturize' => true, 'method' => 'post',
            'data' => ['Course' => [
                'action' => 1, 'sourceCourses' => 1, 'sourceSurveys' => 4,
                'submitters' => 7, 'destCourses' => 2, 'destSurveys' => $destSurvey,
            ]],
        ]);

        $this->assertEqual($this->surveyOfSubmission7(), $destSurvey);
        $this->assertEqual(AuditRecorder::stop(), [
            'course.role.change success, user 7 in course 2: none -> role 5',
            'course.role.change success, user 7 in course 1: role 5 -> none',
        ]);
    }

    function testFileImportLogsItsResultAndTheRoleChanges()
    {
        ClassRegistry::init('UserEnrol')->deleteAll(['UserEnrol.user_id' => 7, 'UserEnrol.course_id' => 2]);
        AuditRecorder::start();
        foreach (['redshirt0003', 'nobody'] as $username) {
            $this->uploadedFile = tempnam(sys_get_temp_dir(), 'import');
            file_put_contents($this->uploadedFile, "$username\n");
            $this->controller = new MockCoursesController();
            $this->testAction('/courses/import', [
                'fixturize' => true, 'method' => 'post',
                'data' => ['Course' => ['action' => 1, 'sourceCourses' => 1, 'destCourses' => 2, 'identifiers' => 'username']],
            ]);
        }
        $this->uploadedFile = null;

        $this->assertEqual(AuditRecorder::stop(), [
            'course.role.change success, user 7 in course 2: none -> role 5',
            'course.role.change success, user 7 in course 1: role 5 -> none',
            'students.import success, course 2: 1 students moved from course 1',
            'students.import failure, course 2 (no student in the file could be imported)',
        ]);
    }

    // Each case changes one field of the valid move above, so each check is
    // reached on its own.
    function testMoveRefusesASurveyOrStudentThatThePageDoesNotOffer()
    {
        $sameTemplate = $this->addSurvey(2, 1);
        $otherTemplate = $this->addSurvey(2, 2);
        $sameCourse = $this->addSurvey(1, 1);
        $valid = [
            'action' => 1, 'sourceCourses' => 1, 'sourceSurveys' => 4,
            'submitters' => 7, 'destCourses' => 2, 'destSurveys' => $sameTemplate,
        ];
        foreach ([
            'other template' => ['destSurveys' => $otherTemplate],
            'student with no submission' => ['submitters' => 17],
            'list of students' => ['submitters' => [7, 31]],
            'survey of another course' => ['sourceCourses' => 3],
            'same course' => ['destCourses' => 1, 'destSurveys' => $sameCourse],
            'no source course' => ['sourceCourses' => null],
            'no destination course' => ['destCourses' => null],
        ] as $case => $change) {
            $this->controller = new MockCoursesController();
            AuditRecorder::start();
            $this->testAction('/courses/move', [
                'fixturize' => true, 'method' => 'post',
                'data' => ['Course' => $change + $valid],
            ]);
            $this->assertEqual(AuditRecorder::stop(), [
                'form.refused failure, controllers/Courses/move (a course, survey or student that the page does not offer)',
            ], $case);

            $message = $this->controller->Session->read('Message.flash');
            $this->assertEqual($message['message'], 'Error: Choose the courses, surveys and student from the lists.', $case);
            $this->assertEqual($this->surveyOfSubmission7(), 4, $case);
        }
    }

    // A list of ids, one accessible and one not, gives nothing: instructor2
    // teaches course 2, not course 1 (survey 4).
    function testAjaxOptionsRefusesAListOfIds()
    {
        // find('first') returns the lowest id, the accessible survey, so a
        // check on that row alone would let the other survey through.
        $ownSurvey = $this->addSurvey(2, 1);
        $otherSurvey = $this->addSurvey(1, 1);
        foreach ([
            ['field' => 'sCourses', 'courseId' => [2, 1]],
            ['field' => 'sSurveys', 'surveyId' => [$ownSurvey, $otherSurvey]],
        ] as $get) {
            $this->controller = new MockCoursesController();
            $this->asInstructor2();
            $this->assertIdentical($this->ajaxOptions($get), [], $get['field']);
        }
    }

    // A field the page does not send gives an empty list, not a PHP error.
    function testAjaxOptionsUnknownFieldGivesAnEmptyList()
    {
        $this->assertIdentical($this->ajaxOptions(['field' => 'unknown']), []);
    }

    function testLogout()
    {
        $this->testAction('/courses/index', array('return' => 'vars'));
        $this->controller->Auth->logout();

        $this->assertFalse($this->controller->Auth->isAuthorized());
        $this->assertFalse(array_key_exists('Auth', $_SESSION));
        $this->assertFalse(array_key_exists('ipeerSession', $_SESSION));
    }


/*    function testAddInstructor() {
        $this->Course = ClassRegistry::init('Course');
        $data = array('instructor_id'=> 2, 'course_id' => 1);
        //$result = $this->testAction('/courses/addInstructor', array('connection' => 'test', 'data' => $data, 'return' => 'vars'));
    }

    function testDeleteInstructor() {
        $data = array('instructor_id'=> 2, 'course_id' => 1);
        // $result = $this->testAction('/courses/deleteInstructor', array('connection' => 'test', 'data' => $data, 'return' => 'vars'));
        //  $search = $this->UserCourse->find('all', array( 'conditions' => array('user_id' => 1)));
    }
 */
}
