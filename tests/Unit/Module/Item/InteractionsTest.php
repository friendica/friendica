<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Module\Item;

use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Delivery\Content\Conversation\PostInteractions;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\Item\Interactions;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Delivery\Http\Page;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

/**
 * Runs without a database: only requests that are rejected before the post is looked up.
 */
class InteractionsTest extends TestCase
{
	private function createModule(IHandleUserSessions $session, array $parameters, bool $blockPublic = false): Interactions
	{
		$l10n = $this->createStub(L10n::class);
		$l10n->method('t')->willReturnArgument(0);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn($blockPublic);

		$pConfig = $this->createStub(IManagePersonalConfigValues::class);
		$pConfig->method('get')->willReturn(false);

		return new Interactions(
			$config,
			$session,
			$this->createStub(Page::class),
			new PostInteractions($l10n, $pConfig),
			(new ReflectionClass(ConversationRenderer::class))->newInstanceWithoutConstructor(),
			$this->createStub(EventDispatcherInterface::class),
			$l10n,
			$this->createStub(BaseURL::class),
			$this->createStub(Arguments::class),
			$this->createStub(LoggerInterface::class),
			$this->createStub(Profiler::class),
			$this->createStub(Response::class),
			[],
			$parameters,
		);
	}

	private function createAnonymousSession(): IHandleUserSessions
	{
		$session = $this->createStub(IHandleUserSessions::class);
		$session->method('isAuthenticated')->willReturn(false);
		// The real session returns false (not 0) for visitors that aren't logged in
		$session->method('getLocalUserId')->willReturn(false);

		return $session;
	}

	public function testAnonymousVisitorGetsNotFoundForUnknownType(): void
	{
		$module = $this->createModule($this->createAnonymousSession(), ['guid' => 'abc', 'type' => 'unknown']);

		$this->expectException(NotFoundException::class);

		(new ReflectionMethod($module, 'content'))->invoke($module);
	}

	public function testBlockedPublicAccessIsRejectedForAnonymousVisitor(): void
	{
		$module = $this->createModule($this->createAnonymousSession(), ['guid' => 'abc', 'type' => PostInteractions::LIKES], true);

		$this->expectException(UnauthorizedException::class);

		(new ReflectionMethod($module, 'content'))->invoke($module);
	}
}
