<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Object\Mastodon;

use Friendica\App;
use Friendica\Base\App\BaseURL;
use Friendica\Base\BaseDataTransferObject;
use Friendica\Domain\Contact\Header;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Module\Register;
use Friendica\Delivery\Api\Object\Mastodon\InstanceV2\Configuration;

/**
 * Class Instance
 *
 * @see https://docs.joinmastodon.org/entities/V1_Instance/
 */
class Instance extends BaseDataTransferObject
{
	protected string $uri;
	protected string $title;
	protected string $short_description;
	protected string $description;
	protected string $email;
	protected string $version;
	protected array $urls;
	protected Stats $stats;
	/** This is meant as a server banner, default Mastodon "thumbnail" is 1600×620px */
	protected ?string $thumbnail = null;
	protected array $languages;
	protected int $max_toot_chars;
	protected bool $registrations;
	protected bool $approval_required;
	protected bool $invites_enabled;
	/** Pleroma extension, clients use it to detect the support of emoji reactions */
	protected array $pleroma;
	/** Fedibird extension, used by clients of Fedibird and kmyblue */
	protected array $fedibird_capabilities;

	public function __construct(IManageConfigValues $config, BaseURL $baseUrl, Database $database, protected Configuration $configuration, protected ?Account $contact_account, protected array $rules)
	{
		$register_policy = Register::getPolicy();

		$this->uri               = $baseUrl->getHost();
		$this->title             = $config->get('config', 'sitename')                  ?? '';
		$this->short_description = $this->description = $config->get('config', 'info') ?? '';
		$this->email             = $config->get('config', 'sender_email')              ?? '';
		$this->version           = '2.8.0 (compatible; Friendica ' . App::version() . ')';
		$this->urls              = ['streaming_api' => '']; // Not supported
		$this->stats             = new Stats($config, $database);
		$this->thumbnail         = $baseUrl . (new Header($config))->getMastodonBannerPath();
		$this->languages         = [$config->get('system', 'language')];
		$this->max_toot_chars    = (int) $config->get('config', 'api_import_size', $config->get('config', 'max_import_size'));
		$this->registrations     = ($register_policy !== Register::CLOSED);
		$this->approval_required = ($register_policy === Register::APPROVE);
		$this->invites_enabled   = false;

		// Signal the support of emoji reactions
		$this->pleroma               = ['metadata' => ['features' => ['pleroma_emoji_reactions']]];
		$this->fedibird_capabilities = ['emoji_reaction'];
	}
}
