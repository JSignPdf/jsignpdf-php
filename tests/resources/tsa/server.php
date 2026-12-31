<?php

/**
 * Timestamping server (RFC 3161) for the integration tests, run by the
 * built-in server of PHP. TSA_DIRECTORY has the key, the certificate and the
 * configuration for OpenSSL.
 */
$directory = getenv('TSA_DIRECTORY');
if (($_SERVER['PHP_AUTH_USER'] ?? '') !== 'jhon' || ($_SERVER['PHP_AUTH_PW'] ?? '') !== 'tsa secret') {
    header('WWW-Authenticate: Basic realm="TSA"', true, 401);
    return;
}
file_put_contents("$directory/request.tsq", file_get_contents('php://input'));
exec(sprintf(
    'openssl ts -reply -config %s -queryfile %s -out %s 2>&1',
    escapeshellarg("$directory/tsa.cnf"),
    escapeshellarg("$directory/request.tsq"),
    escapeshellarg("$directory/reply.tsr")
));
header('Content-Type: application/timestamp-reply');
readfile("$directory/reply.tsr");
