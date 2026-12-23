<?php
App::import('Controller', 'Guard.Guard');
App::import('Lib', 'ExtendedAuthTestCase');
require_once dirname(__FILE__) . '/../libs/audit_recorder.php';

Mock::generatePartial(
    'GuardController',
    'MockGuardController',
    array('_stop', 'header', 'render', 'redirect')
);

class GuardControllerTestCase extends ExtendedAuthTestCase {
    var $fixtures = array(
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

    function startCase() {}
    function endCase() {}

    function startTest($method) {
        echo $method . TEST_LB;
        $this->controller = new MockGuardController();
    }

    function endTest($method) {
        $this->expectedRedirect = null;
        putenv('FORCE_SAML_LOGIN=');
        putenv('SAML_SETTINGS=');
        unset($_GET['defaultlogin']);
        if (isset($this->controller->Auth)) {
            $this->controller->Auth->logout();
        }
        unset($this->controller);
        ClassRegistry::flush();
    }

    function getController() {
        return $this->controller;
    }

    // No authentication needed — we are testing the unauthenticated login
    // page — unless a test sets $this->login.
    function login($controller) { return $this->login ? parent::login($controller) : true; }

    private ?string $expectedRedirect = null;

    // testAction() rebuilds the mock, so an expectation set before it is lost.
    function afterLogin($controller) {
        if ($this->expectedRedirect !== null) {
            $controller->expectOnce('redirect', [$this->expectedRedirect]);
        }
    }

    function testForceSamlLoginBlocksDefaultloginBypass() {
        putenv('SAML_SETTINGS={"dummy":"config"}');
        putenv('FORCE_SAML_LOGIN=true');
        $_GET['defaultlogin'] = 'true';

        $result = $this->testAction('/login', array('method' => 'get', 'return' => 'vars'));

        $this->assertTrue(
            isset($result['saml_logout_notice']),
            '?defaultlogin=true bypass should be blocked when FORCE_SAML_LOGIN is active'
        );
        $this->assertTrue(
            !empty($result['local_auth_disabled']),
            'local_auth_disabled should be true so the "disabled" message is shown'
        );
    }

    function testForceSamlLoginBlocksCraftedPost() {
        putenv('SAML_SETTINGS={"dummy":"config"}');
        putenv('FORCE_SAML_LOGIN=true');

        $this->testAction('/login', array(
            'method' => 'post',
            'return' => 'vars',
            'data' => array('Guard' => array('username' => 'root', 'password' => 'ipeeripeer')),
        ));

        $this->assertFalse(
            (bool) $this->controller->Auth->user(),
            'Crafted POST to /login should not authenticate when FORCE_SAML_LOGIN is active'
        );
    }

    private function postLogin(string $username, string $password): array
    {
        AuditRecorder::start();
        $this->testAction('/login', [
            'method' => 'post',
            'return' => 'vars',
            'data' => ['Guard' => ['username' => $username, 'password' => $password]],
        ]);
        return AuditRecorder::stop();
    }

    // redshirt0001 is user 5.
    function testWrongPasswordIsLogged() {
        $lines = $this->postLogin('redshirt0001', 'wrongpassword');
        $this->assertFalse((bool) $this->controller->Auth->user());
        $this->assertEqual($lines, ['login failure, user 5 (wrong password or unknown username)']);
    }

    // The login page is not a page the student is refused: it sends them home.
    function testLoggedInStudentOpeningTheLoginPageGoesHome() {
        $this->login = ['User' => ['username' => 'redshirt0001', 'password' => md5('ipeeripeer')]];
        // only the login page's own redirect home, not a refusal first
        $this->expectedRedirect = '/';
        AuditRecorder::start();
        $this->testAction('/login', ['method' => 'get', 'return' => 'vars']);
        $this->assertEqual(AuditRecorder::stop(), []);
    }

    function testUnknownActionNeedsALogin() {
        $url = '/guard/guard/nosuchaction';
        $this->controller->constructClasses();
        $this->controller->params = Router::parse($url) + ['url' => ['url' => $url]];
        $this->controller->Component->initialize($this->controller);
        $this->controller->expectOnce('redirect', ['/login']);
        $this->assertFalse($this->controller->Auth->startup($this->controller));
    }

    function testUnknownUsernameIsLogged() {
        $lines = $this->postLogin('nosuchuser', 'wrongpassword');
        $this->assertFalse((bool) $this->controller->Auth->user());
        $this->assertEqual($lines, ['login failure, unknown username (wrong password or unknown username)']);
    }
}
