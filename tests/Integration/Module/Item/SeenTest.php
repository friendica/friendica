<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Item;

use Friendica\Delivery\Http\Router;
use Friendica\Domain\Contact\Repository\OwnerThreads;
use Friendica\Delivery\Content\Contact\Service\OwnerThreadSeen;
use Friendica\Delivery\Content\Feed\FeedManager;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\VideoManager;
use Friendica\Base\App\EarlyExitException;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\DI;
use Friendica\Delivery\Module\Item\Seen;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Session\FormSecurityToken;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Network\HTTPException\ForbiddenException;

final class SeenTest extends FixtureTestCase
{
	private const UID = 1042;

	private FormSecurityToken $formSecurityToken;

	protected function setUp(): void
	{
		parent::setUp();

		$this->useHttpMethod(Router::POST);

		$this->loadFixture(__DIR__ . '/../../../Fixtures/media-type/fixture.php', DI::dba());
		$this->loadFixture(__DIR__ . '/../../../Fixtures/feeds/fixture.php', DI::dba());

		$this->formSecurityToken = $this->dice->create(FormSecurityToken::class);
	}

	private function markSeen(array $body, int $uid = self::UID): ResponseInterface
	{
		$session = $this->createMock(IHandleUserSessions::class);
		$session->method('isAuthenticated')->willReturn($uid > 0);
		$session->method('getLocalUserId')->willReturn($uid ?: false);

		$module = new Seen(
			$this->dice->create(OwnerThreadSeen::class),
			$this->dice->create(GroupManager::class),
			$this->dice->create(VideoManager::class),
			$this->dice->create(FeedManager::class),
			$session,
			$this->formSecurityToken,
			DI::l10n(),
			DI::baseUrl(),
			DI::args(),
			DI::logger(),
			DI::profiler(),
			new Response(),
			[],
		);

		try {
			return $module->handleRequest((new ServerRequest(Router::POST, DI::baseUrl() . '/item/seen'))->withParsedBody($body));
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}
	}

	private function unseen(): array
	{
		return $this->dice->create(OwnerThreads::class)->getUnseen(self::UID, [20910, 20913]);
	}

	public function testTheGivenPostsAreMarkedAsSeen(): void
	{
		$response = $this->markSeen(['uri-ids' => '20910', 'form_security_token' => $this->formSecurityToken->create('action')]);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame([20913], $this->unseen());
	}

	public function testAnonymousRequestIsForbidden(): void
	{
		$this->expectException(ForbiddenException::class);
		$this->markSeen(['uri-ids' => '20910', 'form_security_token' => $this->formSecurityToken->create('action')], 0);
	}

	public function testInvalidTokenIsAnsweredWithANewOne(): void
	{
		$response = $this->markSeen(['uri-ids' => '20910', 'form_security_token' => 'invalid']);

		self::assertSame(403, $response->getStatusCode());
		self::assertEqualsCanonicalizing([20910, 20913], $this->unseen());

		$token = json_decode((string) $response->getBody(), true)['token'];
		self::assertTrue($this->formSecurityToken->isValid($token, 'action'));
	}

	public function testRequestWithoutPostsIsRejected(): void
	{
		$this->expectException(BadRequestException::class);
		$this->markSeen(['uri-ids' => '', 'form_security_token' => $this->formSecurityToken->create('action')]);
	}
}
