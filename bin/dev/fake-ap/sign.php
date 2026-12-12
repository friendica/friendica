<?php

// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: CC0-1.0

declare(strict_types=1);

// php sign.php <url> <host header> <json file> [<key id>]
// Sends a POST with an HTTP signature (draft-cavage, rsa-sha256), without one when the key id is empty.
[, $url, $host, $file] = $argv;
$keyId                 = $argv[4] ?? 'http://ap.test/actor#main-key';
$body                  = file_get_contents($file);
$digest                = 'SHA-256=' . base64_encode(hash('sha256', $body, true));
$date                  = gmdate('D, d M Y H:i:s \G\M\T');
$signed                = '(request-target): post ' . parse_url($url, PHP_URL_PATH) . "\nhost: $host\ndate: $date\ndigest: $digest";
openssl_sign($signed, $sig, file_get_contents('/srv/key.pem'), OPENSSL_ALGO_SHA256);
$header = 'keyId="' . $keyId . '",algorithm="rsa-sha256",headers="(request-target) host date digest",signature="' . base64_encode($sig) . '"';
$ch     = curl_init($url);
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => [
	"Host: $host", "Date: $date", "Digest: $digest", ...($keyId !== '' ? ["Signature: $header"] : []), 'Content-Type: application/activity+json']]);
curl_exec($ch);
echo curl_getinfo($ch, CURLINFO_HTTP_CODE), "\n";
