<?php
require_once APP . 'libs/audit_log.php';
require_once dirname(__FILE__) . '/audit_recorder.php';
App::import('Core', 'CakeSession');

// A session that checks itself without starting a real one.
class CakeSessionForAudit extends CakeSession
{
    public $destroyed = false;
    function destroy() { $this->destroyed = true; }
    function checkNow() { $this->_checkValid(); }
}

// A log engine that fails, as a full disk would.
class ThrowingLogForAudit
{
    function write($type, $message) { throw new RuntimeException('disk full'); }
}

/**
 * Tests for the audit lines: their fields, that they are kept at every log
 * level, and the lines for sessions that end.
 *
 * @package app.tests.cases.libs
 */
class AuditLogTestCase extends CakeTestCase
{
    private $path;
    private $level;
    private $session;

    function startTest($method)
    {
        $this->path = TMP . 'audit_log_' . uniqid() . DS;
        mkdir($this->path);
        $this->level = getenv('IPEER_LOG_LEVEL');
        $this->session = $_SESSION ?? null;
        RequestContext::reset();
        RequestContext::setUserId('7');
        RequestContext::setUsername('someone');
    }

    function endTest($method)
    {
        CakeLog::drop('audit_test');
        AuditRecorder::stop();
        putenv($this->level === false ? 'IPEER_LOG_LEVEL' : "IPEER_LOG_LEVEL=$this->level");
        $_SESSION = $this->session;
        RequestContext::reset();
        array_map('unlink', glob($this->path . '*'));
        rmdir($this->path);
    }

    private function useEngine(string $engine, string $level): void
    {
        putenv("IPEER_LOG_LEVEL=$level");
        CakeLog::config('audit_test', ['engine' => $engine, 'path' => $this->path]);
    }

    private function written(): string
    {
        return implode('', array_map('file_get_contents', glob($this->path . '*')));
    }

    // A log engine that fails must not stop the request; PHP's error log
    // says the line was lost.
    function testAFailingLogDoesNotStopTheRequest()
    {
        CakeLog::config('audit_test', ['engine' => 'ThrowingLogForAudit']);
        $old = ini_set('error_log', $this->path . 'php_errors');
        try {
            AuditLog::write('login', 'user 5');
        } finally {
            ini_set('error_log', $old);
        }

        $this->assertPattern('/Audit line not written: disk full/', $this->written());
    }

    function testLineHasTheFieldsAndIsKeptAboveInfo()
    {
        $this->useEngine('EcsLog', 'error');
        CakeLog::write('info', 'an ordinary line');
        AuditLog::write('user.role.change', 'user 5', 'role 5', 'role 4');

        $lines = explode("\n", trim($this->written()));
        $this->assertEqual(count($lines), 1);
        $entry = json_decode($lines[0], true);
        $this->assertEqual($entry['message'], 'Audit: user.role.change success, user 5: role 5 -> role 4');
        $this->assertEqual($entry['log.level'], 'info');
        $this->assertEqual($entry['user.id'], '7');
        $this->assertEqual($entry['event.dataset'], 'ipeer.audit');
        $this->assertEqual($entry['event.action'], 'user.role.change');
        $this->assertEqual($entry['event.outcome'], 'success');
        $this->assertEqual($entry['ipeer.audit.target'], 'user 5');
        $this->assertEqual($entry['ipeer.audit.old'], 'role 5');
        $this->assertEqual($entry['ipeer.audit.new'], 'role 4');
        $this->assertFalse(isset($entry['event.reason']));
    }

    function testLineWithABadByteIsKept()
    {
        $this->useEngine('EcsLog', 'info');
        AuditLog::failure('access.refused', "controllers/\xff", 'no permission');
        $entry = json_decode($this->written(), true);
        $this->assertEqual($entry['event.outcome'], 'failure');
        $this->assertEqual($entry['log.level'], 'warning');
        $this->assertEqual($entry['event.reason'], 'no permission');
    }

    function testReturningWithAnEndedSessionIsLogged()
    {
        $session = new CakeSessionForAudit(null, false);
        $session->_userAgent = 'browser';
        $lines = function ($time, $agent, $user) use ($session) {
            $_SESSION = ['Config' => ['time' => time() + $time, 'userAgent' => $agent, 'timeout' => 10], 'Auth' => $user];
            $session->sessionTime = time() + 3600;
            $session->destroyed = false;
            AuditRecorder::start();
            $session->checkNow();
            return AuditRecorder::stop();
        };
        $user = ['User' => ['id' => '5']];

        $refused = ['session.refused failure, user 5 (expired, or the browser changed)'];
        $this->assertEqual($lines(-60, 'browser', $user), $refused);
        $this->assertTrue($session->destroyed);
        $this->assertEqual($lines(3600, 'another', $user), $refused);
        $this->assertEqual($lines(-60, 'browser', []), []);
        $this->assertEqual($lines(3600, 'browser', $user), []);
        $this->assertFalse($session->destroyed);
    }
}
