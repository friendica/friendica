<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * The address of the node. As a string it is the whole base URL.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface BaseUrl extends \Stringable
{
	/**
	 * @return string the host name of the node, without scheme and path
	 */
	public function getHost(): string;

	/**
	 * Sends the visitor to another page of this node and ends the request by throwing an exception.
	 * Let it pass through: catching it, for example with catch (\Exception) or catch (\Throwable), swallows the redirect.
	 *
	 * @param string $toUrl path below the base URL, a URL with a scheme throws an exception
	 */
	public function redirect(string $toUrl = ''): never;
}
