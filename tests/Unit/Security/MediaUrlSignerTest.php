<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Security;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Security\MediaUrlSigner;
use PHPUnit\Framework\TestCase;

final class MediaUrlSignerTest extends TestCase
{
	private const URL = 'https://friendica.example/photo/media/320/42';
	private const ID  = 42;

	/** @var array<string, mixed> */
	private array $values = [];

	private function signer(): MediaUrlSigner
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(fn (string $cat, string $key, $default = null): mixed => $this->values[$cat . '.' . $key] ?? $default);
		$config->method('set')->willReturnCallback(function (string $cat, string $key, $value): bool {
			$this->values[$cat . '.' . $key] = $value;
			return true;
		});

		return new MediaUrlSigner($config);
	}

	private static function signatureOf(string $url): string
	{
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		return (string) $query[MediaUrlSigner::QUERY_PARAMETER];
	}

	public function testSignedUrlIsValid(): void
	{
		$signer = $this->signer();
		$url    = $signer->sign(self::URL, MediaUrlSigner::TABLE_MEDIA, self::ID);

		self::assertStringStartsWith(self::URL . '?' . MediaUrlSigner::QUERY_PARAMETER . '=', $url);
		self::assertTrue($signer->isValid(MediaUrlSigner::TABLE_MEDIA, self::ID, self::signatureOf($url)));
	}

	public function testSignatureIsBoundToTableAndId(): void
	{
		$signer    = $this->signer();
		$signature = self::signatureOf($signer->sign(self::URL, MediaUrlSigner::TABLE_MEDIA, self::ID));

		self::assertFalse($signer->isValid(MediaUrlSigner::TABLE_MEDIA, self::ID + 1, $signature));
		self::assertFalse($signer->isValid(MediaUrlSigner::TABLE_LINK, self::ID, $signature));
	}

	public function testEmptyOrForeignSignatureIsRejected(): void
	{
		$signer = $this->signer();

		self::assertFalse($signer->isValid(MediaUrlSigner::TABLE_MEDIA, self::ID, ''));
		self::assertFalse($signer->isValid(MediaUrlSigner::TABLE_MEDIA, self::ID, str_repeat('0', 32)));
	}

	public function testExistingQueryIsKept(): void
	{
		$url = $this->signer()->sign(self::URL . '?blur=1', MediaUrlSigner::TABLE_MEDIA, self::ID);

		self::assertStringStartsWith(self::URL . '?blur=1&' . MediaUrlSigner::QUERY_PARAMETER . '=', $url);
	}

	public function testKeyIsGeneratedOnceAndPersisted(): void
	{
		$first  = $this->signer()->sign(self::URL, MediaUrlSigner::TABLE_MEDIA, self::ID);
		$second = $this->signer()->sign(self::URL, MediaUrlSigner::TABLE_MEDIA, self::ID);

		self::assertSame($first, $second);
		self::assertSame(64, strlen((string) $this->values['system.media_url_key']));
	}

	public function testSignaturesDifferBetweenNodes(): void
	{
		$first        = $this->signer()->sign(self::URL, MediaUrlSigner::TABLE_MEDIA, self::ID);
		$this->values = [];
		$second       = $this->signer()->sign(self::URL, MediaUrlSigner::TABLE_MEDIA, self::ID);

		self::assertNotSame($first, $second);
	}
}
