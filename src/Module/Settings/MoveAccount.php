<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Settings;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Page;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\User;
use Friendica\Module\BaseSettings;
use Friendica\Module\Response;
use Friendica\Navigation\SystemMessages;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\User\AccountMove\AccountMover;
use Friendica\User\AccountMove\Enum\MoveResult;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Move the followers of the account to an account on another server
 */
class MoveAccount extends BaseSettings
{
	private const TOKEN = 'settings_move';

	public function __construct(private readonly AccountMover $accountMover, private readonly SystemMessages $systemMessages, IHandleUserSessions $session, Page $page, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		self::checkFormSecurityTokenRedirectOnError('settings/move', self::TOKEN);

		if (!empty($request['cancel'])) {
			$this->accountMover->cancel($uid);
			$this->systemMessages->addInfo($this->t('The redirect has been removed.'));
			$this->baseUrl->redirect('settings/move');
		}

		try {
			User::getIdFromPasswordAuthentication($uid, trim((string) ($request['password'] ?? '')));
		} catch (\Exception $e) {
			$this->systemMessages->addNotice($e->getMessage());
			return;
		}

		$result = $this->accountMover->move($uid, (string) ($request['address'] ?? ''));
		if ($result === MoveResult::Started) {
			$this->systemMessages->addInfo($this->t('Your followers are being moved to your new account. This can take some time.'));
			$this->baseUrl->redirect('settings/move');
		}

		$this->systemMessages->addNotice(match ($result) {
			MoveResult::NotFound   => $this->t('The new account could not be found.'),
			MoveResult::NotAliased => $this->t('The new account has no alias for this account. Please create it there first, then try again.'),
		});
	}

	protected function content(array $request = []): string
	{
		parent::content();

		$uid   = $this->session->getLocalUserId();
		$owner = User::getOwnerDataById($uid);

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('settings/move.tpl'), [
			'$title'               => $this->t('Move to a new account'),
			'$form_security_token' => self::getFormSecurityToken(self::TOKEN),
			'$moved_to'            => User::getMovedTo($uid),
			'$moved_to_label'      => $this->t('This account has moved to:'),
			'$cancel_desc'         => $this->t('You can remove the redirect from your profile. Followers who already moved will not come back.'),
			'$cancel'              => $this->t('Remove redirect'),
			'$desc'                => $this->t('Move your followers to a new account on Mastodon or another compatible server. Your profile will then link to the new account.'),
			'$not_moved'           => $this->t('Your posts and the accounts you follow are not moved. Followers on Diaspora have to follow your new account themselves.'),
			'$alias_desc'          => $this->t('First create an alias for this account in the settings of your new account:'),
			'$alias'               => $owner['addr'],
			'$address'             => ['address', $this->t('Address of your new account'), (string) ($request['address'] ?? ''), $this->t('For example user@example.com'), $this->t('Required')],
			'$password'            => ['password', $this->t('Please enter your password for verification:'), '', '', $this->t('Required'), 'autocomplete="current-password"'],
			'$submit'              => $this->t('Move followers'),
		]);
	}
}
