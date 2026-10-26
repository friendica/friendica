<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Integration\Module\Api\Mastodon;

use Friendica\App\Router;
use Friendica\Core\EarlyExitException;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\Api\Mastodon\Statuses;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Test\ApiTestCase;
use Friendica\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;

final class StatusesPollTest extends ApiTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->useHttpMethod(Router::POST);
	}

	private function post(array $body): ResponseInterface
	{
		$request = (new ServerRequest('POST', 'https://friendica.local/api/v1/statuses'))->withParsedBody($body);
		$module  = $this->dice->create(Statuses::class, [['REQUEST_METHOD' => Router::POST], []]);

		try {
			return $module->handleRequest($request);
		} catch (EarlyExitException $e) { // @phpstan-ignore catch.neverThrown
			return $e->getResponse();
		}
	}

	public function testCreatePoll(): void
	{
		$response = $this->post([
			'status' => 'Which one?',
			'poll'   => ['options' => ['Tacos', 'Pizza'], 'expires_in' => 3600, 'multiple' => 'true'],
		]);

		self::assertSame(200, $response->getStatusCode());
		$json = $this->toJson($response);
		self::assertTrue($json->poll->multiple);
		self::assertSame(['Tacos', 'Pizza'], array_column($json->poll->options, 'title'));
		self::assertFalse($json->poll->voted);

		$post = Post::selectFirst(Item::DELIVER_FIELDLIST, ['uri-id' => $json->id]);
		self::assertSame(Item::PT_POLL, (int) $post['post-type']);

		$object = Transmitter::createNote($post);
		self::assertSame('Question', $object['type']);
		self::assertSame(['Tacos', 'Pizza'], array_column($object['anyOf'], 'name'));
		self::assertStringContainsString('Which one?', $object['content']);
	}

	public function testInvalidPollIsRejected(): void
	{
		$response = $this->post([
			'status' => 'Which one?',
			'poll'   => ['options' => ['Tacos'], 'expires_in' => 3600],
		]);

		self::assertSame(422, $response->getStatusCode());
	}

	public function testPollWithMediaIsRejected(): void
	{
		$response = $this->post([
			'status'    => 'Which one?',
			'media_ids' => [1],
			'poll'      => ['options' => ['Tacos', 'Pizza'], 'expires_in' => 3600],
		]);

		self::assertSame(422, $response->getStatusCode());
	}

	public function testScheduledPollKeepsThePoll(): void
	{
		$response = $this->post([
			'status'       => 'Which one?',
			'scheduled_at' => DateTimeFormat::utc('now + 1 day', DateTimeFormat::JSON),
			'poll'         => ['options' => ['Tacos', 'Pizza'], 'expires_in' => 3600],
		]);

		self::assertSame(200, $response->getStatusCode());
		$json = $this->toJson($response);
		self::assertSame(['Tacos', 'Pizza'], $json->params->poll->options);
		self::assertSame('3600', $json->params->poll->expires_in);
	}
}
