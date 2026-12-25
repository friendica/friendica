<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Profile;

use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Feature\Search\Directory as Search;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Domain\Contact\Probe;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Delivery\Content\Widget\VCard;

/**
 * Remotely follow the account on this system by the provided account
 */
class RemoteFollow extends BaseModule
{
	/** @var Page */
	protected $page;

	/** @var array */
	protected $owner;

	public function __construct(private readonly IHandleUserSessions $userSession, private readonly SystemMessages $systemMessages, L10n $l10n, BaseURL $baseUrl, Arguments $args, Page $page, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
		$this->page = $page;

		$this->owner = User::getOwnerDataByNick($this->parameters['nickname']);
		if (!$this->owner) {
			throw new NotFoundException($this->t('User not found.'));
		}
	}

	protected function post(array $request = [])
	{
		if (!empty($request['cancel']) || empty($request['dfrn_url'])) {
			$this->baseUrl->redirect('profile/' . $this->parameters['nickname']);
		}

		if (empty($this->owner)) {
			$this->systemMessages->addNotice($this->t('Profile unavailable.'));
			return;
		}

		$url = Probe::cleanURI($request['dfrn_url']);
		if (!strlen($url)) {
			$this->systemMessages->addNotice($this->t('Invalid locator'));
			return;
		}

		// Detect the network, make sure the provided URL is valid
		$data = Contact::getByURL($url);
		if (!$data) {
			$this->systemMessages->addNotice($this->t("The provided profile link doesn't seem to be valid"));
			return;
		}

		if (empty($data['subscribe'])) {
			$this->systemMessages->addNotice($this->t("Remote subscription can't be done for your network. Please subscribe directly on your system."));
			return;
		}

		$this->logger->notice('Remote request', ['url' => $url, 'follow' => $this->owner['url'], 'remote' => $data['subscribe']]);

		// Substitute our user's feed URL into $data['subscribe']
		// Send the subscriber home to subscribe
		// Diaspora needs the uri in the format user@domain.tld
		if ($data['network'] == Protocol::DIASPORA) {
			$uri = urlencode((string) $this->owner['addr']);
		} else {
			$uri = urlencode((string) $this->owner['url']);
		}

		$follow_link = str_replace('{uri}', $uri, $data['subscribe']);
		System::externalRedirect($follow_link);
	}

	protected function content(array $request = []): string
	{
		$this->page['aside'] = VCard::getHTML($this->owner, false, true);

		$target_addr = $this->owner['addr'];
		$target_url  = $this->owner['url'];

		$tpl = Renderer::getMarkupTemplate('auto_request.tpl');
		return Renderer::replaceMacros($tpl, [
			'$header'       => $this->t('Friend/Connection Request'),
			'$page_desc'    => $this->t('Enter your Webfinger address (user@domain.tld) or profile URL here. If this isn\'t supported by your system, you have to subscribe to <strong>%s</strong> or <strong>%s</strong> directly on your system.', $target_addr, $target_url),
			'$invite_desc'  => $this->t('If you are not yet a member of the free social web, <a href="%s">follow this link to find a public Friendica node and join us today</a>.', Search::getGlobalDirectory() . '/servers'),
			'$your_address' => $this->t('Your Webfinger address or profile URL:'),
			'$pls_answer'   => $this->t('Please answer the following:'),
			'$submit'       => $this->t('Submit Request'),
			'$cancel'       => $this->t('Cancel'),

			'$action' => 'profile/' . $this->parameters['nickname'] . '/remote_follow',
			'$name'   => $this->owner['name'],
			'$myaddr' => $this->userSession->getMyUrl(),
		]);
	}
}
