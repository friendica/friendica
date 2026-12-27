<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * The address of the node
 *
 * @internal Proof of concept, no BC promise yet
 */
interface BaseUrl extends \Stringable
{
	public function getHost(): string;

	public function redirect(string $toUrl = '', bool $ssl = false): never;
}
