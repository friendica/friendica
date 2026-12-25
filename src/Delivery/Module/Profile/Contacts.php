<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Profile;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Pager;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Module;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Domain\Contact\Contact;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Domain\User\Profile;

class Contacts extends Module\BaseProfile
{
	public function __construct(private readonly Database $database, private readonly AppHelper $appHelper, private readonly IHandleUserSessions $userSession, private readonly IManageConfigValues $config, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		if ($this->config->get('system', 'block_public') && !$this->userSession->isAuthenticated()) {
			throw new NotFoundException($this->t('User not found.'));
		}

		$nickname = $this->parameters['nickname'];
		$type     = $this->parameters['type'] ?? 'all';

		$profile = Profile::load($this->appHelper, $nickname);
		if (empty($profile)) {
			throw new NotFoundException($this->t('User not found.'));
		}

		$is_owner = $profile['uid'] == $this->userSession->getLocalUserId();

		if ($profile['hide-friends'] && !$is_owner) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		Nav::setSelected('home');

		$o = self::getTabsHTML('contacts', $is_owner, $profile['nickname'], $profile['hide-friends']);

		$tabs = $this->getContactFilterTabs('profile/' . $nickname, $type, $this->userSession->isAuthenticated() && $profile['uid'] != $this->userSession->getLocalUserId());

		$condition = [
			'uid'     => $profile['uid'],
			'blocked' => false,
			'pending' => false,
			'hidden'  => false,
			'archive' => false,
			'failed'  => false,
			'self'    => false,
			'network' => [Protocol::ACTIVITYPUB, Protocol::DFRN, Protocol::DIASPORA],
		];

		switch ($type) {
			case 'followers':
				$condition['rel'] = [Contact::FOLLOWER, Contact::FRIEND];
				break;
			case 'following':
				$condition['rel'] = [Contact::SHARING, Contact::FRIEND];
				break;
			case 'mutuals':
				$condition['rel'] = Contact::FRIEND;
				break;
		}

		$total = $this->database->count('contact', $condition);

		$pager = new Pager($this->l10n, $this->args->getQueryString(), 30);

		$params = ['order' => ['name' => false], 'limit' => [$pager->getStart(), $pager->getItemsPerPage()]];

		// Contact list is obtained from the visited profile user, but the contact display is visitor dependent
		$contacts = array_map(
			function ($contact) {
				$contact = Contact::selectFirst(
					[],
					['uri-id' => $contact['uri-id'], 'uid' => [0, $this->userSession->getLocalUserId()]],
					['order' => ['uid' => 'DESC']],
				);
				return $contact ? Module\Contact::getContactTemplateVars($contact) : null;
			},
			Contact::selectToArray(['uri-id'], $condition, $params),
		);

		// Remove nonexistent contacts
		$contacts = array_filter($contacts);

		$desc = '';
		switch ($type) {
			case 'followers':
				$title = $this->tt('Follower (%s)', 'Followers (%s)', $total);
				break;
			case 'following':
				$title = $this->tt('Following (%s)', 'Following (%s)', $total);
				break;
			case 'mutuals':
				$title = $this->tt('Friend (%s)', 'Friends (%s)', $total);
				$desc  = $this->t(
					'These contacts both follow and are followed by <strong>%s</strong>.',
					htmlentities((string) $profile['name'], ENT_COMPAT, 'UTF-8'),
				);
				break;
			case 'all':
			default:
				$title = $this->tt('Contact (%s)', 'Contacts (%s)', $total);
				break;
		}

		$tpl = Renderer::getMarkupTemplate('profile/contacts.tpl');
		$o .= Renderer::replaceMacros($tpl, [
			'$title' => $title,
			'$desc'  => $desc,
			'$tabs'  => $tabs,

			'$noresult_label' => $this->t('No contacts.'),

			'$contacts' => $contacts,
			'$paginate' => $pager->renderFull($total),
		]);

		return $o;
	}
}
