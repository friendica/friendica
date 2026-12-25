<?php

// Copyright (C) 2010-2024, the Friendica project
// SPDX-FileCopyrightText: 2010-2024 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Integration\Module;

use Dice\Dice;
use Friendica\Base\App\AppHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\DI;
use Friendica\Base\Event\EventDispatcher;
use Friendica\Delivery\Api\Factory\Mastodon\Error;
use Friendica\Delivery\Api\Factory\Twitter\User as TwitterUser;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Util\Profiler;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

class BaseApiTest extends TestCase
{
	public function testHandleRequestGetReturnsResponse(): void
	{
		$module = $this->createModule(['getMethod' => 'GET']);

		$module->method('content')->willReturn('{"status":"ok"}');

		$request = new ServerRequest('GET', 'https://friendica.local/api/test');
		$result  = $module->handleRequest($request);

		$this->assertEquals(200, $result->getStatusCode());
		$this->assertJson((string) $result->getBody());
	}

	private function createModule(array $options = []): BaseApi&MockObject
	{
		$httpMethod = $options['getMethod'] ?? 'GET';

		$dice = new Dice();
		$dice = $dice->addRule(EventDispatcherInterface::class, [
			'instanceOf' => EventDispatcher::class,
			'shared'     => true,
		]);
		DI::init($dice, true);

		$args = $this->createMock(Arguments::class);
		$args->method('getQueryString')->willReturn('api/test');
		$args->method('getModuleName')->willReturn('Test');
		$args->method('getMethod')->willReturn($httpMethod);

		$apiResponse = new ApiResponse(
			$this->createStub(L10n::class),
			$args,
			$this->createStub(LoggerInterface::class),
			$this->createStub(BaseURL::class),
			$this->createStub(TwitterUser::class),
			$this->createStub(IManageConfigValues::class),
		);

		return $this->getMockBuilder(BaseApi::class)
			->setConstructorArgs([
				$this->createStub(Error::class),
				$this->createStub(AppHelper::class),
				$this->createStub(L10n::class),
				$this->createStub(BaseURL::class),
				$args,
				$this->createStub(LoggerInterface::class),
				$this->createStub(Profiler::class),
				$apiResponse,
				[],
				[],
			])
			->onlyMethods(['content'])
			->getMock();
	}
}
