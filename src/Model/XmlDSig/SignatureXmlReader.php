<?php

namespace LightSaml\Model\XmlDSig;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Exception;
use LightSaml\Error\LightSamlSecurityException;
use LightSaml\Error\LightSamlXmlException;
use LightSaml\Model\Context\DeserializationContext;
use LightSaml\Model\Context\SerializationContext;
use LightSaml\SamlConstants;
use LogicException;
use RobRichards\XMLSecLibs\XMLSecEnc;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

class SignatureXmlReader extends AbstractSignatureReader
{
    /**
     * SignatureMethod algorithms accepted when verifying. Same set as castKeyIfNecessary():
     * xmlseclibs 5 rejects RSA-SHA1 and RSA-PSS by default, lightsaml keeps accepting them.
     */
    public const ALLOWED_SIGNATURE_ALGORITHMS = [
        XMLSecurityKey::RSA_SHA1,
        XMLSecurityKey::RSA_SHA256,
        XMLSecurityKey::RSA_SHA384,
        XMLSecurityKey::RSA_SHA512,
        SamlConstants::RSA_PSS,
    ];

    /**
     * Reference DigestMethod algorithms accepted when verifying. xmlseclibs 5 rejects SHA-1
     * by default, lightsaml keeps accepting it.
     */
    public const ALLOWED_DIGEST_ALGORITHMS = [
        XMLSecurityDSig::SHA1,
        XMLSecurityDSig::SHA256,
        XMLSecurityDSig::SHA384,
        XMLSecurityDSig::SHA512,
    ];

    /** @var XMLSecurityDSig */
    protected $signature;

    /**
     * Whether the key-independent checks (XSW + reference digests) already passed for $signature.
     *
     * @var bool
     */
    private $referenceValidated = false;

    /** @var string[] */
    protected $certificates = [];

    /**
     * @param string $certificate
     */
    public function addCertificate($certificate)
    {
        $this->certificates[] = (string) $certificate;
    }

    /**
     * @return string[]
     */
    public function getAllCertificates()
    {
        return $this->certificates;
    }

    public function setSignature(XMLSecurityDSig $signature)
    {
        $this->signature = $signature;
        $this->referenceValidated = false;
    }

    /**
     * @return XMLSecurityDSig
     */
    public function getSignature()
    {
        return $this->signature;
    }

    /**
     * @return bool
     *
     * @throws LightSamlSecurityException|Exception
     */
    public function validate(XMLSecurityKey $key)
    {
        if (null == $this->signature) {
            return false;
        }

        // Explicit allowlists give the same behaviour with xmlseclibs 4 (null = any) and 5 (SHA-2 only).
        // Set on every call: verify() checks the SignatureMethod against them too.
        $this->signature->allowedSignatureAlgorithms = static::ALLOWED_SIGNATURE_ALGORITHMS;
        $this->signature->allowedDigestAlgorithms = static::ALLOWED_DIGEST_ALGORITHMS;

        // These checks do not depend on the key and validateReference() detaches sigNode from the
        // document, so they can only run once: later calls (e.g. trying several keys) skip them.
        if (!$this->referenceValidated) {
            // Must run before validateReference() because that call detaches sigNode from the document.
            $this->assertNoXmlSignatureWrapping();

            // Capture the element that carries the signature before validateReference() can detach it.
            $signedElement = $this->signature->sigNode->parentNode;

            try {
                $this->signature->validateReference();
            } catch (Exception $e) {
                throw new LightSamlSecurityException('Digest validation failed', $e->getCode(), $e);
            }

            // validateReference() recorded the reference targets it checked. Require that the element
            // xmlseclibs digested is the element that carries this signature, independently of any
            // XPath prefix resolution (GHSA-qc8x-xvmf-gxq5).
            $this->assertSignedElementWasVerified($signedElement);

            $this->referenceValidated = true;
        }

        $key = $this->castKeyIfNecessary($key);

        // xmlseclibs 4 returns 1 (valid), 0 (invalid) or -1 (error); xmlseclibs 5 throws on error.
        // Anything but 1 must be rejected.
        try {
            $result = $this->signature->verify($key);
        } catch (Exception $e) {
            throw new LightSamlSecurityException('Unable to verify Signature', $e->getCode(), $e);
        }
        if (1 !== $result) {
            throw new LightSamlSecurityException('Unable to verify Signature');
        }

        return true;
    }

    /**
     * Require that the element xmlseclibs actually digested - recorded in getValidatedNodes() by
     * reference target, by node identity - is the element that carries this signature. Defends
     * against a redeclared namespace prefix making LightSAML and xmlseclibs read different SignedInfo
     * elements (GHSA-qc8x-xvmf-gxq5).
     *
     * @throws LightSamlSecurityException
     */
    private function assertSignedElementWasVerified(?DOMNode $signedElement): void
    {
        if (!$signedElement instanceof DOMElement) {
            throw new LightSamlSecurityException('Signed element could not be determined');
        }

        $validatedNodes = $this->signature->getValidatedNodes();
        if (!is_array($validatedNodes)) {
            throw new LightSamlSecurityException('Signature reference was not validated');
        }

        foreach ($validatedNodes as $validatedNode) {
            if ($validatedNode instanceof DOMNode && $validatedNode->isSameNode($signedElement)) {
                return;
            }
        }

        throw new LightSamlSecurityException(
            'The verified signature does not cover the element that carries it: XML Signature Wrapping attack detected'
        );
    }

    /**
     * Rejects XML Signature Wrapping (XSW) attacks by verifying that each fragment Reference URI
     * points to the element that directly contains this ds:Signature, and that this ID is unique
     * in the document. Duplicate IDs are illegal in XML and are the prerequisite for XSW attacks
     * where an attacker buries a genuine signed element elsewhere in the document and presents a
     * forged element with a copied signature as a direct-child assertion.
     *
     * @throws LightSamlSecurityException
     */
    private function assertNoXmlSignatureWrapping(): void
    {
        $sigNode = $this->signature->sigNode;
        if (!$sigNode instanceof DOMElement) {
            return;
        }

        $doc = $sigNode->ownerDocument;
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ds', XMLSecurityDSig::XMLDSIGNS);

        // SAML signature profile (SAMLSig 5.4.2): a single Reference, to the ID of the signed element.
        // Anything else may digest a different (or no) part of the document (GHSA-r8pf-4g8g-mvmh).
        $refs = $xpath->query('./ds:SignedInfo/ds:Reference', $sigNode, false);
        if (!$refs || $refs->length !== 1) {
            throw new LightSamlSecurityException(sprintf(
                'Signature must contain exactly one Reference, found %d',
                $refs ? $refs->length : 0
            ));
        }

        foreach ($refs as $ref) {
            /** @var DOMElement $ref */
            $uri = $ref->getAttribute('URI');
            if (!str_starts_with($uri, '#') || $uri === '#') {
                throw new LightSamlSecurityException(sprintf(
                    'Signature Reference URI "%s" is not a same-document reference to the signed element',
                    $uri
                ));
            }
            $this->assertSamlProfileTransforms($xpath, $ref);
            $id = substr($uri, 1);

            $parent = $sigNode->parentNode;
            if (!$parent instanceof DOMElement) {
                throw new LightSamlSecurityException('Enveloped signature has no parent element');
            }

            // Verify the parent element carries the referenced ID, using the same attribute names
            // that xmlseclibs uses (hardcoded 'Id' plus whatever idKeys are registered).
            $idAttrNames = array_merge(['Id'], $this->signature->idKeys);
            $parentId = null;
            foreach ($idAttrNames as $attrName) {
                $val = $parent->getAttribute($attrName);
                if ($val !== '') {
                    $parentId = $val;
                    break;
                }
            }

            if ($parentId !== $id) {
                throw new LightSamlSecurityException(sprintf(
                    'Signature Reference URI "#%s" does not match the enclosing element\'s ID "%s"',
                    $id,
                    (string) $parentId
                ));
            }

            // Build the same XPath predicate that xmlseclibs uses to resolve the reference, then
            // count matches. More than one element with the same ID means the document is malformed
            // and a wrapping attack is almost certainly in progress.
            $iDlist = '@Id="' . $id . '"';
            foreach ($this->signature->idKeys as $idKey) {
                $iDlist .= ' or @' . $idKey . '="' . $id . '"';
            }
            $matches = $xpath->query('//*[' . $iDlist . ']', null, false);
            if ($matches !== false && $matches->length > 1) {
                throw new LightSamlSecurityException(sprintf(
                    'Duplicate ID "%s" found in document: XML Signature Wrapping attack detected',
                    $id
                ));
            }
        }
    }

    /**
     * Only the transforms of the SAML signature profile (SAMLSig 5.4.4) are allowed: enveloped
     * signature and canonicalization. An XPath or XSLT transform could select no node at all,
     * so that the digest would not cover the signed element.
     *
     * @throws LightSamlSecurityException
     */
    private function assertSamlProfileTransforms(DOMXPath $xpath, DOMElement $reference): void
    {
        $allowed = [
            SamlConstants::XMLSEC_TRANSFORM_ALGORITHM_ENVELOPED_SIGNATURE,
            XMLSecurityDSig::C14N,
            XMLSecurityDSig::C14N_COMMENTS,
            XMLSecurityDSig::EXC_C14N,
            XMLSecurityDSig::EXC_C14N_COMMENTS,
        ];

        $transforms = $xpath->query('./ds:Transforms/ds:Transform', $reference, false);
        foreach ($transforms ?: [] as $transform) {
            /** @var DOMElement $transform */
            $algorithm = $transform->getAttribute('Algorithm');
            if (!in_array($algorithm, $allowed, true)) {
                throw new LightSamlSecurityException(sprintf('Signature Reference transform "%s" is not allowed', $algorithm));
            }
        }
    }

    /**
     * @return string
     *
     * @throws LightSamlXmlException
     */
    public function getAlgorithm()
    {
        $xpath = new DOMXPath(
            $this->signature->sigNode instanceof DOMDocument
            ? $this->signature->sigNode
            : $this->signature->sigNode->ownerDocument
        );
        $xpath->registerNamespace('ds', XMLSecurityDSig::XMLDSIGNS);

        $list = $xpath->query('./ds:SignedInfo/ds:SignatureMethod', $this->signature->sigNode, false);
        if (!$list || 0 == $list->length) {
            throw new LightSamlXmlException('Missing SignatureMethod element');
        }
        /** @var $sigMethod \DOMElement */
        $sigMethod = $list->item(0);
        if (!$sigMethod->hasAttribute('Algorithm')) {
            throw new LightSamlXmlException('Missing Algorithm-attribute on SignatureMethod element.');
        }

        return $sigMethod->getAttribute('Algorithm');
    }

    /**
     * @throws LogicException
     */
    public function serialize(DOMNode $parent, SerializationContext $context): never
    {
        throw new LogicException('SignatureXmlReader can not be serialized');
    }

    /**
     * @throws Exception
     */
    public function deserialize(DOMNode $node, DeserializationContext $context)
    {
        $this->checkXmlNodeName($node, 'Signature', SamlConstants::NS_XMLDSIG);

        $this->signature = new XMLSecurityDSig();
        $this->referenceValidated = false;
        $this->signature->idKeys[] = $this->getIDName();
        $this->signature->sigNode = $node;
        $this->signature->canonicalizeSignedInfo();

        $this->key = null;
        $key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA1, ['type' => 'public']);
        XMLSecEnc::staticLocateKeyInfo($key, $node);
        if ($key->name || $key->key) {
            $this->key = $key;
        }

        $this->certificates = [];
        $list = $context->getXpath()->query('./ds:KeyInfo/ds:X509Data/ds:X509Certificate', $node, false);
        foreach ($list as $certNode) {
            $certData = trim($certNode->textContent);
            $certData = str_replace(["\r", "\n", "\t", ' '], '', $certData);
            $this->certificates[] = $certData;
        }
    }
}
