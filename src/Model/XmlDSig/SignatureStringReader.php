<?php

namespace LightSaml\Model\XmlDSig;

use DOMNode;
use Exception;
use LightSaml\Error\LightSamlSecurityException;
use LightSaml\Model\Context\DeserializationContext;
use LightSaml\Model\Context\SerializationContext;
use LogicException;
use RobRichards\XMLSecLibs\XMLSecurityKey;

class SignatureStringReader extends AbstractSignatureReader
{
    /**
     * @param string|null $signature
     * @param string|null $algorithm
     * @param string|null $data
     */
    public function __construct(protected $signature = null, protected $algorithm = null, protected $data = null)
    {
    }

    /**
     * @param string $algorithm
     */
    public function setAlgorithm($algorithm)
    {
        $this->algorithm = (string) $algorithm;
    }

    /**
     * @return string
     */
    public function getAlgorithm()
    {
        return $this->algorithm;
    }

    /**
     * @param string $data
     */
    public function setData($data)
    {
        $this->data = (string) $data;
    }

    /**
     * @return string
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * @param string $signature
     */
    public function setSignature($signature)
    {
        $this->signature = (string) $signature;
    }

    /**
     * @return string
     */
    public function getSignature()
    {
        return $this->signature;
    }

    /**
     * @return bool True if validated, False if validation was not performed
     *
     * @throws LightSamlSecurityException If validation fails
     */
    public function validate(XMLSecurityKey $key)
    {
        if (null === $this->getSignature()) {
            return false;
        }

        // A signature parameter that is present but empty or not Base64 is an invalid signature,
        // not a missing one: returning false would make callers treat it as "not verified".
        if ('' === $this->getSignature()) {
            throw new LightSamlSecurityException('Empty signature on query string');
        }

        $signature = base64_decode($this->getSignature(), true);
        if (false === $signature || '' === $signature) {
            throw new LightSamlSecurityException('Signature on query string is not valid Base64');
        }

        $key = $this->castKeyIfNecessary($key);

        // xmlseclibs 4 returns 1 (valid), 0 (invalid) or -1 (error); xmlseclibs 5 throws on error.
        // Anything but 1 must be rejected.
        try {
            $result = $key->verifySignature($this->getData(), $signature);
        } catch (Exception $e) {
            throw new LightSamlSecurityException('Unable to validate signature on query string', $e->getCode(), $e);
        }
        if (1 !== $result) {
            throw new LightSamlSecurityException('Unable to validate signature on query string');
        }

        return true;
    }

    /**
     * @throws LogicException
     */
    public function serialize(DOMNode $parent, SerializationContext $context): never
    {
        throw new LogicException('SignatureStringReader can not be serialized');
    }

    public function deserialize(DOMNode $node, DeserializationContext $context): never
    {
        throw new LogicException('SignatureStringReader can not be deserialized');
    }
}
