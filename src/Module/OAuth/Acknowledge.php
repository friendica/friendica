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

		if (($request['action'] ?? '') === 'deny') {
			$this->appHelper->redirect(DI::session()->get('return_path') . '&oauth_denied=1');
		}

		// The consent is bound to the application it was given for
		$return_path = (string) DI::session()->get('return_path');
		parse_str((string) parse_url($return_path, PHP_URL_QUERY), $authorize);
		if (!empty($authorize['client_id']) && is_string($authorize['client_id'])) {
			DI::session()->set('oauth_acknowledge', $authorize['client_id']);
		}

		$this->appHelper->redirect($return_path);
	}

	protected function content(array $request = []): string
	{
		// The application name is taken from the database, so that a crafted link can't display a misleading name
		parse_str($request['return_authorize'] ?? '', $authorize);
		$parameter   = fn (string $name): string => is_string($authorize[$name] ?? null) ? $authorize[$name] : '';
		$application = OAuth::getApplication($parameter('client_id'), $parameter('client_secret'), $parameter('redirect_uri'));
		if (empty($application)) {
			throw new NotFoundException(DI::l10n()->t('Invalid data or unknown client'));
		}

		DI::session()->set('return_path', 'oauth/authorize?' . $request['return_authorize']);

		$descriptions = [
			BaseApi::SCOPE_PROFILE => DI::l10n()->t('Read your profile information'),
			BaseApi::SCOPE_READ    => DI::l10n()->t('Read your posts, contacts, notifications and settings'),
			BaseApi::SCOPE_WRITE   => DI::l10n()->t('Create posts and change your contacts, settings and other data'),
			BaseApi::SCOPE_FOLLOW  => DI::l10n()->t('Follow, unfollow, block and mute contacts'),
			BaseApi::SCOPE_PUSH    => DI::l10n()->t('Receive push notifications'),
		];

		// The scope defaults to "read", like in the authorize module
		$scope_list = $parameter('scope') ?: BaseApi::SCOPE_READ;
		$flags      = [BaseApi::SCOPE_PROFILE => OAuth::hasProfileScope($scope_list)] + OAuth::getScopeFlags($scope_list);

		$scopes = [];
		foreach ($flags as $scope => $requested) {
			if ($requested) {
				$scopes[] = $descriptions[$scope];
			}
		}

		if ($parameter('redirect_uri') === 'urn:ietf:wg:oauth:2.0:oob') {
			$redirect = DI::l10n()->t('The authorization code will be displayed to you, so that you can copy it into the application.');
		} else {
			$redirect = DI::l10n()->t('After the authorization you will be redirected to: %s', $parameter('redirect_uri'));
		}

		$o = Renderer::replaceMacros(Renderer::getMarkupTemplate('oauth_authorize.tpl'), [
			'$form_security_token' => BaseModule::getFormSecurityToken('oauth_acknowledge'),
			'$title'               => DI::l10n()->t('Authorize application connection'),
			'$app'                 => ['name' => $application['name']],
			'$authorize'           => DI::l10n()->t('Do you want to authorize this application? It requests the following permissions:'),
			'$scopes'              => $scopes,
			'$redirect'            => $redirect,
			'$yes'                 => DI::l10n()->t('Yes'),
			'$no'                  => DI::l10n()->t('No'),
		]);

		return $o;
	}
}
