<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Media;

use Friendica\App\Arguments;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Core\EarlyExitException;
use Friendica\Core\Lock\Capability\ICanLock;
use Friendica\Core\Protocol;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Module\Media\Stream;
use Friendica\Module\Response as ModuleResponse;
use Friendica\Network\HTTPException\BadGatewayException;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Network\HTTPException\TooManyRequestsException;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\NullLogger;

final class StreamTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const RECIPIENT = 1042;
	private const URI_ID    = 20003;
	private const AUTHOR_ID = 3043;

	// An IP literal from TEST-NET-2 needs no DNS entry
	private const URL = 'https://198.51.100.1/attach/1';

	/** @var array<string, true> Locks of the running transfers */
	private array $locks = [];

	/** Number of rejected lock requests after which a running transfer ends, 0 means never */
	private int $transferEndsAfter = 0;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		DI::config()->set('system', 'block_private_addresses', false);
		DBA::update('post-user', ['private' => Item::PRIVATE], ['uri-id' => self::URI_ID, 'uid' => self::RECIPIENT]);
		DBA::update('contact', ['url' => 'https://198.51.100.1/profile/other'], ['id' => self::AUTHOR_ID]);
	}

	protected function tearDown(): void
	{
		$this->tearDownHandler();

		parent::tearDown();
	}

	public function testRecipientGetsTheFile(): void
	{
		$mock = $this->mockRemote(new Response(200, ['Content-Type' => 'video/mp4', 'Content-Length' => '7', 'Set-Cookie' => 'a=b'], 'content'));

		$response = $this->stream($this->insertMedia());

		self::assertSame(200, $response->getStatusCode());
		self::assertSame([
			'Content-Type'           => ['video/mp4'],
			'X-Content-Type-Options' => ['nosniff'],
			'Content-Length'         => ['7'],
		], $response->getHeaders());
		self::assertSame('content', (string) $response->getBody());

		$request = $mock->getLastRequest();
		self::assertNotNull($request);
		self::assertSame(self::URL, (string) $request->getUri());
		self::assertStringContainsString('/profile/selfcontact', $request->getHeaderLine('Signature'));
		self::assertTrue($mock->getLastOptions()[RequestOptions::STREAM]);
	}

	public function testAnonymousVisitorIsRejected(): void
	{
		$this->assertNotRequested(ForbiddenException::class, $this->insertMedia(), 0);
	}

	public function testUserWithoutThePostIsRejected(): void
	{
		$this->assertNotRequested(NotFoundException::class, $this->insertMedia(), self::RECIPIENT + 1);
	}

	public function testUnknownMediaIsRejected(): void
	{
		$this->assertNotRequested(NotFoundException::class, 0);
	}

	/** The browser loads public files directly, this server must not become a proxy for them. */
	public function testPublicPostIsRejected(): void
	{
		DBA::update('post-user', ['private' => Item::PUBLIC], ['uri-id' => self::URI_ID, 'uid' => self::RECIPIENT]);

		$this->assertNotRequested(NotFoundException::class, $this->insertMedia());
	}

	public function testOtherMediaTypeIsRejected(): void
	{
		$this->assertNotRequested(NotFoundException::class, $this->insertMedia(PostMedia::TYPE_HTML));
	}

	/** The signature of the viewer must only be sent to the server of the author. */
	public function testFileOnAnotherServerIsRejected(): void
	{
		$this->assertNotRequested(NotFoundException::class, $this->insertMedia(url: 'https://203.0.113.1/clip.mp4'));
	}

	public function testAuthorOnAnotherSystemIsRejected(): void
	{
		DBA::update('contact', ['network' => Protocol::ACTIVITYPUB], ['id' => self::AUTHOR_ID]);

		$this->assertNotRequested(NotFoundException::class, $this->insertMedia());
	}

	/** Browsers can't jump to a position that is not loaded yet without ranges. */
	public function testRequestedRangeIsDelivered(): void
	{
		$mock = $this->mockRemote(new Response(206, ['Content-Type' => 'video/mp4', 'Content-Length' => '3', 'Content-Range' => 'bytes 2-4/7'], 'nte'));

		$response = $this->stream($this->insertMedia(), server: ['HTTP_RANGE' => 'bytes=2-4']);

		self::assertSame(206, $response->getStatusCode());
		self::assertSame('bytes 2-4/7', $response->getHeaderLine('Content-Range'));
		self::assertSame('3', $response->getHeaderLine('Content-Length'));
		self::assertSame('nte', (string) $response->getBody());

		$request = $mock->getLastRequest();
		self::assertNotNull($request);
		self::assertSame('bytes=2-4', $request->getHeaderLine('Range'));
		self::assertNotSame('', $request->getHeaderLine('Signature'));
	}

	/** The request is repeated with another signature when the first one is denied. */
	public function testRangeIsKeptWhenTheRequestIsRepeated(): void
	{
		$mock = $this->mockRemote(new Response(403), new Response(206, ['Content-Type' => 'video/mp4', 'Content-Range' => 'bytes 2-6/7'], 'ntent'));

		self::assertSame(206, $this->stream($this->insertMedia(), server: ['HTTP_RANGE' => 'bytes=2-'])->getStatusCode());
		self::assertSame('bytes=2-', $mock->getLastRequest()?->getHeaderLine('Range'));
	}

	public function testServerWithoutRangesSendsTheWholeFile(): void
	{
		$this->mockRemote(new Response(200, ['Content-Type' => 'video/mp4', 'Content-Length' => '7'], 'content'));

		$response = $this->stream($this->insertMedia(), server: ['HTTP_RANGE' => 'bytes=2-4']);

		self::assertSame(200, $response->getStatusCode());
		self::assertFalse($response->hasHeader('Content-Range'));
		self::assertSame('content', (string) $response->getBody());
	}

	public function testRangeBehindTheEndIsReported(): void
	{
		$this->mockRemote(new Response(416, ['Content-Range' => 'bytes */7']));

		$response = $this->stream($this->insertMedia(), server: ['HTTP_RANGE' => 'bytes=9-']);

		self::assertSame(416, $response->getStatusCode());
		self::assertSame('bytes */7', $response->getHeaderLine('Content-Range'));
	}

	public static function ignoredRangeProvider(): array
	{
		return [
			'several ranges' => ['bytes=0-1,3-4'],
			'other unit'     => ['items=0-1'],
			'empty range'    => ['bytes=-'],
			'line break'     => ["bytes=0-1\n"],
		];
	}

	#[DataProvider('ignoredRangeProvider')]
	public function testUnsupportedRangeIsNotForwarded(string $range): void
	{
		$mock = $this->mockRemote(new Response(200, ['Content-Type' => 'video/mp4'], 'content'));

		self::assertSame(200, $this->stream($this->insertMedia(), server: ['HTTP_RANGE' => $range])->getStatusCode());
		self::assertFalse($mock->getLastRequest()?->hasHeader('Range'));
	}

	public static function unusableResponseProvider(): array
	{
		return [
			'denied'       => [403, 'video/mp4'],
			'html'         => [200, 'text/html'],
			'svg'          => [200, 'image/svg+xml'],
			'without type' => [200, null],
		];
	}

	/** Active content would run with the origin of this server. */
	#[DataProvider('unusableResponseProvider')]
	public function testUnusableResponseIsNotDelivered(int $status, ?string $contentType): void
	{
		// The request is repeated with other signatures when it is denied
		$this->mockRemote(...array_fill(0, 3, new Response($status, $contentType === null ? [] : ['Content-Type' => $contentType], '<script>')));

		$this->expectException(BadGatewayException::class);

		$this->stream($this->insertMedia());
	}

	/** Slow remote servers could otherwise occupy all PHP processes of this server. */
	public function testRunningTransfersAreLimitedPerUser(): void
	{
		$mock    = $this->mockRemote(...array_fill(0, 5, new Response(200, ['Content-Type' => 'video/mp4'], 'content')));
		$mediaId = $this->insertMedia();

		for ($i = 0; $i < 3; $i++) {
			self::assertSame(200, $this->stream($mediaId)->getStatusCode());
		}

		try {
			$this->stream($mediaId);
			self::fail('The fourth transfer should be rejected');
		} catch (TooManyRequestsException) {
			self::assertCount(2, $mock, 'The remote server was requested');
		}

		DBA::insert('user', ['uid' => self::RECIPIENT + 1, 'nickname' => 'other']);
		DBA::update('post-user', ['uid' => self::RECIPIENT + 1], ['uri-id' => self::URI_ID, 'uid' => self::RECIPIENT]);

		self::assertSame(200, $this->stream($mediaId, self::RECIPIENT + 1)->getStatusCode());
	}

	public function testTransferWaitsForTheEndOfAnAbortedOne(): void
	{
		$mediaId = $this->insertMedia();
		$mock    = $this->mockRemote(...array_fill(0, 4, new Response(200, ['Content-Type' => 'video/mp4'], 'content')));

		for ($i = 0; $i < 3; $i++) {
			$this->stream($mediaId);
		}

		$this->transferEndsAfter = 4;

		self::assertSame(200, $this->stream($mediaId)->getStatusCode());
		self::assertCount(0, $mock);
	}

	private function assertNotRequested(string $expectedException, int $mediaId, int $uid = self::RECIPIENT): void
	{
		$mock = $this->mockRemote(new Response(200, ['Content-Type' => 'video/mp4'], 'content'));

		try {
			$this->stream($mediaId, $uid);
			self::fail('Expected ' . $expectedException);
		} catch (ForbiddenException|NotFoundException $e) {
			self::assertInstanceOf($expectedException, $e);
		}

		self::assertCount(1, $mock, 'The remote server was requested');
	}

	private function mockRemote(Response ...$responses): MockHandler
	{
		$mock = new MockHandler($responses);
		$this->httpRequestHandler->setHandler($mock);

		return $mock;
	}

	private function insertMedia(int $type = PostMedia::TYPE_VIDEO, string $url = self::URL): int
	{
		DBA::insert('post-media', ['uri-id' => self::URI_ID, 'type' => $type, 'url' => $url]);

		return (int) DBA::lastInsertId();
	}

	private function stream(int $mediaId, int $uid = self::RECIPIENT, array $server = []): ResponseInterface
	{
		$session = $this->createStub(IHandleUserSessions::class);
		$session->method('getLocalUserId')->willReturn($uid ?: false);

		$args = $this->createStub(Arguments::class);
		$args->method('getMethod')->willReturn('GET');
		$args->method('getQueryString')->willReturn('media/stream/' . $mediaId);

		$lock = $this->createStub(ICanLock::class);
		$lock->method('acquire')->willReturnCallback(function (string $key): bool {
			if (isset($this->locks[$key])) {
				if ($this->transferEndsAfter > 0 && --$this->transferEndsAfter === 0) {
					unset($this->locks[$key]);
				}

				return false;
			}

			return $this->locks[$key] = true;
		});

		$module = new Stream($session, DI::postMediaRepository(), $lock, DI::l10n(), DI::baseUrl(), $args, new NullLogger(), DI::profiler(), new ModuleResponse(), DI::eventDispatcher(), $server, ['id' => (string) $mediaId]);

		try {
			$module->handleRequest($this->createStub(ServerRequestInterface::class));
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}

		self::fail('The module returned no file');
	}
}
