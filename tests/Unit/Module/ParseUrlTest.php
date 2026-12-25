<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Module;

use Friendica\Base\Event\EventDispatcher;
use Friendica\Base\App\EarlyExitException;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Event\ParseLinkEvent;
use Friendica\Delivery\Module\ParseUrl;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Util\Profiler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

/**
 * Runs without a database: the text of the `parse_link` hook is the response of the module.
 */
class ParseUrlTest extends TestCase
{
	private EventDispatcher $eventDispatcher;

	protected function setUp(): void
	{
		parent::setUp();

		$this->eventDispatcher = new EventDispatcher();
	}

	private function createModule(bool $authenticated = true): ParseUrl
	{
		$session = $this->createStub(IHandleUserSessions::class);
		$session->method('isAuthenticated')->willReturn($authenticated);

		return new ParseUrl(
			$this->createStub(L10n::class),
			$this->createStub(BaseURL::class),
			$this->createStub(Arguments::class),
			$this->createStub(LoggerInterface::class),
			$this->createStub(Profiler::class),
			new Response(),
			$session,
			$this->eventDispatcher,
			[],
			[],
		);
	}

	/**
	 * @param array<string, mixed> $request
	 */
	private function runModule(array $request, bool $authenticated = true): EarlyExitException
	{
		$module = $this->createModule($authenticated);

		try {
			(new ReflectionMethod($module, 'rawContent'))->invoke($module, $request);
		} catch (EarlyExitException $e) {
			return $e;
		}

		self::fail('Expected EarlyExitException');
	}

	public function testRequiresAuthentication(): void
	{
		$module = $this->createModule(false);

		$this->expectException(ForbiddenException::class);

		(new ReflectionMethod($module, 'rawContent'))->invoke($module, ['url' => 'https://friendica.example']);
	}

	public function testRequiresAnUrl(): void
	{
		$module = $this->createModule();

		$this->expectException(BadRequestException::class);

		(new ReflectionMethod($module, 'rawContent'))->invoke($module, []);
	}

	public function testTheEventGetsTheUrlWithSchemeAndTheFormat(): void
	{
		$this->eventDispatcher->addListener(ParseLinkEvent::NAME, function (ParseLinkEvent $event): void {
			$this->assertSame('http://friendica.example/page', $event->getUrl());
			$this->assertSame('json', $event->getFormat());

			$event->setText('text');
		});

		$this->runModule(['url' => 'friendica.example/page', 'format' => 'json']);
	}

	public function testTheTextOfTheEventIsSentAsPlainHttpResponseWithoutJsonFormat(): void
	{
		$this->eventDispatcher->addListener(ParseLinkEvent::NAME, function (ParseLinkEvent $event): void {
			$event->setText('<a href="https://friendica.example">Link</a>');
		});

		$exit     = $this->runModule(['url' => 'https://friendica.example']);
		$response = $exit->getResponse();

		$this->assertSame(200, $response->getStatusCode());
		$this->assertSame('<a href="https://friendica.example">Link</a>', (string) $response->getBody());
		$this->assertStringNotContainsString('json', $response->getHeaderLine('Content-Type'));
	}

	public function testTheTextOfTheEventIsSentAsJsonWithJsonFormat(): void
	{
		$this->eventDispatcher->addListener(ParseLinkEvent::NAME, function (ParseLinkEvent $event): void {
			$event->setText('text');
		});

		$exit     = $this->runModule(['url' => 'https://friendica.example', 'format' => 'json']);
		$response = $exit->getResponse();

		$this->assertSame('"text"', (string) $response->getBody());
		$this->assertStringContainsString('application/json', $response->getHeaderLine('Content-Type'));
	}
}
