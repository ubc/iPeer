<?php
App::import('Lib', 'Toolkit');
App::import('Core', 'ConnectionManager');
App::import('Component', 'Guard.Guard');
App::import('Core', 'DboSource');

// a database driver whose PHP extension isn't loaded
class DisabledDboForError extends DboSource
{
    function enabled() { return false; }
}

Mock::generatePartial('GuardComponent', 'MockGuardComponentForError', array('_stop'));

/**
 * Tests for code that reports a fatal-looking error with trigger_error()
 * and then carries on (or stops explicitly). Under the test runner, as with
 * Cake's CakeLog handler in production, the error is reported and execution
 * continues, so these pin the message and what happens next.
 *
 * @package app.tests.cases.libs
 */
class UserErrorsTestCase extends CakeTestCase
{
    function testParseCSVMissingFileReportsErrorAndReturnsEmpty()
    {
        $file = TMP . 'no_such_file_' . uniqid() . '.csv';

        // fopen()'s own warning, then Toolkit's error
        $this->expectError(new PatternExpectation('/Failed to open stream/i'));
        $this->expectError(new PatternExpectation('/^Error to open file /'));
        $result = Toolkit::parseCSV($file);

        $this->assertIdentical(array(), $result);
    }

    function testGetDataSourceUnknownNameReportsErrorAndReturnsNull()
    {
        $this->expectError(new PatternExpectation('/Non-existent data source no_such_datasource/'));
        $db = ConnectionManager::getDataSource('no_such_datasource');

        $this->assertNull($db);
    }

    function testDatabaseErrorIsLoggedWithoutTheValueWhenDebugIsOff()
    {
        $path = TMP . 'sql_error_' . uniqid() . DS;
        mkdir($path);
        CakeLog::config('sql_error_test', ['engine' => 'FileLog', 'path' => $path]);
        $debug = Configure::read('debug');
        Configure::write('debug', 0);
        $db = ConnectionManager::getDataSource('default');
        $result = $db->execute("SELECT secret_value FROM courses");
        $duplicate = $db->execute("INSERT INTO courses (id, course) SELECT id, 'secret text' FROM courses LIMIT 1");
        Configure::write('debug', $debug);
        CakeLog::drop('sql_error_test');
        $log = implode('', array_map('file_get_contents', glob($path . '*')));
        array_map('unlink', glob($path . '*'));
        rmdir($path);

        $this->assertIdentical($result, false);
        $this->assertIdentical($duplicate, false);
        $this->assertPattern("/SQL error 1054 column 'secret_value'/", $log);
        $this->assertPattern('/SQL error 1062/', $log);
        $this->assertNoPattern('/secret text|PRIMARY/', $log);
    }

    function testGuardErrorReportsErrorAndStops()
    {
        $guard = new MockGuardComponentForError();
        $guard->expectOnce('_stop');

        $this->expectError(new PatternExpectation('/^Guard error message$/'));
        $guard->error('Guard error message');
    }

    function testDboSourceDisabledDriverThrows()
    {
        try {
            new DisabledDboForError(array(), false);
            $this->fail('Expected a RuntimeException for a disabled driver');
        } catch (RuntimeException $e) {
            $this->assertEqual('DisabledDboForError - Selected driver is not enabled', $e->getMessage());
        }
    }
}
