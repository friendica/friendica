<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Module\BaseApi;
use Friendica\Util\Network;

/**
 * Apps class to register new OAuth clients
 * @see https://docs.joinmastodon.org/methods/apps/#create
 */
class Apps extends BaseApi
{
	/**
	 * @internal
	 */
	protected function checkScope(): void {}

	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function post(array $request = [])
	{
		if (!empty($request['redirect_uris']) && is_array($request['redirect_uris'])) {
			$request['redirect_uris'] = $this->joinRedirectUris($request['redirect_uris']);
		}

		$request = $this->getRequest([
			'client_name'   => '',
			'redirect_uris' => '',
			'scopes'        => 'read',
			'website'       => '',
		], $request);

		// Workaround for AndStatus, see issue https://github.com/andstatus/andstatus/issues/538
		$postdata = Network::postdata();
		if (!empty($postdata)) {
			$postrequest = json_decode($postdata, true);
			if (!empty($postrequest) && is_array($postrequest)) {
				$request = array_merge($request, $postrequest);
			}

			if (!empty($request['redirect_uris']) && is_array($request['redirect_uris'])) {
				$request['redirect_uris'] = $this->joinRedirectUris($request['redirect_uris']);
			}
		}

		if (empty($request['client_name']) || empty($request['redirect_uris'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity($this->t('Missing parameters')));
		}

		$fields = ['name' => $request['client_name'], 'redirect_uri' => $request['redirect_uris']];

		if (!empty($request['scopes'])) {
			$fields['scopes'] = $request['scopes'];
		}

		if (!empty($request['website'])) {
			$fields['website'] = $request['website'];
		}

		$application = DBA::selectFirst('application', ['id'], $fields);
		if (!empty($application['id'])) {
			$this->logger->debug('Found existing application', ['request' => $request, 'id' => $application['id']]);
			$this->earlyJsonExit(DI::mstdnApplication()->createFromApplicationId($application['id'])->toArray());
		}

		$fields['read']          = (stripos((string) $request['scopes'], self::SCOPE_READ) !== false);
		$fields['write']         = (stripos((string) $request['scopes'], self::SCOPE_WRITE) !== false);
		$fields['follow']        = (stripos((string) $request['scopes'], self::SCOPE_FOLLOW) !== false);
		$fields['push']          = (stripos((string) $request['scopes'], self::SCOPE_PUSH) !== false);
		$fields['client_id']     = bin2hex(random_bytes(32));
		$fields['client_secret'] = bin2hex(random_bytes(32));

		if (!DBA::insert('application', $fields)) {
			$this->logAndJsonError(500, $this->errorFactory->InternalError());
		}

		$this->logger->debug('Create new application', ['request' => $request, 'id' => DBA::lastInsertId()]);
		$this->earlyJsonExit(DI::mstdnApplication()->createFromApplicationId(DBA::lastInsertId())->toArray());
	}

	/**
	 * Joins the list of redirect URIs for storage. Empty entries and entries that aren't strings are dropped.
	 *
	 * @param array $redirect_uris
	 * @return string URIs separated by spaces
	 */
	private function joinRedirectUris(array $redirect_uris): string
	{
		return implode(' ', array_filter(array_map(trim(...), array_filter($redirect_uris, is_string(...)))));
	}
}
