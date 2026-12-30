<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Contact;

use Friendica\App\BaseURL;
use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Core\Protocol;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Module\Contact\Profile;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

final class ProfileTest extends FixtureTestCase
{
	private const UID = 1042;

	// friendcontact in api.fixture.php
	private const USER_CONTACT   = 3044;
	private const PUBLIC_CONTACT = 3045;
	private const CONTACT_URI_ID = 20044;

	protected function setUp(): void
	{
		parent::setUp();

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	protected function tearDown(): void
	{
		unset($_REQUEST['t']);

		parent::tearDown();
	}

	public static function dataFetchAllPosts(): array
	{
		return [
			'followed feed'         => [Protocol::FEED, [], true],
			'feed mirrored as post' => [Protocol::FEED, ['remote_self' => LocalRelationship::MIRROR_OWN_POST], false],
			'blocked feed'          => [Protocol::FEED, ['blocked' => true], false],
			'feed without follow'   => [Protocol::FEED, ['rel' => Contact::NOTHING], false],
			'other network'         => [Protocol::DFRN, [], false],
		];
	}

	#[DataProvider('dataFetchAllPosts')]
	public function testFetchAllPostsIsOnlyQueuedForFollowedFeeds(string $network, array $relationship, bool $queued): void
	{
		DBA::update('contact', ['network' => $network], ['uri-id' => self::CONTACT_URI_ID]);
		DBA::insert('user-contact', $relationship + ['uid' => self::UID, 'cid' => self::PUBLIC_CONTACT, 'uri-id' => self::CONTACT_URI_ID, 'rel' => Contact::SHARING], Database::INSERT_UPDATE);

		$this->callAction('fetchallposts');

		self::assertSame($queued, DBA::exists('workerqueue', ['command' => 'OnePoll', 'parameter' => json_encode([self::USER_CONTACT, 'all'])]));
	}

	private function callAction(string $action): void
	{
		$_REQUEST['t'] = DI::formSecurityToken()->create('contact_action');

		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('redirect')->willReturnCallback(function (string $to = ''): void {
			throw new FoundException($to);
		});

		$module = $this->dice->create(Profile::class, [$baseUrl, $_SERVER, ['id' => (string) self::PUBLIC_CONTACT, 'action' => $action]]);

		try {
			(new ReflectionMethod($module, 'content'))->invoke($module, []);
			self::fail('The action has to redirect to the contact');
		} catch (FoundException $redirect) {
			self::assertSame('contact/' . self::PUBLIC_CONTACT, $redirect->getMessage());
		}
	}
}
