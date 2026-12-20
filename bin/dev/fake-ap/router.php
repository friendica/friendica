<?php

// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: CC0-1.0

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
	exit;
}

// Router of the fake ActivityPub server, see ../fake-ap.sh.
// Every host name of the container is an own server with an own actor.
$host = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? 'ap.test')[0]);
$base = 'http://' . $host;
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$key  = md5($host . $path);
file_put_contents('/srv/access.log', gmdate('c') . ' ' . $_SERVER['REQUEST_METHOD'] . ' ' . $host . $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);

// Per path control: status code and delay
if (is_file("/srv/ctl/$key.slow")) {
	sleep((int) file_get_contents("/srv/ctl/$key.slow"));
}
if (is_file("/srv/ctl/$key.status")) {
	http_response_code((int) file_get_contents("/srv/ctl/$key.status"));
	exit;
}

header('Content-Type: application/activity+json');
$ctx = ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'];

if ($path === '/.well-known/webfinger') {
	header('Content-Type: application/jrd+json');
	echo json_encode(['subject' => "acct:tester@$host", 'links' => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => "$base/actor"]]]);
} elseif ($path === '/actor') {
	echo json_encode(['@context' => $ctx, 'id' => "$base/actor", 'type' => 'Person', 'preferredUsername' => 'tester', 'name' => 'AP Tester',
		'url'                       => "$base/actor", 'inbox' => "$base/actor/inbox", 'outbox' => "$base/actor/outbox", 'followers' => "$base/actor/followers",
		'following'                 => "$base/actor/following", 'endpoints' => ['sharedInbox' => "$base/inbox"],
		'publicKey'                 => ['id' => "$base/actor#main-key", 'owner' => "$base/actor", 'publicKeyPem' => file_get_contents('/srv/pub.pem')]]);
} elseif (str_ends_with($path, 'inbox') && $_SERVER['REQUEST_METHOD'] === 'POST') {
	file_put_contents('/srv/inbox.log', gmdate('c') . ' ' . $host . $path . ' ' . file_get_contents('php://input') . "\n", FILE_APPEND);
	http_response_code(202);
} elseif (is_file("/srv/objects/$key.json")) {
	readfile("/srv/objects/$key.json");
} elseif (in_array($path, ['/actor/outbox', '/actor/followers', '/actor/following'])) {
	echo json_encode(['@context' => $ctx, 'id' => $base . $path, 'type' => 'OrderedCollection', 'totalItems' => 0, 'orderedItems' => []]);
} else {
	http_response_code(404);
}
