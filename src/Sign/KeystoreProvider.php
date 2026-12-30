<?php

namespace Jeidison\JSignPDF\Sign;

/**
 * A PKCS#11 profile of JSignPdf: how it reaches a token, smart card or HSM.
 */
final class KeystoreProvider
{
    /**
     * @param list<string> $keystoreTypes
     */
    public function __construct(
        private string $id,
        private string $label,
        private array $keystoreTypes,
        private string $state,
        private ?string $message = null,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    /** @return list<string> */
    public function getKeystoreTypes(): array
    {
        return $this->keystoreTypes;
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function isAvailable(): bool
    {
        return $this->state === 'OK';
    }
}
