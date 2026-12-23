<?php
if (!class_exists('Dispatcher')) {
    require CAKE . 'dispatcher.php';
}

class DispatcherUriTestCase extends CakeTestCase
{
    private $server;

    public function startTest($method)
    {
        $this->server = $_SERVER;
    }

    public function endTest($method)
    {
        $_SERVER = $this->server;
    }

    public function testUriIsTheOneTheWebServerSaw()
    {
        $_SERVER['REQUEST_URI'] = '/courses/home/1';
        $_SERVER['HTTP_X_REWRITE_URL'] = '/users';
        $dispatcher = new Dispatcher();
        $this->assertEqual($dispatcher->uri(), '/courses/home/1');
    }
}
