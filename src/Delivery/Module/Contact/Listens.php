<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Contact;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Pager;
use Friendica\Delivery\Content\Widget\VCard;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Feature\Listen\Repository\Listen;
use Friendica\Domain\Contact\Contact as ModelContact;
use Friendica\Delivery\Module\Contact;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Shows the tracks a contact recently listened to
 */
class Listens extends BaseModule
{
	private const ITEMS_PER_PAGE = 50;

	private const MILLISECONDS_PER_MINUTE = 60000;
	private const MILLISECONDS_PER_SECOND = 1000;

	public function __construct(
		private Page $page,
		private readonly IHandleUserSessions $userSession,
		private readonly Listen $listens,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters,
		EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function content(array $request = []): string
	{
		if (!$this->userSession->getLocalUserId()) {
			return Login::form($this->server['REQUEST_URI']);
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
				'length' => isset($listen['length']) ? sprintf('%d:%02d', intdiv($listen['length'], self::MILLISECONDS_PER_MINUTE), intdiv($listen['length'] % self::MILLISECONDS_PER_MINUTE, self::MILLISECONDS_PER_SECOND)) : '',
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
