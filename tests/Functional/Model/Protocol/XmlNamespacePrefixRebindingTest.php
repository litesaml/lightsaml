<?php

namespace Tests\Functional\Model\Protocol;

use DOMDocument;
use DOMElement;
use DOMXPath;
use LightSaml\Model\Context\DeserializationContext;
use LightSaml\Model\Context\SerializationContext;
use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use LightSaml\Error\LightSamlSecurityException;
use LightSaml\Helper;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Assertion\NameID;
use LightSaml\Model\Assertion\Subject;
use LightSaml\Model\Protocol\Response;
use LightSaml\Model\Protocol\Status;
use LightSaml\Model\Protocol\StatusCode;
use LightSaml\Model\XmlDSig\SignatureWriter;
use LightSaml\Model\XmlDSig\SignatureXmlReader;
use LightSaml\SamlConstants;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\BaseTestCase;

/**
 * Regression tests for XML namespace prefix rebinding (GHSA-qc8x-xvmf-gxq5, GHSA-54w3-27r7-rhch).
 *
 * LightSAML looked up elements with DOMXPath::query($query, $node) and relied on the prefixes it
 * registered on the DOMXPath object (saml, samlp, md, ds, xenc). DOMXPath::query()'s third argument
 * registerNodeNS defaults to true, so a namespace declaration in scope at the context $node
 * overrides the registered prefix. Exclusive canonicalization drops declarations of prefixes a
 * signed element does not itself use, so an attacker can add such a declaration without breaking the
 * signature.
 *
 * Two consequences:
 *  - Rebinding "ds" on a ds:Signature made assertNoXmlSignatureWrapping()/getAlgorithm() read a
 *    decoy ds:SignedInfo while xmlseclibs (which uses its own prefix) verified a genuine one buried
 *    elsewhere. The two libraries agreed on different elements and a forged assertion was accepted.
 *  - Rebinding "saml" on a signed element hid that element's children from deserialization, e.g.
 *    dropping an AudienceRestriction so an assertion issued for another audience is accepted.
 *
 * The fix passes registerNodeNS = false at every query() call site, and additionally requires that
 * the element xmlseclibs actually verified is the element that carries the signature.
 */
class XmlNamespacePrefixRebindingTest extends BaseTestCase
{
    private const DSIG_NS = 'http://www.w3.org/2000/09/xmldsig#';

    public function test_genuine_response_is_still_accepted(): void
    {
        $doc = $this->buildGenuineSignedResponseDocument('_genuine', 'alice@example.com');

        $response = new Response();
        $desCtx = new DeserializationContext();
        $desCtx->getDocument()->loadXML($doc->saveXML());
        $response->deserialize($desCtx->getDocument(), $desCtx);

        $assertion = $response->getAllAssertions()[0];
        $this->assertSame('alice@example.com', $assertion->getSubject()->getNameID()->getValue());

        /** @var SignatureXmlReader $reader */
        $reader = $assertion->getSignature();
        $this->assertTrue($reader->validate(KeyHelper::createPublicKey($this->getCertificate())));
    }

    /**
     * A forged assertion whose ds:Signature rebinds the "ds" prefix so that LightSAML reads a decoy
     * SignedInfo (Reference URI "#_forged") while xmlseclibs verifies the genuine SignedInfo
     * (Reference URI "#_genuine", whose target is parked in a ds:Object) must be rejected.
     */
    public function test_forged_login_via_ds_prefix_rebinding_is_rejected(): void
    {
        $forgedXml = $this->buildDsPrefixRebindingForgery('attacker@evil.com');

        $response = new Response();
        $desCtx = new DeserializationContext();
        $desCtx->getDocument()->loadXML($forgedXml);
        $response->deserialize($desCtx->getDocument(), $desCtx);

        $forgedAssertion = null;
        foreach ($response->getAllAssertions() as $assertion) {
            if ($assertion->getSignature() instanceof SignatureXmlReader) {
                $forgedAssertion = $assertion;
            }
        }
        $this->assertNotNull($forgedAssertion, 'The direct-child forged assertion must carry the signature');

        // Pre-condition: the collected assertion carries the attacker's claims.
        $this->assertSame('attacker@evil.com', $forgedAssertion->getSubject()->getNameID()->getValue());

        $this->expectException(LightSamlSecurityException::class);

        /** @var SignatureXmlReader $reader */
        $reader = $forgedAssertion->getSignature();
        $reader->validate(KeyHelper::createPublicKey($this->getCertificate()));
    }

    /**
     * Redeclaring the assertion-namespace prefix on a signed element must not change which children
     * LightSAML parses out of it. The signature still verifies (the unused declaration is dropped by
     * exclusive c14n), so without the fix the hidden children would silently disappear — the
     * mechanism behind the AudienceRestriction bypass in GHSA-54w3-27r7-rhch. Here the same code
     * path is exercised through the Subject's NameID.
     */
    public function test_child_hiding_via_redeclared_assertion_prefix_is_prevented(): void
    {
        $doc = $this->buildGenuineSignedResponseDocument('_genuine', 'alice@example.com');

        // Add xmlns:saml="urn:x" to the signed <Subject>. The assertion is serialized in the default
        // namespace, so the "saml" prefix is unused in that subtree and exclusive c14n omits the
        // declaration: the signature stays valid.
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('a', SamlConstants::NS_ASSERTION);
        /** @var DOMElement $subject */
        $subject = $xpath->query('//a:Assertion[@ID="_genuine"]/a:Subject')->item(0);
        $subject->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml', 'urn:x');

        $response = new Response();
        $desCtx = new DeserializationContext();
        $desCtx->getDocument()->loadXML($doc->saveXML());
        $response->deserialize($desCtx->getDocument(), $desCtx);

        $assertion = $response->getAllAssertions()[0];

        // The NameID child must still be visible despite the redeclared prefix.
        $this->assertNotNull($assertion->getSubject()->getNameID(), 'NameID must not be hidden by a redeclared prefix');
        $this->assertSame('alice@example.com', $assertion->getSubject()->getNameID()->getValue());

        /** @var SignatureXmlReader $reader */
        $reader = $assertion->getSignature();
        $this->assertTrue($reader->validate(KeyHelper::createPublicKey($this->getCertificate())));
    }

    private function buildGenuineSignedResponseDocument(string $assertionId, string $nameIdValue): DOMDocument
    {
        $response = (new Response())
            ->setID(Helper::generateID())
            ->setIssuer(new Issuer('https://idp.example.com'))
            ->setStatus(new Status(new StatusCode(SamlConstants::STATUS_SUCCESS)))
            ->addAssertion(
                (new Assertion())
                    ->setId($assertionId)
                    ->setIssuer(new Issuer('https://idp.example.com'))
                    ->setSubject(
                        (new Subject())->setNameID(new NameID($nameIdValue, SamlConstants::NAME_ID_FORMAT_EMAIL))
                    )
                    ->setSignature(new SignatureWriter($this->getCertificate(), $this->getPrivateKey()))
            );

        $serCtx = new SerializationContext();
        $response->serialize($serCtx->getDocument(), $serCtx);

        return $serCtx->getDocument();
    }

    private function buildDsPrefixRebindingForgery(string $attackerNameId): string
    {
        $genuineDoc = $this->buildGenuineSignedResponseDocument('_genuine', 'alice@example.com');

        $xpath = new DOMXPath($genuineDoc);
        $xpath->registerNamespace('a', SamlConstants::NS_ASSERTION);
        $xpath->registerNamespace('ds', self::DSIG_NS);

        /** @var DOMElement $genuineAssertion */
        $genuineAssertion = $xpath->query('//a:Assertion[@ID="_genuine"]')->item(0);
        $signature = $xpath->query('./ds:Signature', $genuineAssertion)->item(0);

        // The genuine SignedInfo/SignatureValue/KeyInfo are pasted verbatim but kept in the real
        // xmldsig# namespace by their own xmlns:ds declaration, so their exclusive c14n — and the
        // IdP's SignatureValue over the SignedInfo — stay valid even though the enclosing Signature
        // rebinds "ds" to a decoy namespace.
        $declare = ' xmlns:ds="' . self::DSIG_NS . '"';
        $signedInfoXml = str_replace('<ds:SignedInfo>', '<ds:SignedInfo' . $declare . '>', $genuineDoc->saveXML($xpath->query('./ds:SignedInfo', $signature)->item(0)));
        $signatureValueXml = str_replace('<ds:SignatureValue>', '<ds:SignatureValue' . $declare . '>', $genuineDoc->saveXML($xpath->query('./ds:SignatureValue', $signature)->item(0)));
        $keyInfoXml = str_replace('<ds:KeyInfo>', '<ds:KeyInfo' . $declare . '>', $genuineDoc->saveXML($xpath->query('./ds:KeyInfo', $signature)->item(0)));

        // The genuine Reference's digest was computed over the assertion with its enveloped Signature
        // removed, so the parked copy must not carry that inner Signature.
        $genuineStripped = $genuineAssertion->cloneNode(true);
        $genuineStripped->removeChild($genuineStripped->getElementsByTagNameNS(self::DSIG_NS, 'Signature')->item(0));
        $genuineAssertionXml = $genuineDoc->saveXML($genuineStripped);

        $ns = SamlConstants::NS_ASSERTION;
        $nsp = SamlConstants::NS_PROTOCOL;
        $dsig = self::DSIG_NS;

        return <<<XML
<samlp:Response xmlns:samlp="$nsp" xmlns:saml="$ns" ID="_resp" Version="2.0" IssueInstant="2027-01-01T00:00:00Z">
  <saml:Issuer>https://idp.example.com</saml:Issuer>
  <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
  <saml:Assertion ID="_forged" Version="2.0" IssueInstant="2027-01-01T00:00:00Z">
    <saml:Issuer>https://idp.example.com</saml:Issuer>
    <dsx:Signature xmlns:dsx="$dsig" xmlns:ds="urn:x-not-xmldsig">
      $signedInfoXml
      $signatureValueXml
      <ds:SignedInfo>
        <ds:CanonicalizationMethod Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>
        <ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"/>
        <ds:Reference URI="#_forged">
          <ds:Transforms><ds:Transform Algorithm="http://www.w3.org/2000/09/xmldsig#enveloped-signature"/></ds:Transforms>
          <ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>
          <ds:DigestValue>AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=</ds:DigestValue>
        </ds:Reference>
      </ds:SignedInfo>
      <dsx:Object>$genuineAssertionXml</dsx:Object>
      $keyInfoXml
    </dsx:Signature>
    <saml:Subject><saml:NameID Format="urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress">$attackerNameId</saml:NameID></saml:Subject>
  </saml:Assertion>
</samlp:Response>
XML;
    }

    private function getCertificate(): X509Certificate
    {
        return X509Certificate::fromFile(__DIR__ . '/../../../resources/web_saml.crt');
    }

    private function getPrivateKey(): XMLSecurityKey
    {
        return KeyHelper::createPrivateKey(__DIR__ . '/../../../resources/web_saml.key', null, true);
    }
}
