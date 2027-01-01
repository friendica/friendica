<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Object;

use Dice\Dice;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\DI;
use Friendica\Object\Image;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class ImageTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn(8);

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			LoggerInterface::class     => new NullLogger(),
			IManageConfigValues::class => $config,
			default                    => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	public static function dataScaleToSquare(): array
	{
		return [
			'wide'          => [640, 360, true],
			'wide, GD'      => [640, 360, false],
			'tall'          => [360, 640, true],
			'tall, GD'      => [360, 640, false],
			'square'        => [400, 400, true],
			'square, GD'    => [400, 400, false],
			'small wide'    => [160, 90, true],
			'small wide GD' => [160, 90, false],
		];
	}

	/**
	 * The centered square of the source is green, everything outside of it is red
	 */
	#[DataProvider('dataScaleToSquare')]
	public function testScaleToSquare(int $width, int $height, bool $imagick): void
	{
		$size   = min($width, $height);
		$x      = intdiv($width - $size, 2);
		$y      = intdiv($height - $size, 2);
		$source = imagecreatetruecolor($width, $height);
		imagefill($source, 0, 0, imagecolorallocate($source, 255, 0, 0));
		imagefilledrectangle($source, $x, $y, $x + $size - 1, $y + $size - 1, imagecolorallocate($source, 0, 255, 0));
		ob_start();
		imagepng($source);

		$image = new Image((string) ob_get_clean(), 'image/png', '', $imagick);
		$image->scaleToSquare(300);

		$result = imagecreatefromstring((string) $image->asString());
		self::assertSame([300, 300], [imagesx($result), imagesy($result)]);

		foreach ([[0, 0], [299, 0], [0, 299], [299, 299], [150, 150]] as [$px, $py]) {
			$color = imagecolorsforindex($result, imagecolorat($result, $px, $py));
			self::assertSame([0, 255, 0], [$color['red'], $color['green'], $color['blue']]);
		}
	}

	public static function dataTransparent(): array
	{
		return [
			'wide'     => [640, 360, true],
			'wide, GD' => [640, 360, false],
			'tall'     => [360, 640, true],
			'tall, GD' => [360, 640, false],
		];
	}

	/**
	 * The source has a transparent border around a green area, the image must not be cropped
	 */
	#[DataProvider('dataTransparent')]
	public function testScaleToSquareTransparent(int $width, int $height, bool $imagick): void
	{
		$source = imagecreatetruecolor($width, $height);
		imagealphablending($source, false);
		imagesavealpha($source, true);
		imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
		imagefilledrectangle($source, 20, 20, $width - 21, $height - 21, imagecolorallocate($source, 0, 255, 0));
		ob_start();
		imagepng($source);

		$image = new Image((string) ob_get_clean(), 'image/png', '', $imagick);
		$image->scaleToSquare(300);

		$result = imagecreatefromstring((string) $image->asString());
		self::assertSame([300, 300], [imagesx($result), imagesy($result)]);

		// Near the edges of the longer side is the green area, near the edges of the shorter side is the padding
		$wide = $width > $height;
		foreach ([15, 150, 284] as $position) {
			$color = imagecolorsforindex($result, imagecolorat($result, $wide ? $position : 150, $wide ? 150 : $position));
			self::assertSame([0, 255, 0, 0], [$color['red'], $color['green'], $color['blue'], $color['alpha']]);
		}
		foreach ([15, 60, 239, 284] as $position) {
			$color = imagecolorsforindex($result, imagecolorat($result, $wide ? 150 : $position, $wide ? $position : 150));
			self::assertSame(127, $color['alpha']);
		}
	}

	public static function dataLibraries(): array
	{
		return [
			'Imagick' => [true],
			'GD'      => [false],
		];
	}

	/**
	 * A square with the size of the longer side would need more than 500 MB
	 */
	#[DataProvider('dataLibraries')]
	public function testScaleToSquareWithExtremeRatio(bool $imagick): void
	{
		$source = imagecreatetruecolor(12000, 10);
		imagealphablending($source, false);
		imagesavealpha($source, true);
		imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
		ob_start();
		imagepng($source);

		$image = new Image((string) ob_get_clean(), 'image/png', '', $imagick);
		$image->scaleToSquare(300);

		self::assertSame([300, 300], [$image->getWidth(), $image->getHeight()]);
	}

	#[DataProvider('dataLibraries')]
	public function testCrop(bool $imagick): void
	{
		$source = imagecreatetruecolor(640, 360);
		ob_start();
		imagepng($source);

		$image = new Image((string) ob_get_clean(), 'image/png', '', $imagick);
		$image->crop(300, 0, 0, 360, 360);

		$result = imagecreatefromstring((string) $image->asString());
		self::assertSame([300, 300], [imagesx($result), imagesy($result)]);
	}
}
