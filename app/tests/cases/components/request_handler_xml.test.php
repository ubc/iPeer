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
    function startTest($method)
    {
        $this->savedContentType = $_SERVER['CONTENT_TYPE'] ?? null;
    }

    function endTest($method)
    {
        if ($this->savedContentType === null) {
            unset($_SERVER['CONTENT_TYPE']);
        } else {
            $_SERVER['CONTENT_TYPE'] = $this->savedContentType;
        }
    }

    function testXmlBodyIsNotParsed()
    {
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
