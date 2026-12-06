<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Contact;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Page;
use Friendica\BaseModule;
use Friendica\Content\Nav;
use Friendica\Content\Pager;
use Friendica\Content\Widget\VCard;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Listen\Repository\Listen;
use Friendica\Model\Contact as ModelContact;
use Friendica\Module\Contact;
use Friendica\Module\Response;
use Friendica\Module\Security\Login;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Shows the tracks a contact recently listened to
 */
class Listens extends BaseModule
{
	private const ITEMS_PER_PAGE = 50;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, private Page $page, private readonly IHandleUserSessions $userSession, private readonly Listen $listens, $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		if (!$this->userSession->getLocalUserId()) {
			return Login::form($_SERVER['REQUEST_URI']);
		}

		$pcid = ModelContact::getPublicContactId(intval($this->parameters['id']), $this->userSession->getLocalUserId());
		if (!$pcid) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		$contact = ModelContact::getAccountById($pcid);
		if (empty($contact) || $contact['deleted'] || $contact['network'] == Protocol::PHANTOM) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		$this->page['aside'] .= VCard::getHTML($contact, true);
		Nav::setSelected('contacts');
		Contact::setPageTitle($contact);

		$pager  = new Pager($this->l10n, $this->args->getQueryString(), self::ITEMS_PER_PAGE);
		$tracks = [];
		foreach ($this->listens->getRecent($contact['id'], $pager->getStart(), $pager->getItemsPerPage()) as $listen) {
			$tracks[] = [
				'artist' => $listen['artist'],
				'title'  => $listen['title'],
				'album'  => $listen['album'] ?? '',
				'length' => isset($listen['length']) ? sprintf('%d:%02d', intdiv($listen['length'], 60000), intdiv($listen['length'] % 60000, 1000)) : '',
				'ago'    => $this->l10n->relativeDateTime($listen['created']),
				'date'   => $this->l10n->fullDateTime($listen['created']),
				'utc'    => DateTimeFormat::utc($listen['created']),
			];
		}

		return Contact::getTabsHTML($contact, Contact::TAB_LISTENS) . Renderer::replaceMacros(Renderer::getMarkupTemplate('contact/listens.tpl'), [
			'$title'     => $this->t('Recently played tracks'),
			'$artist'    => $this->t('Artist'),
			'$track'     => $this->t('Title'),
			'$album'     => $this->t('Album'),
			'$length'    => $this->t('Length'),
			'$played'    => $this->t('Played'),
			'$tracks'    => $tracks,
			'$no_tracks' => $this->t('No played tracks known.'),
			'$paginate'  => $pager->renderMinimal(count($tracks)),
		]);
	}
}
