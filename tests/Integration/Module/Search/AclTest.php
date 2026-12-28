<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Search;

use Friendica\Core\EarlyExitException;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Module\Search\Acl;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\EventDispatcher\EventDispatcherInterface;

final class AclTest extends FixtureTestCase
{
	private const UID = 1042;

	/**
	 * @return array<string, array{array<string, string>, string[]}>
	 */
	public static function dataPaging(): array
	{
		return [
			'both circles' => [['start' => '0', 'count' => '5'], ['Private list', 'Visible list']],
			'second page'  => [['start' => '1', 'count' => '1'], ['Visible list']],
			'negative'     => [['start' => '-1', 'count' => '1'], ['Private list']],
		];
	}

	/**
	 * Query parameters arrive as strings and must not reach the LIMIT clause as such
	 *
	 * @param array<string, string> $paging
	 * @param string[]              $expected
	 */
	#[DataProvider('dataPaging')]
	public function testCirclesArePaged(array $paging, array $expected): void
	{
		// Circles without members are not listed
		DBA::insert('group_member', ['gid' => 702, 'contact-id' => 3043], Database::INSERT_IGNORE);

		self::assertSame($expected, $this->searchCircles($paging));
	}

	/**
	 * @return array<string, array{string, string[]}>
	 */
	public static function dataSearch(): array
	{
		return [
			'part of the name' => ['VISIBLE', ['Visible list']],
			'no match'         => ['unknown', []],
			'quote'            => ["list' OR '1'='1", []],
		];
	}

	/**
	 * @param string[] $expected
	 */
	#[DataProvider('dataSearch')]
	public function testCirclesAreSearchedByName(string $search, array $expected): void
	{
		self::assertSame($expected, $this->searchCircles(['search' => $search]));
	}

	public function testCirclesWithoutMembersAreNotListed(): void
	{
		DBA::delete('group_member', ['gid' => 702]);

		self::assertSame(['Visible list'], $this->searchCircles([]));
	}

	/**
	 * @param array<string, string> $query
	 *
	 * @return string[] Names of the found circles
	 */
	private function searchCircles(array $query): array
	{
		$session = $this->createStub(IHandleUserSessions::class);
		$session->method('getLocalUserId')->willReturn(self::UID);

		$eventDispatcher = $this->createStub(EventDispatcherInterface::class);
		$eventDispatcher->method('dispatch')->willReturnArgument(0);

		$module = new Acl(DI::dba(), $session, $eventDispatcher, DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), []);

		$request = (new ServerRequest('GET', 'https://friendica.local/search/acl'))
			->withQueryParams(['type' => Acl::TYPE_MENTION_CIRCLE] + $query);

		try {
			$module->handleRequest($request);
			self::fail('Expected EarlyExitException');
		} catch (EarlyExitException $e) { // @phpstan-ignore catch.neverThrown
			$json = json_decode((string) $e->getResponse()->getBody(), true, 512, JSON_THROW_ON_ERROR);

			return array_column($json['items'], 'name');
		}
	}
}
