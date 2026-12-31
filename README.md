# jsignpdf-php

This package is only wrapper of [JSignPdf](http://jsignpdf.sourceforge.net/) to use in PHP

## Installation:

```bash
$ composer require jeidison/jsignpdf-php
```

## Examples

```php
use Jeidison\JSignPDF\JSignPDF;
use Jeidison\JSignPDF\Sign\JSignParam;

$param = JSignParam::instance();
$param->setCertificate(file_get_contents('/path/to/file/certificate.pfx'));
$param->setPdf(file_get_contents('/path/to/file/pdf_to_sign.pdf'));
$param->setPassword('certificate_password');

$jSignPdf   = new JSignPDF($param);
$fileSigned = $jSignPdf->sign();
file_put_contents('/path/to/file/file_signed.pdf', $fileSigned);
```

With Java Installed:
```php
$param->setIsUseJavaInstalled(true);
```

With standalone Java:
```php
$param->setJavaPath('/path/to/bin/java');
```

`setJavaPath()` takes only the path to the `java` executable. Applications
that need JVM options or environment variables — for example a self-managed
JSignPdf install that needs `-Duser.home` and `JSIGNPDF_HOME` — set them
separately:

```php
$param->setJavaOptions(['-Duser.home=/tmp/jsignpdf-home']);
$param->setEnvironmentVariables(['JSIGNPDF_HOME' => '/tmp/jsignpdf-home']);
```

With JSignPDF bin:
```php
$param->setJSignPdfPath('/path/to/jsignpdf');
```
With specific Java or JSignPdf version:
```php
$params->setJSignPdfDownloadUrl('the url to download the zip here', 'its sha256 here');
$params->setJavaDownloadUrl('the url to download the .tar.gz here', 'its sha256 here');
```

The default JRE and JSignPdf downloads are checked against a pinned SHA-256
before they are extracted. A custom URL is only checked when its SHA-256 is
given as the second argument, so pass it whenever the release publishes one.

Without JSignPDF bin:
```bash
composer require jsignpdf/jsignpdf-bin
```

File signed as base64:
```php
$param->setIsOutputTypeBase64(true);
```

Change temp directory:
```php
$param->setTempPath('/path/temp/to/sign/files/');
```

Change parameters of JSignPDF:
```php
$param->setJSignParameters(['-kst' => 'PKCS12', '-ts' => 'https://freetsa.org/tsr']);
```

An option that takes a value is written as `option => value`, and a flag as an
item without a key:

```php
$param->setJSignParameters(['-a', '--overwrite', '-kst' => 'PKCS12']);
```

This is what tells the package which item is an option and which one is its
value, so a value that looks like an option is never mistaken for one:

```php
$param->setJSignParameters(['--l2-text' => '-tsp']);   // -tsp is the text, not an option
```

`setJSignParameters()` replaces the current parameters; the package escapes
every value for you. Use `addJSignParameters()` to add more options without
reading the current ones first:

```php
$param->addJSignParameters(['-ha' => 'SHA512']);
```

An option that can be repeated is written as one item per value:

```php
$param->addJSignParameters([
    '--option=buffering.mode=temp',
    '--option=buffering.tempDir=/path/to/temp',
]);
```

## Existing signature fields

JSignPdf 3.2 can inspect existing signature fields in a PDF. Only the PDF is
required for inspection; a certificate and signing password are not needed.

```php
$param = JSignParam::instance();
$param->setPdf(file_get_contents('/path/to/file/pdf_to_sign.pdf'));

$jSignPdf = new JSignPDF($param);
$fields = $jSignPdf->getSignatureFields();

foreach ($fields as $field) {
    echo $field->getName();
    echo $field->getPage();
    echo $field->isSigned() ? 'signed' : 'blank';
}
```

Each signature field exposes its name, page, rectangle coordinates and whether
it is signed or hidden. `isBlank()` is the opposite of `isSigned()`, and
`hasVisibleRectangle()` reports whether the field has a non-zero rectangle.

To sign an existing blank signature field, select it by name before signing:

```php
$param->setCertificate(file_get_contents('/path/to/file/certificate.pfx'));
$param->setPassword('certificate_password');
$param->setSignatureField('Customer Signature');

$fileSigned = JSignPDF::instance($param)->sign();
```

The value passed to `setSignatureField()` is passed directly to JSignPdf.
Names containing spaces or Unicode characters are supported. JSignPdf also
supports its own field selectors such as `auto` and `#1`; when a field has one
of those literal names, JSignPdf gives the field name precedence.

## Document timestamp

A document timestamp proves that a PDF existed at a point in time. It can be
added to any PDF, signed or not, without a certificate:

```php
$param = JSignParam::instance();
$param->setPdf(file_get_contents('/path/to/file/document.pdf'));
$param->addJSignParameters(['-ts' => 'https://freetsa.org/tsr']);

$fileTimestamped = JSignPDF::instance($param)->timestamp();
```

## Tokens, smart cards and HSMs

JSignPdf reaches a token through its PKCS#11 driver, described by a profile in
the `pkcs11` directory of its configuration. The file `pkcs11/opensc.cfg` is the
profile `opensc`:

```
#jsignpdf:label=OpenSC
name=opensc
library=/usr/lib/x86_64-linux-gnu/opensc-pkcs11.so
slotListIndex=0
```

The certificate comes from the token, and the password is its PIN:

```php
$param = JSignParam::instance();
$param->setEnvironmentVariables(['JSIGNPDF_CONFIG_DIR' => '/path/to/config']);
$param->setPdf(file_get_contents('/path/to/file/document.pdf'));
$param->setJSignParameters(['-kst' => 'PKCS11']);
$param->setKeystoreProvider('opensc');
$param->setPassword('PIN');

$fileSigned = JSignPDF::instance($param)->sign();
```

`getKeystoreProviders()` lists the profiles and tells whether each one is
available. The expiration of the certificate is not checked before signing in
this mode.

## Passwords

Besides the certificate password of `setPassword()`, JSignPdf takes a password
for the private key, for encrypted documents and for the timestamping server.
None of them is passed on the command line, where any user of the machine could
read it from `ps` or `/proc/<pid>/cmdline`: the package sends every one of them
to JSignPdf through stdin.

```php
$param->setKeyPassword('private key password');      // -kp
$param->setOwnerPassword('owner password');          // -opwd
$param->setUserPassword('user password');            // -upwd
$param->setTsaCertPassword('tsa cert password');     // -tscp
$param->setTsaPassword('tsa password');              // -tsp
```

Passing one of those options to `setJSignParameters()` or `addJSignParameters()` works too, and the value is taken out of the command line just the same:

```php
$param->setJSignParameters([
    '-ts'  => 'https://freetsa.org/tsr',
    '-ta'  => 'PASSWORD',
    '-tsu' => 'jhon',
    '-tsp' => 'tsa password',
]);
```

A password option always takes its value with it: `['-tsp']` alone, or the
certificate password as `['-ksp' => '...']` — which belongs to `setPassword()` —
is refused with an `InvalidArgumentException` instead of reaching the command
line.

JSignPdf reads one password per line from stdin, so a password cannot contain a
line break: every setter above, and the parameters, reject one with an
`InvalidArgumentException`. Any other value is supported, spaces, shell
metacharacters and non-ASCII characters included.

## JSignPdf 3.x

This package targets JSignPdf 3.x, which needs a Java 21+ runtime. JSignPdf 2.x
is no longer supported: the certificate password is now sent to JSignPdf
through stdin, and 2.x has no option to read it from there. Pointing
`setJSignPdfDownloadUrl()` or `setJSignPdfPath()` at a 2.x release stops
working.

The signature is appended to the PDF by default, so the original bytes and the
signatures already there are kept. The default hash algorithm is SHA-256, also
for a PDF older than 1.6. Choose another one with `-ha`: `SHA1`, `SHA256`,
`SHA384`, `SHA512` or `RIPEMD160`. Any other name is refused, because JSignPdf
would sign with its default algorithm instead.

## Docker Environment

The repository ships a minimal Docker setup (`Dockerfile` and `compose.yml`) with the extensions
the test suite needs.

```bash
docker compose build
docker compose run --rm php composer install
```

Checks, the same ones the CI runs:

```bash
docker compose run --rm php composer run test:unit
docker compose run --rm php composer run cs:check   # cs:fix to apply the formatting
docker compose run --rm php composer run psalm
```

### Usage example

To sign a PDF end to end. It downloads the JRE and JSignPdf into `tmp/` on the first run:

```bash
docker compose run --rm php php example/index.php
```

## Credits
- [Jeidison Farias](https://github.com/jeidison)
