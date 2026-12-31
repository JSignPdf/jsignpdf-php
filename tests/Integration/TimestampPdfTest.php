<?php

namespace Jeidison\JSignPDF\Tests\Integration;

use Exception;
use Jeidison\JSignPDF\JSignPDF;
use Jeidison\JSignPDF\Sign\JSignParam;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('integration')]
class TimestampPdfTest extends TestCase
{
    private string $directory;

    /** @var resource */
    private $server;

    private string $url;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/jsignpdf-tsa-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        file_put_contents("$this->directory/serial", '01');
        file_put_contents("$this->directory/tsa.cnf", <<<CONFIG
            [tsa]
            default_tsa = tsa_config
            [tsa_config]
            serial = $this->directory/serial
            signer_cert = $this->directory/cert.pem
            signer_key = $this->directory/key.pem
            certs = $this->directory/cert.pem
            signer_digest = sha256
            default_policy = 1.2.3.4
            digests = sha256, sha384, sha512
            ess_cert_id_alg = sha256
            [req]
            distinguished_name = dn
            x509_extensions = ext
            [dn]
            [ext]
            extendedKeyUsage = critical, timeStamping
            keyUsage = critical, digitalSignature
            CONFIG);
        exec(sprintf(
            'openssl req -x509 -newkey rsa:2048 -nodes -config %s -keyout %s -out %s -subj /CN=TSA -days 1 2>&1',
            escapeshellarg("$this->directory/tsa.cnf"),
            escapeshellarg("$this->directory/key.pem"),
            escapeshellarg("$this->directory/cert.pem")
        ), $output, $exitCode);
        $this->assertSame(0, $exitCode, implode(PHP_EOL, $output));

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->url = "http://$address/";
        $this->server = proc_open(
            [PHP_BINARY, '-S', $address, __DIR__ . '/../resources/tsa/server.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['TSA_DIRECTORY' => $this->directory] + getenv()
        );
        for ($attempt = 0; $attempt < 50 && !@fsockopen('127.0.0.1', (int) parse_url($this->url, PHP_URL_PORT)); $attempt++) {
            usleep(100000);
        }
    }

    protected function tearDown(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);
        array_map('unlink', glob("$this->directory/*") ?: []);
        rmdir($this->directory);
    }

    private function params(string $pdf, string $tsaPassword = 'tsa secret'): JSignParam
    {
        return JSignParam::instance()
            ->setPdf($pdf)
            ->addJSignParameters(['-ts' => $this->url, '-ta' => 'PASSWORD', '-tsu' => 'jhon'])
            ->setTsaPassword($tsaPassword);
    }

    public function testAppendsADocumentTimestampWithoutACertificate(): void
    {
        $pdf = file_get_contents(__DIR__ . '/../resources/pdf-test.pdf');

        $timestamped = JSignPDF::instance($this->params($pdf))->timestamp();

        $this->assertStringStartsWith($pdf, $timestamped, 'The original bytes have to be kept.');
        $this->assertStringContainsString('ETSI.RFC3161', substr($timestamped, strlen($pdf)));
    }

    public function testAddsAnotherTimestampToATimestampedDocument(): void
    {
        $first = JSignPDF::instance($this->params(file_get_contents(__DIR__ . '/../resources/pdf-test.pdf')))->timestamp();

        $second = JSignPDF::instance($this->params($first))->timestamp();

        $this->assertStringStartsWith($first, $second);
        $this->assertStringContainsString('ETSI.RFC3161', substr($second, strlen($first)));
    }

    public function testFailsWhenTheTsaRefusesThePassword(): void
    {
        $params = $this->params(file_get_contents(__DIR__ . '/../resources/pdf-test.pdf'), 'wrong');

        $this->expectException(Exception::class);

        JSignPDF::instance($params)->timestamp();
    }
}
