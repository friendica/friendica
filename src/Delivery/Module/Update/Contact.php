<?php

/* Copyright (C) 2010-2026, the Friendica project
 * SPDX-FileCopyrightText: 2010-2026 the Friendica project
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * See update_profile.php for documentation
 */

namespace Friendica\Delivery\Module\Update;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Content\Conversation\StatusEditor;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\User\Session\UserSession;
use Friendica\Base\System\System;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact as ModelContact;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Contact as ContactModule;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Asynchronous update module for the contact page
 *
 * @package Friendica\Delivery\Module\Update
 */
final class Contact extends ContactModule
{
	/**
	 * Contact update module constructor.
	 *
	 * @param StatusEditor $statusEditor
	 * @param L10n $l10n
	 * @param BaseURL $baseUrl
	 * @param Arguments $args
	 * @param LoggerInterface $logger
	 * @param Profiler $profiler
	 * @param Response $response
	 * @param array $server
	 * @param array $parameters
	 * @param UserSession $userSession
	 */
	public function __construct(private readonly StatusEditor $statusEditor, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters, private readonly UserSession $userSession)
	{
		parent::__construct($statusEditor, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * Return the HTML update for a contact thread.
	 *
	 * @param array $request Request parameters; expects 'item' for a single thread or 'first_created' for new threads
	 * @return void Sends HTML update and exits
	 * @throws ForbiddenException If no local user is logged in
	 * @throws NotFoundException If the contact or item cannot be found
	 */
	protected function rawContent(array $request = [])
	{
		if (!$this->userSession->getLocalUserId()) {
			throw new ForbiddenException();
		}

		$pcid = ModelContact::getPublicContactId(intval($this->parameters['id']), $this->userSession->getLocalUserId());
		if (!$pcid) {
			throw new NotFoundException();
		}

		// Without an item the page looks for new threads
		if (empty($request['item'])) {
			System::htmlUpdateExit(ModelContact::getThreadsFromId($pcid, $this->userSession->getLocalUserId(), 1, 0, $request));
		}

		$item = Post::selectFirst(['parent-uri-id'], ['id' => $request['item']]);
		if (!DBA::isResult($item)) {
			throw new NotFoundException();
		}

		System::htmlUpdateExit(ModelContact::getThreadsFromId($pcid, $this->userSession->getLocalUserId(), 1, $item['parent-uri-id'] ?? 0, $request));
	}
}
