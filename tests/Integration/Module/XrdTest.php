<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module;

use Dice\Dice;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\EarlyExitException;
use Friendica\DI;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Xrd;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

final class XrdTest extends FixtureTestCase
{
	protected function tearDown(): void
	{
		unset($_GET['resource']);
		self::resetOwnerCache();

		parent::tearDown();
	}

	public static function acceptedResourceProvider(): array
	{
		return [
			'host with port of the base url' => ['https://friendica.local:8443', 'acct:selfcontact@friendica.local:8443'],
			'host without port'              => ['https://friendica.local:8443', 'acct:selfcontact@friendica.local'],
			'profile url with port'          => ['https://friendica.local:8443', 'https://friendica.local:8443/profile/selfcontact'],
			'profile url with default port'  => ['https://friendica.local', 'https://friendica.local:443/profile/selfcontact'],
			'default port'                   => ['https://friendica.local', 'acct:selfcontact@friendica.local'],
		];
	}

	#[DataProvider('acceptedResourceProvider')]
	public function testWebfingerAcceptsOwnHost(string $baseUrl, string $resource): void
	{
		$response = $this->webfinger($baseUrl, $resource);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame('acct:selfcontact@' . (new Uri($baseUrl))->getAuthority(), json_decode((string) $response->getBody(), true)['subject']);
	}

	public static function rejectedResourceProvider(): array
	{
		return [
			'other port'                  => ['https://friendica.local:8443', 'acct:selfcontact@friendica.local:9443'],
			'port on default url'         => ['https://friendica.local', 'acct:selfcontact@friendica.local:8443'],
			'other host'                  => ['https://friendica.local:8443', 'acct:selfcontact@example.com:8443'],
			'profile url with other port' => ['https://friendica.local:8443', 'https://friendica.local:9443/profile/selfcontact'],
		];
	}

	#[DataProvider('rejectedResourceProvider')]
	public function testWebfingerRejectsForeignHost(string $baseUrl, string $resource): void
	{
		$this->expectException(NotFoundException::class);

		$this->webfinger($baseUrl, $resource);
	}

	private function webfinger(string $baseUrl, string $resource): ResponseInterface
	{
		DI::config()->set('system', 'url', $baseUrl);
		$this->dice = $this->dice
			->addRule(BaseURL::class, ['constructParams' => [[]], 'shared' => true])
			->addRule(Arguments::class, [
				'instanceOf' => Arguments::class,
				'call'       => [['determine', [['QUERY_STRING' => 'pagename=.well-known/webfinger'], []], Dice::CHAIN_CALL]],
			]);
		DI::init($this->dice, true);

		self::resetOwnerCache();
		$_GET['resource'] = $resource;

		$module = $this->dice->create(Xrd::class, [[], []]);

		try {
			$module->handleRequest(new ServerRequest('GET', $baseUrl . '/.well-known/webfinger'));
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}

		self::fail('Expected EarlyExitException');
	}

	/** The owner data contains the address, which depends on the base url of each data set. */
	private static function resetOwnerCache(): void
	{
		(new \ReflectionProperty(User::class, 'owner'))->setValue(null, []);
	}
}
