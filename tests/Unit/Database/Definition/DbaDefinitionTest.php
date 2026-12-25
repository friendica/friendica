<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database\Definition;

use Dice\Dice;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\DI;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DbaDefinitionTest extends TestCase
{
	private function definition(string $charset = ''): DbaDefinition
	{
		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(
			fn (string $cat, string $key): ?string => ($cat === 'database' && $key === 'charset') ? $charset : null,
		);

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			IManageConfigValues::class => $config,
			default                    => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);

		return (new DbaDefinition(dirname(__DIR__, 4)))->load();
	}

	public function testUnknownTableReturnsNoFields(): void
	{
		self::assertSame([], $this->definition()->truncateFieldsForTable('this-table-does-not-exist', ['id' => 1]));
	}

	public function testFieldsThatAreNotPartOfTheTableAreDropped(): void
	{
		$fields = $this->definition()->truncateFieldsForTable('post-media-exif', ['media-id' => 1, 'no-such-column' => 'x']);

		self::assertSame(['media-id' => 1], $fields);
	}

	public function testVarcharFieldsAreCutToTheirCharacterLength(): void
	{
		// "Artist" is a varchar(255)
		$fields = $this->definition()->truncateFieldsForTable('post-media-exif', ['Artist' => str_repeat('ä', 300)]);

		self::assertSame(255, mb_strlen((string) $fields['Artist']));
	}

	/**
	 * Regression test for the "Data too long for column 'raw-data'" errors reported in
	 * https://github.com/friendica/friendica/issues/15817
	 */
	public function testTextFieldsAreCutToTheirByteLength(): void
	{
		// "raw-data" is a text column, which holds 65535 bytes
		$fields = $this->definition()->truncateFieldsForTable('post-media-exif', ['raw-data' => str_repeat('a', 70000)]);

		self::assertSame(65535, strlen((string) $fields['raw-data']));
	}

	public function testVarbinaryFieldsAreNotCutInTheMiddleOfAMultiByteCharacter(): void
	{
		// "uri" is a varbinary(383), the 383rd byte falls into the middle of a 2 byte character
		$fields = $this->definition()->truncateFieldsForTable('item-uri', ['uri' => str_repeat('ä', 300)]);

		self::assertSame(str_repeat('ä', 191), $fields['uri']);
	}

	public function testVarbinaryFieldsWithBinaryDataAreCutAtTheirByteLength(): void
	{
		$fields = $this->definition()->truncateFieldsForTable('item-uri', ['uri' => str_repeat("\xff", 400)]);

		self::assertSame(str_repeat("\xff", 383), $fields['uri']);
	}

	/**
	 * The database counts code points, so an emoji sequence is more than one character and can be cut apart.
	 *
	 * @return array<string, array{emoji: string, codePoints: int, bytes: int}>
	 */
	public static function dataEmojiSequences(): array
	{
		return [
			'woman technologist' => ['emoji' => "\u{1F469}\u{200D}\u{1F4BB}", 'codePoints' => 3, 'bytes' => 11],
			'thumbs up'          => ['emoji' => "\u{1F44D}\u{1F3FD}", 'codePoints' => 2, 'bytes' => 8],
			'runner'             => ['emoji' => "\u{1F3C3}\u{1F3FB}", 'codePoints' => 2, 'bytes' => 8],
		];
	}

	#[DataProvider('dataEmojiSequences')]
	public function testEmojiSequencesInVarcharFieldsCountAsSeveralCharacters(string $emoji, int $codePoints, int $bytes): void
	{
		$definition = $this->definition();

		// "Artist" is a varchar(255)
		$fitting = str_repeat('a', 255 - $codePoints) . $emoji;
		self::assertSame($fitting, $definition->truncateFieldsForTable('post-media-exif', ['Artist' => $fitting])['Artist']);

		$tooLong = 'a' . $fitting;
		self::assertSame(mb_substr($tooLong, 0, 255), $definition->truncateFieldsForTable('post-media-exif', ['Artist' => $tooLong])['Artist']);
	}

	#[DataProvider('dataEmojiSequences')]
	public function testEmojiSequencesInVarbinaryFieldsAreOnlyCutBetweenCodePoints(string $emoji, int $codePoints, int $bytes): void
	{
		$definition = $this->definition();

		// "uri" is a varbinary(383)
		$fitting = str_repeat('a', 383 - $bytes) . $emoji;
		self::assertSame($fitting, $definition->truncateFieldsForTable('item-uri', ['uri' => $fitting])['uri']);

		// The last code point of the sequence doesn't fit anymore, the ones before it are kept
		$fields = $definition->truncateFieldsForTable('item-uri', ['uri' => 'a' . $fitting]);
		self::assertSame('a' . str_repeat('a', 383 - $bytes) . mb_substr($emoji, 0, $codePoints - 1), $fields['uri']);
		self::assertTrue(mb_check_encoding($fields['uri'], 'UTF-8'));
	}

	public function testTextFieldsAreNotCutInTheMiddleOfAMultiByteCharacter(): void
	{
		// The 65535th byte falls into the middle of a 2 byte character
		$fields = $this->definition()->truncateFieldsForTable('post-media-exif', ['raw-data' => str_repeat('ä', 40000)]);

		self::assertSame(65534, strlen((string) $fields['raw-data']));
		self::assertSame($fields['raw-data'], mb_convert_encoding($fields['raw-data'], 'UTF-8', 'UTF-8'));
	}

	public function testShortTextFieldsAreLeftUntouched(): void
	{
		$fields = $this->definition()->truncateFieldsForTable('post-media-exif', ['raw-data' => '{"Make":"Canon"}']);

		self::assertSame('{"Make":"Canon"}', $fields['raw-data']);
	}

	/**
	 * Regression test for the "Out of range value for column 'Orientation'" errors reported in
	 * https://github.com/friendica/friendica/issues/15817
	 */
	public function testIntegerFieldsAreCappedAtTheirColumnRange(): void
	{
		$definition = $this->definition();

		// "Orientation" is a tinyint unsigned, "ISOSpeedRatings" a smallint unsigned
		$fields = $definition->truncateFieldsForTable('post-media-exif', ['Orientation' => 65537, 'ISOSpeedRatings' => 100000]);

		self::assertSame(255, $fields['Orientation']);
		self::assertSame(65535, $fields['ISOSpeedRatings']);

		// Unsigned columns never receive a negative value
		$fields = $definition->truncateFieldsForTable('post-media-exif', ['Orientation' => -1]);

		self::assertSame(0, $fields['Orientation']);
	}

	public function testIntegerFieldsWithinTheColumnRangeAreLeftUntouched(): void
	{
		$fields = $this->definition()->truncateFieldsForTable('post-media-exif', ['Orientation' => 6, 'ISOSpeedRatings' => 400]);

		self::assertSame(6, $fields['Orientation']);
		self::assertSame(400, $fields['ISOSpeedRatings']);
	}
}
