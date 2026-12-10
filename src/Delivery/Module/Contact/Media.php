<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Contact;

use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\DI;
use Friendica\Domain\Contact as Model;
use Friendica\Domain\Contact\Contact as ModelContact;
use Friendica\Domain\User\Profile as ProfileModel;
use Friendica\Delivery\Module\BaseProfile;
use Friendica\Delivery\Module\Contact;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Content\Widget\VCard;

/**
 * GUI for media posts of a contact
 */
class Media extends BaseModule
{
	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, private readonly AppHelper $appHelper, LoggerInterface $logger, Profiler $profiler, Response $response, private readonly IHandleUserSessions $userSession, $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		$raw = isset($request['mode']) && ($request['mode'] == 'raw');

		$cid = $this->parameters['id'];

		$contact = Model\Contact::selectFirst([], ['id' => $cid]);
		if (empty($contact)) {
			throw new BadRequestException(DI::l10n()->t('Contact not found.'));
		}

		if (Model\Contact::isSelf($contact['id'], $this->userSession->getLocalUserId())) {
			$profile = ProfileModel::load($this->appHelper, $contact['nick']);
			$o       = $raw ? '' : BaseProfile::getTabsHTML('media', true, $profile['nickname'], $profile['hide-friends']);
		} else {
			DI::page()['aside'] = VCard::getHTML($contact);
			Contact::setPageTitle($contact);
			$o = $raw ? '' : Contact::getTabsHTML($contact, Contact::TAB_MEDIA);
		}

		$o .= ModelContact::getPostsFromUrl($contact['url'], $this->userSession->getLocalUserId(), true, $request);

		return $o;
	}
}
