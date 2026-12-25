<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon\Instance;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Server\GServer;
use Friendica\Delivery\Module\BaseApi;
use GuzzleHttp\Psr7\Uri;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

/**
 * Undocumented API endpoint that is implemented by both Mastodon and Pleroma
 */
class Peers extends BaseApi
{
	/**
	 * @throws InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$return = [];

		// We only select for Friendica and ActivityPub servers, since it is expected to only deliver AP compatible systems here.
		$instances = DBA::select('gserver', ['url'], ["`network` in (?, ?) AND NOT `blocked` AND NOT `failed` AND NOT `detection-method` IN (?, ?, ?, ?)",
			Protocol::DFRN, Protocol::ACTIVITYPUB,
			GServer::DETECT_MANUAL, GServer::DETECT_HEADER, GServer::DETECT_BODY, GServer::DETECT_HOST_META]);
		while ($instance = DBA::fetch($instances)) {
			$urldata = parse_url((string) $instance['url']);
			unset($urldata['scheme']);
			$return[] = ltrim((string) Uri::fromParts((array) $urldata), '/');
		}
		DBA::close($instances);

		$this->earlyJsonExit($return);
	}
}
