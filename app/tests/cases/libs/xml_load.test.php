<?php
App::import('Core', 'Xml');

/**
 * Xml::load() parses XML strings only; a file path or URL is not read.
 *
 * @package app.tests.cases.libs
 */
class XmlLoadTestCase extends CakeTestCase
{
    function testParsesString()
    {
        $xml = new Xml('<data><name>x</name></data>');

        $this->assertEqual($xml->toArray(), ['Data' => ['name' => 'x']]);
    }

    function testDoesNotReadFilePath()
    {
        $path = TMP . 'xml_load_test.xml';
        file_put_contents($path, '<data><name>from file</name></data>');
        $this->expectError(new PatternExpectation('/XML cannot be read/'));

        $xml = new Xml($path);

        unlink($path);
        $this->assertEqual($xml->toArray(), []);
    }

    function testDoesNotFetchUrl()
    {
        $this->expectError(new PatternExpectation('/XML cannot be read/'));

        $xml = new Xml('http://127.0.0.1:1/');

        $this->assertEqual($xml->toArray(), []);
    }
}
