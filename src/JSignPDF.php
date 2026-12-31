<?php

namespace Jeidison\JSignPDF;

use Exception;
use Jeidison\JSignPDF\Sign\JSignParam;
use Jeidison\JSignPDF\Sign\JSignService;
use Jeidison\JSignPDF\Sign\KeystoreProvider;
use Jeidison\JSignPDF\Sign\SignatureField;

/**
 * @author Jeidison Farias <jeidison.farias@gmail.com>
 */
class JSignPDF
{
    private JSignService $service;
    private ?JSignParam $param = null;

    public function __construct(?JSignParam $param = null)
    {
        $this->service = new JSignService();
        $this->param   = $param;
    }

    public static function instance(?JSignParam $param = null): self
    {
        return new self($param);
    }

    public function sign(): string
    {
        if (!$this->param instanceof JSignParam) {
            throw new Exception('Invalid JSignParam instance');
        }
        return $this->service->sign($this->param);
    }

    /**
     * Appends a document timestamp without signing. Only the PDF and the TSA
     * options are used: no certificate is needed.
     */
    public function timestamp(): string
    {
        if (!$this->param instanceof JSignParam) {
            throw new Exception('Invalid JSignParam instance');
        }
        return $this->service->timestamp($this->param);
    }

    /**
     * The PKCS#11 profiles JSignPdf knows, to pick one with JSignParam::setKeystoreProvider().
     *
     * @return list<KeystoreProvider>
     */
    public function getKeystoreProviders(): array
    {
        if (!$this->param instanceof JSignParam) {
            throw new Exception('Invalid JSignParam instance');
        }
        return $this->service->getKeystoreProviders($this->param);
    }

    public function getVersion(): string
    {
        if (!$this->param instanceof JSignParam) {
            throw new Exception('Invalid JSignParam instance');
        }
        return $this->service->getVersion($this->param);
    }

    /**
     * @return list<SignatureField>
     */
    public function getSignatureFields(): array
    {
        if (!$this->param instanceof JSignParam) {
            throw new Exception('Invalid JSignParam instance');
        }

        return $this->service->getSignatureFields($this->param);
    }

    public function setParam(JSignParam $param): void
    {
        $this->param = $param;
    }
}
