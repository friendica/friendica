<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Contact;

use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Database\Database;
use Friendica\DI;
use Friendica\Domain\Contact as Model;
use Friendica\Delivery\Module\Contact;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Content\Widget\VCard;

/**
 * GUI for advanced contact details manipulation
 */
class Advanced extends BaseModule
{
	/** @var Database */
	protected $dba;
	/** @var Page */
	protected $page;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, Page $page, LoggerInterface $logger, Profiler $profiler, Response $response, Database $dba, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->dba  = $dba;
		$this->page = $page;

		if (!DI::userSession()->isAuthenticated()) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}
	}

	protected function post(array $request = [])
	{
		$cid = $this->parameters['id'];

		$contact = Model\Contact::selectFirst([], ['id' => $cid, 'uid' => DI::userSession()->getLocalUserId()]);
		if (empty($contact)) {
			throw new BadRequestException($this->t('Contact not found.'));
		}

		$name  = ($_POST['name'] ?? '') ?: $contact['name'];
		$nick  = $_POST['nick']  ?? '';
		$url   = $_POST['url']   ?? '';
		$poll  = $_POST['poll']  ?? '';
		$photo = $_POST['photo'] ?? '';
		$nurl  = Strings::normaliseLink($url);

		$r = $this->dba->update(
			'contact',
			[
				'name' => $name,
				'nick' => $nick,
				'url'  => $url,
				'nurl' => $nurl,
				'poll' => $poll,
			],
			['id' => $contact['id'], 'uid' => DI::userSession()->getLocalUserId()],
		);

		if ($photo) {
			$this->logger->notice('Updating photo.', ['photo' => $photo]);

			Model\Contact::updateAvatar($contact['id'], $photo, true);
		}

		if (!$r) {
			DI::sysmsg()->addNotice($this->t('Contact update failed.'));
		}
	}

	protected function content(array $request = []): string
	{
		$cid = $this->parameters['id'];

		$contact = Model\Contact::selectFirst([], ['id' => $cid, 'uid' => DI::userSession()->getLocalUserId()]);
		if (empty($contact)) {
			throw new BadRequestException($this->t('Contact not found.'));
		}

		$this->page['aside'] = VCard::getHTML($contact);

		$returnaddr = "contact/$cid";

		// This data is fetched automatically for most networks.
		// Editing does only makes sense for mail and feed contacts.
		if (!in_array($contact['network'], [Protocol::FEED, Protocol::MAIL])) {
			$readonly = 'readonly';
		} else {
			$readonly = '';
		}

		$tab_str = Contact::getTabsHTML($contact, Contact::TAB_ADVANCED);

		$tpl = Renderer::getMarkupTemplate('contact/advanced.tpl');
		return Renderer::replaceMacros($tpl, [
			'$tab_str'    => $tab_str,
			'$returnaddr' => $returnaddr,
			'$return'     => $this->t('Return to contact editor'),
			'$contact_id' => $contact['id'],
			'$lbl_submit' => $this->t('Submit'),

			'$name' => ['name', $this->t('Name'), $contact['name'], '', '', $readonly],
			'$nick' => ['nick', $this->t('Account username'), $contact['nick'], '', '', 'readonly'],
			'$url'  => ['url', $this->t('Account URL'), $contact['url'], '', '', 'readonly'],
			'poll'  => ['poll', $this->t('Poll/Feed URL'), $contact['poll'], '', '', ($contact['network'] == Protocol::FEED) ? '' : 'readonly'],
			'photo' => ['photo', $this->t('New photo from this URL'), '', '', '', $readonly],
		]);
	}
}
