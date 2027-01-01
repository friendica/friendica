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

final class ImageCropTest extends TestCase
{
	public static function dataCrop(): array
	{
		return [
			'wide'     => [640, 360, true],
			'wide, GD' => [640, 360, false],
			'tall'     => [360, 640, true],
			'tall, GD' => [360, 640, false],
		];
	}

	/**
	 * This is what the cropping of the profile photo does, the result has to be a square
	 */
	#[DataProvider('dataCrop')]
	public function testCropScalesTheSelection(int $width, int $height, bool $imagick): void
	{
		ob_start();
		imagepng(imagecreatetruecolor($width, $height));

		$image = new Image((string) ob_get_clean(), 'image/png', '', $imagick);
		self::assertSame($imagick, $image->isImagick());

		$image->crop(300, 0, 0, 360, 360);

		self::assertSame([300, 300], [$image->getWidth(), $image->getHeight()]);
	}
}
