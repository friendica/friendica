<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\Capabilities;

use Friendica\Delivery\Module\Special\HTTPException as ModuleHTTPException;
use Friendica\Base\Network\HTTPException;
use Psr\Http\Message\ResponseInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

/**
 * This interface provides the capability to handle requests from clients and returns the desired outcome
 */
interface ICanHandleRequests
{
	/**
	 * @param ModuleHTTPException $httpException The special HTTPException Module in case of underlying errors
	 * @param array               $request       The $_REQUEST content (including content from the PHP input stream)
	 *
	 * @return ResponseInterface responding to the request handling
	 *
	 * @throws InternalServerErrorException
	 *
	 * @deprecated 2026.08 Use {@see IRequestHandler::handleRequest()} instead
	 */
	public function run(ModuleHTTPException $httpException, array $request = []): ResponseInterface;
}
