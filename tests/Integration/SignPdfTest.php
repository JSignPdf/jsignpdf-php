<?php

namespace Jeidison\JSignPDF\Tests\Integration;

use Jeidison\JSignPDF\JSignPDF;
use Jeidison\JSignPDF\Sign\JSignParam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('integration')]
class SignPdfTest extends TestCase
{
    private const PASSWORD = '123';

    private function params(): JSignParam
    {
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $csr = openssl_csr_new(['commonName' => 'Jhon Doe'], $privateKey, ['digest_alg' => 'sha256']);
        $x509 = openssl_csr_sign($csr, null, $privateKey, 365);
        openssl_pkcs12_export($x509, $certificate, $privateKey, self::PASSWORD);

        $params = JSignParam::instance();
        $params->setCertificate($certificate);
        $params->setPdf(file_get_contents(__DIR__ . '/../resources/pdf-test.pdf'));
        $params->setPassword(self::PASSWORD);
        return $params;
    }

    private function legacyCertificateParams(): JSignParam
    {
        $tempDir = sys_get_temp_dir() . '/jsignpdf-legacy-' . bin2hex(random_bytes(8));

        if (! mkdir($tempDir, 0700, true) && ! is_dir($tempDir)) {
            $this->fail('Could not create temporary directory.');
        }

        $key = $tempDir . '/key.pem';
        $cert = $tempDir . '/cert.pem';
        $pkcs12 = $tempDir . '/certificate.p12';

        try {
            exec(
                sprintf(
                    'openssl req -x509 -newkey rsa:2048 -nodes -keyout %s -out %s'
                    . ' -subj %s -days 1 2>&1',
                    escapeshellarg($key),
                    escapeshellarg($cert),
                    escapeshellarg('/CN=JSignPdf Legacy Test')
                ),
                $output,
                $exitCode
            );

            $this->assertSame(
                0,
                $exitCode,
                'Could not generate test certificate: ' . implode(PHP_EOL, $output)
            );

            $output = [];

            exec(
                sprintf(
                    'openssl pkcs12 -export -legacy -inkey %s -in %s -out %s'
                    . ' -passout %s 2>&1',
                    escapeshellarg($key),
                    escapeshellarg($cert),
                    escapeshellarg($pkcs12),
                    escapeshellarg('pass:' . self::PASSWORD)
                ),
                $output,
                $exitCode
            );

            if ($exitCode !== 0) {
                $this->markTestSkipped(
                    'The installed OpenSSL does not support legacy PKCS#12 generation.'
                );
            }

            $certificate = file_get_contents($pkcs12);
            $this->assertNotFalse($certificate);
        } finally {
            foreach ([$key, $cert, $pkcs12] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            if (is_dir($tempDir)) {
                rmdir($tempDir);
            }
        }

        $params = JSignParam::instance();
        $params->setCertificate($certificate);
        $params->setPdf(file_get_contents(__DIR__ . '/../resources/pdf-test.pdf'));
        $params->setPassword(self::PASSWORD);

        return $params;
    }

    #[DataProvider('opensslErrorQueueProvider')]
    public function testSignWithLegacyCertificateIgnoresPreviousOpenSslErrors(
        string $errorSource
    ): void {
        while (openssl_error_string() !== false) {
        }

        match ($errorSource) {
            'x509' => @openssl_x509_read('not-a-certificate'),
            'private-key' => @openssl_pkey_get_private('not-a-private-key'),
            'pkcs12' => (function (): void {
                $certificates = [];
                @openssl_pkcs12_read('not-a-pkcs12', $certificates, 'wrong-password');
            })(),
        };

        $signed = JSignPDF::instance($this->legacyCertificateParams())->sign();

        $this->assertStringStartsWith('%PDF-', $signed);
        $this->assertStringContainsString('/ByteRange', $signed);
    }

    public static function opensslErrorQueueProvider(): array
    {
        return [
            'previous X509 error' => ['x509'],
            'previous private key error' => ['private-key'],
            'previous PKCS12 error' => ['pkcs12'],
        ];
    }

    public function testGetVersionReturnsTheInstalledJSignPdf(): void
    {
        $version = JSignPDF::instance($this->params())->getVersion();
        $this->assertMatchesRegularExpression('/^3\.\d+\.\d+/', $version);
    }

    public function testSignProducesASignedPdf(): void
    {
        $params = $this->params();
        $params->setJSignParameters(['-kst' => 'PKCS12', '--overwrite']);

        $signed = JSignPDF::instance($params)->sign();

        $this->assertStringStartsWith('%PDF-', $signed);
        $this->assertStringContainsString('/ByteRange', $signed);
        $this->assertStringContainsString('adbe.pkcs7', $signed);
    }

    public function testSignSendingMoreThanOnePasswordThroughStdin(): void
    {
        $params = $this->params();
        $params->setJSignParameters(['-kst' => 'PKCS12', '--overwrite']);
        $params->setKeyPassword(self::PASSWORD);

        $signed = JSignPDF::instance($params)->sign();

        $this->assertStringContainsString('/ByteRange', $signed);
    }

    public function testSignWithAVisibleSignature(): void
    {
        $params = $this->params();
        $params->setJSignParameters([
            '-kst' => 'PKCS12',
            '--overwrite',
            '-V',
            '-pg' => '1',
            '-llx' => '50',
            '-lly' => '50',
            '-urx' => '300',
            '-ury' => '150',
        ]);

        $signed = JSignPDF::instance($params)->sign();

        $this->assertStringContainsString('/ByteRange', $signed);
    }

    public function testSignWithAnExplicitHashAlgorithm(): void
    {
        $params = $this->params();
        $params->setJSignParameters(['-kst' => 'PKCS12', '--overwrite', '-ha' => 'SHA512']);

        $signed = JSignPDF::instance($params)->sign();

        $this->assertStringContainsString('/ByteRange', $signed);
    }

    public function testSignWithOptionValuesThatLookLikeAnOption(): void
    {
        $params = $this->params();
        $params->setJSignParameters([
            '-kst' => 'PKCS12',
            '--overwrite',
            '-V',
            '--l2-text' => '-tsp',
            '-r' => '-d',
            '-l' => '-kst',
        ]);

        $signed = JSignPDF::instance($params)->sign();

        $this->assertStringContainsString('/ByteRange', $signed);
        $this->assertStringContainsString('/Reason(-d)', $signed);
        $this->assertStringContainsString('/Location(-kst)', $signed);
    }

    #[DataProvider('providerHashAlgorithms')]
    public function testSignsAnOldPdfWithTheChosenHashAlgorithmAndAValidSignature(array $parameters, string $digest): void
    {
        $pdf = file_get_contents(__DIR__ . '/../resources/pdf-test.pdf');
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $params = $this->params();
        $params->addJSignParameters($parameters);

        $signed = JSignPDF::instance($params)->sign();

        $this->assertStringStartsWith($pdf, $signed, 'The original bytes have to be kept.');
        $this->assertSame([$digest], $this->digestsOfTheValidSignatures($signed));
    }

    public static function providerHashAlgorithms(): array
    {
        return [
            'default' => [[], 'sha256'],
            'SHA-1' => [['-ha' => 'SHA1'], 'sha1'],
            'SHA-256' => [['-ha' => 'SHA256'], 'sha256'],
            'SHA-384' => [['-ha' => 'SHA384'], 'sha384'],
            'SHA-512' => [['-ha' => 'SHA512'], 'sha512'],
            'visible' => [['-ha' => 'SHA512', '-V', '-llx' => '10', '-lly' => '10', '-urx' => '200', '-ury' => '80'], 'sha512'],
        ];
    }

    public function testASecondSignatureOnAnOldPdfKeepsTheFirstOneValid(): void
    {
        $first = JSignPDF::instance($this->params()->addJSignParameters(['-cl' => 'CERTIFIED_FORM_FILLING']))->sign();

        $second = JSignPDF::instance($this->params()->setPdf($first)->addJSignParameters(['-ha' => 'SHA512']))->sign();

        $this->assertStringStartsWith($first, $second);
        $this->assertSame(['sha256', 'sha512'], $this->digestsOfTheValidSignatures($second));
    }

    /**
     * Checks every signature with OpenSSL instead of trusting JSignPdf.
     *
     * @return list<string> the digest algorithm of each signature
     */
    private function digestsOfTheValidSignatures(string $pdf): array
    {
        preg_match_all('/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $pdf, $ranges, PREG_SET_ORDER);
        $digests = [];
        $base = sys_get_temp_dir() . '/jsignpdf-verify-' . bin2hex(random_bytes(8));
        foreach ($ranges as [, $start, $length, $secondStart, $secondLength]) {
            $signature = hex2bin(trim(substr($pdf, $start + $length, $secondStart - $start - $length), '<>'));
            // The signature is padded with zeros: the DER header has its real size.
            $size = unpack('n', $signature, 2)[1] + 4;
            file_put_contents("$base.der", substr($signature, 0, $size));
            file_put_contents("$base.bin", substr($pdf, $start, $length) . substr($pdf, $secondStart, $secondLength));
            $output = [];
            exec(
                "openssl cms -verify -inform DER -binary -noverify -in $base.der -content $base.bin -out /dev/null 2>&1"
                . " && openssl cms -cmsout -print -inform DER -in $base.der",
                $output,
                $exitCode
            );
            unlink("$base.der");
            unlink("$base.bin");
            $output = implode(PHP_EOL, $output);
            $this->assertSame(0, $exitCode, $output);
            $this->assertSame(1, preg_match('/digestAlgorithms:\s+algorithm: (\w+)/', $output, $match), $output);
            $digests[] = $match[1];
        }
        return $digests;
    }

    public function testAcceptsARepeatedOptionWrittenInOneItem(): void
    {
        $params = $this->params();
        $params->addJSignParameters(['--option=buffering.mode=temp', '--option=buffering.tempDir=' . sys_get_temp_dir()]);

        $signed = JSignPDF::instance($params)->sign();

        $this->assertSame(['sha256'], $this->digestsOfTheValidSignatures($signed));
    }

    public function testSignWithTheKeyOfAToken(): void
    {
        $library = '/usr/lib/softhsm/libsofthsm2.so';
        if (!is_file($library) || shell_exec('command -v softhsm2-util pkcs11-tool') === null) {
            $this->markTestSkipped('SoftHSM and OpenSC are not installed.');
        }
        $directory = sys_get_temp_dir() . '/jsignpdf-token-' . bin2hex(random_bytes(8));
        mkdir("$directory/tokens", 0700, true);
        mkdir("$directory/config/pkcs11", 0700, true);
        file_put_contents("$directory/softhsm.conf", "directories.tokendir = $directory/tokens\n");
        file_put_contents(
            "$directory/config/pkcs11/soft.cfg",
            "#jsignpdf:label=Soft HSM\nname=soft\nlibrary=$library\nslotListIndex=0\n"
        );

        try {
            exec(
                "export SOFTHSM2_CONF=$directory/softhsm.conf; cd $directory"
                . ' && openssl req -x509 -newkey rsa:2048 -nodes -keyout key.pem -out cert.pem -subj /CN=Token -days 1 2>&1'
                . ' && openssl x509 -in cert.pem -outform DER -out cert.der 2>&1'
                . ' && softhsm2-util --init-token --free --label test --pin 1234 --so-pin 1234 2>&1'
                . ' && softhsm2-util --import key.pem --token test --label key --id 01 --pin 1234 2>&1'
                . " && pkcs11-tool --module $library --login --pin 1234 --write-object cert.der --type cert --id 01 2>&1",
                $output,
                $exitCode
            );
            $this->assertSame(0, $exitCode, implode(PHP_EOL, $output));

            $params = JSignParam::instance()
                ->setPdf(file_get_contents(__DIR__ . '/../resources/pdf-test.pdf'))
                ->setPassword('1234')
                ->setKeystoreProvider('soft')
                ->setJSignParameters(['-kst' => 'PKCS11'])
                ->setEnvironmentVariables([
                    'SOFTHSM2_CONF' => "$directory/softhsm.conf",
                    'JSIGNPDF_CONFIG_DIR' => "$directory/config",
                ]);
            $jSignPdf = JSignPDF::instance($params);

            $providers = $jSignPdf->getKeystoreProviders();
            $this->assertCount(1, $providers);
            $this->assertSame('soft', $providers[0]->getId());
            $this->assertSame('Soft HSM', $providers[0]->getLabel());
            $this->assertTrue($providers[0]->isAvailable());
            $this->assertSame(['sha256'], $this->digestsOfTheValidSignatures($jSignPdf->sign()));
        } finally {
            exec('rm -rf ' . escapeshellarg($directory));
        }
    }

    #[DataProvider('providerParametersRejectedByJSignPdf')]
    public function testSigningWithParametersRejectedByJSignPdfFailsWithItsMessage(
        array $parameters,
        string $message
    ): void {
        $params = $this->params();
        $params->setJSignParameters($parameters);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage($message);

        JSignPDF::instance($params)->sign();
    }

    public static function providerParametersRejectedByJSignPdf(): array
    {
        return [
            'unknown long option' => [['--keystore-typo' => 'PKCS12'], 'Unrecognized option: --keystore-typo=PKCS12'],
            'unknown short option' => [['-kstt' => 'PKCS12'], 'Unrecognized option: -kstt'],
            'flag given a value' => [['--overwrite' => 'yes'], 'Unrecognized option: --overwrite=yes'],
            'option that takes a value given as a flag' => [['-kst'], 'Missing argument for option: kst'],
        ];
    }

    public function testSignIntoAnOutputDirectoryNamedLikeAnOption(): void
    {
        $workingDirectory = sys_get_temp_dir() . '/jsignpdf-output-' . bin2hex(random_bytes(8));
        $outputDirectory = $workingDirectory . '/-out';
        $this->assertTrue(mkdir($outputDirectory, 0700, true));
        $previousDirectory = getcwd();
        chdir($workingDirectory);

        try {
            $params = $this->params();
            $params->setPathPdfSigned('-out/');

            $signed = JSignPDF::instance($params)->sign();

            $this->assertStringContainsString('/ByteRange', $signed);
        } finally {
            chdir($previousDirectory);
            array_map('unlink', glob($outputDirectory . '/*') ?: []);
            rmdir($outputDirectory);
            rmdir($workingDirectory);
        }
    }

    public function testSignAPdfOlderThan16WithTheDefaultParameters(): void
    {
        $signed = JSignPDF::instance($this->params())->sign();

        $this->assertStringStartsWith('%PDF-', $signed);
        $this->assertStringContainsString('/ByteRange', $signed);
    }

    public function testGetSignatureFieldsReturnsEmptyListWhenPdfHasNoSignatureFields(): void
    {
        $fields = JSignPDF::instance(
            $this->inspectionParams()
        )->getSignatureFields();

        $this->assertSame([], $fields);
    }

    private function inspectionParams(string $file = 'pdf-test.pdf'): JSignParam
    {
        $params = JSignParam::instance();
        $params->setPdf(file_get_contents(__DIR__ . '/../resources/' . $file));
        $params->setEnvironmentVariables([
            'HOME' => '/tmp',
            'XDG_CONFIG_HOME' => '/tmp/.config',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ]);

        return $params;
    }

    public function testGetSignatureFieldsReturnsFieldsReportedByJSignPdf(): void
    {
        $fields = JSignPDF::instance(
            $this->inspectionParams('signature-fields.pdf')
        )->getSignatureFields();

        $this->assertCount(8, $fields);

        $this->assertSame('Customer Signature', $fields[0]->getName());
        $this->assertSame(1, $fields[0]->getPage());
        $this->assertSame(70.0, $fields[0]->getLlx());
        $this->assertSame(700.0, $fields[0]->getLly());
        $this->assertSame(300.0, $fields[0]->getUrx());
        $this->assertSame(760.0, $fields[0]->getUry());
        $this->assertTrue($fields[0]->isBlank());
        $this->assertFalse($fields[0]->isHidden());
        $this->assertTrue($fields[0]->hasVisibleRectangle());

        $this->assertSame('Invisible', $fields[1]->getName());
        $this->assertSame(1, $fields[1]->getPage());
        $this->assertSame(0.0, $fields[1]->getLlx());
        $this->assertSame(0.0, $fields[1]->getLly());
        $this->assertSame(0.0, $fields[1]->getUrx());
        $this->assertSame(0.0, $fields[1]->getUry());
        $this->assertTrue($fields[1]->isBlank());
        $this->assertFalse($fields[1]->hasVisibleRectangle());

        $this->assertSame('Hidden', $fields[2]->getName());
        $this->assertTrue($fields[2]->isBlank());
        $this->assertTrue($fields[2]->isHidden());

        $this->assertSame('auto', $fields[3]->getName());
        $this->assertTrue($fields[3]->isBlank());

        $this->assertSame('#1', $fields[4]->getName());
        $this->assertTrue($fields[4]->isBlank());

        $this->assertSame(
            'This signature field name is much longer than thirty characters',
            $fields[5]->getName()
        );
        $this->assertTrue($fields[5]->isBlank());

        $this->assertSame('Podpis zákazníka', $fields[6]->getName());
        $this->assertSame(2, $fields[6]->getPage());
        $this->assertTrue($fields[6]->isBlank());
        $this->assertFalse($fields[6]->isSigned());

        $this->assertSame('Already Signed', $fields[7]->getName());
        $this->assertSame(2, $fields[7]->getPage());
        $this->assertFalse($fields[7]->isBlank());
        $this->assertTrue($fields[7]->isSigned());
    }

    public function testSignsIntoExistingSignatureFieldByName(): void
    {
        $params = $this->params();
        $params->setPdf(
            file_get_contents(__DIR__ . '/../resources/signature-fields.pdf')
        );
        $params->setSignatureField('Customer Signature');
        $params->setEnvironmentVariables([
            'HOME' => '/tmp',
            'XDG_CONFIG_HOME' => '/tmp/.config',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ]);

        $signedPdf = JSignPDF::instance($params)->sign();

        $inspectionParams = $this->inspectionParams();
        $inspectionParams->setPdf($signedPdf);

        $fields = JSignPDF::instance($inspectionParams)->getSignatureFields();

        $customerSignature = array_values(
            array_filter(
                $fields,
                static fn ($field): bool =>
                $field->getName() === 'Customer Signature'
            )
        );

        $this->assertCount(1, $customerSignature);
        $this->assertTrue($customerSignature[0]->isSigned());
        $this->assertFalse($customerSignature[0]->isBlank());
    }

    #[DataProvider('providerSignatureFieldNamesThatLookLikeAnOption')]
    public function testSignsIntoExistingSignatureFieldNamedLikeAnOption(string $fieldName): void
    {
        $params = $this->params();
        $params->setPdf(
            file_get_contents(__DIR__ . '/../resources/signature-fields-option-names.pdf')
        );
        $params->setSignatureField($fieldName);
        $params->setEnvironmentVariables([
            'HOME' => '/tmp',
            'XDG_CONFIG_HOME' => '/tmp/.config',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ]);

        $signedPdf = JSignPDF::instance($params)->sign();

        $inspectionParams = $this->inspectionParams();
        $inspectionParams->setPdf($signedPdf);

        $fields = JSignPDF::instance($inspectionParams)->getSignatureFields();

        $signedFields = array_values(
            array_map(
                static fn ($field): string => $field->getName(),
                array_filter($fields, static fn ($field): bool => $field->isSigned())
            )
        );

        $this->assertSame([$fieldName], $signedFields);
    }

    public static function providerSignatureFieldNamesThatLookLikeAnOption(): array
    {
        return [
            ['-d'],
            ['-tsp'],
            ['-afoo'],
        ];
    }

    public function testSignsIntoExistingUnicodeSignatureField(): void
    {
        $params = $this->params();
        $params->setPdf(
            file_get_contents(__DIR__ . '/../resources/signature-fields.pdf')
        );
        $params->setSignatureField('Podpis zákazníka');
        $params->setEnvironmentVariables([
            'HOME' => '/tmp',
            'XDG_CONFIG_HOME' => '/tmp/.config',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ]);

        $signedPdf = JSignPDF::instance($params)->sign();

        $inspectionParams = $this->inspectionParams();
        $inspectionParams->setPdf($signedPdf);

        $fields = JSignPDF::instance($inspectionParams)->getSignatureFields();

        $unicodeField = array_values(
            array_filter(
                $fields,
                static fn ($field): bool =>
                $field->getName() === 'Podpis zákazníka'
            )
        );

        $this->assertCount(1, $unicodeField);
        $this->assertTrue($unicodeField[0]->isSigned());
    }

    public function testSignsIntoFieldLiterallyNamedAuto(): void
    {
        $params = $this->params();
        $params->setPdf(
            file_get_contents(__DIR__ . '/../resources/signature-fields.pdf')
        );
        $params->setSignatureField('auto');
        $params->setEnvironmentVariables([
            'HOME' => '/tmp',
            'XDG_CONFIG_HOME' => '/tmp/.config',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ]);

        $signedPdf = JSignPDF::instance($params)->sign();

        $inspectionParams = $this->inspectionParams();
        $inspectionParams->setPdf($signedPdf);

        $fields = JSignPDF::instance($inspectionParams)->getSignatureFields();

        $field = array_values(
            array_filter(
                $fields,
                static fn ($field): bool => $field->getName() === 'auto'
            )
        );

        $this->assertCount(1, $field);
        $this->assertTrue($field[0]->isSigned());
    }

    public function testSignsIntoFieldLiterallyNamedNumberSelector(): void
    {
        $params = $this->params();
        $params->setPdf(
            file_get_contents(__DIR__ . '/../resources/signature-fields.pdf')
        );
        $params->setSignatureField('#1');
        $params->setEnvironmentVariables([
            'HOME' => '/tmp',
            'XDG_CONFIG_HOME' => '/tmp/.config',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ]);

        $signedPdf = JSignPDF::instance($params)->sign();

        $inspectionParams = $this->inspectionParams();
        $inspectionParams->setPdf($signedPdf);

        $fields = JSignPDF::instance($inspectionParams)->getSignatureFields();

        $field = array_values(
            array_filter(
                $fields,
                static fn ($field): bool => $field->getName() === '#1'
            )
        );

        $this->assertCount(1, $field);
        $this->assertTrue($field[0]->isSigned());
    }

    public function testSigningAlreadySignedFieldPreservesJSignPdfFailure(): void
    {
        $params = $this->params();
        $params->setPdf(
            file_get_contents(__DIR__ . '/../resources/signature-fields.pdf')
        );
        $params->setSignatureField('Already Signed');
        $params->setEnvironmentVariables([
            'HOME' => '/tmp',
            'XDG_CONFIG_HOME' => '/tmp/.config',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(
            "The signature field 'Already Signed' is already signed, choose a blank one."
        );

        JSignPDF::instance($params)->sign();
    }

    public function testSigningMissingFieldPreservesJSignPdfFailure(): void
    {
        $params = $this->params();
        $params->setPdf(
            file_get_contents(__DIR__ . '/../resources/signature-fields.pdf')
        );
        $params->setSignatureField('Field That Does Not Exist');
        $params->setEnvironmentVariables([
            'HOME' => '/tmp',
            'XDG_CONFIG_HOME' => '/tmp/.config',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(
            "No signature field matches 'Field That Does Not Exist'."
        );

        JSignPDF::instance($params)->sign();
    }

    public function testGetSignatureFieldsRejectsInvalidPdf(): void
    {
        $params = $this->inspectionParams();
        $params->setPdf('not a pdf');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Can not read the signature fields');

        JSignPDF::instance($params)->getSignatureFields();
    }
}
