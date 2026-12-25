<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\KeyValueStorage\Type;

use Friendica\Base\PConfig\Util\ValueConversion;
use Friendica\Base\KeyValueStorage\Exceptions\KeyValueStoragePersistenceException;
use Friendica\Base\Database\Database;

/**
 * A Key-Value storage provider with DB as persistence layer
 */
class DBKeyValueStorage extends AbstractKeyValueStorage
{
	public const NAME               = 'database';
	public const DB_KEY_VALUE_TABLE = 'key-value';

	/** @var Database */
	protected $database;

	public function __construct(Database $database)
	{
		$this->database = $database;
	}

	/** {@inheritDoc} */
	public function offsetExists($offset): bool
	{
		try {
			return $this->database->exists(self::DB_KEY_VALUE_TABLE, ['k' => $offset]);
		} catch (\Exception $exception) {
			throw new KeyValueStoragePersistenceException(sprintf('Cannot check storage with key %s', $offset), $exception);
		}
	}

	/** {@inheritDoc} */
	#[\ReturnTypeWillChange]
	public function offsetGet($offset)
	{
		try {
			$result = $this->database->selectFirst(self::DB_KEY_VALUE_TABLE, ['v'], ['k' => $offset]);

			if ($this->database->isResult($result)) {
				$value = ValueConversion::toConfigValue($result['v']);

				// just return it in case it is set
				if (isset($value)) {
					return $value;
				}
			}
		} catch (\Exception $exception) {
			throw new KeyValueStoragePersistenceException(sprintf('Cannot get value for key %s', $offset), $exception);
		}

		return null;
	}

	/** {@inheritDoc} */
	#[\ReturnTypeWillChange]
	public function offsetSet($offset, $value)
	{
		try {
			// We store our setting values in a string variable.
			// So we have to do the conversion here so that the compare below works.
			// The exception are array values.
			$compare_value = (!is_array($value) ? (string) $value : $value);
			$stored_value  = $this->get($offset);

			if (isset($stored_value) && ($stored_value === $compare_value)) {
				return;
			}

			$dbValue = ValueConversion::toDbValue($value);

			$return = $this->database->update(self::DB_KEY_VALUE_TABLE, [
				'v'          => $dbValue,
				'updated_at' => time(),
			], ['k' => $offset], true);

			if (!$return) {
				throw new \Exception(sprintf('database update failed: %s', $this->database->errorMessage()));
			}
		} catch (\Exception $exception) {
			throw new KeyValueStoragePersistenceException(sprintf('Cannot set value for %s for key %s', $value, $offset), $exception);
		}
	}

	/** {@inheritDoc} */
	#[\ReturnTypeWillChange]
	public function offsetUnset($offset)
	{
		try {
			if (!$this->database->delete(self::DB_KEY_VALUE_TABLE, ['k' => $offset])) {
				throw new \Exception(sprintf('database deletion failed: %s', $this->database->errorMessage()));
			}
		} catch (\Exception $exception) {
			throw new KeyValueStoragePersistenceException(sprintf('Cannot delete value with key %s', $offset), $exception);
		}
	}

	/** {@inheritDoc} */
	public function increment(string $key): void
	{
		try {
			if ($this->incrementExisting($key)) {
				return;
			}

			// When the insert is ignored, the key had been created by a concurrent process in the meantime
			if (!$this->database->insert(self::DB_KEY_VALUE_TABLE, ['k' => $key, 'v' => '1', 'updated_at' => time()], Database::INSERT_IGNORE)) {
				$this->incrementExisting($key);
			}
		} catch (\Exception $exception) {
			throw new KeyValueStoragePersistenceException(sprintf('Cannot increment value for key %s', $key), $exception);
		}
	}

	/**
	 * The value is calculated in the database, so that concurrent increments don't overwrite each other.
	 * A non numeric or too large value starts again with 1, since casting it would fail with STRICT_TRANS_TABLES.
	 *
	 * @return bool true if the key exists
	 * @throws \Exception
	 */
	private function incrementExisting(string $key): bool
	{
		$fields = [
			"`v` = IF(`v` REGEXP '^[0-9]{1,18}$', CAST(`v` AS DECIMAL(20)) + 1, 1)",
			'updated_at' => time(),
		];

		if (!$this->database->update(self::DB_KEY_VALUE_TABLE, $fields, ['k' => $key])) {
			throw new \Exception(sprintf('database update failed: %s', $this->database->errorMessage()));
		}

		return $this->database->affectedRows() > 0;
	}
}
