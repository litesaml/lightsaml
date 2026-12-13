<?php

namespace LightSaml\Model\XmlDSig;

use DOMNode;
use Exception;
use LightSaml\Context\Model\DeserializationContext;
use LightSaml\Context\Model\SerializationContext;
use LightSaml\Error\LightSamlSecurityException;
use LogicException;
use RobRichards\XMLSecLibs\XMLSecurityKey;

class SignatureStringReader extends AbstractSignatureReader
{
    public function __construct(protected ?string $signature = null, protected ?string $algorithm = null, protected ?string $data = null)
    {
    }

    public function setAlgorithm(string $algorithm): void
    {
        $this->algorithm = $algorithm;
    }

    public function getAlgorithm(): string
    {
        return $this->algorithm;
    }

    public function setData(string $data): void
    {
        $this->data = $data;
    }

    public function getData(): string
    {
        return $this->data;
    }

    public function setSignature(string $signature): void
    {
        $this->signature = $signature;
    }

    public function getSignature(): ?string
    {
        return $this->signature;
    }

    /**
     * @return bool True if validated, False if validation was not performed
     *
     * @throws LightSamlSecurityException If validation fails
     */
    public function validate(XMLSecurityKey $key): bool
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
