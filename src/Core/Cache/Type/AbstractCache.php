<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Core\Cache\Type;

use Friendica\Core\Cache\Capability\ICanCache;

/**
 * Abstract class for common used functions
 */
abstract class AbstractCache implements ICanCache
{
	public const NAME = '';

	public function __construct(
		/**
		 * @var string The hostname
		 */
		private readonly string $hostName,
	) {}

	/**
	 * Returns the prefix (to avoid namespace conflicts)
	 *
	 * @return string
	 */
	protected function getPrefix(): string
	{
		// We fetch with the hostname as key to avoid problems with other applications
		return $this->hostName;
	}

	/**
	 * @param string $key The original key
	 *
	 * @return string        The cache key used for the cache
	 */
	protected function getCacheKey(string $key): string
	{
		return $this->getPrefix() . ":" . $key;
	}

	/**
	 * Shortens a key that is too long for the cache backend
	 *
	 * The beginning is kept, so that the key can still be found by its prefix.
	 * A shortened key isn't changed when it is passed again.
	 *
	 * @param string $key       The key
	 * @param int    $maxLength The maximum key length of the backend in bytes
	 *
	 * @return string
	 */
	protected function shortenKey(string $key, int $maxLength): string
	{
		if (strlen($key) <= $maxLength) {
			return $key;
		}

		$suffix = ':' . hash('sha256', $key);

		return mb_strcut($key, 0, $maxLength - strlen($suffix), 'UTF-8') . $suffix;
	}

	/**
	 * @param string[] $keys A list of cached keys
	 *
	 * @return string[] A list of original keys
	 */
	protected function getOriginalKeys(array $keys): array
	{
		if (empty($keys)) {
			return [];
		} else {
			// Keys are prefixed with the node hostname, let's remove it
			array_walk($keys, function (&$value): void {
				$value = preg_replace('/^' . $this->hostName . ':/', '', $value);
			});

			sort($keys);

			return $keys;
		}
	}

	/**
	 * Filters the keys of an array with a given prefix
	 * Returns the filtered keys as an new array
	 *
	 * @param string[]    $keys   The keys, which should get filtered
	 * @param string|null $prefix The prefix (if null, all keys will get returned)
	 *
	 * @return string[] The filtered array with just the keys
	 */
	protected function filterArrayKeysByPrefix(array $keys, ?string $prefix = null): array
	{
		if (empty($prefix)) {
			return $keys;
		} else {
			$result = [];

			foreach ($keys as $key) {
				if (str_starts_with($key, $prefix)) {
					array_push($result, $key);
				}
			}

			return $result;
		}
	}

	/** {@inheritDoc} */
	public function getName(): string
	{
		return static::NAME;
	}
}
