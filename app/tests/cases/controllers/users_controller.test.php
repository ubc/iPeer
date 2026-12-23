<?php
App::import('Model', 'User');
App::import('Controller', 'Users');
App::import('Lib', 'ExtendedAuthTestCase');
require_once dirname(__FILE__) . '/../libs/audit_recorder.php';

Mock::generatePartial('UsersController',
    'MockUsersController',
    // _renewSession sets a cookie, which fails after the test output starts.
    array('isAuthorized', 'render', 'redirect', '_stop', 'header', '_renewSession'));

// A User model whose transactions cannot be committed.
class CommitFailsUser extends User
{
    public function commit()
    {
        return false;
    }
}

class UsersControllerTestCase extends ExtendedAuthTestCase
{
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
        'app.user_oauths', 'app.email_schedule',
        'app.email_template',
    );

    private bool $commitFails = false;

    public function startCase()
    {
        echo "Start Users controller test.\n";
        $this->defaultLogin = array(
            'User' => array(
                'username' => 'root',
                'password' => md5('ipeeripeer'),
            )
        );
    }

    public function endCase()
    {
    }

    public function startTest($method)
    {
        echo $method . TEST_LB;
        $this->controller = new MockUsersController();
    }

    public function endTest($method)
    {
        $this->commitFails = false;
        putenv('SAML_SETTINGS'); // clear any SAML flags at the end of any test
        putenv('FORCE_SAML_LOGIN');
        if (isset($this->controller->Auth)) {
            $this->controller->Auth->logout();
        }
        unset($this->controller);
        ClassRegistry::flush();
    }

    public function getController()
    {
        return $this->controller;
    }

    public function afterLogin($controller)
    {
        parent::afterLogin($controller);
        if ($this->commitFails) {
            $controller->User = new CommitFailsUser(false, null, $controller->User->useDbConfig);
        }
    }

    /**
     * A student who is also a tutor in another course must not be enrolled
     * again in a course they are already in.
     */
    public function testEnrolRefusesStudentAlreadyEnrolledWhenAlsoTutor()
    {
        $userModel = ClassRegistry::init('User');
        $userModel->addTutor(7, 4);
        $user = $userModel->getByUsername('redshirt0003');
        // The tutor course and this course both have index 0 in their lists.
        $courseId = Set::extract('/Enrolment/id', $user)[0];

        $this->testAction("/users/enrol/redshirt0003/$courseId", ['fixturize' => true]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: The student is already enrolled.');
        $enrolModel = ClassRegistry::init('UserEnrol');
        $this->assertEqual($enrolModel->find('count', [
            'conditions' => ['UserEnrol.user_id' => 7, 'UserEnrol.course_id' => $courseId],
        ]), 1);
    }

    /**
     * An instructor must not enrol users in a course they do not teach.
     */
    public function testEnrolRefusesCourseTheInstructorCannotAccess()
    {
        // instructor1 teaches course 1 only; redshirt0001 (user 5) is not in course 2.
        $this->login = ['User' => ['username' => 'instructor1']];

        $this->testAction('/users/enrol/redshirt0001/2', ['fixturize' => true]);

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Error: Course does not exist or you do not have permission to view this course.');
        $enrolModel = ClassRegistry::init('UserEnrol');
        $this->assertEqual($enrolModel->find('count', [
            'conditions' => ['UserEnrol.user_id' => 5, 'UserEnrol.course_id' => 2],
        ]), 0);
    }

    public function testEnrolIsLogged()
    {
        // redshirt0001 (user 5) is not in course 2.
        AuditRecorder::start();
        $this->testAction('/users/enrol/redshirt0001/2', ['fixturize' => true]);

        $this->assertEqual(AuditRecorder::stop(), ['course.role.change success, user 5 in course 2: none -> role 5']);
        $this->assertTrue($this->isInCourse('UserEnrol', 5, 2));
    }

    /**
     * Happy path: merging two students with no shared courses or submissions
     * results in the secondary account being deleted and a success flash message.
     *
     * Uses user id=9 (course 2 only) as primary and user id=13 (course 1 only) as secondary —
     * both are role 5 (student) with no overlapping enrollments, groups, or evaluations.
     */
    public function testMergeHappyPath()
    {
        $userModel = ClassRegistry::init('User');

        AuditRecorder::start();
        $this->testAction('/users/merge', array(
            'fixturize' => true,
            'method' => 'post',
            'data' => array(
                'User' => array(
                    'primaryAccount' => '9',
                    'secondaryAccount' => '13',
                )
            )
        ));

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'The two accounts have successfully merged.');

        $secondary = $userModel->find('first', array('conditions' => array('User.id' => 13)));
        $this->assertFalse($secondary, 'Secondary account should have been deleted after merge.');
        $this->assertEqual(AuditRecorder::stop(), ['user.merge success, user 13 into user 9']);
    }

    public function testMergeThatCannotBeCommittedIsNotReportedAsMerged()
    {
        $this->commitFails = true;
        AuditRecorder::start();
        $this->testAction('/users/merge', [
            'fixturize' => true,
            'method' => 'post',
            'data' => ['User' => ['primaryAccount' => '9', 'secondaryAccount' => '13']],
        ]);

        $this->assertEqual(AuditRecorder::stop(), []);
        $this->assertEqual($this->flashText(), 'Error: The two accounts could not be merged.');
        $this->assertTrue(ClassRegistry::init('User')->find('count', ['conditions' => ['User.id' => 13]]));
    }

    /**
     * Single-conflict path: users 5 and 6 are both enrolled in course 1.
     * Verifies that a single shared enrollment (which previously produced
     * invalid SQL via the CakePHP 1.3 'field NOT' => array(one_value) bug)
     * is handled correctly and the merge still succeeds.
     */
    public function testMergeSingleConflictEnrollment()
    {
        $userModel = ClassRegistry::init('User');

        $this->testAction('/users/merge', array(
            'fixturize' => true,
            'method' => 'post',
            'data' => array(
                'User' => array(
                    'primaryAccount' => '5',
                    'secondaryAccount' => '6',
                )
            )
        ));

        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'The two accounts have successfully merged.');

        $secondary = $userModel->find('first', array('conditions' => array('User.id' => 6)));
        $this->assertFalse($secondary, 'Secondary account should have been deleted after merge.');
    }

    private function mergeUser6Into5(): void
    {
        $this->testAction('/users/merge', [
            'fixturize' => true,
            'method' => 'post',
            'data' => ['User' => ['primaryAccount' => '5', 'secondaryAccount' => '6']],
        ]);
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'The two accounts have successfully merged.');
    }

    /**
     * Users 5 and 6 are both in group 1 and in survey group set 3. The added
     * members have the same id as that group and that set.
     */
    public function testMergeInASharedGroupKeepsTheOtherMembers()
    {
        $members = ClassRegistry::init('GroupsMembers');
        $surveyMembers = ClassRegistry::init('SurveyGroupMember');
        $members->create();
        $members->save(['group_id' => 1, 'user_id' => 1], false);
        $surveyMembers->create();
        $surveyMembers->save(['group_set_id' => 3, 'group_id' => 5, 'user_id' => 3], false);
        $userIds = fn($model, $conditions) => array_map('intval', array_values($model->find('list', [
            'conditions' => $conditions,
            'fields' => [$model->alias . '.id', $model->alias . '.user_id'],
            'order' => $model->alias . '.user_id',
        ])));
        $surveyBefore = $userIds($surveyMembers, ['group_set_id' => 3]);

        $this->mergeUser6Into5();

        $this->assertEqual($userIds($members, ['group_id' => 1]), [1, 5, 7, 35]);
        $this->assertEqual($userIds($surveyMembers, ['group_set_id' => 3]),
            array_values(array_diff($surveyBefore, [6])));
    }

    public function testMergeChangesOnlyTheMergedUserInScheduledEmails()
    {
        $emails = ClassRegistry::init('EmailSchedule');
        $expected = [
            '6' => '5',
            '6;16;61;166' => '5;16;61;166',
            '16;6;61' => '16;5;61',
            'save_reminder;61;16;6' => 'save_reminder;61;16;5',
            '5;6;7' => '5;7',
            '6;6' => '5;5',
            '5;6;6;7' => '5;7',
            '16;26;60' => '16;26;60',
        ];
        $ids = [];
        foreach (array_keys($expected) as $to) {
            $emails->create();
            $emails->save(['subject' => 's', 'content' => 'c', 'from' => '1', 'to' => (string) $to,
                'date' => '2030-01-01 00:00:00', 'creator_id' => 1], false);
            $ids[$to] = $emails->id;
        }

        $this->mergeUser6Into5();

        foreach ($expected as $to => $after) {
            $this->assertIdentical($emails->field('to', ['EmailSchedule.id' => $ids[$to]]), $after);
        }
    }

    private function mergeAccountSearch(string $field, string $value): array
    {
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_GET = ['action' => 'account', 'field' => $field, 'value' => $value];
        $result = $this->testAction('/users/ajax_merge', ['fixturize' => true, 'return' => 'vars']);
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        $_GET = [];
        return $result['options'];
    }

    public function testMergeAccountSearchFindsBySearchField()
    {
        $options = $this->mergeAccountSearch('username', 'redshirt0001');
        $this->assertEqual(array_values($options), ['redshirt0001']);
    }

    public function testMergeAccountSearchIgnoresOtherFields()
    {
        $this->assertEqual($this->mergeAccountSearch('password', 'a'), []);
    }

    private function forceSamlLogin()
    {
        putenv('SAML_SETTINGS={}');
        putenv('FORCE_SAML_LOGIN=true');
    }

    private function loginAs($username)
    {
        $this->login = ['User' => ['username' => $username, 'password' => md5('ipeeripeer')]];
    }

    private function postProfile(array $user)
    {
        $this->testAction('/users/editProfile', [
            'fixturize' => true, 'method' => 'post', 'data' => ['User' => $user],
        ]);
    }

    private function storedUser($id)
    {
        return ClassRegistry::init('User')->find('first', [
            'conditions' => ['User.id' => $id], 'recursive' => -1,
        ])['User'];
    }

    /**
     * Hash a password the way the app does. AppController::beforeFilter()
     * sets the hash type and salt, so a test must not depend on an earlier
     * request for them.
     */
    private function hashPassword($password)
    {
        $salt = getenv('IPEER_SECURITY_SALT');
        Security::setHash($salt ? 'sha256' : 'md5');
        Configure::write('Security.salt', $salt ?: '');
        return Security::hash($password, null, true);
    }

    private function setPassword($id, $password)
    {
        ClassRegistry::init('User')->updateAll(
            ['User.password' => "'" . $this->hashPassword($password) . "'"],
            ['User.id' => $id]
        );
    }

    /**
     * A profile save changes only the allowed fields of the logged-in user.
     */
    public function testEditProfileSavesOnlyAllowedFields()
    {
        $this->loginAs('redshirt0001');
        $this->testAction('/users/editProfile', [
            'fixturize' => true, 'method' => 'post',
            'data' => [
                'User' => [
                    'id' => 1, 'first_name' => 'Edna', 'username' => 'root2',
                    'record_status' => 'I', 'title' => 'Dr', 'student_no' => '111',
                ],
                'Role' => ['Role' => [1]],
                'Enrolment' => ['Enrolment' => [1, 2]],
            ],
        ]);

        $student = $this->storedUser(5);
        $this->assertEqual($student['first_name'], 'Edna');
        $this->assertEqual($student['username'], 'redshirt0001');
        $this->assertEqual($student['record_status'], 'A');
        $this->assertNull($student['title']);
        // system.student_number is true in the fixtures.
        $this->assertEqual($student['student_no'], '111');
        $this->assertEqual(ClassRegistry::init('User')->getRoleName(5), 'student');
        $this->assertEqual(ClassRegistry::init('RolesUser')->find('count', [
            'conditions' => ['RolesUser.user_id' => 5],
        ]), 1);
        $this->assertEqual($this->storedUser(1)['username'], 'root');
        $this->assertEqual($this->controller->Session->read('Auth.User.first_name'), 'Edna');
        // The header of the same page reads the stored user.
        $this->assertEqual(User::get('full_name'), 'Edna Student');
    }

    public function testEditProfileKeepsStudentNumberWhenParameterIsOff()
    {
        $param = ClassRegistry::init('SysParameter');
        $param->updateAll(['SysParameter.parameter_value' => "'false'"],
            ['SysParameter.parameter_code' => 'system.student_number']);
        Cache::delete('system.student_number', 'configuration');

        $this->loginAs('redshirt0001');
        $this->postProfile(['first_name' => 'Ed', 'student_no' => '111']);

        $this->assertEqual($this->storedUser(5)['student_no'], '65498451');
        $param->updateAll(['SysParameter.parameter_value' => "'true'"],
            ['SysParameter.parameter_code' => 'system.student_number']);
        Cache::delete('system.student_number', 'configuration');
    }

    public function testEditProfileChangesPasswordWithOldPassword()
    {
        $this->setPassword(2, 'oldsecret');
        $this->loginAs('instructor1');
        // The form posts every field. The stored email fails validation,
        // but it is unchanged, so it does not block the password change.
        AuditRecorder::start();
        $this->postProfile([
            'first_name' => 'Instructor', 'last_name' => '1', 'title' => 'Instructor',
            'email' => 'instructor1@email', 'old_password' => 'oldsecret',
            'temp_password' => 'newsecret', 'confirm_password' => 'newsecret',
        ]);

        $this->assertEqual($this->storedUser(2)['password'], $this->hashPassword('newsecret'));
        $this->assertEqual(AuditRecorder::stop(), ['password.change success, user 2']);
    }

    // A user of its own, added to course 1, so no other test sees the changes.
    public function testUserLifecycleIsLogged()
    {
        $this->postUserForm('/users/add/1', 'instructor1', $this->newUser(['username' => 'lifecycleuser'], '5', ['1']));
        $id = (int) ClassRegistry::init('User')->field('id', ['User.username' => 'lifecycleuser']);
        $this->assertTrue($id > 0);

        AuditRecorder::start();
        $this->postUserForm("/users/resetPassword/$id", 'root', []);
        $this->postUserForm("/users/resetPasswordWithoutEmail/$id", 'root', []);
        $this->postUserForm("/users/delete/$id/1", 'root', []);
        $this->assertFalse($this->isInCourse('UserEnrol', $id, 1));
        $this->postUserForm("/users/delete/$id", 'root', ['User' => ['confirm' => '1']]);
        $this->assertEqual($this->storedUser($id)['record_status'], 'I');
        $this->postUserForm('/users/readd/lifecycleuser', 'root', []);
        $this->assertEqual($this->storedUser($id)['record_status'], 'A');

        $this->assertEqual(AuditRecorder::stop(), [
            "password.reset success, user $id",
            "password.reset success, user $id",
            "course.role.change success, user $id in course 1: role 5 -> none",
            "user.delete success, user $id",
            "user.reactivate success, user $id",
        ]);
    }

    public function testEditProfileRefusesBadPasswordChanges()
    {
        $this->setPassword(2, 'oldsecret');
        $before = $this->storedUser(2)['password'];
        $attempts = [
            'Old password is incorrect' =>
                ['old_password' => 'wrong', 'temp_password' => 'newsecret', 'confirm_password' => 'newsecret'],
            'New passwords do not match' =>
                ['old_password' => 'oldsecret', 'temp_password' => 'newsecret', 'confirm_password' => 'other1'],
            'The new password must have at least 6 characters.' =>
                ['old_password' => 'oldsecret', 'temp_password' => 'short', 'confirm_password' => 'short'],
        ];
        foreach ($attempts as $expected => $attempt) {
            $this->loginAs('instructor1');
            AuditRecorder::start();
            $this->postProfile(['first_name' => 'Changed'] + $attempt);
            $this->assertEqual(AuditRecorder::stop(), ["password.change failure, user 2 ($expected)"]);
            $message = $this->controller->Session->read('Message.flash');
            $this->assertEqual($message['message'], $expected);
            $user = $this->storedUser(2);
            $this->assertEqual($user['password'], $before);
            $this->assertEqual($user['first_name'], 'Instructor');
        }
    }

    /**
     * With SAML-only sign-in, a student cannot change their profile.
     */
    public function testEditProfileIsReadOnlyForStudentsWithSaml()
    {
        $this->forceSamlLogin();
        $this->loginAs('redshirt0001');
        AuditRecorder::start();
        $this->postProfile(['first_name' => 'Edna', 'email' => 'x@example.com']);
        $this->assertEqual(AuditRecorder::stop(), ['profile.change failure, user 5 (the profile is read-only)']);

        $student = $this->storedUser(5);
        $this->assertEqual($student['first_name'], 'Ed');
        $this->assertEqual($student['email'], '');
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'You cannot change your profile.');
    }

    /**
     * With SAML-only sign-in, staff can change their profile but not their
     * password.
     */
    public function testEditProfileIgnoresPasswordWithSaml()
    {
        $this->forceSamlLogin();
        $this->setPassword(2, 'oldsecret');
        $before = $this->storedUser(2)['password'];
        $this->loginAs('instructor1');
        $this->postProfile([
            'first_name' => 'Ina', 'old_password' => 'oldsecret',
            'temp_password' => 'newsecret', 'confirm_password' => 'newsecret',
        ]);

        $user = $this->storedUser(2);
        $this->assertEqual($user['first_name'], 'Ina');
        $this->assertEqual($user['password'], $before);
    }

    public function testResetPasswordIsRefusedWithSaml()
    {
        $this->forceSamlLogin();
        $before = $this->storedUser(5)['password'];
        $this->testAction('/users/resetPasswordWithoutEmail/5', ['fixturize' => true]);
        $this->testAction('/users/resetPassword/5', ['fixturize' => true]);

        $this->assertEqual($this->storedUser(5)['password'], $before);
        $message = $this->controller->Session->read('Message.flash');
        $this->assertEqual($message['message'], 'Passwords are not used: users sign in with SAML.');
    }

    public function testViewHidesPasswordResetWithSaml()
    {
        $this->forceSamlLogin();
        $result = $this->testAction('/users/view/5', ['fixturize' => true, 'return' => 'vars']);

        $urls = array_column($result['bottomActionButtons'], 'url');
        $this->assertFalse(in_array('/users/resetPassword/5', $urls));
        $this->assertFalse(in_array('/users/resetPasswordWithoutEmail/5', $urls));
    }

    private function postUserForm(string $url, string $username, array $data): void
    {
        // Drop the cached permissions of the user before.
        unset($_SESSION['ipeerSession']);
        $this->loginAs($username);
        $this->testAction($url, ['fixturize' => true, 'method' => 'post', 'data' => $data]);
    }

    private function flashText(): ?string
    {
        $message = $this->controller->Session->read('Message.flash');
        return $message['message'] ?? null;
    }

    private function roleOf($id): int
    {
        return (int) ClassRegistry::init('User')->getRoleId($id);
    }

    private function isInCourse(string $model, $userId, $courseId): bool
    {
        return ClassRegistry::init($model)->find('count', [
            'conditions' => ["$model.user_id" => $userId, "$model.course_id" => $courseId],
        ]) > 0;
    }

    /**
     * instructor1 teaches course 1, and redshirt0001 (user 5) is in it.
     */
    public function testEditSavesOnlyTheUserInTheUrl()
    {
        $this->postUserForm('/users/edit/5', 'instructor1', [
            'User' => [
                'id' => '1', 'first_name' => ' Edna ', 'username' => 'renamed',
                'record_status' => 'I', 'password' => 'x',
            ],
            'Role' => ['RolesUser' => ['role_id' => '5']],
            'CourseEnroll' => ['1' => '5'],
            'Faculty' => ['Faculty' => ['1']],
            'Group' => ['Group' => ['2']],
        ]);

        $this->assertEqual($this->flashText(), 'User successfully updated!');
        $root = $this->storedUser(1);
        $this->assertEqual($root['username'], 'root');
        $this->assertNotEqual($root['first_name'], 'Edna');
        $this->assertEqual($this->roleOf(1), 1);

        $student = $this->storedUser(5);
        $this->assertEqual($student['first_name'], 'Edna');
        // Instructors do not see the username field.
        $this->assertEqual($student['username'], 'redshirt0001');
        $this->assertEqual($student['record_status'], 'A');
        $this->assertNotEqual($student['password'], 'x');
        $this->assertEqual($this->roleOf(5), 5);
        $this->assertTrue($this->isInCourse('UserEnrol', 5, 1));
        $this->assertFalse(ClassRegistry::init('GroupsMembers')->find('count', [
            'conditions' => ['user_id' => 5, 'group_id' => 2],
        ]));
        $this->assertFalse(ClassRegistry::init('UserFaculty')->find('count', [
            'conditions' => ['UserFaculty.user_id' => 5],
        ]));
    }

    public function testEditRefusesUserOutsideTheInstructorsCourses()
    {
        // redshirt0005 (user 9) is in course 2 only.
        $this->postUserForm('/users/edit/9', 'instructor1', [
            'User' => ['id' => '9', 'first_name' => 'Changed'],
            'Role' => ['RolesUser' => ['role_id' => '5']],
            'CourseEnroll' => ['1' => '5'],
        ]);

        $this->assertEqual($this->flashText(), 'Error: You do not have permission to edit this user');
        $this->assertNotEqual($this->storedUser(9)['first_name'], 'Changed');
        $this->assertFalse($this->isInCourse('UserEnrol', 9, 1));
    }

    public function testEditRefusesRolesTheEditorCannotGive()
    {
        // admin1 is user 34.
        foreach ([['instructor1', 5, '1'], ['instructor1', 5, '3'], ['admin1', 34, '1'], ['root', 5, '99']] as [$editor, $id, $role]) {
            $before = $this->roleOf($id);
            $this->postUserForm("/users/edit/$id", $editor, [
                'User' => ['id' => (string) $id, 'first_name' => 'Changed'],
                'Role' => ['RolesUser' => ['role_id' => $role]],
            ]);

            $this->assertEqual($this->flashText(), 'Error: You do not have permission to give this role.');
            $this->assertEqual($this->roleOf($id), $before);
            $this->assertNotEqual($this->storedUser($id)['first_name'], 'Changed');
        }
    }

    public function testEditRefusesCourseChangesTheEditorCannotMake()
    {
        // instructor1 teaches course 1 only. Course role 3 is instructor.
        $attempts = [
            [['2' => '5'], 'Error: You do not have permission to change the enrolment in this course.'],
            [['1' => '3'], 'Error: You do not have permission to give this role.'],
            [['1' => '1'], 'Error: You do not have permission to give this role.'],
        ];
        foreach ($attempts as [$courses, $expected]) {
            $this->postUserForm('/users/edit/5', 'instructor1', [
                'User' => ['id' => '5', 'first_name' => 'Changed'],
                'Role' => ['RolesUser' => ['role_id' => '5']],
                'CourseEnroll' => $courses,
            ]);

            $this->assertEqual($this->flashText(), $expected);
            $this->assertNotEqual($this->storedUser(5)['first_name'], 'Changed');
            $this->assertEqual($this->roleOf(5), 5);
            $this->assertTrue($this->isInCourse('UserEnrol', 5, 1));
            $this->assertFalse($this->isInCourse('UserEnrol', 5, 2));
            $this->assertFalse($this->isInCourse('UserCourse', 5, 1));
        }
    }

    /**
     * redshirt0003 (user 7) is also in course 2, which instructor1 cannot
     * see. A save must keep that enrolment.
     */
    public function testEditKeepsEnrolmentsTheEditorCannotSee()
    {
        $this->postUserForm('/users/edit/7', 'instructor1', [
            'User' => ['id' => '7', 'first_name' => 'Changed'],
            'Role' => ['RolesUser' => ['role_id' => '4']],
            'CourseEnroll' => ['1' => '4'],
        ]);

        $this->assertEqual($this->flashText(), 'User successfully updated!');
        $this->assertEqual($this->roleOf(7), 4);
        $this->assertTrue($this->isInCourse('UserTutor', 7, 1));
        $this->assertFalse($this->isInCourse('UserEnrol', 7, 1));
        $this->assertTrue($this->isInCourse('UserEnrol', 7, 2));
    }

    /**
     * The form posts a row for every course it listed. Course 3 is inactive,
     * as if it was deactivated while the form was open.
     */
    public function testEditIgnoresUnchangedCoursesThatAreNoLongerListed()
    {
        $this->postUserForm('/users/edit/5', 'root', [
            'User' => ['id' => '5', 'first_name' => 'Edna'],
            'Role' => ['RolesUser' => ['role_id' => '5']],
            'CourseEnroll' => ['1' => '5', '3' => '0'],
        ]);

        $this->assertEqual($this->flashText(), 'User successfully updated!');
        $this->assertEqual($this->storedUser(5)['first_name'], 'Edna');
        $this->assertTrue($this->isInCourse('UserEnrol', 5, 1));
    }

    public function testEditBySuperAdminChangesUsernameAndRaisesTheRole()
    {
        $this->postUserForm('/users/edit/5', 'root', [
            'User' => ['id' => '5', 'username' => 'renamed'],
            'Role' => ['RolesUser' => ['role_id' => '5']],
            'CourseEnroll' => ['4' => '3'],
            'Faculty' => ['Faculty' => ['1']],
        ]);

        $this->assertEqual($this->flashText(), 'User successfully updated!');
        $this->assertEqual($this->storedUser(5)['username'], 'renamed');
        $this->assertEqual($this->roleOf(5), 3);
        $this->assertTrue($this->isInCourse('UserCourse', 5, 4));
        $this->assertTrue($this->isInCourse('UserEnrol', 5, 1));
        $this->assertEqual(ClassRegistry::init('UserFaculty')->find('count', [
            'conditions' => ['UserFaculty.user_id' => 5],
        ]), 1);
    }

    public function testRoleChangesAreLogged()
    {
        foreach ([
            ['5', '4', 'user.role.change success, user 5: role 5 -> role 4'],
            ['6', '99', 'user.role.change failure, user 6 (Error: You do not have permission to give this role.)'],
        ] as [$id, $role, $line]) {
            AuditRecorder::start();
            $this->postUserForm("/users/edit/$id", 'root', [
                'User' => ['id' => $id],
                'Role' => ['RolesUser' => ['role_id' => $role]],
            ]);
            $this->assertEqual(AuditRecorder::stop(), [$line]);
        }
    }

    // User 5 is a student in course 1 and not in courses 2 and 3. A course
    // posted with its current role logs nothing, and a failed save logs
    // nothing.
    public function testCourseRoleChangesAreLogged()
    {
        $edit = fn(array $user, array $courses) => $this->postUserForm('/users/edit/5', 'root', [
            'User' => ['id' => '5'] + $user,
            'Role' => ['RolesUser' => ['role_id' => '5']],
            'CourseEnroll' => $courses,
        ]);

        AuditRecorder::start();
        $edit(['email' => 'bad'], ['1' => '4', '2' => '5']);
        $this->assertEqual($this->flashText(), 'Error: Unable to update user.');
        $this->assertEqual(AuditRecorder::stop(), []);

        AuditRecorder::start();
        $edit([], ['1' => '4', '2' => '5', '3' => '0']);
        $this->assertEqual($this->flashText(), 'User successfully updated!');
        $this->assertTrue($this->isInCourse('UserTutor', 5, 1));
        $this->assertTrue($this->isInCourse('UserEnrol', 5, 2));
        $edit([], ['1' => '4', '2' => '0']);
        $this->assertFalse($this->isInCourse('UserEnrol', 5, 2));
        $this->assertEqual(AuditRecorder::stop(), [
            'course.role.change success, user 5 in course 1: role 5 -> role 4',
            'course.role.change success, user 5 in course 2: none -> role 5',
            'course.role.change success, user 5 in course 2: role 5 -> none',
        ]);
    }

    private function facultiesOf($id): array
    {
        $ids = array_map('intval', array_values(ClassRegistry::init('UserFaculty')->find('list', [
            'conditions' => ['UserFaculty.user_id' => $id],
            'fields' => ['UserFaculty.id', 'UserFaculty.faculty_id'],
        ])));
        sort($ids);
        return $ids;
    }

    /**
     * admin1 (user 34) is in faculty 1, and instructor2 (user 3) in 1 and 2.
     */
    public function testEditByFacultyAdminKeepsTheFaculties()
    {
        foreach ([34 => '2', 3 => '3'] as $id => $role) {
            $before = $this->facultiesOf($id);
            $this->postUserForm("/users/edit/$id", 'admin1', [
                'User' => ['id' => (string) $id, 'first_name' => 'Changed'],
                'Role' => ['RolesUser' => ['role_id' => $role]],
                'Faculty' => ['Faculty' => ['2']],
            ]);

            $this->assertEqual($this->flashText(), 'User successfully updated!');
            $this->assertEqual($this->storedUser($id)['first_name'], 'Changed');
            $this->assertEqual($this->facultiesOf($id), $before);
        }
    }

    /**
     * admin1 (user 34) and instructor1 (user 2) are in faculty 1 only, and
     * admin2 (user 38) is in faculty 2 only. Students have no faculty.
     */
    public function testEditByFacultyAdminOfAnotherFaculty()
    {
        foreach ([['admin1', 38, '2'], ['admin2', 2, '3']] as [$editor, $id, $role]) {
            $this->postUserForm("/users/edit/$id", $editor, [
                'User' => ['id' => (string) $id, 'first_name' => 'Changed'],
                'Role' => ['RolesUser' => ['role_id' => $role]],
            ]);

            $this->assertEqual($this->flashText(), 'Error: You do not have permission to edit this user');
            $this->assertNotEqual($this->storedUser($id)['first_name'], 'Changed');
        }

        $this->postUserForm('/users/edit/5', 'admin2', [
            'User' => ['id' => '5', 'first_name' => 'Changed'],
            'Role' => ['RolesUser' => ['role_id' => '5']],
        ]);
        $this->assertEqual($this->storedUser(5)['first_name'], 'Changed');
    }

    /**
     * An instructor needs a faculty. For a user without one, a faculty admin
     * picks from their own.
     */
    public function testFacultyAdminGivesTheFirstFaculty()
    {
        $promote = fn($faculties) => $this->postUserForm('/users/edit/5', 'admin1', [
            'User' => ['id' => '5'],
            'Role' => ['RolesUser' => ['role_id' => '3']],
            'Faculty' => ['Faculty' => $faculties],
        ]);
        $promote(['2']);
        $this->assertEqual($this->flashText(), 'Error: Unable to update user.');
        $this->assertEqual($this->roleOf(5), 5);
        $promote(['1', '2']);
        $this->assertEqual($this->flashText(), 'User successfully updated!');
        $this->assertEqual($this->roleOf(5), 3);
        $this->assertEqual($this->facultiesOf(5), [1]);

        $this->postUserForm('/users/add', 'admin1',
            $this->newUser([], '3', []) + ['Faculty' => ['Faculty' => ['2']]]);
        $this->assertEqual($this->flashText(), 'Error: Unable to create user.');
        $this->postUserForm('/users/add', 'admin1',
            $this->newUser([], '3', []) + ['Faculty' => ['Faculty' => ['1', '2']]]);
        $created = ClassRegistry::init('User')->getByUsername('newuser');
        $this->assertEqual($this->facultiesOf($created['User']['id']), [1]);
    }

    /**
     * A save that fails validation must not change the enrolments. User 5 is
     * a student in course 1 and in group 1.
     */
    public function testEditKeepsTheEnrolmentWhenValidationFails()
    {
        $inGroup = fn() => ClassRegistry::init('GroupsMembers')->find('count', [
            'conditions' => ['user_id' => 5, 'group_id' => 1],
        ]);
        $this->assertEqual($inGroup(), 1);
        $data = [
            'User' => ['id' => '5', 'email' => 'bad'],
            'Role' => ['RolesUser' => ['role_id' => '4']],
            'CourseEnroll' => ['1' => '4'],
        ];
        $this->postUserForm('/users/edit/5', 'instructor1', $data);
        $this->assertEqual($this->flashText(), 'Error: Unable to update user.');
        $this->assertTrue($this->isInCourse('UserEnrol', 5, 1));
        $this->assertEqual($inGroup(), 1);
        $this->assertEqual($this->roleOf(5), 5);

        $data['User']['email'] = 'ed@example.com';
        $this->postUserForm('/users/edit/5', 'instructor1', $data);
        $this->assertEqual($this->flashText(), 'User successfully updated!');
        $this->assertFalse($this->isInCourse('UserEnrol', 5, 1));
        $this->assertTrue($this->isInCourse('UserTutor', 5, 1));
    }

    /**
     * instructor2 (user 3) is in faculties 1 and 2, admin2 only in 2.
     */
    public function testEditByFacultyAdminKeepsTheRoleOfAUserInMoreFaculties()
    {
        $this->postUserForm('/users/edit/3', 'admin2', [
            'User' => ['id' => '3', 'first_name' => 'Changed'],
            'Role' => ['RolesUser' => ['role_id' => '2']],
        ]);
        $this->assertEqual($this->flashText(),
            'Error: This user is also in another faculty, so only a super admin can give this role.');
        $this->assertEqual($this->roleOf(3), 3);
        $this->assertNotEqual($this->storedUser(3)['first_name'], 'Changed');

        $this->postUserForm('/users/edit/3', 'root', [
            'User' => ['id' => '3'],
            'Role' => ['RolesUser' => ['role_id' => '2']],
        ]);
        $this->assertEqual($this->roleOf(3), 2);
        $this->assertEqual($this->facultiesOf(3), [1, 2]);
    }

    public function testSuperAdminClearsTheFaculties()
    {
        // User 3 teaches course 2; someone who teaches a course stays an
        // instructor, and an instructor needs a faculty.
        $this->postUserForm('/users/edit/3', 'root', [
            'User' => ['id' => '3'],
            'Role' => ['RolesUser' => ['role_id' => '5']],
            'Faculty' => ['Faculty' => ''],
            'CourseEnroll' => ['2' => '0'],
        ]);
        $this->assertEqual($this->flashText(), 'User successfully updated!');
        $this->assertEqual($this->roleOf(3), 5);
        $this->assertEqual($this->facultiesOf(3), []);
    }

    public function testFacultyChangesAndRefusalsAreLogged()
    {
        AuditRecorder::start();
        foreach ([['2'], ['1', '2']] as $faculties) {
            $this->postUserForm('/users/edit/3', 'root', [
                'User' => ['id' => '3'],
                'Role' => ['RolesUser' => ['role_id' => '3']],
                'Faculty' => ['Faculty' => $faculties],
            ]);
        }
        $this->assertEqual($this->facultiesOf(3), [1, 2]);
        // Only students and tutors can be enrolled this way. A username of
        // digits only is not an id.
        foreach (['instructor2', '123456789'] as $username) {
            unset($_SESSION['ipeerSession']);
            $this->loginAs('instructor1');
            $this->testAction("/users/enrol/$username/1", ['fixturize' => true]);
        }

        $this->assertEqual(AuditRecorder::stop(), [
            'user.faculty.change success, user 3 in faculty 1: member -> none',
            'user.faculty.change success, user 3 in faculty 1: none -> member',
            'access.refused failure, controllers/Users/enrol/1, user 3 (no permission, or it does not exist)',
            'access.refused failure, controllers/Users/enrol/1 (no permission, or it does not exist)',
        ]);
    }

    private function formVars(string $url, string $username): array
    {
        unset($_SESSION['ipeerSession']);
        $this->loginAs($username);
        return $this->testAction($url, ['fixturize' => true, 'method' => 'get']);
    }

    public function testAdminWithoutFacultyIsNotOfferedRolesThatNeedOne()
    {
        $roles = fn($url) => array_values($this->formVars($url, 'admin1')['roleOptions']);
        $this->assertEqual($roles('/users/add'), ['admin', 'instructor', 'tutor', 'student']);
        ClassRegistry::init('UserFaculty')->deleteAll(['UserFaculty.user_id' => 34]);
        $this->assertEqual($roles('/users/add'), ['tutor', 'student']);
        $this->assertEqual($roles('/users/edit/5'), ['tutor', 'student']);
    }

    public function testInstructorRoleInAnUnlistedCourseAddsNoOption()
    {
        // instructor1 teaches course 1 only.
        $userCourse = ClassRegistry::init('UserCourse');
        $userCourse->create();
        $userCourse->save(['user_id' => 5, 'course_id' => 2], false);
        $this->assertTrue($this->isInCourse('UserCourse', 5, 2));

        $vars = $this->formVars('/users/edit/5', 'instructor1');
        $this->assertFalse(isset($vars['courseLevelRoles'][3]));
    }

    private function newUser(array $user, string $role, array $courses): array
    {
        return [
            'User' => $user + [
                'username' => 'newuser', 'first_name' => 'New', 'last_name' => 'User',
                'email' => '', 'send_email_notification' => '0',
            ],
            'Role' => ['RolesUser' => ['role_id' => $role]],
            'Courses' => ['id' => $courses],
            'Form' => ['save' => 'Save'],
        ];
    }

    public function testAddCreatesANewUserOnly()
    {
        $this->postUserForm('/users/add/1', 'instructor1',
            $this->newUser(['id' => '5', 'record_status' => 'I'], '5', ['1']));

        $this->assertEqual($this->storedUser(5)['username'], 'redshirt0001');
        $created = ClassRegistry::init('User')->getByUsername('newuser');
        $this->assertNotEqual($created['User']['id'], 5);
        $this->assertEqual($created['User']['record_status'], 'A');
        $this->assertEqual($this->roleOf($created['User']['id']), 5);
        $this->assertTrue($this->isInCourse('UserEnrol', $created['User']['id'], 1));
    }

    // The role is logged as the number that is saved, also when the form
    // sends it with a sign or spaces.
    public function testAddIsLogged()
    {
        AuditRecorder::start();
        $this->postUserForm('/users/add/1', 'instructor1', $this->newUser([], '+5', ['1']));
        $this->postUserForm('/users/add', 'instructor1', $this->newUser(['username' => 'otheruser'], '1', []));
        $lines = AuditRecorder::stop();

        $id = ClassRegistry::init('User')->field('id', ['User.username' => 'newuser']);
        $this->assertEqual($this->roleOf($id), 5);
        $this->assertEqual($lines, [
            "user.role.change success, user $id: none -> role 5",
            "course.role.change success, user $id in course 1: none -> role 5",
            'user.role.change failure, new user (Error: You do not have permission to give this role.)',
        ]);
    }

    public function testAddOfATutorIsLogged()
    {
        AuditRecorder::start();
        $this->postUserForm('/users/add/1', 'instructor1', $this->newUser([], '4', ['1']));
        $lines = AuditRecorder::stop();

        $id = ClassRegistry::init('User')->field('id', ['User.username' => 'newuser']);
        $this->assertTrue($this->isInCourse('UserTutor', $id, 1));
        $this->assertEqual($lines, [
            "user.role.change success, user $id: none -> role 4",
            "course.role.change success, user $id in course 1: none -> role 4",
        ]);
    }

    // An admin is an instructor in the course, so the course line says role 3.
    public function testAddLogsTheCourseRoleThatIsSaved()
    {
        AuditRecorder::start();
        $this->postUserForm('/users/add', 'root', $this->newUser([], '2', ['1']) + ['Faculty' => ['Faculty' => ['1']]]);
        $lines = AuditRecorder::stop();

        $id = ClassRegistry::init('User')->field('id', ['User.username' => 'newuser']);
        $this->assertTrue($this->isInCourse('UserCourse', $id, 1));
        $this->assertEqual($lines, [
            "user.role.change success, user $id: none -> role 2",
            "course.role.change success, user $id in course 1: none -> role 3",
            "user.faculty.change success, user $id in faculty 1: none -> member",
        ]);
    }

    public function testAddRefusesRolesAndCoursesTheEditorCannotGive()
    {
        $attempts = [
            ['instructor1', '1', [], 'Error: You do not have permission to give this role.'],
            ['instructor1', '3', ['1'], 'Error: You do not have permission to give this role.'],
            ['admin1', '1', ['1'], 'Error: You do not have permission to give this role.'],
            ['instructor1', '0', ['1'], 'Error: You do not have permission to give this role.'],
            ['instructor1', '0.5', ['1'], 'Error: You do not have permission to give this role.'],
            ['instructor1', '5.5', ['1'], 'Error: You do not have permission to give this role.'],
            ['instructor1', '5', ['1', '2'], 'Error: You do not have permission to change the enrolment in this course.'],
        ];
        foreach ($attempts as [$editor, $role, $courses, $expected]) {
            $this->postUserForm('/users/add', $editor, $this->newUser([], $role, $courses));

            $this->assertEqual($this->flashText(), $expected);
            $this->assertFalse(ClassRegistry::init('User')->getByUsername('newuser'));
        }
    }

    /**
     * Runs the import of Canvas course 777 into course 1, against a small web
     * server that answers like Canvas. The lists hold usernames.
     */
    private function importFromCanvas(array $students, array $teachers): void
    {
        $people = fn(array $usernames) => array_map(fn($username) => [
            'id' => 1, 'integration_id' => $username, 'sortable_name' => 'Name, Canvas',
            'sis_user_id' => '', 'enrollments' => [],
        ], $usernames);
        $answers = [
            'courses' => [['id' => 777, 'name' => 'Canvas course', 'term' => null]],
            'student' => $people($students),
            'teacher' => $people($teachers),
        ];
        $script = tempnam(sys_get_temp_dir(), 'canvas');
        file_put_contents($script, '<?php
            $answers = json_decode(' . var_export(json_encode($answers), true) . ', true);
            $isUsers = str_contains($_SERVER["REQUEST_URI"], "/users");
            $isStudents = str_contains(urldecode($_SERVER["QUERY_STRING"]), "enrollment_type[]=student");
            header("Content-Type: application/json");
            echo json_encode($answers[$isUsers ? ($isStudents ? "student" : "teacher") : "courses"]);');
        $address = '127.0.0.1:8777';
        $log = ['file', '/dev/null', 'w'];
        $server = proc_open([PHP_BINARY, '-S', $address, $script], [1 => $log, 2 => $log], $pipes);
        try {
            $socket = false;
            for ($i = 0; $i < 100 && !($socket = @fsockopen("tcp://$address")); $i++) {
                usleep(50000);
            }
            $this->assertTrue($socket);

            $sysParameter = ClassRegistry::init('SysParameter');
            $sysParameter->setValue('system.canvas_enabled', 'true');
            $sysParameter->setValue('system.canvas_baseurl', "http://$address");
            $sysParameter->setValue('system.canvas_user_key', 'integration_id');
            $sysParameter->reload();
            ClassRegistry::init('UserOauth')->saveTokens(1, 'canvas', [
                'access_token' => 'token', 'refresh_token' => 'token', 'expires' => 3600,
            ]);

            $this->testAction('/users/import/1/canvas', [
                'fixturize' => true, 'method' => 'post', 'data' => ['User' => ['canvasCourse' => '777']],
            ]);
        } finally {
            proc_terminate($server);
            proc_close($server);
            unlink($script);
            ClassRegistry::init('SysParameter')->reload();
        }
    }

    private function classList(): array
    {
        $usernames = Set::extract('/User/username', ClassRegistry::init('User')->getEnrolledStudents(1));
        sort($usernames);
        return $usernames;
    }

    public function testCanvasImportMakesTheClassMatchCanvas()
    {
        $removed = array_diff(
            Set::extract('/User/id', ClassRegistry::init('User')->getEnrolledStudents(1)), [5]);
        $this->assertTrue(count($removed) > 0);
        AuditRecorder::start();
        $this->importFromCanvas(['redshirt0001', 'canvasstudent'], ['instructor2']);
        $lines = AuditRecorder::stop();

        $new = ClassRegistry::init('User')->field('id', ['User.username' => 'canvasstudent']);
        $expected = [
            "user.role.change success, user $new: none -> role 5",
            "course.role.change success, user $new in course 1: none -> role 5",
            'course.role.change success, user 3 in course 1: none -> role 3',
            'users.import success, course 1: users from Canvas, 1 new and 2 existing',
        ];
        foreach ($removed as $id) {
            $expected[] = "course.role.change success, user $id in course 1: role 5 -> none";
        }
        sort($lines);
        sort($expected);
        $this->assertEqual($lines, $expected);
        $this->assertEqual($this->flashText(), 'Import successful! See below for import details.');
        $this->assertEqual($this->classList(), ['canvasstudent', 'redshirt0001']);
        $this->assertTrue($this->isInCourse('UserCourse', 3, 1));
    }

    public function testCanvasImportWithNoStudentsAddsTheStaffAndRemovesNobody()
    {
        $before = $this->classList();
        $this->assertTrue(count($before) > 0);
        $this->assertFalse($this->isInCourse('UserCourse', 3, 1));

        $this->importFromCanvas([], ['instructor2']);

        $this->assertEqual($this->flashText(),
            'Canvas listed no students for this course, so no students were added or removed.');
        $this->assertEqual($this->classList(), $before);
        $this->assertTrue($this->isInCourse('UserCourse', 3, 1));
    }

    public function testCanvasImportOfANewTeacherIsLogged()
    {
        AuditRecorder::start();
        $this->importFromCanvas(['redshirt0001'], ['canvasteacher']);
        $lines = AuditRecorder::stop();

        $id = ClassRegistry::init('User')->field('id', ['User.username' => 'canvasteacher']);
        $this->assertEqual($this->roleOf($id), 3);
        $this->assertTrue($this->isInCourse('UserCourse', $id, 1));
        $this->assertEqual(array_values(array_filter($lines, fn($line) => str_contains($line, "user $id"))), [
            "user.role.change success, user $id: none -> role 3",
            "course.role.change success, user $id in course 1: none -> role 3",
        ]);
    }
}
