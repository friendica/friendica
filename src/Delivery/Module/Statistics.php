<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\App;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Addon\AddonHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\KeyValueStorage\Capability\IManageKeyValuePairs;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

class Statistics extends BaseModule
{
	/** @var IManageConfigValues */
	protected $config;
	/** @var IManageKeyValuePairs */
	protected $keyValue;

	public function __construct(
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		IManageConfigValues $config,
		IManageKeyValuePairs $keyValue,
		private readonly AddonHelper $addonHelper,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->config   = $config;
		$this->keyValue = $keyValue;

		if (!$this->config->get("system", "nodeinfo")) {
			throw new NotFoundException();
		}
	}

	protected function rawContent(array $request = []): never
	{
		$registration_open = Register::getPolicy() !== Register::CLOSED
			&& !$this->config->get('config', 'invitation_only');

		/// @todo mark the "service" addons and load them dynamically here
		$services = [
			'atprotocol'  => $this->addonHelper->isAddonEnabled('bluesky'),
			'dreamwidth'  => $this->addonHelper->isAddonEnabled('dreamwidth'),
			'gnusocial'   => $this->addonHelper->isAddonEnabled('gnusocial'),
			'libertree'   => $this->addonHelper->isAddonEnabled('libertree'),
			'livejournal' => $this->addonHelper->isAddonEnabled('livejournal'),
			'pnut'        => $this->addonHelper->isAddonEnabled('pnut'),
			'pumpio'      => $this->addonHelper->isAddonEnabled('pumpio'),
			'twitter'     => $this->addonHelper->isAddonEnabled('twitter'),
			'tumblr'      => $this->addonHelper->isAddonEnabled('tumblr'),
			'wordpress'   => $this->addonHelper->isAddonEnabled('wordpress'),
		];

		$statistics = array_merge([
			'name'                  => $this->config->get('config', 'sitename'),
			'network'               => App::PLATFORM,
			'version'               => App::version() . '-' . DB_UPDATE_VERSION,
			'registrations_open'    => $registration_open,
			'total_users'           => $this->keyValue->get('nodeinfo_total_users'),
			'active_users_halfyear' => $this->keyValue->get('nodeinfo_active_users_halfyear'),
			'active_users_monthly'  => $this->keyValue->get('nodeinfo_active_users_monthly'),
			'local_posts'           => $this->keyValue->get('nodeinfo_local_posts'),
			'services'              => $services,
		], $services);

		$this->logger->debug("statistics.", ['statistics' => $statistics]);
		$this->earlyJsonExit($statistics);
	}
}
