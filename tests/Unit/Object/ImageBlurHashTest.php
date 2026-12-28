<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Object;

use Friendica\Object\Image;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageBlurHashTest extends TestCase
{
	private const HASH = 'LEHV6nWB2yk8pyo0adR*.7kCMdnj';

	/**
	 * A few kilobytes of image data must not need hundreds of megabytes of memory
	 */
	public function testHashOfVeryTallImageNeedsLittleMemory(): void
	{
		ob_start();
		imagepng(imagecreatetruecolor(80, 3000));
		$data  = (string) ob_get_clean();
		$image = new Image($data, 'image/png');

		$before = memory_get_usage();
		memory_reset_peak_usage();

		self::assertNotSame('', $image->getBlurHash($data));
		self::assertLessThan(16 * 1024 * 1024, memory_get_peak_usage() - $before);
	}

	public static function dataSize(): array
	{
		$sizes = [
			'normal'         => [640, 360, 640, 360],
			'small'          => [48, 48, 48, 48],
			'too big'        => [4000, 3000, 1024, 768],
			'very tall'      => [80, 4000, 20, 1024],
			'extremely flat' => [4000, 1, 1024, 1],
			'no size'        => [0, 0, 1, 1],
		];

		$cases = [];
		foreach ($sizes as $name => $size) {
			$cases[$name]          = [...$size, true];
			$cases[$name . ', GD'] = [...$size, false];
		}

		return $cases;
	}

	/**
	 * The size of the original image can be part of a remote post
	 */
	#[DataProvider('dataSize')]
	public function testImageFromHashHasLimitedSize(int $width, int $height, int $expectedWidth, int $expectedHeight, bool $imagick): void
	{
		$image = new Image('', 'image/png', '', $imagick);
		self::assertSame($imagick, $image->isImagick());

		$image->getFromBlurHash(self::HASH, $width, $height);

		self::assertSame([$expectedWidth, $expectedHeight], [$image->getWidth(), $image->getHeight()]);
	}
}
