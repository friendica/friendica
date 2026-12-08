<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Security;

use Friendica\Core\Config\Capability\IManageConfigValues;

/**
 * Signs the by-id photo URLs of post media and post links.
 * A valid signature proves that the URL was handed out to someone who could see the post.
 */
final readonly class MediaUrlSigner
{
	public const QUERY_PARAMETER = 'sig';
	public const TABLE_MEDIA     = 'post-media';
	public const TABLE_LINK      = 'post-link';

	private const CONFIG_CATEGORY = 'system';
	private const CONFIG_KEY      = 'media_url_key';
	private const KEY_BYTES       = 32;
	private const HASH_ALGORITHM  = 'sha256';
	private const SIGNATURE_CHARS = 32;

	public function __construct(
		private IManageConfigValues $config,
	) {}

	/**
	 * Appends the signature for the given table row to the URL.
	 */
	public function sign(string $url, string $table, int $id): string
	{
		$separator = str_contains($url, '?') ? '&' : '?';

		return $url . $separator . http_build_query([self::QUERY_PARAMETER => $this->getSignature($table, $id)]);
	}

	public function isValid(string $table, int $id, string $signature): bool
	{
		if ($signature === '') {
			return false;
		}

		return hash_equals($this->getSignature($table, $id), $signature);
	}

	private function getSignature(string $table, int $id): string
	{
		return substr(hash_hmac(self::HASH_ALGORITHM, $table . ':' . $id, $this->getKey()), 0, self::SIGNATURE_CHARS);
	}

	private function getKey(): string
	{
		$key = (string) $this->config->get(self::CONFIG_CATEGORY, self::CONFIG_KEY, '');
		if ($key === '') {
			$key = bin2hex(random_bytes(self::KEY_BYTES));
			$this->config->set(self::CONFIG_CATEGORY, self::CONFIG_KEY, $key);
		}

		return $key;
	}
}
