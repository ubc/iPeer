<?php

require_once ROOT . DS . 'app' . DS . 'libs' . DS . 'IPeerSamlResponse.php';
require_once __DIR__ . DS . 'saml_test_kit.php';

/**
 * Tests for IPeerSamlResponse.
 *
 * Each test gets fresh IdP and SP key pairs from SamlTestKit, so no real
 * credentials are needed. SamlTestKit::buildResponse() makes a signed and
 * encrypted SAMLResponse; its options change single fields to make each
 * validation fail.
 *
 * @package    app.tests.cases.libs
 */
class IPeerSamlResponseTestCase extends CakeTestCase
{
    private $samlTestKit;
    private $settings;

    public function startTest($method)
    {
        $this->samlTestKit = new SamlTestKit();
        $this->settings    = $this->samlTestKit->settings;
    }

    public function testHappyPath()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse());
        $response->validate();

        $attrs = [];
        foreach ($response->getAttributes() as $name => $values) {
            $attrs[$name] = $values[0];
        }
        $this->assertEqual('testuser123', $attrs['urn:oid:1.3.6.1.4.1.60.6.1.6']);
    }

    public function testSignedWithUnknownKey()
    {
        $wrongKey  = SamlTestKit::genPrivKey();
        $wrongCert = SamlTestKit::genCert($wrongKey, 'Unknown IdP');
        $response  = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'idpPrivKey' => $wrongKey,
            'idpCert'    => $wrongCert,
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for unknown signing key');
        } catch (Exception $e) {
            $this->assertPattern('/signature does not match IdP certificate/', $e->getMessage());
        }
    }

    public function testTamperedAssertionContent()
    {
        // Assertion is signed then its content is mutated before encryption;
        // decryption succeeds but signature validation must catch the tampering.
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'tamperAfterSign' => true,
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for tampered assertion');
        } catch (Exception $e) {
            $this->assertPattern('/Reference validation failed/', $e->getMessage());
        }
    }

    public function testFailureStatusCode()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'statusCode' => 'urn:oasis:names:tc:SAML:2.0:status:Responder',
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for non-Success status');
        } catch (Exception $e) {
            $this->assertPattern('/The status code of the Response was not Success/', $e->getMessage());
        }
    }

    public function testExpiredAssertion()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'notOnOrAfter' => gmdate('Y-m-d\TH:i:s\Z', time() - SamlTestKit::TIMESTAMP_SKEW),
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for expired assertion');
        } catch (Exception $e) {
            $this->assertPattern('/timestamp: expired/', $e->getMessage());
        }
    }

    public function testAssertionNotYetValid()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'notBefore' => gmdate('Y-m-d\TH:i:s\Z', time() + SamlTestKit::TIMESTAMP_SKEW),
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for not-yet-valid assertion');
        } catch (Exception $e) {
            $this->assertPattern('/timestamp: not yet valid/', $e->getMessage());
        }
    }

    public function testIssuerMismatch()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'issuer' => 'https://evil.example.com',
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for issuer mismatch');
        } catch (Exception $e) {
            $this->assertPattern('/[Ii]ssuer/', $e->getMessage());
        }
    }

    public function testAudienceMismatch()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'audience' => 'https://other-sp.example.com',
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for audience mismatch');
        } catch (Exception $e) {
            $this->assertPattern('/[Aa]udience/', $e->getMessage());
        }
    }

    public function testDestinationMismatch()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'destinationUrl' => 'https://evil.example.com/acs',
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for destination mismatch');
        } catch (Exception $e) {
            $this->assertPattern('/[Dd]estination/', $e->getMessage());
        }
    }

    public function testRecipientMismatch()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'recipientUrl' => 'https://evil.example.com/acs',
        ]));
        try {
            $response->validate();
            $this->fail('Expected exception not thrown for recipient mismatch');
        } catch (Exception $e) {
            $this->assertPattern('/[Rr]ecipient/', $e->getMessage());
        }
    }

    public function testMissingDecryptionKey()
    {
        $settings = $this->settings;
        unset($settings['sp']['privateKeyForDecryption']);
        putenv('IPEER_SECRET_KEY'); // ensure env var is not set

        try {
            new IPeerSamlResponse($settings, $this->samlTestKit->buildResponse());
            $this->fail('Expected exception not thrown for missing decryption key');
        } catch (Exception $e) {
            $this->assertPattern('/decryption key/i', $e->getMessage());
        }
    }

    public function testEmptyResponse()
    {
        try {
            new IPeerSamlResponse($this->settings, '');
            $this->fail('Expected exception not thrown for empty response');
        } catch (Exception $e) {
            $this->assertPattern('/Empty SAMLResponse/i', $e->getMessage());
        }
    }

    public function testDecryptionKeyFromEnv()
    {
        $settings = $this->settings;
        unset($settings['sp']['privateKeyForDecryption']);
        putenv('IPEER_SECRET_KEY=' . SamlTestKit::keyBase64($this->samlTestKit->spPrivKeyPem));

        try {
            $response = new IPeerSamlResponse($settings, $this->samlTestKit->buildResponse());
            $response->validate();

            $attrs = [];
            foreach ($response->getAttributes() as $name => $values) {
                $attrs[$name] = $values[0];
            }

            $this->assertTrue(isset($attrs['urn:oid:1.3.6.1.4.1.60.6.1.6']));
            $this->assertEqual('testuser123', $attrs['urn:oid:1.3.6.1.4.1.60.6.1.6']);
        } finally {
            putenv('IPEER_SECRET_KEY');
        }
    }

    // The IdP can sign both the Response and the assertion. The parent
    // constructor checks the Response signature before decrypting; validate()
    // checks the assertion signature.
    public function testResponseAndAssertionBothSigned()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse(['signResponse' => true]));
        $response->validate();
        $this->assertTrue($response->hasValidResponseSignature());

        $this->assertEqual($response->getAttributes()['urn:oid:1.3.6.1.4.1.60.6.1.6'][0], 'testuser123');
    }

    // A valid Response signature does not make up for a damaged assertion signature.
    public function testSignedResponseWithDamagedAssertionSignature()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'signResponse' => true, 'tamperAfterSign' => true,
        ]));
        try {
            $response->validate();
            $this->fail('A damaged assertion signature was accepted');
        } catch (Exception $e) {
            $this->assertPattern('/Reference validation failed/', $e->getMessage());
        }
    }

    // A user's own genuine response nested in a crafted one, next to an
    // unsigned assertion for someone else, must not log that person in.
    public function testWrappedResponseIsRefused()
    {
        try {
            // Refused by validate(): the nested encrypted assertion is not the
            // Response's own, so it is not decrypted.
            $response = new IPeerSamlResponse($this->settings,
                $this->samlTestKit->buildWrappedResponse('student1', 'admin1'));
            $response->validate();
            $this->fail('A wrapped response was accepted for: '
                . implode(', ', array_merge(...array_values($response->getAttributes()))));
        } catch (Exception $e) {
            $this->assertPattern('/encrypted assertion/', $e->getMessage());
        }
    }

    public function testUnencryptedAssertionIsRefused()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse(['encrypt' => false]));
        try {
            $response->validate();
            $this->fail('An unencrypted assertion was accepted');
        } catch (Exception $e) {
            $this->assertPattern('/one encrypted assertion/', $e->getMessage());
        }
    }

    public function testUnsignedAssertionIsRefused()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse(['signAssertion' => false]));
        try {
            $response->validate();
            $this->fail('An unsigned assertion was accepted');
        } catch (Exception $e) {
            $this->assertPattern('/The assertion is not signed/', $e->getMessage());
        }
    }

    // An IdP error response has no assertion: its status is what the log shows.
    public function testFailureStatusIsReportedFirst()
    {
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'statusCode' => 'urn:oasis:names:tc:SAML:2.0:status:Responder', 'encrypt' => false,
        ]));
        try {
            $response->validate();
            $this->fail('A failure status was accepted');
        } catch (Exception $e) {
            $this->assertPattern('/The status code of the Response was not Success/', $e->getMessage());
        }
    }

    public function testResponseSignedWithUnknownKey()
    {
        $otherKey = SamlTestKit::genPrivKey();
        $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse([
            'signResponse' => true, 'responseKey' => $otherKey,
            'responseCert' => SamlTestKit::genCert($otherKey, 'Unknown IdP'),
        ]));
        try {
            $response->validate();
            $this->fail('A Response signed with an unknown key was accepted');
        } catch (Exception $e) {
            $this->assertPattern('/The Response signature could not be verified/', $e->getMessage());
        }
    }

    // A response that fails $reason, and only that.
    private function expectRefused(array $opts, string $reason)
    {
        try {
            $response = new IPeerSamlResponse($this->settings, $this->samlTestKit->buildResponse($opts));
            $response->validate();
            $this->fail("The response was accepted; expected: $reason");
        } catch (Exception $e) {
            $this->assertPattern($reason, $e->getMessage());
        }
    }

    // Changes the assertion before it is signed.
    private static function inAssertion(string $xpath, callable $change): callable
    {
        return function (DOMDocument $doc) use ($xpath, $change) {
            $found = new DOMXPath($doc);
            $found->registerNamespace('saml2', 'urn:oasis:names:tc:SAML:2.0:assertion');
            $nodes = $found->query($xpath);
            if ($nodes->length !== 1) {
                throw new RuntimeException("saml_assertion.xml has no single $xpath");
            }
            $change($nodes->item(0));
        };
    }

    public function testExpiredSubjectConfirmation()
    {
        $this->expectRefused([
            'subjectNotOnOrAfter' => gmdate('Y-m-d\TH:i:s\Z', time() - SamlTestKit::TIMESTAMP_SKEW),
        ], '/SubjectConfirmationData has expired/');
    }

    public function testSubjectConfirmationWithoutEnd()
    {
        $this->expectRefused(['editAssertion' => self::inAssertion('//saml2:SubjectConfirmationData',
            fn (DOMElement $data) => $data->removeAttribute('NotOnOrAfter'))], '/SubjectConfirmationData has expired/');
    }

    public function testConditionsWithoutEnd()
    {
        $this->expectRefused(['editAssertion' => self::inAssertion('//saml2:Conditions',
            fn (DOMElement $conditions) => $conditions->removeAttribute('NotOnOrAfter'))], '/no Conditions NotOnOrAfter/');
    }

    public function testConfirmationThatIsNotBearer()
    {
        $this->expectRefused(['editAssertion' => self::inAssertion('//saml2:SubjectConfirmation',
            fn (DOMElement $confirmation) => $confirmation->setAttribute('Method', 'urn:oasis:names:tc:SAML:2.0:cm:holder-of-key'))],
            '/one bearer SubjectConfirmationData/');
    }

    public function testNoAuthnStatement()
    {
        $this->expectRefused(['editAssertion' => self::inAssertion('//saml2:AuthnStatement',
            fn (DOMElement $statement) => $statement->parentNode->removeChild($statement))], '/one AuthnStatement/');
    }

    public function testTwoAuthnStatements()
    {
        $this->expectRefused(['editAssertion' => self::inAssertion('//saml2:AuthnStatement',
            fn (DOMElement $statement) => $statement->parentNode->insertBefore($statement->cloneNode(true), $statement))],
            '/one AuthnStatement/');
    }

    // The genuine encrypted assertion is in its place; a plain one is added in the Extensions.
    public function testPlainAssertionBesideTheEncryptedOneIsRefused()
    {
        $this->expectRefused(['username' => 'student1', 'extensions' => $this->samlTestKit->plainAssertion('admin1')],
            '/one encrypted assertion/');
    }
}
