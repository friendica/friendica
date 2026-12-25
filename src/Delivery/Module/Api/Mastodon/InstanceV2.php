<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Exception;
use Friendica\App;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Domain\Contact\Header;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\System\System;
use Friendica\Base\Database\Database;
use Friendica\DI;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Delivery\Module\Register;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2 as InstanceEntity;
use Friendica\Base\Util\Images;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Accounts;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Configuration;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Contact;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\FriendicaExtensions;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\MediaAttachmentsConfig;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Polls;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Registrations;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\StatusesConfig;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Thumbnail;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Usage;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\UserStats;

/**
 * @see https://docs.joinmastodon.org/methods/instance/
 */
class InstanceV2 extends BaseApi
{
	/** @var Header */
	private $contactHeader;

	public function __construct(
		\Friendica\Delivery\Api\Factory\Mastodon\Error $errorFactory,
		AppHelper $appHelper,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		ApiResponse $response,
		private readonly Database $database,
		private readonly IManageConfigValues $config,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
		$this->contactHeader = new Header($this->config);
	}

	/**
	 * @param array $request
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \Friendica\Base\Network\HTTPException\NotFoundException
	 * @throws \ImagickException
	 * @throws Exception
	 */
	protected function rawContent(array $request = []): never
	{
		$domain               = $this->baseUrl->getHost();
		$title                = $this->config->get('config', 'sitename');
		$version              = '2.8.0 (compatible; Friendica ' . App::version() . ')';
		$source_url           = 'https://git.friendi.ca/friendica/friendica';
		$description          = $this->config->get('config', 'info');
		$usage                = $this->buildUsageInfo();
		$thumbnail            = new Thumbnail($this->baseUrl . $this->contactHeader->getMastodonBannerPath());
		$languages            = [$this->config->get('system', 'language')];
		$configuration        = $this->buildConfigurationInfo();
		$registration         = $this->buildRegistrationsInfo();
		$contact              = $this->buildContactInfo();
		$friendica_extensions = $this->buildFriendicaExtensionInfo();
		$rules                = System::getRules();
		$this->earlyJsonExit(new InstanceEntity(
			$domain,
			$title,
			$version,
			$source_url,
			$description,
			$usage,
			$thumbnail,
			$languages,
			$configuration,
			$registration,
			$contact,
			$friendica_extensions,
			$rules,
		));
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
			new MediaAttachmentsConfig($this->supportedMimeTypes(), $image_size_limit, $image_matrix_limit, $media_size_limit),
			new Polls(
				(int) $this->config->get('poll', 'max_options'),
				(int) $this->config->get('poll', 'max_characters_per_option'),
				(int) $this->config->get('poll', 'min_expiration'),
				(int) $this->config->get('poll', 'max_expiration'),
			),
			new Accounts(),
		);
	}

	private function supportedMimeTypes(): array
	{
		$mimetypes = ['audio/aac', 'audio/flac', 'audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/wav',
			'audio/webm', 'video/mp4', 'video/ogg', 'video/webm'];
		return array_merge(Images::supportedMimeTypes(), $mimetypes);
	}

	private function buildContactInfo(): Contact
	{
		$email         = $this->config->get('config', 'sender_email') ?? '';
		$administrator = User::getFirstAdmin();
		$account       = null;

		if ($administrator) {
			$adminContact = $this->database->selectFirst(
				'contact',
				['uri-id'],
				['nick' => $administrator['nickname'], 'self' => true],
			);
			$account = DI::mstdnAccount()->createFromUriId($adminContact['uri-id']);
		}

		return new Contact($email, $account);
	}

	private function buildFriendicaExtensionInfo(): FriendicaExtensions
	{
		return new FriendicaExtensions(
			App::version(),
			App::CODENAME,
			$this->config->get('system', 'build'),
		);
	}

	private function buildRegistrationsInfo(): Registrations
	{
		$register_policy   = Register::getPolicy();
		$enabled           = $register_policy !== Register::CLOSED;
		$approval_required = $register_policy === Register::APPROVE;

		return new Registrations($enabled, $approval_required);
	}

	private function buildUsageInfo(): Usage
	{
		if (!empty($this->config->get('system', 'nodeinfo'))) {
			$active_monthly = intval(DI::keyValue()->get('nodeinfo_active_users_monthly'));
		} else {
			$active_monthly = 0;
		}

		return new Usage(new UserStats($active_monthly));
	}
}
