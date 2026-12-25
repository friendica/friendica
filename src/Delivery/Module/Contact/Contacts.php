<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Contact;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Pager;
use Friendica\Delivery\Content\Widget;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\App\BaseURL;
use Friendica\Domain\Contact\Contact;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Delivery\Http\Page;
use Friendica\Domain\Contact\Relation;
use Friendica\Delivery\Content\Widget\VCard;

class Contacts extends BaseModule
{
	public function __construct(private Page $page, private readonly IHandleUserSessions $userSession, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		if (!$this->userSession->getLocalUserId()) {
			throw new ForbiddenException();
		}

		$cid           = $this->parameters['id'];
		$type          = $this->parameters['type'] ?? 'all';
		$accounttype   = $request['accounttype']   ?? '';
		$accounttypeid = User::getAccountTypeByString($accounttype);

		if (!$cid) {
			throw new BadRequestException($this->t('Invalid contact.'));
		}

		$contact = Contact::getById($cid, []);
		if (empty($contact)) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		if (Contact::isSelf($contact['id'], $this->userSession->getLocalUserId())) {
			$this->baseUrl->redirect('profile/' . $contact['nick'] . '/contacts');
		}

		$localContactId = Contact::getPublicIdByUserId($this->userSession->getLocalUserId());

		$this->page['aside'] = VCard::getHTML($contact);

		$condition = [
			'blocked' => false,
			'self'    => false,
			'hidden'  => false,
			'failed'  => false,
		];

		if (isset($accounttypeid)) {
			$condition['contact-type'] = $accounttypeid;
		}

		$noresult_label = $this->t('No known contacts.');

		switch ($type) {
			case 'followers':
				$total = Relation::countFollowers($cid, $condition);
				break;
			case 'following':
				$total = Relation::countFollows($cid, $condition);
				break;
			case 'mutuals':
				$total = Relation::countMutuals($cid, $condition);
				break;
			case 'common':
				$total          = Relation::countCommon($localContactId, $cid, $condition);
				$noresult_label = $this->t('No common contacts.');
				break;
			default:
				$total = Relation::countAll($cid, $condition);
		}

		$pager = new Pager($this->l10n, $this->args->getQueryString(), 30);
		$desc  = '';

		switch ($type) {
			case 'followers':
				$friends = Relation::listFollowers($cid, $condition, $pager->getItemsPerPage(), $pager->getStart());
				$title   = $this->tt('Follower (%s)', 'Followers (%s)', $total);
				break;
			case 'following':
				$friends = Relation::listFollows($cid, $condition, $pager->getItemsPerPage(), $pager->getStart());
				$title   = $this->tt('Following (%s)', 'Following (%s)', $total);
				break;
			case 'mutuals':
				$friends = Relation::listMutuals($cid, $condition, $pager->getItemsPerPage(), $pager->getStart());
				$title   = $this->tt('Friend (%s)', 'Friends (%s)', $total);
				$desc    = $this->t(
					'These contacts both follow and are followed by <strong>%s</strong>.',
					htmlentities((string) $contact['name'], ENT_COMPAT, 'UTF-8'),
				);
				break;
			case 'common':
				$friends = Relation::listCommon($localContactId, $cid, $condition, $pager->getItemsPerPage(), $pager->getStart());
				$title   = $this->tt('Common contact (%s)', 'Common contacts (%s)', $total);
				$desc    = $this->t(
					'Both <strong>%s</strong> and yourself have publicly interacted with these contacts (follow, comment or likes on public posts).',
					htmlentities((string) $contact['name'], ENT_COMPAT, 'UTF-8'),
				);
				break;
			default:
				$friends = Relation::listAll($cid, $condition, $pager->getItemsPerPage(), $pager->getStart());
				$title   = $this->tt('Contact (%s)', 'Contacts (%s)', $total);
		}

		Module\Contact::setPageTitle($contact);

		$o = Module\Contact::getTabsHTML($contact, Module\Contact::TAB_CONTACTS);

		$tabs = $this->getContactFilterTabs('contact/' . $cid, $type, true);

		// Contact list is obtained from the visited contact, but the contact display is visitor dependent
		$contacts = array_map(
			function ($contact) {
				$contact = Contact::selectFirst(
					[],
					['uri-id' => $contact['uri-id'], 'uid' => [0, $this->userSession->getLocalUserId()]],
					['order' => ['uid' => 'DESC']],
				);
				return Module\Contact::getContactTemplateVars($contact);
			},
			$friends,
		);

		$tpl = Renderer::getMarkupTemplate('profile/contacts.tpl');
		$o .= Renderer::replaceMacros($tpl, [
			'$title' => $title,
			'$desc'  => $desc,
			'$tabs'  => $tabs,

			'$noresult_label' => $noresult_label,

			'$contacts' => $contacts,
			'$paginate' => $pager->renderFull($total),
		]);

		$this->page['aside'] .= Widget::accountTypes($_SERVER['REQUEST_URI'], $accounttype);

		return $o;
	}
}
