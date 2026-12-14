<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Mod;

use Friendica\BaseModule;
use Friendica\Core\Worker;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Post\Delayed;
use Friendica\Network\HTTPException;
use Friendica\Test\ApiTestCase;
use Friendica\Util\DateTimeFormat;
use phpmock\phpunit\PHPMock;

require_once __DIR__ . '/../../../mod/item.php';

/**
 * Saving an edited scheduled post from the composer replaces the old scheduled post.
 */
class ItemScheduledEditTest extends ApiTestCase
{
	use PHPMock;

	private const UID       = 1042;
	private const OTHER_UID = 1043;
	private const RETURN    = 'profile/selfcontact/schedule';

	protected function setUp(): void
	{
		parent::setUp();

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
		DI::session()->set('my_address', 'selfcontact@friendica.local');

		DBA::update('apcontact', ['updated' => DateTimeFormat::utcNow()], ['url' => 'https://friendica.local/profile/selfcontact']);

		$this->getFunctionMock('Friendica\Core', 'header')->expects(self::any());
	}

	protected function tearDown(): void
	{
		$_REQUEST = [];

		parent::tearDown();
	}

	private function addScheduledPost(int $uid, string $body): int
	{
		$item = [
			'uid'     => $uid,
			'uri'     => 'https://friendica.local/objects/scheduled-' . $uid . '-' . md5($body),
			'gravity' => Item::GRAVITY_PARENT,
			'body'    => $body,
		];

		$id = Delayed::add($item['uri'], $item, Worker::PRIORITY_HIGH, Delayed::PREPARED_NO_HOOK, '2099-01-01 10:00:00');
		self::assertGreaterThan(0, $id);

		return $id;
	}

	/**
	 * @param array<string, string> $fields
	 */
	private function save(int $delayed_id, string $body, string $scheduled_at, array $fields = []): void
	{
		$_REQUEST = array_merge([
			'delayed_id'          => (string) $delayed_id,
			'form_security_token' => BaseModule::getFormSecurityToken('compose_delayed'),
			'body'                => $body,
			'scheduled_at'        => $scheduled_at,
			'return'              => self::RETURN,
		], $fields);

		try {
			item_post();
			self::fail('Expected a redirect (FoundException)');
		} catch (HTTPException\FoundException) {
			// expected
		}
	}

	private function scheduledBodies(int $uid): array
	{
		$bodies = [];
		foreach (DBA::selectToArray('delayed-post', ['id'], ['uid' => $uid]) as $row) {
			$bodies[] = Delayed::getParametersForid($row['id'])['item']['body'];
		}

		return $bodies;
	}

	public function testSavingReplacesTheScheduledPost(): void
	{
		$id = $this->addScheduledPost(self::UID, 'Old body with typo');

		$this->save($id, 'Fixed body', '2099-02-01 11:00');

		self::assertFalse(DBA::exists('delayed-post', ['id' => $id]));
		self::assertSame(['Fixed body'], $this->scheduledBodies(self::UID));
		self::assertFalse(Post::exists(['uid' => self::UID, 'body' => 'Fixed body']));
	}

	public function testSavingWithPastTimePublishesAndRemovesTheScheduledPost(): void
	{
		$id = $this->addScheduledPost(self::UID, 'Old body');

		$this->save($id, 'Published right away', '2020-01-01 09:00');

		self::assertFalse(DBA::exists('delayed-post', ['id' => $id]));
		self::assertTrue(Post::exists(['uid' => self::UID, 'body' => 'Published right away']));
	}

	public function testSavingWithoutTokenIsForbidden(): void
	{
		$id = $this->addScheduledPost(self::UID, 'Old body');

		try {
			$this->save($id, 'Forged edit', '2099-02-01 11:00', ['form_security_token' => 'invalid']);
			self::fail('Expected ForbiddenException');
		} catch (HTTPException\ForbiddenException) {
			// expected
		}

		self::assertSame(['Old body'], $this->scheduledBodies(self::UID));
	}

	public function testForeignScheduledPostIsNeitherReplacedNorDuplicated(): void
	{
		DBA::insert('user', ['uid' => self::OTHER_UID, 'nickname' => 'otheruser', 'guid' => 'other-user-guid']);
		$id = $this->addScheduledPost(self::OTHER_UID, 'Foreign body');

		$this->save($id, 'Hijacked body', '2099-02-01 11:00');

		self::assertSame(['Foreign body'], $this->scheduledBodies(self::OTHER_UID));
		self::assertSame([], $this->scheduledBodies(self::UID));
	}

	public function testAlreadyPublishedScheduledPostIsNotFoundWithoutReturnPath(): void
	{
		$id = $this->addScheduledPost(self::UID, 'Old body');
		Delayed::deleteById($id);

		$this->expectException(HTTPException\NotFoundException::class);

		$this->save($id, 'Late edit', '2099-02-01 11:00', ['return' => '']);
	}

	public function testAlreadyPublishedScheduledPostIsNotPostedTwice(): void
	{
		$id = $this->addScheduledPost(self::UID, 'Old body');
		Delayed::deleteById($id);

		$this->save($id, 'Late edit', '2099-02-01 11:00');

		self::assertSame([], $this->scheduledBodies(self::UID));
		self::assertFalse(Post::exists(['uid' => self::UID, 'body' => 'Late edit']));
	}
}
