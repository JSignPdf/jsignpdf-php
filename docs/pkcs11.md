# Tokens, smart cards and HSMs

JSignPdf reaches a token through its PKCS#11 driver, described by a profile in
the `pkcs11` directory of its configuration. The file `pkcs11/opensc.cfg` is the
profile `opensc`:

```
#jsignpdf:label=OpenSC
name=opensc
library=/usr/lib/x86_64-linux-gnu/opensc-pkcs11.so
slotListIndex=0
```

Set `JSIGNPDF_CONFIG_DIR` to use a configuration directory of your own, list the
profiles, and sign with one of them. The certificate comes from the token, and
the password is its PIN:

```php
$param = JSignParam::instance();
$param->setEnvironmentVariables(['JSIGNPDF_CONFIG_DIR' => '/path/to/config']);

foreach (JSignPDF::instance($param)->getKeystoreProviders() as $provider) {
    echo $provider->getId();
    echo $provider->isAvailable() ? 'available' : $provider->getMessage();
}

$param->setPdf(file_get_contents('/path/to/file/document.pdf'));
$param->setJSignParameters(['-kst' => 'PKCS11']);
$param->setKeystoreProvider('opensc');
$param->setPassword('PIN');

$fileSigned = JSignPDF::instance($param)->sign();
```

The expiration of the certificate is not checked before signing in this mode.
See the
[JSignPdf guide](https://jsignpdf.eu/docs/)
for the options of a profile.
