<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\APContact;
use Friendica\Model\ItemURI;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\HTTPSignature;
use Friendica\Util\JsonLD;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RedirectMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

class PostOriginTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// IP hosts: the HTTP client drops unresolvable host names before the mock handler.
	private const AUTHOR = 'https://192.0.2.10/users/alice';

	private const POST = 'https://192.0.2.10/posts/1';

	private const MOVED = 'https://192.0.2.10/moved/1';

	private const OTHER_HOST = 'https://192.0.2.20/documents/1';

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		DI::config()->set('system', 'block_private_addresses', false);
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	/**
	 * @param array<string, Response> $responses Response per URL, everything else is answered with 404
	 */
	private function serve(array $responses): void
	{
		$this->httpRequestHandler->setHandler(static fn (RequestInterface $request): PromiseInterface => Create::promiseFor($responses[(string) $request->getUri()] ?? new Response(404)));
	}

	/**
	 * @param array<string, mixed> $document
	 */
	private static function document(array $document): Response
	{
		return new Response(200, ['Content-Type' => 'application/activity+json'], json_encode(['@context' => 'https://www.w3.org/ns/activitystreams'] + $document));
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function note(string $id): array
	{
		return ['id' => $id, 'type' => 'Note', 'attributedTo' => self::AUTHOR, 'content' => 'text'];
	}

	private function isDeletionTrusted(): bool
	{
		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => self::POST . '#delete',
			'type'     => 'Delete',
			'actor'    => self::AUTHOR,
			'to'       => ['https://www.w3.org/ns/activitystreams#Public'],
			'object'   => ['id' => self::POST, 'type' => 'Tombstone'],
		]);

		$trustSource = false;
		Receiver::prepareObjectData($activity, 0, true, $trustSource);

		return $trustSource;
	}

	/**
	 * @return array<string, array{int, bool}>
	 */
	public static function dataStatus(): array
	{
		return [
			'gone'         => [410, true],
			'not found'    => [404, true],
			'unauthorized' => [401, false],
			'server error' => [503, false],
		];
	}

	#[DataProvider('dataStatus')]
	public function testDeletionDependsOnTheStatusOfThePost(int $status, bool $expected): void
	{
		$this->serve([self::POST => new Response($status)]);

		self::assertSame($expected, $this->isDeletionTrusted());
	}

	public function testDeletionNeedsAnAnswer(): void
	{
		$this->httpRequestHandler->setHandler(static fn (RequestInterface $request): PromiseInterface => Create::rejectionFor(new ConnectException('Connection refused', $request)));

		self::assertFalse($this->isDeletionTrusted());
	}

	public function testTombstoneConfirmsTheDeletion(): void
	{
		$this->serve([self::POST => self::document(['id' => self::POST, 'type' => 'Tombstone'])]);

		self::assertTrue($this->isDeletionTrusted());
	}

	public function testDeletionDependsOnThePostItself(): void
	{
		$this->serve([self::POST => self::document(self::note(self::POST))]);
		DBA::insert('apcontact', [
			'url'     => self::OTHER_HOST,
			'uri-id'  => ItemURI::getIdByURI(self::OTHER_HOST),
			'type'    => 'Person',
			'alias'   => self::POST,
			'inbox'   => self::OTHER_HOST . '/inbox',
			'pubkey'  => 'key',
			'updated' => DateTimeFormat::utcNow(),
		]);

		self::assertFalse($this->isDeletionTrusted());
	}

	/**
	 * @return array<string, array{Response, bool}>
	 */
	public static function dataPrivatePost(): array
	{
		return [
			'not found, could be hidden from us' => [new Response(404), false],
			'gone'                               => [new Response(410), true],
			'tombstone'                          => [self::document(['id' => self::POST, 'type' => 'Tombstone']), true],
			'online'                             => [self::document(self::note(self::POST)), false],
		];
	}

	#[DataProvider('dataPrivatePost')]
	public function testDeletionOfAPrivatePostNeedsAnExplicitAnswer(Response $response, bool $expected): void
	{
		$post = DBA::selectFirst('post-user', ['uri-id'], []);
		DBA::update('item-uri', ['uri' => self::POST], ['id' => $post['uri-id']]);
		DBA::update('post-user', ['private' => 1, 'deleted' => false], ['uri-id' => $post['uri-id']]);
		$this->serve([self::POST => $response]);

		self::assertSame($expected, $this->isDeletionTrusted());
	}

	/**
	 * @return array<string, array{string, Response, bool}>
	 */
	public static function dataRedirectedDeletion(): array
	{
		return [
			'same host, gone'               => [self::MOVED, new Response(410), true],
			'other host, gone'              => [self::OTHER_HOST, new Response(410), false],
			'other host, not found'         => [self::OTHER_HOST, new Response(404), false],
			'other host, own tombstone'     => [self::OTHER_HOST, self::document(['id' => self::OTHER_HOST, 'type' => 'Tombstone']), false],
			'other host, tombstone of post' => [self::OTHER_HOST, self::document(['id' => self::POST, 'type' => 'Tombstone']), false],
			'other host, tombstone, no id'  => [self::OTHER_HOST, self::document(['type' => 'Tombstone']), false],
		];
	}

	#[DataProvider('dataRedirectedDeletion')]
	public function testDeletionIsOnlyConfirmedByTheHostOfThePost(string $target, Response $response, bool $expected): void
	{
		$this->serve([
			self::POST => new Response(302, ['Location' => $target]),
			$target    => $response,
		]);

		self::assertSame($expected, $this->isDeletionTrusted());
	}

	/**
	 * The other host announces a longer body than it sends, Guzzle then loses the redirect history.
	 */
	private function serveCutOffRedirect(string $url, Response $response): void
	{
		$this->httpRequestHandler->setHandler(static fn (RequestInterface $request): PromiseInterface => (string) $request->getUri() === $url
			? Create::promiseFor(new Response(302, ['Location' => self::OTHER_HOST]))
			: Create::rejectionFor(new RequestException('cURL error 18: transfer closed with outstanding read data remaining', $request, $response, null, ['errno' => CURLE_PARTIAL_FILE])));
	}

	public function testCutOffRedirectDoesNotConfirmTheDeletion(): void
	{
		$this->serveCutOffRedirect(self::POST, self::document(['id' => self::POST, 'type' => 'Tombstone']));

		self::assertFalse($this->isDeletionTrusted());
	}

	public function testCutOffRedirectedDocumentIsRejected(): void
	{
		$this->serveCutOffRedirect(self::MOVED, self::document(self::note(self::MOVED)));

		self::assertSame([], HTTPSignature::fetch(self::MOVED));
	}

	public function testRedirectedDocumentNeedsAnId(): void
	{
		$this->serve([
			self::MOVED => new Response(302, ['Location' => self::POST]),
			self::POST  => self::document(['type' => 'Note', 'attributedTo' => self::AUTHOR, 'content' => 'text']),
		]);

		self::assertSame([], HTTPSignature::fetch(self::MOVED));
	}

	public function testRedirectedDocumentHasToFitItsHost(): void
	{
		$this->serve([
			self::MOVED      => new Response(302, ['Location' => self::OTHER_HOST]),
			self::OTHER_HOST => self::document(self::note(self::MOVED)),
		]);

		self::assertSame([], HTTPSignature::fetch(self::MOVED));
	}

	public function testRedirectedMissingActivityHasToFitItsHost(): void
	{
		$this->serve([
			self::MOVED      => new Response(302, ['Location' => self::OTHER_HOST]),
			self::OTHER_HOST => self::document(self::note(self::MOVED) + ['to' => ['https://www.w3.org/ns/activitystreams#Public']]),
		]);

		self::assertNull(Processor::fetchMissingActivity(self::MOVED));
	}

	public function testRemoteServerCannotClaimAnotherRedirectTarget(): void
	{
		$document = self::document(self::note(self::MOVED))->withHeader(RedirectMiddleware::HISTORY_HEADER, self::POST);
		$this->serve([
			self::MOVED      => new Response(302, ['Location' => self::OTHER_HOST]),
			self::OTHER_HOST => $document,
		]);

		self::assertSame([], HTTPSignature::fetch(self::MOVED));
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function dataRedirect(): array
	{
		return [
			'same host'                         => [self::POST, self::POST],
			'document of the other host itself' => [self::OTHER_HOST, self::OTHER_HOST],
		];
	}

	#[DataProvider('dataRedirect')]
	public function testRegularRedirectIsFollowed(string $target, string $id): void
	{
		$this->serve([
			self::MOVED => new Response(302, ['Location' => $target]),
			$target     => self::document(self::note($id)),
		]);

		self::assertSame($id, HTTPSignature::fetch(self::MOVED)['id'] ?? null);
	}

	public function testRedirectedActorHasToFitItsHost(): void
	{
		$this->serve([
			self::MOVED      => new Response(302, ['Location' => self::OTHER_HOST]),
			self::OTHER_HOST => self::document(['id' => self::MOVED, 'type' => 'Person', 'preferredUsername' => 'alice', 'inbox' => self::OTHER_HOST . '/inbox']),
		]);

		self::assertSame([], APContact::getByURL(self::MOVED));
	}
}
