<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api;

use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Module\ActivityPub\Outbox;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\Api\Friendica\Statuses\DislikedBy;
use Friendica\Module\Api\Mastodon\Accounts;
use Friendica\Module\Api\Mastodon\Directory;
use Friendica\Module\Api\Mastodon\Polls;
use Friendica\Module\Api\Mastodon\Statuses;
use Friendica\Module\Api\Mastodon\Timelines\PublicTimeline;
use Friendica\Module\Api\Mastodon\Trends;
use Friendica\Module\BaseApi;
use Friendica\Module\Conversation\Community;
use Friendica\Module\Photo;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Security\BasicAuth;
use Friendica\Security\OAuth;
use Friendica\Test\ApiTestCase;
use Friendica\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

final class TokenScopeTest extends ApiTestCase
{
	private const ACCESS_TOKEN = 'testaccesstoken';

	/** Uri id of a post of the test user, see api.fixture.php */
	private const POST = 20001;

	protected function setUp(): void
	{
		parent::setUp();

		$this->resetAuthStatics();

		// Avoid scheduling worker tasks during the OAuth token lookup
		DI::pConfig()->set(self::SELF_USER['uid'], 'suggestion', 'last_update', time());

		// The base url is needed to detect that the account is local
		DI::dba()->update('contact', ['baseurl' => (string) DI::baseUrl()], ['id' => self::SELF_USER['id']]);
	}

	protected function tearDown(): void
	{
		$this->resetAuthStatics();

		parent::tearDown();
	}

	/**
	 * @return array<string, array{class-string<BaseApi>, string}>
	 */
	public static function dataStatusEndpoints(): array
	{
		$data = [];
		foreach ([Statuses::class, Statuses\Card::class, Statuses\FavouritedBy::class, Statuses\RebloggedBy::class, DislikedBy::class] as $class) {
			foreach (['write', 'follow', 'push'] as $scope) {
				$data[$class . ' ' . $scope] = [$class, $scope];
			}
		}
		return $data;
	}

	/**
	 * @param class-string<BaseApi> $class
	 */
	#[DataProvider('dataStatusEndpoints')]
	public function testPrivatePostIsOnlyAvailableWithReadScope(string $class, string $scope): void
	{
		$this->makePostPrivate();

		$this->useToken('read');
		self::assertSame(200, $this->request($class, ['id' => (string) self::POST])->getStatusCode());

		$this->useToken($scope);
		try {
			self::assertSame(404, $this->request($class, ['id' => (string) self::POST])->getStatusCode());
		} catch (NotFoundException) {
		}
	}

	public function testPublicPostIsAvailableWithoutReadScope(): void
	{
		$this->useToken('write');

		self::assertSame(200, $this->request(Statuses::class, ['id' => (string) self::POST])->getStatusCode());
	}

	public function testPrivatePostIsAvailableWithBasicAuth(): void
	{
		$this->makePostPrivate();

		BasicAuth::setCurrentUserID(self::SELF_USER['uid']);

		self::assertSame(200, $this->request(Statuses::class, ['id' => (string) self::POST])->getStatusCode());
	}

	/**
	 * @return array<string, array{class-string<BaseApi>}>
	 */
	public static function dataTimelines(): array
	{
		return [
			'public timeline' => [PublicTimeline::class],
			'trends'          => [Trends\Statuses::class],
		];
	}

	/**
	 * @param class-string<BaseApi> $class
	 */
	#[DataProvider('dataTimelines')]
	public function testTimelineContainsUserAttributesOnlyWithReadScope(string $class): void
	{
		DI::config()->set('system', 'community_page_style', Community::LOCAL_AND_GLOBAL);
		DI::dba()->update('post-thread', ['created' => DateTimeFormat::utcNow(), 'commented' => DateTimeFormat::utcNow()], ['uri-id' => self::POST]);
		DI::dba()->update('post-thread-user', ['ignored' => true], ['uri-id' => self::POST, 'uid' => self::SELF_USER['uid']]);

		$this->useToken('read');
		self::assertTrue(array_column($this->json($class, []), 'muted', 'id')[self::POST]);

		$this->useToken('write');
		self::assertFalse(array_column($this->json($class, []), 'muted', 'id')[self::POST]);
	}

	public function testPrivatePhotoIsOnlyAvailableWithReadScope(): void
	{
		DI::dba()->insert('photo', [
			'uid'         => self::SELF_USER['uid'],
			'resource-id' => 'privatephoto',
			'type'        => 'image/png',
			'data'        => '',
			'allow_cid'   => '<' . self::FRIEND_USER['id'] . '>',
		]);
		$unavailable = DI::l10n()->t('The Photo with id %s is not available.', 'privatephoto');

		// The photo has no image data, so the request always fails, but with "read" the photo itself is found
		$this->useToken('read');
		self::assertNotSame($unavailable, $this->photoError('privatephoto-0.png'));

		$this->useToken('write');
		self::assertSame($unavailable, $this->photoError('privatephoto-0.png'));
	}

	public function testAccountStatusesContainPrivatePostsOnlyWithReadScope(): void
	{
		$this->makePostPrivate();
		$parameters = ['id' => (string) self::SELF_USER['id']];

		$this->useToken('read');
		self::assertContains((string) self::POST, array_column($this->json(Accounts\Statuses::class, $parameters), 'id'));

		$this->useToken('write');
		self::assertNotContains((string) self::POST, array_column($this->json(Accounts\Statuses::class, $parameters), 'id'));
	}

	public function testContextContainsPrivatePostsOnlyWithReadScope(): void
	{
		$this->makePostPrivate();
		$comment = DI::dba()->selectFirst('post-user', ['uri-id'], ["`thr-parent-id` = ? AND `uri-id` != ? AND `uid` = ? AND `gravity` = ?", self::POST, self::POST, self::SELF_USER['uid'], Item::GRAVITY_COMMENT]);
		self::assertIsArray($comment);
		$parameters = ['id' => (string) $comment['uri-id']];

		$this->useToken('read');
		self::assertSame([(string) self::POST], array_column($this->json(Statuses\Context::class, $parameters)['ancestors'], 'id'));

		$this->useToken('write');
		self::assertSame([], $this->json(Statuses\Context::class, $parameters)['ancestors']);
	}

	public function testPollContainsOwnVotesOnlyWithReadScope(): void
	{
		DI::dba()->insert('post-question', ['uri-id' => self::POST, 'multiple' => false, 'voters' => 0]);
		$parameters = ['id' => (string) DI::dba()->lastInsertId()];
		DI::dba()->insert('post-question-option', ['id' => 0, 'uri-id' => self::POST, 'name' => 'Yes', 'replies' => 0]);

		$this->useToken('read');
		self::assertFalse($this->json(Polls::class, $parameters)['voted']);

		$this->useToken('write');
		self::assertNull($this->json(Polls::class, $parameters)['voted'] ?? null);
	}

	public function testOutboxIsOnlyExtendedWithReadScope(): void
	{
		$parameters = ['nickname' => self::SELF_USER['nick']];

		$this->useToken('read');
		self::assertSame('OrderedCollectionPage', $this->json(Outbox::class, $parameters)['type']);

		$this->useToken('write');
		self::assertSame('OrderedCollection', $this->json(Outbox::class, $parameters)['type']);
	}

	public function testAccountContainsSourceOnlyWithReadScope(): void
	{
		$parameters = ['id' => (string) self::SELF_USER['id']];

		$this->useToken('read');
		self::assertArrayHasKey('source', $this->json(Accounts::class, $parameters));

		$this->useToken('write');
		self::assertArrayNotHasKey('source', $this->json(Accounts::class, $parameters));
	}

	public function testAccountContainsSourceOnlyForTheOwner(): void
	{
		$factory = DI::mstdnAccount();

		self::assertArrayHasKey('source', $factory->createFromContactId(self::SELF_USER['id'], self::SELF_USER['uid'])->toArray());
		self::assertArrayNotHasKey('source', $factory->createFromContactId(self::SELF_USER['id'], self::WRONG_USER_ID)->toArray());
		self::assertArrayNotHasKey('source', $factory->createFromContactId(self::SELF_USER['id'])->toArray());
	}

	public function testDirectoryContainsNoSource(): void
	{
		DI::dba()->update('profile', ['net-publish' => true], ['uid' => self::SELF_USER['uid']]);

		$accounts = $this->json(Directory::class, [], ['local' => 'true']);

		self::assertSame([self::SELF_USER['nick']], array_column($accounts, 'username'));
		self::assertArrayNotHasKey('source', $accounts[0]);
	}

	public function testSourceContainsTheNumberOfFollowRequests(): void
	{
		$uid = self::SELF_USER['uid'];
		DI::dba()->insert('intro', ['uid' => $uid, 'contact-id' => self::SELF_USER['cid'], 'hash' => 'request']);
		DI::dba()->insert('intro', ['uid' => $uid, 'contact-id' => self::SELF_USER['cid'], 'hash' => 'ignored', 'ignore' => true]);
		DI::dba()->insert('intro', ['uid' => $uid, 'contact-id' => self::SELF_USER['cid'], 'hash' => 'suggestion', 'suggest-cid' => self::FRIEND_USER['id']]);
		DI::dba()->insert('intro', ['uid' => 0, 'contact-id' => self::SELF_USER['cid'], 'hash' => 'other user']);

		$account = DI::mstdnAccount()->createFromContactId(self::SELF_USER['id'], $uid)->toArray();

		self::assertSame(1, $account['source']->toArray()['follow_requests_count']);
	}

	private function makePostPrivate(): void
	{
		DI::dba()->delete('post-user', ['uri-id' => self::POST, 'uid' => 0]);
		DI::dba()->update('post-user', ['private' => Item::PRIVATE, 'global' => false], ['uri-id' => self::POST]);
	}

	private function photoError(string $name): string
	{
		try {
			$this->request(Photo::class, ['name' => $name]);
		} catch (NotFoundException $e) {
			return $e->getMessage();
		}
		self::fail('Expected NotFoundException');
	}

	private function useToken(string $scope): void
	{
		$this->resetAuthStatics();

		DI::dba()->insert('application', [
			'client_id'     => 'client' . $scope,
			'client_secret' => 'secret',
			'name'          => 'Application ' . $scope,
			'redirect_uri'  => 'urn:ietf:wg:oauth:2.0:oob',
		]);
		DI::dba()->insert('application-token', [
			'application-id' => DI::dba()->lastInsertId(),
			'uid'            => self::SELF_USER['uid'],
			'code'           => 'code' . $scope,
			'access_token'   => self::ACCESS_TOKEN . $scope,
			'created_at'     => '2020-01-01 12:00:00',
			'scopes'         => $scope,
			'read'           => $scope === 'read',
			'write'          => $scope === 'write',
			'follow'         => $scope === 'follow',
			'push'           => $scope === 'push',
		]);

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . self::ACCESS_TOKEN . $scope;
	}

	private function resetAuthStatics(): void
	{
		unset($_SERVER['HTTP_AUTHORIZATION']);

		BasicAuth::setCurrentUserID();

		(new \ReflectionProperty(OAuth::class, 'current_token'))->setValue(null, []);
		(new \ReflectionProperty(OAuth::class, 'current_user_id'))->setValue(null, 0);
		(new \ReflectionProperty(BasicAuth::class, 'current_token'))->setValue(null, []);
	}

	/**
	 * @param class-string<BaseApi> $class
	 */
	private function request(string $class, array $parameters, array $query = []): ResponseInterface
	{
		// Modules and responses are shared by default, they would keep the content of the previous request
		$response = new ApiResponse(DI::l10n(), DI::args(), DI::logger(), DI::baseUrl(), DI::twitterUser());
		$module   = $this->dice->addRule($class, ['shared' => false])->create($class, [$response, [], $parameters]);

		try {
			return $module->handleRequest((new ServerRequest('GET', 'https://friendica.local/api'))->withQueryParams($query));
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}
	}

	/**
	 * @param class-string<BaseApi> $class
	 */
	private function json(string $class, array $parameters, array $query = []): array
	{
		return json_decode((string) $this->request($class, $parameters, $query)->getBody(), true);
	}
}
