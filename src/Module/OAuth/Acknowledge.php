<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\OAuth;

use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Module\BaseApi;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Security\OAuth;

/**
 * Acknowledgement of OAuth requests
 */
class Acknowledge extends BaseApi
{
	/**
	 * @internal
	 */
	protected function checkScope(): void {}

	protected function post(array $request = [])
	{
		BaseModule::checkFormSecurityTokenForbiddenOnError('oauth_acknowledge');

		// The form is sent to the address of the page, so the consent is bound to the request that had been displayed
		$query = $this->getAuthorizeQuery($request);
		DI::session()->set('oauth_acknowledge', $query);

		$this->appHelper->redirect('oauth/authorize?' . $query);
	}

	protected function content(array $request = []): string
	{
		// The application name is taken from the database, so that a crafted link can't display a misleading name
		parse_str($this->getAuthorizeQuery($request), $authorize);
		$redirect_uri = $authorize['redirect_uri'] ?? '';
		$application  = OAuth::getApplication($authorize['client_id'] ?? '', '', $redirect_uri);
		if (empty($application)) {
			throw new NotFoundException(DI::l10n()->t('Invalid data or unknown client'));
		}

		if ($redirect_uri === 'urn:ietf:wg:oauth:2.0:oob') {
			$redirect = DI::l10n()->t('The authorization code will be displayed to you, so that you can copy it into the application.');
		} else {
			$redirect = DI::l10n()->t('After the authorization you will be redirected to: %s', $redirect_uri);
		}

		$o = Renderer::replaceMacros(Renderer::getMarkupTemplate('oauth_authorize.tpl'), [
			'$form_security_token' => BaseModule::getFormSecurityToken('oauth_acknowledge'),
			'$title'               => DI::l10n()->t('Authorize application connection'),
			'$app'                 => ['name' => $application['name']],
			'$authorize'           => DI::l10n()->t('Do you want to authorize this application to access your posts and contacts, and/or create new posts for you?'),
			'$redirect'            => $redirect,
			'$yes'                 => DI::l10n()->t('Yes'),
			'$no'                  => DI::l10n()->t('No'),
		]);

		return $o;
	}

	/**
	 * Returns the query of the authorize request that is displayed on this page
	 */
	private function getAuthorizeQuery(array $request): string
	{
		$return_authorize = $request['return_authorize'] ?? '';
		parse_str(is_string($return_authorize) ? $return_authorize : '', $authorize);

		return OAuth::getAuthorizeQuery($authorize);
	}
}
