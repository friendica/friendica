<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol\ActivityPub;

use Dice\Dice;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\DI;
use Friendica\Domain\User\User;
use Friendica\Base\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Base\Util\BasePath;
use Friendica\Base\Util\Profiler;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

class FetchOutboxTest extends TestCase
{
	private const OUTBOX = 'https://example.test/outbox';
	private const UID    = 42;

	/** @var string[] Requested URLs */
	private array $requests = [];

	/** @var int Number of activities that were handed to the receiver */
	private int $processed = 0;

	/** @var string[] IDs of the activities that were handed to the receiver */
	private array $processedIds = [];

	/** @var array<string, array> Pages that the fake HTTP client serves */
	private array $pages = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->requests     = [];
		$this->processed    = 0;
		$this->processedIds = [];
		$this->pages        = [];

		// The activities have no type, so the receiver logs "Empty type" and returns. This is used to count them and to record their IDs.
		$logger = new class ($this->processed, $this->processedIds) extends AbstractLogger {
			public function __construct(private int &$processed, /** @phpstan-ignore property.onlyWritten */ private array &$ids) {}

			public function log($level, string|\Stringable $message, array $context = []): void
			{
				if ($message === 'Empty type') {
					$this->processed++;
					$this->ids[] = $context['activity']['@id'] ?? '';
				}
			}
		};

		$httpClient = $this->createStub(ICanSendHttpRequests::class);
		$httpClient->method('get')->willReturnCallback(function (string $url): ICanHandleHttpResponses {
			$this->requests[] = $url;

			$response = $this->createStub(ICanHandleHttpResponses::class);
			$response->method('isSuccess')->willReturn(isset($this->pages[$url]));
			$response->method('getReturnCode')->willReturn(isset($this->pages[$url]) ? '200' : '404');
			$response->method('getContentType')->willReturn('application/activity+json');
			$response->method('getBodyString')->willReturn(json_encode($this->pages[$url] ?? []));

			return $response;
		});

		// The JSON-LD document loader reads the cached contexts from the "static" folder
		$basePath = $this->createStub(BasePath::class);
		$basePath->method('getPath')->willReturn(dirname(__DIR__, 4));

		$dice = $this->createStub(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			ICanSendHttpRequests::class => $httpClient,
			ICanCache::class            => $this->createStub(ICanCache::class),
			BasePath::class             => $basePath,
			IManageConfigValues::class  => $this->createStub(IManageConfigValues::class),
			LoggerInterface::class      => $logger,
			Profiler::class             => $this->createStub(Profiler::class),
			default                     => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);

		// Avoid the database lookup of the owner. Without a private key the request isn't signed.
		(new \ReflectionProperty(User::class, 'owner'))->setValue(null, [self::UID => ['nickname' => 'test']]);
	}

	protected function tearDown(): void
	{
		(new \ReflectionProperty(User::class, 'owner'))->setValue(null, null);

		parent::tearDown();
	}

	private static function activities(int $count, string $prefix): array
	{
		$activities = [];
		for ($i = 1; $i <= $count; $i++) {
			$activities[] = ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => 'https://example.test/' . $prefix . '/' . $i, 'name' => 'Activity ' . $i];
		}
		return $activities;
	}

	public function testSinglePageRespectsMax(): void
	{
		$this->pages[self::OUTBOX] = ['orderedItems' => self::activities(5, 'a')];

		ActivityPub::fetchOutbox(self::OUTBOX, self::UID, 2);

		self::assertSame(2, $this->processed);
		self::assertSame(['https://example.test/a/1', 'https://example.test/a/2'], $this->processedIds);
		self::assertSame([self::OUTBOX], $this->requests);
	}

	public function testMaxIsKeptWhenFollowingFirst(): void
	{
		$this->pages[self::OUTBOX]             = ['first' => self::OUTBOX . '?page=1'];
		$this->pages[self::OUTBOX . '?page=1'] = ['orderedItems' => self::activities(5, 'a')];

		ActivityPub::fetchOutbox(self::OUTBOX, self::UID, 1);

		self::assertSame(1, $this->processed);
		self::assertSame(['https://example.test/a/1'], $this->processedIds);
		self::assertSame([self::OUTBOX, self::OUTBOX . '?page=1'], $this->requests);
	}

	public function testSelfReferencingFirstStopsAtPageLimit(): void
	{
		$this->pages[self::OUTBOX] = ['first' => self::OUTBOX];

		ActivityPub::fetchOutbox(self::OUTBOX, self::UID, 5);

		self::assertSame(0, $this->processed);
		self::assertCount(ActivityPub::MAX_OUTBOX_PAGES, $this->requests);
	}

	public function testEmbeddedEmptyFirstPageDoesNotFail(): void
	{
		$this->pages[self::OUTBOX] = ['first' => ['type' => 'OrderedCollectionPage', 'next' => self::OUTBOX . '?page=1']];

		ActivityPub::fetchOutbox(self::OUTBOX, self::UID, 5);

		self::assertSame(0, $this->processed);
		self::assertSame([self::OUTBOX], $this->requests);
	}

	public function testChainBelowPageLimitIsFollowedCompletely(): void
	{
		$this->pages[self::OUTBOX]             = ['first' => self::OUTBOX . '?page=1'];
		$this->pages[self::OUTBOX . '?page=1'] = ['first' => self::OUTBOX . '?page=2'];
		$this->pages[self::OUTBOX . '?page=2'] = ['orderedItems' => self::activities(3, 'a')];

		ActivityPub::fetchOutbox(self::OUTBOX, self::UID);

		self::assertSame(3, $this->processed);
		self::assertSame(['https://example.test/a/1', 'https://example.test/a/2', 'https://example.test/a/3'], $this->processedIds);
		self::assertCount(3, $this->requests);
	}
}
