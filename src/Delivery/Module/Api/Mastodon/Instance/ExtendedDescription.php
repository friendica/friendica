<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon\Instance;

use DateTime;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Delivery\Api\Object\Mastodon;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

/**
 * @see https://docs.joinmastodon.org/methods/instance/#extended_description
 */
class ExtendedDescription extends BaseApi
{
	public function __construct(\Friendica\Delivery\Api\Factory\Mastodon\Error $errorFactory, AppHelper $appHelper, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, private readonly IManageConfigValues $config, array $server, array $parameters = [])
	{
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * @throws InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		$account = User::getSystemAccount();

		$this->earlyJsonExit(new Mastodon\ExtendedDescription(new DateTime($account['updated']), $this->config->get('config', 'info')));
	}
}
