<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * The address of the node, as a string its whole URL
 *
 * @internal Proof of concept, no BC promise yet
 */
interface BaseUrl extends \Stringable
{
	public function getHost(): string;

	/**
	 * Sends the visitor to another page and ends the request
	 *
	 * @param string $toUrl Path or URL on this node
	 * @param bool   $ssl   Whether to force HTTPS
	 */
	public function redirect(string $toUrl = '', bool $ssl = false): never;
}
