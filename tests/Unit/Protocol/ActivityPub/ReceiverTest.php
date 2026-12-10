<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Protocol\ActivityPub;

use Dice\Dice;
use Friendica\DI;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Util\Profiler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class ReceiverTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		// HTML::toPlaintext() records its runtime in the profiler
		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			Profiler::class        => $this->createStub(Profiler::class),
			LoggerInterface::class => new NullLogger(),
			default                => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	public static function dataQuoteRequestInstrument(): array
	{
		return [
			'embedded note' => [
				'activity' => ['as:instrument' => ['@id' => 'https://example.test/note/1', '@type' => 'as:Note']],
				'expected' => 'https://example.test/note/1',
			],
			'embedded article' => [
				'activity' => ['as:instrument' => ['@id' => 'https://example.test/article/1', '@type' => 'as:Article']],
				'expected' => 'https://example.test/article/1',
			],
			'link only' => [
				'activity' => ['as:instrument' => ['@id' => 'https://example.test/note/1']],
				'expected' => 'https://example.test/note/1',
			],
			'application and note' => [
				'activity' => ['as:instrument' => [
					['@id' => 'https://example.test/app', '@type' => 'as:Application'],
					['@id' => 'https://example.test/note/1', '@type' => 'as:Note'],
				]],
				'expected' => 'https://example.test/note/1',
			],
			'application only' => [
				'activity' => ['as:instrument' => ['@id' => 'https://example.test/app', '@type' => 'as:Application']],
				'expected' => null,
			],
			'no instrument' => [
				'activity' => [],
				'expected' => null,
			],
		];
	}

	#[DataProvider('dataQuoteRequestInstrument')]
	public function testFetchQuoteRequestInstrument(array $activity, ?string $expected): void
	{
		$method = new \ReflectionMethod(Receiver::class, 'fetchQuoteRequestInstrument');

		self::assertSame($expected, $method->invoke(null, $activity));
	}

	public static function dataLocationParts(): array
	{
		return [
			'name only' => [
				'place'    => ['@type' => 'as:Place', 'as:name' => ['@value' => 'Café X']],
				'expected' => ['Café X'],
			],
			'mobilizon address in name' => [
				'place' => [
					'@type'      => 'as:Place',
					'as:name'    => ['@value' => 'Apenrader Straße 49, 24939 Flensburg, Schleswig-Holstein'],
					'sc:address' => [
						'@type'              => 'sc:PostalAddress',
						'sc:streetAddress'   => ['@value' => '49 Apenrader Straße'],
						'sc:addressLocality' => ['@value' => 'Flensburg'],
						'sc:addressRegion'   => ['@value' => 'Schleswig-Holstein'],
						'sc:addressCountry'  => ['@value' => 'Germany'],
					],
				],
				'expected' => ['Apenrader Straße 49, 24939 Flensburg, Schleswig-Holstein', 'Germany'],
			],
			'venue name and address' => [
				'place' => [
					'@type'      => 'as:Place',
					'as:name'    => ['@value' => 'Café X'],
					'sc:address' => [
						'@type'              => 'sc:PostalAddress',
						'sc:streetAddress'   => ['@value' => 'Hauptstr. 1'],
						'sc:addressLocality' => ['@value' => 'Berlin'],
						'sc:addressRegion'   => ['@value' => 'Berlin'],
						'sc:addressCountry'  => ['@value' => 'Germany'],
					],
				],
				'expected' => ['Café X', 'Hauptstr. 1', 'Berlin', 'Germany'],
			],
			'partial address without name' => [
				'place' => [
					'@type'      => 'as:Place',
					'sc:address' => ['sc:addressLocality' => ['@value' => 'Wien'], 'sc:addressCountry' => ['@value' => 'Austria']],
				],
				'expected' => ['Wien', 'Austria'],
			],
			'address as string' => [
				'place' => [
					'@type'      => 'as:Place',
					'as:name'    => ['@value' => 'Rathaus'],
					'sc:address' => ['@value' => 'Rathausplatz 1, Wien'],
				],
				'expected' => ['Rathaus', 'Rathausplatz 1, Wien'],
			],
			'name repeated in address' => [
				'place' => [
					'@type'      => 'as:Place',
					'as:name'    => ['@value' => 'Berlin'],
					'sc:address' => ['sc:addressLocality' => ['@value' => 'Berlin']],
				],
				'expected' => ['Berlin'],
			],
			'pixelfed country' => [
				'place'    => ['@type' => 'as:Place', 'as:name' => ['@value' => 'Vancouver'], 'sc:addressCountry' => ['@value' => 'Canada']],
				'expected' => ['Vancouver', 'Canada'],
			],
			'name as plain string' => [
				'place'    => ['@type' => 'as:Place', 'as:name' => 'Café X'],
				'expected' => ['Café X'],
			],
			'html in name' => [
				'place'    => ['@type' => 'as:Place', 'as:name' => '<p>Café X</p>', 'sc:address' => ['sc:addressLocality' => ['@value' => 'P']]],
				'expected' => ['Café X', 'P'],
			],
			'no place' => [
				'place'    => null,
				'expected' => [],
			],
		];
	}

	#[DataProvider('dataLocationParts')]
	public function testFetchLocationParts(?array $place, array $expected): void
	{
		$method = new \ReflectionMethod(Receiver::class, 'fetchLocationParts');

		self::assertSame($expected, $method->invoke(null, $place));
	}

	public static function dataHostedBySigner(): array
	{
		return [
			'same host' => [
				'objectId' => 'https://example.test/note/1',
				'signer'   => ['https://example.test/users/alice'],
				'expected' => true,
			],
			'different case' => [
				'objectId' => 'https://Example.TEST/note/1',
				'signer'   => ['https://example.test/users/alice'],
				'expected' => true,
			],
			'second signer' => [
				'objectId' => 'https://example.test/note/1',
				'signer'   => ['https://other.test/users/bob', 'https://example.test/users/alice'],
				'expected' => true,
			],
			'other host' => [
				'objectId' => 'https://example.test/note/1',
				'signer'   => ['https://other.test/users/bob'],
				'expected' => false,
			],
			'subdomain' => [
				'objectId' => 'https://example.test/note/1',
				'signer'   => ['https://sub.example.test/users/alice'],
				'expected' => false,
			],
			'id without host' => [
				'objectId' => '/note/1',
				'signer'   => ['https://example.test/users/alice'],
				'expected' => false,
			],
			'signer without host' => [
				'objectId' => 'https://example.test/note/1',
				'signer'   => ['/users/alice'],
				'expected' => false,
			],
			'no signer' => [
				'objectId' => 'https://example.test/note/1',
				'signer'   => [],
				'expected' => false,
			],
		];
	}

	#[DataProvider('dataHostedBySigner')]
	public function testIsHostedBySigner(string $objectId, array $signer, bool $expected): void
	{
		$method = new \ReflectionMethod(Receiver::class, 'isHostedBySigner');

		self::assertSame($expected, $method->invoke(null, $objectId, $signer));
	}

	public static function dataCreator(): array
	{
		$mallory = 'https://attacker.example/users/mallory';
		$alice   = 'https://friendica.local/profile/selfcontact';

		return [
			'actor-from-other-system'      => [['as:actor' => ['@id' => $alice], 'as:attributedTo' => ['@id' => $mallory]], $mallory, $mallory],
			'additional-creator-elsewhere' => [['as:attributedTo' => [['@id' => $mallory], ['@id' => $alice]]], $mallory, $mallory],
			'first-creator-elsewhere'      => [['as:attributedTo' => [['@id' => $alice], ['@id' => $mallory]]], $mallory, $mallory],
			'only-creator-elsewhere'       => [['as:attributedTo' => ['@id' => $alice]], null, null],
		];
	}

	#[DataProvider('dataCreator')]
	public function testCreatorFromOtherSystemIsIgnored(array $fields, ?string $author, ?string $actor): void
	{
		$objectData = Receiver::getObjectDataFromActivity(['@id' => 'https://attacker.example/notes/1', '@type' => 'as:Note'] + $fields);

		self::assertSame($author, $objectData['author']);
		self::assertSame($actor, $objectData['actor']);
	}

	public static function dataDuration(): array
	{
		return [
			'empty'             => ['', null],
			'invalid'           => ['3361', null],
			'seconds'           => ['PT3361S', 3361],
			'fractional'        => ['PT12.6S', 13],
			'hours and minutes' => ['PT1H2M3S', 3723],
			'days'              => ['P1DT1S', 86401],
			'zero'              => ['PT0S', null],
			'largest value'     => ['PT4294967295S', 4294967295],
			'too long'          => ['PT4294967296S', null],
			'overflow'          => ['P99999999999999999999D', null],
		];
	}

	#[DataProvider('dataDuration')]
	public function testParseDuration(string $duration, ?int $expected): void
	{
		$method = new \ReflectionMethod(Receiver::class, 'parseDuration');

		self::assertSame($expected, $method->invoke(null, $duration));
	}
}
