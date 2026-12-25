<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\HTTPException;

use Friendica\DI;
use Friendica\Delivery\Module\HTTPException\PageNotFound;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Test\ApiTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Request;

final class PageNotFoundTest extends ApiTestCase
{
	public function testPageNotFoundLogsTheRequestAndThrows(): void
	{
		$server = [
			'QUERY_STRING' => 'foo=bar',
			'REQUEST_URI'  => '/unknown?foo=bar',
			'REMOTE_ADDR'  => '203.0.113.1',
		];

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('debug')
			->with('index.php: page not found.', [
				'request_uri' => '/unknown?foo=bar',
				'address'     => '203.0.113.1',
				'query'       => 'foo=bar',
			]);

		$module = new PageNotFound(
			DI::l10n(),
			DI::baseUrl(),
			DI::args(),
			$logger,
			DI::profiler(),
			new Response(),
			new Request(DI::config(), $server),
			[],
		);

		$this->expectException(NotFoundException::class);

		$module->handleRequest(new ServerRequest('GET', 'https://friendica.local/unknown?foo=bar', [], null, '1.1', $server));
	}
}
