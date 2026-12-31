<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * The answer to an outbound request
 *
 * @internal Proof of concept, no BC promise yet
 */
interface HttpResponse
{
	/**
	 * @return bool whether the request was successful
	 */
	public function isSuccess(): bool;

	/**
	 * @return string the body of the answer
	 */
	public function getBodyString();
}
