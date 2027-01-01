<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Mastodon;

use Friendica\App\Router;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Core\EarlyExitException;
use Friendica\Core\Storage\Type\Database;
use Friendica\DI;
use Friendica\Model\Attach;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\Api\Mastodon\Media;
use Friendica\Module\Api\Mastodon\Statuses;
use Friendica\Test\ApiTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

/** Verifies that the API only provides and attaches files of the own account. */
class AttachmentAccessTest extends ApiTestCase
{
	private const OTHER_UID = 1043;

	protected function setUp(): void
	{
		parent::setUp();

		DI::config()->set('storage', 'name', Database::NAME);
		DI::dba()->insert('user', ['uid' => self::OTHER_UID, 'nickname' => 'othercontact']);
	}

	/** @return array<string, array{string}> */
	public static function methods(): array
	{
		return ['get' => [Router::GET], 'put' => [Router::PUT]];
	}

	#[DataProvider('methods')]
	public function testOwnFileIsProvided(string $method): void
	{
		$id       = $this->storeFile(self::SELF_USER['uid']);
		$response = $this->request(Media::class, $method, ['id' => 'attach:' . $id]);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame('attach:' . $id, $this->toJson($response)->id);
	}

	#[DataProvider('methods')]
	public function testForeignFileIsAnsweredLikeAMissingOne(string $method): void
	{
		$foreign = $this->request(Media::class, $method, ['id' => 'attach:' . $this->storeFile(self::OTHER_UID)]);
		$missing = $this->request(Media::class, $method, ['id' => 'attach:2147483647']);

		self::assertSame(404, $foreign->getStatusCode());
		self::assertSame(404, $missing->getStatusCode());
		self::assertSame((string) $missing->getBody(), (string) $foreign->getBody());
	}

	public function testPrivatePostOnlyGetsOwnFiles(): void
	{
		$own     = $this->storeFile(self::SELF_USER['uid']);
		$foreign = $this->storeFile(self::OTHER_UID);

		$response = $this->request(Statuses::class, Router::POST, [], ['status' => 'text', 'visibility' => 'private', 'media_ids' => ['attach:' . $foreign, 'attach:' . $own]]);

		self::assertSame(200, $response->getStatusCode());
		$this->assertOnlyOwnFile((int) $this->toJson($response)->id, $own, $foreign);
	}

	public function testChangedPrivatePostOnlyGetsOwnFiles(): void
	{
		$own     = $this->storeFile(self::SELF_USER['uid']);
		$foreign = $this->storeFile(self::OTHER_UID);
		$id      = $this->toJson($this->request(Statuses::class, Router::POST, [], ['status' => 'text', 'visibility' => 'private']))->id;

		$response = $this->request(Statuses::class, Router::PUT, ['id' => $id], ['status' => 'changed', 'media_ids' => ['attach:' . $foreign, 'attach:' . $own]]);

		self::assertSame(200, $response->getStatusCode());
		$this->assertOnlyOwnFile((int) $id, $own, $foreign);
	}

	public function testUpdatedMediaOfAPostIsReturned(): void
	{
		$status = $this->toJson($this->request(Statuses::class, Router::POST, [], ['status' => 'text', 'visibility' => 'private']));
		$media  = ['uri-id' => (int) $status->id, 'type' => PostMedia::TYPE_IMAGE, 'mimetype' => 'image/png'];
		DI::dba()->insert('post-media', ['id' => 7, 'url' => 'https://example.com/own.png'] + $media);
		DI::dba()->insert('post-media', ['id' => 71, 'url' => 'https://example.com/other.png'] + $media);

		$response = $this->request(Media::class, Router::PUT, ['id' => '7'], ['description' => 'new text']);
		$json     = $this->toJson($response);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame('7', $json->id);
		self::assertSame('https://example.com/own.png', $json->remote_url);
		self::assertSame('new text', $json->description);
	}

	private function assertOnlyOwnFile(int $uriId, int $own, int $foreign): void
	{
		$media = DI::dba()->selectToArray('post-media', ['url', 'attach-id', 'name', 'size'], ['uri-id' => $uriId, 'url' => [$this->url($own), $this->url($foreign)]]);

		self::assertNotSame('', Attach::selectFirst(['allow_gid'], ['id' => $own])['allow_gid'], 'The file has to be restricted like the post.');
		self::assertSame([['url' => $this->url($own), 'attach-id' => $own, 'name' => 'fixture.txt', 'size' => 7]], $media);
	}

	private function storeFile(int $uid): int
	{
		$id = Attach::store('content', $uid, 'fixture.txt', 'text/plain', null, '<' . self::SELF_USER['cid'] . '>');
		self::assertIsInt($id);

		return $id;
	}

	private function url(int $id): string
	{
		return DI::baseUrl() . '/attach/' . $id;
	}

	/** @param class-string<Media|Statuses> $class */
	private function request(string $class, string $method, array $parameters, array $body = []): ResponseInterface
	{
		$this->useHttpMethod($method);

		// Modules and responses are shared by default, they would keep the content of the previous request
		$response = new ApiResponse(DI::l10n(), DI::args(), DI::logger(), DI::baseUrl(), DI::twitterUser());
		$module   = $this->dice->addRule($class, ['shared' => false])->create($class, [$response, [], $parameters]);

		try {
			return $module->handleRequest((new ServerRequest($method, DI::baseUrl() . '/api'))->withParsedBody($body));
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}
	}
}
