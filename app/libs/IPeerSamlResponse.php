<?php
/** @noinspection PhpComposerExtensionStubsInspection */

require_once ROOT . DS . 'vendor' . DS . 'autoload.php';

use OneLogin\Saml2\Constants;
use OneLogin\Saml2\Response;
use OneLogin\Saml2\Settings;
use OneLogin\Saml2\Utils;
use RobRichards\XMLSecLibs\XMLSecEnc;

/**
 * We extend `OneLogin\Saml2\Response` to override some problematic methods that don't work
 * with our IdP, plus add new ones where overrides aren't possible.
 *
 * The main changes include:
 * - how the decryption key is loaded (the library assumes the same private key is used for
 *   both signing requests and decrypting responses, whereas we use two separate keys)
 * - a workaround for a key algorithm mismatch (https://github.com/SAML-Toolkits/php-saml/issues/627):
 *   the parent's decryptAssertion() passes the AES symmetric key to Utils::decryptElement()
 *   (via its private decryptNameId() method) where an RSA key is expected, triggering a mismatch.
 *   We override decryptAssertion() to perform the same decryption without calling decryptNameId().
 * - validate() instead of isValid(): when the Response is signed, the parent constructor
 *   checks that signature on the received XML before decrypting (strict mode). validate()
 *   checks the assertion's own signature, as the attributes are read from the assertion.
 */
class IPeerSamlResponse extends Response
{
    /**
     * @param array $config Full SAML settings array (e.g. from SAML_SETTINGS env var).
     *                         sp.privateKeyForDecryption is extracted and used to patch
     *                         sp.privateKey before passing to Settings; falls back to
     *                         IPEER_SECRET_KEY env var.
     * @param string|null $response Base64-encoded SAMLResponse
     * @throws Exception if no decryption key is available
     */
    public function __construct(array $config, string|null $response)
    {
        if (empty($response)) {
            throw new Exception('Empty SAMLResponse received');
        }

        $decryptKey = getenv('IPEER_SECRET_KEY') ?: ($config['sp']['privateKeyForDecryption'] ?? null);
        if (!$decryptKey) {
            throw new Exception('No decryption key available (sp.privateKeyForDecryption or IPEER_SECRET_KEY)');
        }

        // Patch sp.privateKey so our decryptAssertion() override uses the decryption key.
        $config['sp']['privateKey'] = $decryptKey;
        // privateKeyForDecryption is our own custom setting (not intended for the library)
        unset($config['sp']['privateKeyForDecryption']);

        parent::__construct(new Settings($config), $response);
    }

    public function validate()
    {
        $this->checkStatus();
        $this->validateStructure();
        $this->validateDestination();
        $this->validateAssertionSignature();
        $this->validateTimestamps();
        $this->validateSubject();
        $this->validateIssuers();
        $this->validateAudiences();
    }

    /**
     * The response must hold exactly one assertion, encrypted, directly under
     * the Response. The attributes are read from that assertion, so it is the
     * one whose signature validateAssertionSignature() checks.
     */
    protected function validateStructure()
    {
        $one = fn (DOMDocument $doc, string $all, string $top) =>
            Utils::query($doc, $all)->length === 1 && Utils::query($doc, $top)->length === 1;

        // The parent constructor checks a Response signature before decrypting
        // and does not decrypt when it does not match.
        if (!$this->encrypted && Utils::query($this->document, '//saml:EncryptedAssertion')->length > 0) {
            throw new Exception('The Response signature does not match the IdP certificate');
        }
        if (!$this->encrypted
            || Utils::query($this->document, '//samlp:Response')->length !== 1
            || Utils::query($this->document, '//saml:Assertion')->length !== 0
            || !$one($this->document, '//saml:EncryptedAssertion', '/samlp:Response/saml:EncryptedAssertion')
            || !$one($this->decryptedDocument, '//saml:Assertion', '/samlp:Response/saml:Assertion')
            || Utils::query($this->decryptedDocument, '//saml:EncryptedAssertion')->length !== 0
        ) {
            throw new Exception('The response must hold one encrypted assertion');
        }
    }

    /**
     * Checks the signature of the assertion itself (not the first signature
     * of the document), and that it signs that assertion.
     */
    protected function validateAssertionSignature()
    {
        $idpCert = $this->_settings->getIdPData()['x509cert'] ?? null;
        if (!$idpCert) {
            throw new Exception('IdP certificate not configured (idp.x509cert missing from SAML_SETTINGS)');
        }

        $signaturePath = '/samlp:Response/saml:Assertion/ds:Signature';
        $assertionId = Utils::query($this->decryptedDocument, '/samlp:Response/saml:Assertion/@ID')->item(0)->value ?? '';
        $references = Utils::query($this->decryptedDocument, $signaturePath . '/ds:SignedInfo/ds:Reference/@URI');
        if ($assertionId === '' || $references->length !== 1 || $references->item(0)->value !== '#' . $assertionId) {
            throw new Exception('The assertion is not signed');
        }

        if (!Utils::validateSign($this->decryptedDocument, Utils::formatCert($idpCert), null, 'sha1', $signaturePath)) {
            throw new Exception('Assertion signature validation failed — signature does not match IdP certificate');
        }
    }

    protected function validateIssuers()
    {
        $expectedIssuer = $this->_settings->getIdPData()['entityId'] ?? null;
        if (!$expectedIssuer) {
            CakeLog::write('warning', 'SAML: idp.entityId not configured — skipping issuer validation');
            return;
        }

        $issuers = $this->getIssuers();
        if (empty($issuers)) {
            throw new Exception('No Issuer element found in response');
        }

        $normalizedExpected = rtrim($expectedIssuer, '/');
        foreach ($issuers as $issuer) {
            if (rtrim($issuer, '/') !== $normalizedExpected) {
                throw new Exception("Issuer mismatch (expected=$expectedIssuer, got=$issuer)");
            }
        }
    }

    /**
     * Validate that the SP entityId appears in the assertion's AudienceRestriction.
     *
     * @throws Exception
     */
    public function validateAudiences()
    {
        $spEntityId = $this->_settings->getSPData()['entityId'] ?? null;
        if (empty($spEntityId)) {
            CakeLog::write('warning', 'SAML: sp.entityId not configured — skipping audience validation');
            return;
        }

        $audiences = $this->getAudiences();
        if (empty($audiences)) {
            throw new Exception('No AudienceRestriction found in assertion');
        }

        if (!in_array($spEntityId, $audiences)) {
            throw new Exception("Audience mismatch — SP entityId '$spEntityId' not in assertion audiences: " . implode(', ', $audiences));
        }
    }

    protected function validateDestination()
    {
        $destination = $this->document->documentElement->getAttribute('Destination');
        if (empty($destination)) {
            CakeLog::write('warning', 'SAML: Response has no Destination attribute');
            return;
        }

        $acsUrl = $this->_settings->getSPData()['assertionConsumerService']['url'] ?? null;
        if (!$acsUrl) {
            CakeLog::write('warning', 'SAML: sp.assertionConsumerService.url not configured — skipping Destination validation');
            return;
        }

        if (rtrim($destination, '/') !== rtrim($acsUrl, '/')) {
            throw new Exception("Destination mismatch (expected=$acsUrl, got=$destination)");
        }
    }

    /**
     * The assertion's subject: one bearer confirmation for our ACS URL that
     * has not expired, one AuthnStatement, and an end time in Conditions.
     * All read from the signed assertion.
     */
    protected function validateSubject()
    {
        if ($this->_queryAssertion('/saml:Conditions/@NotOnOrAfter')->length !== 1) {
            throw new Exception('The assertion has no Conditions NotOnOrAfter');
        }
        if (!$this->checkOneAuthnStatement()) {
            throw new Exception('The assertion must have one AuthnStatement');
        }

        $confirmations = $this->_queryAssertion(
            '/saml:Subject/saml:SubjectConfirmation[@Method="' . Constants::CM_BEARER . '"]/saml:SubjectConfirmationData'
        );
        if ($confirmations->length !== 1) {
            throw new Exception('The assertion must have one bearer SubjectConfirmationData');
        }
        $confirmation = $confirmations->item(0);

        $notOnOrAfter = $confirmation->getAttribute('NotOnOrAfter');
        if ($notOnOrAfter === '' || Utils::parseSAML2Time($notOnOrAfter) + Constants::ALLOWED_CLOCK_DRIFT <= time()) {
            throw new Exception('The SubjectConfirmationData has expired or has no NotOnOrAfter');
        }

        $acsUrl = $this->_settings->getSPData()['assertionConsumerService']['url'] ?? null;
        if (!$acsUrl) {
            CakeLog::write('warning', 'SAML: sp.assertionConsumerService.url not configured — skipping Recipient validation');
            return;
        }
        $recipient = $confirmation->getAttribute('Recipient');
        if (rtrim($recipient, '/') !== rtrim($acsUrl, '/')) {
            throw new Exception("SubjectConfirmationData Recipient mismatch (expected=$acsUrl, got=$recipient)");
        }
    }

    /**
     * Overrides the parent's decryptAssertion() to avoid a bug in its private
     * decryptNameId() helper, which passes the AES symmetric key to
     * Utils::decryptElement() where an RSA key is expected, causing an algorithm
     * mismatch error (https://github.com/SAML-Toolkits/php-saml/issues/627).
     *
     * The logic here is otherwise identical to the parent, minus the decryptNameId call.
     */
    protected function decryptAssertion(DomNode $dom)
    {
        $objenc  = new XMLSecEnc();
        // The EncryptedAssertion of the Response, not the first EncryptedData anywhere.
        $doc     = $dom instanceof DOMDocument ? $dom : $dom->ownerDocument;
        $encData = Utils::query($doc, '/samlp:Response/saml:EncryptedAssertion/xenc:EncryptedData')->item(0);
        if (!$encData) {
            throw new Exception('Cannot locate encrypted assertion');
        }

        $objenc->setNode($encData);
        $objenc->type = $encData->getAttribute('Type');

        $objKey = $objenc->locateKey();
        if (!$objKey) {
            throw new Exception('Unknown algorithm');
        }

        $key = null;
        if ($objKeyInfo = $objenc->locateKeyInfo($objKey)) {
            if ($objKeyInfo->isEncrypted) {
                $objencKey = $objKeyInfo->encryptedCtx;
                $objKeyInfo->loadKey(Utils::formatPrivateKey($this->_settings->getSPkey()), false, false);
                $key = $objencKey->decryptKey($objKeyInfo);
            } else {
                $objKeyInfo->loadKey(Utils::formatPrivateKey($this->_settings->getSPkey()), false, false);
            }
        }

        if (empty($objKey->key)) {
            $objKey->loadKey($key);
        }

        $decryptedXML = $objenc->decryptNode($objKey, false);
        $decrypted    = new DOMDocument();
        if (!Utils::loadXML($decrypted, $decryptedXML)) {
            throw new Exception('Decrypted assertion could not be loaded as XML');
        }

        if ($encData->parentNode instanceof DOMDocument) {
            return $decrypted;
        }

        $decrypted          = $decrypted->documentElement;
        $encryptedAssertion = $encData->parentNode;
        $container          = $encryptedAssertion->parentNode;

        if (!$decrypted->hasAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml')
            && !$decrypted->hasAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml2')
            && !$decrypted->hasAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns')
            && !$container->hasAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml')
            && !$container->hasAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml2')
        ) {
            if (strpos($encryptedAssertion->tagName, 'saml2:') !== false) {
                $ns = 'xmlns:saml2';
            } elseif (strpos($encryptedAssertion->tagName, 'saml:') !== false) {
                $ns = 'xmlns:saml';
            } else {
                $ns = 'xmlns';
            }
            $decrypted->setAttributeNS('http://www.w3.org/2000/xmlns/', $ns, Constants::NS_SAML);
        }

        Utils::treeCopyReplace($encryptedAssertion, $decrypted);

        $domOut = new DOMDocument();
        return Utils::loadXML($domOut, $container->ownerDocument->saveXML());
    }
}
