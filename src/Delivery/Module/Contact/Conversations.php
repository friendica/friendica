<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Contact;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Domain\Contact\LocalRelationship\Repository\LocalRelationship;
use Friendica\Delivery\Content\Conversation\StatusEditor;
use Friendica\Delivery\Content\Feed\FeedManager;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Widget\VCard;
use Friendica\Domain\PermissionSet\ACL;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Contact\Contact as ModelContact;
use Friendica\Delivery\Module\Contact;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 *  Manages and show Contacts and their content
 */
class Conversations extends BaseModule
{
	public function __construct(L10n $l10n, private readonly LocalRelationship $localRelationship, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, private Page $page, private readonly StatusEditor $statusEditor, private readonly IHandleUserSessions $userSession, private readonly GroupManager $groupManager, private readonly FeedManager $feedManager, $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		$uid = $this->userSession->getLocalUserId();
		if (!$uid) {
			return Login::form($_SERVER['REQUEST_URI']);
		}

		// Backward compatibility: Ensure to use the public contact when the user contact is provided
		// Remove by version 2022.03
		$pcid = ModelContact::getPublicContactId(intval($this->parameters['id']), $this->userSession->getLocalUserId());
		if (!$pcid) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		$contact = ModelContact::getAccountById($pcid);
		if (empty($contact)) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		// Don't display contacts that are about to be deleted
		if ($contact['deleted'] || $contact['network'] == Protocol::PHANTOM) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		$localRelationship = $this->localRelationship->getForUserContact($this->userSession->getLocalUserId(), $contact['id']);
		if ($localRelationship->rel === ModelContact::SELF) {
			$this->baseUrl->redirect('profile/' . $contact['nick']);
		}

		$raw = isset($request['mode']) && ($request['mode'] == 'raw');

		if (!$raw) {
			$this->statusEditor->registerAssets();

			$this->page['aside'] .= VCard::getHTML($contact, true);
		}

		Nav::setSelected('contacts');

		$output = '';

		if (!$contact['ap-posting-restricted'] && !$raw) {
			$ucid = 0;
			if ($contact['contact-type'] == ModelContact::TYPE_COMMUNITY) {
				if (ModelContact::isSharing($contact['id'], $uid, true)) {
					$ucid = ModelContact::getUserContactId($contact['id'], $uid);
				}
			}

			if ($ucid) {
				$options = [
					'group_cid'            => $ucid,
					'contact_account_type' => $contact['contact-type'],
				];
			} else {
				$options = [
					'lockstate'            => ACL::getLockstateForUserId($this->userSession->getLocalUserId()) ? 'lock' : 'unlock',
					'acl'                  => ACL::getFullSelectorHTML($this->page, $this->userSession->getLocalUserId(), true, []),
					'bang'                 => '',
					'content'              => ($contact['contact-type'] == ModelContact::TYPE_COMMUNITY ? '!' : '@') . ($contact['addr'] ?: $contact['url']),
					'contact_account_type' => $contact['contact-type'],
				];
			}
			$output = $this->statusEditor->renderEditor($options);
		}

		Contact::setPageTitle($contact);
		if (!$raw) {
			$output .= Contact::getTabsHTML($contact, Contact::TAB_CONVERSATIONS);
		}
		$output .= ModelContact::getThreadsFromId($contact['id'], $this->userSession->getLocalUserId(), 0, 0, $request);

		// Group posts aren't set to seen in the timelines, so we do it here
		if ($contact['contact-type'] == ModelContact::TYPE_COMMUNITY) {
			$this->groupManager->markSeen($this->userSession->getLocalUserId(), $contact['id']);
		} elseif ($contact['network'] === Protocol::FEED) {
			$this->feedManager->markSeen($this->userSession->getLocalUserId(), $contact['id']);
		}

		return $output;
	}
}
