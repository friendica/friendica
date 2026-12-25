<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\KeyValueStorage\Capability;

use Friendica\Base\KeyValueStorage\Exceptions\KeyValueStoragePersistenceException;

/**
 * Interface for Friendica specific Key-Value pair storage
 */
interface IManageKeyValuePairs extends \ArrayAccess
{
	/**
	 * Get a particular value from the KeyValue Storage
	 *
	 * @param string  $key           The key to query
	 *
	 * @return mixed Stored value or null if it does not exist
	 *
	 * @throws KeyValueStoragePersistenceException In case the persistence layer throws errors
	 *
	 */
	public function get(string $key);

	/**
	 * Sets a value for a given key
	 *
	 * Note: Please do not store booleans - convert to 0/1 integer values!
	 *
	 * @param string $key    The configuration key to set
	 * @param mixed  $value  The value to store
	 *
	 * @throws KeyValueStoragePersistenceException In case the persistence layer throws errors
	 */
	public function set(string $key, $value): void;

	/**
	 * Deletes the given key.
	 *
	 * @param string $key    The configuration key to delete
	 *
	 * @throws KeyValueStoragePersistenceException In case the persistence layer throws errors
	 *
	 */
	public function delete(string $key): void;

	/**
	 * Increments the numeric value of the given key by one in a single step.
	 * A missing key starts with 1.
	 *
	 * @param string $key    The key to increment
	 *
	 * @throws KeyValueStoragePersistenceException In case the persistence layer throws errors
	 *
	 */
	public function increment(string $key): void;
}
