<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Object\Api\Mastodon;

use Friendica\BaseDataTransferObject;

/**
 * Class Application
 *
 * @see https://docs.joinmastodon.org/entities/application
 */
class Application extends BaseDataTransferObject
{
	/** @var string */
	protected $client_id;
	/** @var string */
	protected $client_secret;
	/** @var string */
	protected $id;
	/** @var string */
	protected $name;
	/** @var string */
	protected $redirect_uri;
	/** @var string[] */
	protected $redirect_uris;
	/** @var string */
	protected $website;
	/** @var string */
	protected $vapid_key;

	/**
	 * Creates an application entry
	 *
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public function __construct(
		string $name,
		?string $client_id = null,
		?string $client_secret = null,
		?int $id = null,
		?string $redirect_uri = null,
		?string $website = null,
		?string $vapid_key = null,
	) {
		$this->client_id     = $client_id;
		$this->client_secret = $client_secret;
		$this->id            = (string) $id;
		$this->name          = $name;
		// Multiple URIs are stored separated by spaces, older entries could be separated by new lines as well
		$this->redirect_uris = $redirect_uri !== null ? preg_split('/\s+/', trim($redirect_uri), -1, PREG_SPLIT_NO_EMPTY) : null;
		$this->redirect_uri  = $redirect_uri !== null ? implode("\n", $this->redirect_uris) : null;
		$this->website       = $website;
		$this->vapid_key     = $vapid_key;
	}

	/**
	 * Returns the current entity as an array
	 *
	 * @return array
	 */
	public function toArray(): array
	{
		$application = parent::toArray();

		if (empty($application['id'])) {
			unset($application['client_id']);
			unset($application['client_secret']);
			unset($application['id']);
			unset($application['redirect_uri']);
			unset($application['redirect_uris']);
		}

		if (empty($application['vapid_key'])) {
			unset($application['vapid_key']);
		}

		return $application;
	}
}
