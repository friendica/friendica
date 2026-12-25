<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\System\System;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Api\Factory\Mastodon\Account as AccountFactory;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Delivery\Api\Object\Mastodon\Instance as InstanceEntity;
use Friendica\Base\Util\Images;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Accounts;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Configuration;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\MediaAttachmentsConfig;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Polls;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\StatusesConfig;

/**
 * @see https://docs.joinmastodon.org/methods/instance/
 */
class Instance extends BaseApi
{
	public function __construct(private readonly AccountFactory $accountFactory, \Friendica\Delivery\Api\Factory\Mastodon\Error $errorFactory, AppHelper $appHelper, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, private readonly Database $database, private readonly IManageConfigValues $config, array $server, array $parameters = [])
	{
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * @param array $request
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \Friendica\Base\Network\HTTPException\NotFoundException
	 * @throws \ImagickException
	 */
	protected function rawContent(array $request = [])
	{
		$administrator = User::getFirstAdmin(['nickname']);
		if ($administrator) {
			$adminContact    = $this->database->selectFirst('contact', ['uri-id'], ['nick' => $administrator['nickname'], 'self' => true]);
			$contact_account = $this->accountFactory->createFromUriId($adminContact['uri-id']);
		}

		$this->earlyJsonExit(new InstanceEntity($this->config, $this->baseUrl, $this->database, $this->buildConfigurationInfo(), $contact_account ?? null, System::getRules()));
	}

	private function buildConfigurationInfo(): Configuration
	{
		$statuses_config = new StatusesConfig((int) $this->config->get(
			'config',
			'api_import_size',
			$this->config->get('config', 'max_import_size'),
		), 99, 23);

		$image_size_limit = Strings::getBytesFromShorthand($this->config->get('system', 'maximagesize') ?? 0);
		$max_image_length = $this->config->get('system', 'max_image_length');
		if ($max_image_length > 0) {
			$image_matrix_limit = $max_image_length ** 2;
		} else {
			$image_matrix_limit = 33177600; // 5760^2
		}

		$media_size_limit = Strings::getBytesFromShorthand($this->config->get('system', 'maxfilesize') ?? 0);
		if (empty($media_size_limit)) {
			$media_size_limit = Strings::getBytesFromShorthand(ini_get('upload_max_filesize'));
		}

		return new Configuration(
			$statuses_config,
			new MediaAttachmentsConfig(Images::supportedMimeTypes(), $image_size_limit, $image_matrix_limit, $media_size_limit),
			new Polls(
				(int) $this->config->get('poll', 'max_options'),
				(int) $this->config->get('poll', 'max_characters_per_option'),
				(int) $this->config->get('poll', 'min_expiration'),
				(int) $this->config->get('poll', 'max_expiration'),
			),
			new Accounts(),
		);
	}
}
