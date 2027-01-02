<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\ActivityPub;

use Friendica\Core\EarlyExitException;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Module\ActivityPub\Objects;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\Crypto;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

class ObjectsTest extends FixtureTestCase
{
	private const OWNER_UID  = 1042;
	private const CONTACT_ID = 3046; // mutualcontact of the owner
	private const CIRCLE_ID  = 702;
	private const POST_ID    = 1501;
	private const REQUESTER  = 'https://friendica.local/profile/mutualcontact';

	/** @var array<string, mixed> */
	private array $server;

	protected function setUp(): void
	{
		$this->server = $_SERVER;

		parent::setUp();
	}

	protected function tearDown(): void
	{
		$_SERVER = $this->server;

		parent::tearDown();
	}

	/**
	 * @return array<string, array{array<string, bool>, bool}>
	 */
	public static function dataCircleMember(): array
	{
		return [
			'confirmed contact'   => [[], true],
			'unconfirmed request' => [['pending' => true], false],
		];
	}

	/**
	 * @param array<string, bool> $fields
	 */
	#[DataProvider('dataCircleMember')]
	public function testPostForACircle(array $fields, bool $expected): void
	{
		DBA::update('contact', $fields + ['pending' => false], ['id' => self::CONTACT_ID]);
		DBA::insert('group_member', ['gid' => self::CIRCLE_ID, 'contact-id' => self::CONTACT_ID]);

		self::assertSame($expected, $this->isDelivered('', '<' . self::CIRCLE_ID . '>'));
	}

	public function testPostForAnExplicitlyAddressedContact(): void
	{
		DBA::update('contact', ['pending' => true], ['id' => self::CONTACT_ID]);

		self::assertTrue($this->isDelivered('<' . self::CONTACT_ID . '>', ''));
	}

	private function isDelivered(string $allow_cid, string $allow_gid): bool
	{
		DBA::insert('permissionset', ['uid' => self::OWNER_UID, 'allow_cid' => $allow_cid, 'allow_gid' => $allow_gid, 'deny_cid' => '', 'deny_gid' => '']);
		DBA::update('post-user', ['private' => Item::PRIVATE, 'psid' => DBA::lastInsertId()], ['id' => self::POST_ID]);

		$post   = DBA::selectFirst('post-user-view', ['guid'], ['id' => self::POST_ID]);
		$module = new Objects(DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), $_SERVER, ['guid' => $post['guid']]);

		$this->signRequest('/objects/' . $post['guid']);

		try {
			$module->handleRequest(new ServerRequest('GET', DI::baseUrl() . '/objects/' . $post['guid']));
		} catch (NotFoundException) {
			return false;
		} catch (EarlyExitException $e) {
			return $e->getResponse()->getStatusCode() === 200;
		}

		self::fail('Expected an answer of the module');
	}

	private function signRequest(string $path): void
	{
		$user = DBA::selectFirst('user', ['prvkey', 'pubkey'], ['uid' => self::OWNER_UID]);
		DBA::insert('apcontact', ['url' => self::REQUESTER, 'type' => 'Person', 'inbox' => self::REQUESTER . '/inbox', 'pubkey' => $user['pubkey'], 'updated' => gmdate('Y-m-d H:i:s')]);

		$date      = gmdate('D, d M Y H:i:s') . ' GMT';
		$signature = base64_encode(Crypto::rsaSign('(request-target): get ' . $path . "\ndate: " . $date, $user['prvkey'], 'sha256'));

		$_SERVER['REQUEST_URI']    = $path;
		$_SERVER['HTTP_ACCEPT']    = 'application/activity+json';
		$_SERVER['HTTP_DATE']      = $date;
		$_SERVER['HTTP_SIGNATURE'] = 'keyId="' . self::REQUESTER . '#main-key",algorithm="rsa-sha256",headers="(request-target) date",signature="' . $signature . '"';
	}
}
