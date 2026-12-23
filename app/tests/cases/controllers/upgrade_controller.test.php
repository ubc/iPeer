<?php
App::import('Controller', 'Upgrade');

Mock::generatePartial('UpgradeController', 'MockUpgradeController', ['redirect', '_clearCaches']);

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

    public function endTest($method)
    {
        ClassRegistry::init('SysParameter')->reload();
        ClassRegistry::flush();
    }

    public function testCachesStayWhenTheUserMayNotUpgrade()
    {
        $controller = $this->controller();
        $controller->expectOnce('redirect', ['/home']);
        $controller->expectNever('_clearCaches');
        $controller->beforeFilter();
    }

    public function testCachesAreClearedForAnUpgrade()
    {
        // A database from before version 3.1 has no system.version.
        $sysParameter = ClassRegistry::init('SysParameter');
        $sysParameter->deleteAll(['SysParameter.parameter_code' => 'system.version']);
        $sysParameter->reload();

        $controller = $this->controller();
        $controller->expectNever('redirect');
        $controller->expectOnce('_clearCaches');
        $controller->beforeFilter();
    }
}
