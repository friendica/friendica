<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Contact;

use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Nav;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact as Model;
use Friendica\Domain\User\Profile as ProfileModel;
use Friendica\Delivery\Module\BaseProfile;
use Friendica\Delivery\Module\Contact;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Content\Widget\VCard;

/**
 * Base class for the pages that display a filtered list of the posts of a contact
 */
abstract class BasePosts extends BaseModule
{
	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, private readonly AppHelper $appHelper, LoggerInterface $logger, Profiler $profiler, Response $response, private Page $page, private readonly IHandleUserSessions $userSession, $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * @return int The tab of the contact page (Contact::TAB_*) that is marked as active
	 */
	abstract protected function getTab(): int;

	/**
	 * @return string The tab of the profile page that is marked as active
	 */
	abstract protected function getProfileTab(): string;

	/**
	 * @param array $contact Public contact
	 * @param int   $uid     ID of the local user
	 * @param array $request Request variables
	 * @return string Posts in HTML
	 */
	abstract protected function getPosts(array $contact, int $uid, array $request): string;

	protected function content(array $request = []): string
	{
		$raw = isset($request['mode']) && ($request['mode'] == 'raw');

		$uid = $this->userSession->getLocalUserId();
		if (!$uid) {
			return Login::form($_SERVER['REQUEST_URI']);
		}

		// Backward compatibility: Ensure to use the public contact when the user contact is provided
		// Remove by version 2022.03
		$pcid = Model\Contact::getPublicContactId(intval($this->parameters['id']), $uid);
		if (!$pcid) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		$contact = Model\Contact::getById($pcid);
		if (!DBA::isResult($contact)) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		// Don't display contacts that are about to be deleted
		if ($contact['deleted'] || $contact['network'] == Protocol::PHANTOM) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		if (Model\Contact::isSelf($contact['id'], $uid)) {
			$profile = ProfileModel::load($this->appHelper, $contact['nick']);
			Nav::setSelected('home');
			$o = $raw ? '' : BaseProfile::getTabsHTML($this->getProfileTab(), true, $profile['nickname'], $profile['hide-friends']);
		} else {
			$this->page['aside'] .= VCard::getHTML($contact);
			Nav::setSelected('contacts');
			Contact::setPageTitle($contact);
			$o = $raw ? '' : Contact::getTabsHTML($contact, $this->getTab());
		}

		return $o . $this->getPosts($contact, $uid, $request);
	}
}
