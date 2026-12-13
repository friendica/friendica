<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Search;

use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Event\AclLookupEndEvent;
use Friendica\Module\Search\Acl;
use Friendica\Network\HTTPException\UnauthorizedException;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;

final class AclLookupEndEventTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	protected function setUp(): void
	{
		parent::setUp();

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', 1042);
	}

	/**
	 * @param array<string, mixed> $request
	 *
	 * @return array<string, mixed>
	 */
	private function lookup(array $request): array
	{
		$module = $this->dice->create(Acl::class, [[]]);

		try {
			(new \ReflectionMethod($module, 'rawContent'))->invoke($module, $request);
		} catch (EarlyExitException $e) {
			return json_decode((string) $e->getResponse()->getBody(), true);
		}

		$this->fail('Expected EarlyExitException');
	}

	public function testTheEventGetsTheRawRequestValues(): void
	{
		$dispatched = null;

		$this->listenTo(AclLookupEndEvent::NAME, function (AclLookupEndEvent $event) use (&$dispatched): void {
			$dispatched = [$event->getStart(), $event->getCount(), $event->getSearch(), $event->getType()];
		});

		$result = $this->lookup(['start' => '0', 'count' => '100', 'search' => 'john', 'type' => 'c']);

		$this->assertSame(['0', '100', 'john', 'c'], $dispatched);
		// The JSON response keeps the values as they were requested
		$this->assertSame('0', $result['start']);
		$this->assertSame('100', $result['count']);
	}

	public function testANonNumericStartDoesNotBreakTheLookup(): void
	{
		$result = $this->lookup(['start' => 'abc', 'count' => '100', 'type' => 'c']);

		$this->assertSame('abc', $result['start']);
	}

	public function testAnAddonCanChangeTheItems(): void
	{
		$this->listenTo(AclLookupEndEvent::NAME, function (AclLookupEndEvent $event): void {
			$event->setItems([['type' => 'c', 'name' => 'Item of an addon', 'id' => 99]]);
			$event->setTotal(1);
		});

		$result = $this->lookup(['type' => 'c']);

		$this->assertSame(1, $result['tot']);
		$this->assertSame('Item of an addon', $result['items'][0]['name']);
	}

	public function testRequiresALocalUser(): void
	{
		DI::session()->set('authenticated', false);

		$module = $this->dice->create(Acl::class, [[]]);

		$this->expectException(UnauthorizedException::class);

		(new \ReflectionMethod($module, 'rawContent'))->invoke($module, []);
	}
}
