<?php
App::import('Component', 'Saml');
require_once dirname(__FILE__) . '/../libs/saml_test_kit.php';

/** A log engine that keeps every line. */
class SamlLogRecorder
{
    public static array $lines = [];

    public function write($type, $message)
    {
        self::$lines[] = $type . ' ' . (is_array($message) ? $message['message'] : $message);
        return true;
    }
}

class SamlComponentTestCase extends CakeTestCase
{
    public function startTest($method)
    {
        SamlLogRecorder::$lines = [];
        CakeLog::config('saml_recorder', ['engine' => 'SamlLogRecorder']);
    }

    public function endTest($method)
    {
        CakeLog::drop('saml_recorder');
        putenv('SAML_SETTINGS');
    }

    public function testAttributeValuesAreMaskedInTheLog()
    {
        $kit = new SamlTestKit();
        putenv('SAML_SETTINGS=' . json_encode($kit->settings));
        $values = [
            SamlComponent::GIVEN_NAME_OID => 'Zoé',
            SamlComponent::STUDENT_NO_OID => '87654321',
            SamlComponent::EMAIL_OID => 'someone@example.com',
            SamlComponent::LAST_NAME_OID => 'Émié',
        ];
        $response = $kit->buildResponse(['editAssertion' => function (DOMDocument $doc) use ($values) {
            $ns = 'urn:oasis:names:tc:SAML:2.0:assertion';
            $statement = $doc->getElementsByTagNameNS($ns, 'AttributeStatement')->item(0);
            foreach ($values as $name => $value) {
                $attribute = $statement->appendChild($doc->createElementNS($ns, 'saml2:Attribute'));
                $attribute->setAttribute('Name', $name);
                $attribute->appendChild($doc->createElementNS($ns, 'saml2:AttributeValue', $value));
            }
        }]);

        $result = (new SamlComponent())->processResponse($response);

        $this->assertEqual($result['username'], 'testuser123');
        $this->assertEqual($result['attributes'][SamlComponent::EMAIL_OID], 'someone@example.com');
        $log = implode("\n", SamlLogRecorder::$lines);
        $this->assertTrue(str_contains($log, 'debug SAML: Assertion attributes | username=t*********3'
            . ' | given_name=*** | last_name=É**é | student_no=8******1 | email=s*****************m'));
        foreach ($values as $value) {
            $this->assertFalse(str_contains($log, $value));
        }
    }
}
