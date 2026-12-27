<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol;

use Dice\Dice;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\DI;
use Friendica\Protocol\Feed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class FeedAuthorAvatarTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			LoggerInterface::class     => new NullLogger(),
			IManageConfigValues::class => $this->createStub(IManageConfigValues::class),
			default                    => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	public static function dataAvatar(): array
	{
		$logo   = '<logo>https://feed.example/logo.png</logo>';
		$avatar = '<author><name>Author</name><link rel="alternate" href="https://feed.example/author"/><link rel="avatar" type="image/png" href="https://feed.example/avatar.png"/></author>';

		return [
			'avatar of the author'          => ['http://www.w3.org/2005/Atom', $avatar, 'https://feed.example/avatar.png'],
			'avatar of the author and logo' => ['http://www.w3.org/2005/Atom', $logo . $avatar, 'https://feed.example/avatar.png'],
			'Atom 0.3'                      => ['http://purl.org/atom/ns#', $avatar, 'https://feed.example/avatar.png'],
			'empty avatar and logo'         => ['http://www.w3.org/2005/Atom', $logo . '<author><name>Author</name><link rel="avatar" href=""/></author>', 'https://feed.example/logo.png'],
			'logo only'                     => ['http://www.w3.org/2005/Atom', $logo . '<author><name>Author</name></author>', 'https://feed.example/logo.png'],
		];
	}

	#[DataProvider('dataAvatar')]
	public function testAvatar(string $namespace, string $header, string $expected): void
	{
		$xml = '<?xml version="1.0" encoding="UTF-8"?><feed xmlns="' . $namespace . '"><id>https://feed.example/</id><title>Feed</title>' . $header . '</feed>';

		self::assertSame($expected, Feed::import($xml)['header']['author-avatar']);
	}
}
