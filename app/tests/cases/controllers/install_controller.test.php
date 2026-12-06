<?php
App::import('Controller', 'Install');

// Records cakeError() calls instead of rendering, and lets each test choose
// whether the site counts as installed. _stop does nothing so the test
// process survives.
class MockInstallController extends InstallController {
    var $autoRender = false;
    var $installed = true;
    var $errors = array();

    function _isInstalled() {
        return $this->installed;
    }

    function cakeError($method, $messages = array()) {
        $this->errors[] = $method;
        return null; // the real one renders the error page and exits
    }

    function _stop($status = 0) {}
}

class InstallControllerTestCase extends CakeTestCase {

    function startCase() {
        echo "Start Install controller test.\n";
    }

    // install4 creates a super admin and reruns the database setup without
    // a login, so on an installed site the installer must 404. routes.php
    // alone does not stop it: its /install/* rule is case-sensitive, so
    // /Install/install4 still reaches this controller.
    function testInstallerRefusesToRunOnAnInstalledSite() {
        foreach (array('index', 'install2', 'install3', 'install4', 'gpl') as $action) {
            $controller = new MockInstallController();
            $controller->installed = true;
            $controller->params['action'] = $action;
            $controller->beforeFilter();
            $this->assertEqual($controller->errors, array('error404'), "installer action $action must 404 on an installed site");
        }
    }

    // A fresh install redirects to install5 right after install4 has
    // created the tables, so the static "installation complete" page must
    // still render once the site counts as installed.
    function testInstallCompletePageStillRendersAfterInstall() {
        $controller = new MockInstallController();
        $controller->installed = true;
        $controller->params['action'] = 'install5';
        $controller->beforeFilter();
        $this->assertEqual($controller->errors, array());
    }

    function testInstallerRunsOnAFreshSite() {
        $controller = new MockInstallController();
        $controller->installed = false;
        $controller->params['action'] = 'install4';
        $controller->beforeFilter();
        $this->assertEqual($controller->errors, array());
    }
}
