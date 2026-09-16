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
			DI::appHelper()->redirect(DI::session()->get('return_path') . '&oauth_denied=1');
		}

		DI::session()->set('oauth_acknowledge', true);
		DI::appHelper()->redirect(DI::session()->get('return_path'));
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

		$o = Renderer::replaceMacros(Renderer::getMarkupTemplate('oauth_authorize.tpl'), [
			'$form_security_token' => BaseModule::getFormSecurityToken('oauth_acknowledge'),
			'$title'               => DI::l10n()->t('Authorize application connection'),
			'$app'                 => ['name' => $application['name']],
			'$authorize'           => DI::l10n()->t('Do you want to authorize this application to access your posts and contacts, and/or create new posts for you?'),
			'$yes'                 => DI::l10n()->t('Yes'),
			'$no'                  => DI::l10n()->t('No'),
		]);

		return $o;
	}
}
