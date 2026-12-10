<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Mastodon;

use Friendica\Delivery\Http\Router;
use Friendica\Base\App\EarlyExitException;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\Api\Mastodon\Statuses;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;
use Friendica\Test\ApiTestCase;
use Friendica\Base\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;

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
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}
	}

	private function put(int $id, array $body): ResponseInterface
	{
		// The module and its response are shared, so the module of an earlier request mustn't be reused
		$this->dice = $this->dice->addRule(Statuses::class, [])->addRule(Response::class, [])->addRule(ApiResponse::class, []);
		$this->useHttpMethod(Router::PUT);
		$request = (new ServerRequest('PUT', 'https://friendica.local/api/v1/statuses/' . $id))->withParsedBody($body);
		$module  = $this->dice->create(Statuses::class, [['REQUEST_METHOD' => Router::PUT], ['id' => $id]]);

		try {
			return $module->handleRequest($request);
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}
	}

	private function createPoll(): int
	{
		$response = $this->post([
			'status' => 'Which one?',
			'poll'   => ['options' => ['Tacos', 'Pizza'], 'expires_in' => 3600],
		]);

		return (int) $this->toJson($response)->id;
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
		self::assertTrue($json->poll->voted);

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
		self::assertStringContainsString('A poll needs between 2 and 4 options.', $this->toJson($response)->error);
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

	public function testEditWithoutPollRemovesThePoll(): void
	{
		// Mastodon clients send the poll with every edit, like on Mastodon an edit without poll removes it
		$id = $this->createPoll();

		$response = $this->put($id, ['status' => 'Which one? (typo fixed)']);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame([], QuestionOption::getByURIId($id));
		self::assertSame([], Question::getByURIId($id));
		self::assertNull($this->toJson($response)->poll);
	}

	public function testEditChangesThePoll(): void
	{
		$id = $this->createPoll();

		$response = $this->put($id, [
			'status' => 'Which one?',
			'poll'   => ['options' => ['Tacos', 'Pizza', 'Sushi'], 'expires_in' => 3600],
		]);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame(['Tacos', 'Pizza', 'Sushi'], array_column($this->toJson($response)->poll->options, 'title'));
	}

	public function testEditAddsAPoll(): void
	{
		$id = (int) $this->toJson($this->post(['status' => 'No poll yet']))->id;

		$response = $this->put($id, [
			'status' => 'Now with a poll',
			'poll'   => ['options' => ['Yes', 'No'], 'expires_in' => 3600],
		]);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame(Item::PT_POLL, (int) Post::selectFirst(['post-type'], ['uri-id' => $id, 'uid' => 1042])['post-type']);
		self::assertSame(['Yes', 'No'], array_column($this->toJson($response)->poll->options, 'title'));
	}

	public function testInvalidPollEditIsRejected(): void
	{
		$id = $this->createPoll();

		$response = $this->put($id, [
			'status' => 'Which one?',
			'poll'   => ['options' => ['Tacos'], 'expires_in' => 3600],
		]);

		self::assertSame(422, $response->getStatusCode());
		self::assertSame(['Tacos', 'Pizza'], array_column(QuestionOption::getByURIId($id), 'name'));
	}
}
