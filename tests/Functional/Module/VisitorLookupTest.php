<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\Core\Search;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Module\Acctlink;
use Friendica\Module\Magic;
use Friendica\Module\Search\Index;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Security\OpenWebAuth;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

/**
 * Addresses that visitors enter are only looked up locally, logged in users can discover new contacts
 */
final class VisitorLookupTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const UID     = 1042;
	private const UNKNOWN = 'https://198.51.100.1/profile/unknown';
	private const KNOWN   = 'https://friendica.local/profile/friendcontact';

	/** @var string[] */
	private array $requests = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		$_SERVER['REQUEST_METHOD'] = 'GET';

		// The remote server is an IP literal from TEST-NET-2, it needs no DNS entry
		DI::config()->set('system', 'block_private_addresses', false);

		$this->httpRequestHandler->setHandler(function (RequestInterface $request): PromiseInterface {
			$this->requests[] = (string) $request->getUri();
			return Create::promiseFor(new Response(404));
		});
	}

	protected function tearDown(): void
	{
		unset($_GET['addr'], $_SERVER['REQUEST_METHOD']);

		$this->tearDownHandler();

		parent::tearDown();
	}

	public static function dataLookup(): array
	{
		return [
			'acctlink'       => [fn (string $url): mixed => self::request(Acctlink::class, ['addr' => $url])],
			'magic, address' => [fn (string $url): mixed => self::request(Magic::class, ['addr' => $url, 'dest' => $url])],
			'magic, target'  => [fn (string $url): mixed => self::request(Magic::class, ['dest' => $url])],
			'search'         => [fn (string $url): mixed => self::request(Index::class, ['q' => $url])],
			'contact search' => [fn (string $url): mixed => Search::getContactsFromProbe($url)],
		];
	}

	#[DataProvider('dataLookup')]
	public function testVisitorsDoNotCauseRequests(\Closure $lookup): void
	{
		$lookup(self::UNKNOWN);

		self::assertSame([], $this->requests);
	}

	#[DataProvider('dataLookup')]
	public function testLoggedInUsersDiscoverContacts(\Closure $lookup): void
	{
		DI::session()->set('authenticated', 1);
		DI::session()->set('uid', self::UID);

		$lookup(self::UNKNOWN);

		self::assertNotSame([], $this->requests);
	}

	public function testVisitorsAreRedirectedToKnownContacts(): void
	{
		self::assertInstanceOf(FoundException::class, self::request(Acctlink::class, ['addr' => self::KNOWN]));
		self::assertInstanceOf(FoundException::class, self::request(Index::class, ['q' => self::KNOWN]));
		self::assertSame([], $this->requests);
	}

	public function testUnknownVisitorsAreLookedUpInTheBackground(): void
	{
		DI::session()->set('my_url', self::UNKNOWN);

		OpenWebAuth::zrlInit();
		OpenWebAuth::zrlInit();

		self::assertSame([], $this->requests);
		self::assertSame(1, self::countAddContactTasks());
	}

	public function testKnownVisitorsAreNotLookedUp(): void
	{
		DI::session()->set('my_url', self::KNOWN);

		OpenWebAuth::zrlInit();

		self::assertSame([], $this->requests);
		self::assertSame(0, self::countAddContactTasks());
	}

	public static function dataInvalidVisitor(): array
	{
		return [
			'wrong scheme' => ['ftp://198.51.100.1/profile/unknown'],
			'invalid host' => ['http://invalid host/profile/unknown'],
			'invalid path' => ["https://198.51.100.1/profile/\xff"],
		];
	}

	#[DataProvider('dataInvalidVisitor')]
	public function testInvalidVisitorsAreIgnored(string $url): void
	{
		DI::session()->set('my_url', $url);

		OpenWebAuth::zrlInit();

		self::assertSame([], $this->requests);
		self::assertSame(0, self::countAddContactTasks());
	}

	public function testNavigationOfUnknownVisitorsDoesNotCauseRequests(): void
	{
		require_once DI::basePath() . '/view/theme/frio/theme.php';

		DI::session()->set('my_url', self::UNKNOWN);

		$nav = ['nav' => []];
		frio_remote_nav($nav);

		self::assertSame([], $this->requests);
		self::assertSame(['nav' => ['remote' => 'Visitor']], $nav);
	}

	private static function countAddContactTasks(): int
	{
		return DBA::count('workerqueue', ['command' => 'AddContact', 'done' => false]);
	}

	/**
	 * @param class-string<BaseModule> $module
	 * @param array<string, string>    $query
	 */
	private static function request(string $module, array $query): FoundException|NotFoundException|null
	{
		$_GET['addr'] = $query['addr'] ?? '';

		try {
			DI::getDice()->create($module, [$_SERVER])->handleRequest((new ServerRequest('GET', 'https://friendica.local/'))->withQueryParams($query));
		} catch (FoundException|NotFoundException $e) {
			return $e;
		}

		return null;
	}
}
