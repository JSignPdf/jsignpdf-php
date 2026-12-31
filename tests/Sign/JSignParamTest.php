<?php

namespace Jeidison\JSignPDF\Tests\Sign;

use InvalidArgumentException;
use Jeidison\JSignPDF\Sign\JSignParam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JSignParamTest extends TestCase
{
    public function testUsesJSignPdf330AsTheDefaultRuntime(): void
    {
        $params = JSignParam::instance();

        $this->assertSame(
            'https://github.com/intoolswetrust/jsignpdf/releases/download/JSignPdf_3_3_0/jsignpdf-3.3.0-minimal.zip',
            $params->getJSignPdfDownloadUrl()
        );
    }

    public function testUsesJre21013AsTheDefaultJavaRuntime(): void
    {
        $params = JSignParam::instance();

        $this->assertSame(
            'https://github.com/adoptium/temurin21-binaries/releases/download/jdk-21.0.13%2B9/OpenJDK21U-jre_x64_linux_hotspot_21.0.13_9.tar.gz',
            $params->getJavaDownloadUrl()
        );
    }

    public function testPinsTheSha256OfTheDefaultDownloads(): void
    {
        $params = JSignParam::instance();

        $this->assertSame('a535a1df9c6284d9618872984e026ae0352d1f7e9e0605425c0e6114f47351dd', $params->getJavaDownloadSha256());
        $this->assertSame('9061379000534f30f6b06d7d2d12a68e07953c5303156f0b6167aced3d950d5b', $params->getJSignPdfDownloadSha256());
    }

    public function testACustomDownloadUrlDoesNotKeepTheSha256OfTheDefaultOne(): void
    {
        $params = JSignParam::instance()
            ->setJavaDownloadUrl('https://example.com/java.tar.gz')
            ->setJSignPdfDownloadUrl('https://example.com/jsignpdf.zip');

        $this->assertSame('', $params->getJavaDownloadSha256());
        $this->assertSame('', $params->getJSignPdfDownloadSha256());
    }

    public function testSettingTheDefaultDownloadUrlAgainKeepsItsSha256(): void
    {
        $params = JSignParam::instance();
        $params
            ->setJavaDownloadUrl($params->getJavaDownloadUrl())
            ->setJSignPdfDownloadUrl($params->getJSignPdfDownloadUrl());

        $this->assertSame('a535a1df9c6284d9618872984e026ae0352d1f7e9e0605425c0e6114f47351dd', $params->getJavaDownloadSha256());
        $this->assertSame('9061379000534f30f6b06d7d2d12a68e07953c5303156f0b6167aced3d950d5b', $params->getJSignPdfDownloadSha256());
    }

    public function testKeepsTheSha256GivenWithACustomDownloadUrl(): void
    {
        $sha256 = str_repeat('AB', 32);
        $params = JSignParam::instance()
            ->setJavaDownloadUrl('https://example.com/java.tar.gz', $sha256)
            ->setJSignPdfDownloadUrl('https://example.com/jsignpdf.zip', $sha256);

        $this->assertSame(strtolower($sha256), $params->getJavaDownloadSha256());
        $this->assertSame(strtolower($sha256), $params->getJSignPdfDownloadSha256());
    }

    #[DataProvider('providerInvalidSha256')]
    public function testRejectsAnInvalidSha256(string $sha256): void
    {
        $this->expectException(InvalidArgumentException::class);
        JSignParam::instance()->setJavaDownloadUrl('https://example.com/java.tar.gz', $sha256);
    }

    public static function providerInvalidSha256(): array
    {
        return [
            'too short' => [str_repeat('a', 63)],
            'not hexadecimal' => [str_repeat('g', 64)],
            'with the file name' => [str_repeat('a', 64) . '  java.tar.gz'],
        ];
    }

    #[DataProvider('providerValuesThatLookLikeAPasswordOption')]
    public function testKeepsAValueThatLooksLikeAPasswordOptionInTheParameters(string $value): void
    {
        $params = JSignParam::instance()->setJSignParameters(['--l2-text' => $value]);

        $this->assertSame([], $params->getPasswords());
        $this->assertSame(escapeshellarg("--l2-text=$value"), $params->getJSignParameters());
    }

    public static function providerValuesThatLookLikeAPasswordOption(): array
    {
        return [
            'short option' => ['-tsp'],
            'long option' => ['--tsa-password'],
            'short option with assignment' => ['-tsp=some-text'],
            'long option with assignment' => ['--tsa-password=some-text'],
        ];
    }

    public function testKeepsTheFlagThatFollowsAValueLookingLikeAPasswordOption(): void
    {
        $params = JSignParam::instance()->setJSignParameters(['--l2-text' => '-tsp', '-V']);

        $this->assertSame([], $params->getPasswords());
        $this->assertSame(
            escapeshellarg('--l2-text=-tsp') . ' ' . escapeshellarg('-V'),
            $params->getJSignParameters()
        );
    }

    public function testRendersFlagsAndOptionsWithAValue(): void
    {
        $params = JSignParam::instance()->setJSignParameters(['-a', '-kst' => 'PKCS12']);

        $this->assertSame(
            escapeshellarg('-a') . ' ' . escapeshellarg('--keystore-type=PKCS12'),
            $params->getJSignParameters()
        );
    }

    #[DataProvider('providerOptionsWithAValueThatLooksLikeAnOption')]
    public function testPassesAnOptionAndItsValueAsASingleArgumentOfTheLongOption(
        string $option,
        string $value,
        string $expected
    ): void {
        $params = JSignParam::instance()->setJSignParameters([$option => $value]);

        $this->assertSame(escapeshellarg($expected), $params->getJSignParameters());
    }

    public static function providerOptionsWithAValueThatLooksLikeAnOption(): array
    {
        return [
            'short option' => ['-r', '-d', '--reason=-d'],
            'short option with several letters' => ['-ka', '-tsp', '--key-alias=-tsp'],
            'long option' => ['--sig-field', '-afoo', '--sig-field=-afoo'],
            'value with an assignment' => ['-o', 'key=-value', '--option=key=-value'],
            'value with spaces and quotes' => ['--l2-text', "-V 'signed'", "--l2-text=-V 'signed'"],
        ];
    }

    public function testKeepsAnOptionWithoutALongNameApartFromItsValue(): void
    {
        $params = JSignParam::instance()->setJSignParameters(['-llx' => '-100']);

        $this->assertSame(escapeshellarg('-llx') . ' ' . escapeshellarg('-100'), $params->getJSignParameters());
    }

    #[DataProvider('providerPasswords')]
    public function testTakesThePasswordOutOfTheParameters(array $parameters, string $expected): void
    {
        $params = JSignParam::instance()->setJSignParameters($parameters);

        $this->assertSame(['-tsp' => $expected], $params->getPasswords());
        $this->assertSame('', $params->getJSignParameters());
    }

    public static function providerPasswords(): array
    {
        $passwords = [
            'plain' => 'secret',
            'dash' => '-',
            'spaces' => 'password with spaces',
            'single quotes' => "password'with'quotes",
            'double quotes' => 'password"with"quotes',
            'assignment' => 'pass=word',
            'dashes' => 'pass-with-dashes',
            'shell metacharacters' => 'pass$with;chars',
            'backticks' => 'pass`with`backticks',
            'pipes' => 'pass&with|pipes',
            'redirections' => 'pass>with<input',
            'backslashes' => 'pass\\with\\slashes',
            'tabs' => "pass\twith\ttabs",
            'latin accents' => 'senhaçã',
            'cyrillic' => 'пароль',
            'chinese' => '密码',
            'arabic' => 'كلمةسر',
            'emoji' => '🔐secret',
            'emoji inside' => 'pass😊word',
            'zero width joiner' => '👩‍💻🔑',
        ];
        $cases = [];
        foreach ($passwords as $label => $password) {
            $cases["short option, $label"] = [['-tsp' => $password], $password];
            $cases["long option, $label"] = [['--tsa-password' => $password], $password];
            $cases["short option with assignment, $label"] = [["-tsp=$password"], $password];
            $cases["long option with assignment, $label"] = [["--tsa-password=$password"], $password];
        }
        return $cases;
    }

    #[DataProvider('providerPasswordOptions')]
    public function testRejectsAPasswordOptionGivenWithoutItsValue(string $option): void
    {
        $this->expectException(InvalidArgumentException::class);

        JSignParam::instance()->setJSignParameters([$option, '-kst' => 'PKCS12']);
    }

    public static function providerPasswordOptions(): array
    {
        return [
            'short option' => ['-tsp'],
            'long option' => ['--tsa-password'],
            'short option of another password' => ['-kp'],
            'long option of another password' => ['--owner-password'],
        ];
    }

    #[DataProvider('providerCertificatePasswordParameters')]
    public function testRejectsTheCertificatePasswordGivenInTheParameters(array $parameters): void
    {
        $this->expectException(InvalidArgumentException::class);

        JSignParam::instance()->setJSignParameters($parameters);
    }

    public static function providerCertificatePasswordParameters(): array
    {
        return [
            'short option' => [['-ksp' => 'secret']],
            'long option' => [['--keystore-password' => 'secret']],
            'short option with assignment' => [['-ksp=secret']],
            'long option with assignment' => [['--keystore-password=secret']],
            'without a value' => [['-ksp']],
        ];
    }

    #[DataProvider('providerPasswordsWithALineBreak')]
    public function testRejectsAPasswordWithALineBreakGivenToASetter(string $password): void
    {
        $this->expectException(InvalidArgumentException::class);

        JSignParam::instance()->setTsaPassword($password);
    }

    #[DataProvider('providerPasswordsWithALineBreak')]
    public function testRejectsACertificatePasswordWithALineBreak(string $password): void
    {
        $this->expectException(InvalidArgumentException::class);

        JSignParam::instance()->setPassword($password);
    }

    #[DataProvider('providerPasswordsWithALineBreak')]
    public function testRejectsAPasswordWithALineBreakGivenInTheParameters(string $password): void
    {
        $this->expectException(InvalidArgumentException::class);

        JSignParam::instance()->setJSignParameters(['-tsp' => $password]);
    }

    public static function providerPasswordsWithALineBreak(): array
    {
        return [
            'line feed' => ["pass\nword"],
            'carriage return' => ["pass\rword"],
            'both' => ["pass\r\nword"],
        ];
    }

    public function testSignatureFieldDefaultsToNull(): void
    {
        $params = JSignParam::instance();

        $this->assertNull($params->getSignatureField());
    }

    public function testCanSetSignatureField(): void
    {
        $params = JSignParam::instance();

        $result = $params->setSignatureField('Customer Signature');

        $this->assertSame($params, $result);
        $this->assertSame('Customer Signature', $params->getSignatureField());
    }

    public function testSignatureFieldIsNotReinterpreted(): void
    {
        $params = JSignParam::instance();

        $params->setSignatureField('  #1  ');

        $this->assertSame('  #1  ', $params->getSignatureField());
    }

    public function testSignatureFieldCanBeResetToNull(): void
    {
        $params = JSignParam::instance()
            ->setSignatureField('CustomerSignature')
            ->setSignatureField(null);

        $this->assertNull($params->getSignatureField());
    }

    #[DataProvider('providerHashAlgorithmsThatJSignPdfWouldReplace')]
    public function testRejectsAHashAlgorithmThatJSignPdfWouldReplaceByAnotherOne(array $parameters): void
    {
        $this->expectException(InvalidArgumentException::class);

        JSignParam::instance()->addJSignParameters($parameters);
    }

    public static function providerHashAlgorithmsThatJSignPdfWouldReplace(): array
    {
        return [
            'unknown' => [['-ha' => 'SHA3']],
            'empty' => [['-ha' => '']],
            'name with a dash' => [['-ha' => 'SHA-512']],
            'long option' => [['--hash-algorithm' => 'SHA-512']],
            'option and value in one item' => [['--hash-algorithm=SHA-512']],
            'given twice' => [['-ha' => 'SHA512', '--hash-algorithm' => 'SHA256']],
        ];
    }

    public function testRejectsAHashAlgorithmThatConflictsWithTheCurrentOne(): void
    {
        $params = JSignParam::instance()->setJSignParameters(['-ha' => 'SHA256']);

        $this->expectException(InvalidArgumentException::class);

        $params->addJSignParameters(['--hash-algorithm' => 'SHA512']);
    }

    #[DataProvider('providerValidHashAlgorithms')]
    public function testPassesTheHashAlgorithmUnchanged(string $algorithm): void
    {
        $params = JSignParam::instance()->setJSignParameters(['-ha' => 'SHA256']);

        $params->addJSignParameters(['-ha' => $algorithm]);

        $this->assertSame(escapeshellarg("--hash-algorithm=$algorithm"), $params->getJSignParameters());
    }

    public static function providerValidHashAlgorithms(): array
    {
        return [['SHA1'], ['SHA256'], ['SHA384'], ['SHA512'], ['RIPEMD160'], ['sha512']];
    }

    public function testTheHashAlgorithmOfTheTsaIsIndependent(): void
    {
        $params = JSignParam::instance()->setJSignParameters(['-ha' => 'SHA256', '-tsh' => 'SHA-512']);

        $this->assertStringContainsString('--tsa-hash-algorithm=SHA-512', $params->getJSignParameters());
    }
}
