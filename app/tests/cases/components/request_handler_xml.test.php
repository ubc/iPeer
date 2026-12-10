<?php
App::import('Component', 'RequestHandler');

class RequestHandlerXmlTestController extends Controller
{
    public $name = 'RequestHandlerXmlTest';
    public $uses = null;
}

/**
 * RequestHandler does not turn an XML request body into controller data;
 * iPeer sends no XML requests.
 *
 * @package app.tests.cases.components
 */
class RequestHandlerXmlTestCase extends CakeTestCase
{
    private array $savedServer = [];

    function startTest($method)
    {
        foreach (['CONTENT_TYPE', 'REQUEST_METHOD'] as $key) {
            $this->savedServer[$key] = $_SERVER[$key] ?? null;
        }
    }

    function endTest($method)
    {
        foreach ($this->savedServer as $key => $value) {
            if ($value === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $value;
            }
        }
    }

    function testXmlBodyIsNotParsed()
    {
        // Only a POST or PUT counts as an XML request.
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_TYPE'] = 'application/xml';
        $controller = new RequestHandlerXmlTestController();
        $handler = new RequestHandlerComponent();
        $handler->initialize($controller);
        // An unknown extension skips the response-header branches, which
        // would call header() in the test runner.
        $handler->ext = 'none';
        // Before the change, startup() replaced data with the parsed XML body.
        $controller->data = ['Course' => ['id' => 1]];

        $handler->startup($controller);

        $this->assertEqual($controller->data, ['Course' => ['id' => 1]]);
    }
}
