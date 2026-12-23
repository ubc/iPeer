<?php
App::import('Controller', 'Upgrade');
require_once dirname(__FILE__) . '/../libs/audit_recorder.php';

Mock::generatePartial('UpgradeController', 'MockUpgradeController', ['redirect']);

class UpgradeControllerTestCase extends CakeTestCase
{
    public $fixtures = ['app.sys_parameter', 'app.user', 'app.role', 'app.roles_user'];

    private function controller(): UpgradeController
    {
        $controller = new MockUpgradeController();
        $controller->constructClasses();
        $controller->params = ['plugin' => '', 'controller' => 'upgrade', 'action' => 'index'];
        return $controller;
    }

    private function fillCaches(): void
    {
        Configure::write('Cache.disable', false); // tests run without the cache
        Cache::write('upgrade_test', 'kept', 'default');
        Cache::write('upgrade_test', 'kept', 'configuration');
    }

    public function endTest($method)
    {
        Cache::delete('upgrade_test', 'default');
        ClassRegistry::init('SysParameter')->reload();
        Configure::write('Cache.disable', true);
        ClassRegistry::flush();
    }

    public function testCachesStayWhenTheUserMayNotUpgrade()
    {
        $this->fillCaches();
        $controller = $this->controller();
        $controller->expectOnce('redirect', ['/home']);
        AuditRecorder::start();
        $controller->beforeFilter();
        $this->assertEqual(AuditRecorder::stop(), ['access.refused failure, controllers/Upgrade (no permission)']);

        $this->assertIdentical(Cache::read('upgrade_test', 'default'), 'kept');
        $this->assertIdentical(Cache::read('upgrade_test', 'configuration'), 'kept');
    }

    public function testCachesAreClearedForAnUpgrade()
    {
        // A database from before version 3.1 has no system.version.
        $sysParameter = ClassRegistry::init('SysParameter');
        $sysParameter->deleteAll(['SysParameter.parameter_code' => 'system.version']);
        $sysParameter->reload();
        $this->fillCaches();
        // left in the cache by another database
        Cache::write('system.version', '3.4.0', 'configuration');

        $controller = $this->controller();
        $controller->expectNever('redirect');
        $controller->beforeFilter();

        $this->assertFalse(Cache::read('upgrade_test', 'default'));
        $this->assertFalse(Cache::read('upgrade_test', 'configuration'));
    }
}
