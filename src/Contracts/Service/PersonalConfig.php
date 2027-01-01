<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * The configuration of the users
 *
 * @internal Proof of concept, no BC promise yet
 */
interface PersonalConfig
{
	/**
	 * @param int $uid ID of the user, there are no values for 0
	 *
	 * @return mixed the value, null if there is none
	 */
	public function get(int $uid, string $cat, string $key);

	/**
	 * @param mixed $value no booleans, store 0 or 1
	 *
	 * @return bool whether the value was saved
	 */
	public function set(int $uid, string $cat, string $key, $value): bool;

	/**
	 * @return bool whether the value was removed
	 */
	public function delete(int $uid, string $cat, string $key): bool;
}
