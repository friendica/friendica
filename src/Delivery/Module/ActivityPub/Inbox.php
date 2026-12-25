<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\ActivityPub;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\System\System;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Base\Util\HTTPSignature;
use Friendica\Base\Util\Network;
use Friendica\Delivery\Protocol\ActivityPub\ClientToServer;
use Friendica\Delivery\Protocol\ActivityPub\Receiver;

/**
 * ActivityPub Inbox
 */
class Inbox extends BaseApi
{
	/**
	 * @internal
	 */
	protected function checkScope(): void {}

	protected function rawContent(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid  = self::getCurrentUserID();
		$page = $request['page'] ?? null;

		if (empty($page) && empty($request['max_id'])) {
			$page = 1;
		}

		if (!empty($this->parameters['nickname'])) {
			$owner = User::getOwnerDataByNick($this->parameters['nickname']);
			if (empty($owner)) {
				throw new \Friendica\Base\Network\HTTPException\NotFoundException();
			}
			if ($owner['uid'] != $uid) {
				throw new \Friendica\Base\Network\HTTPException\ForbiddenException();
			}
			$inbox = ClientToServer::getInbox($uid, $page, !empty($request['max_id']) ? (int) $request['max_id'] : null);
		} else {
			$inbox = ClientToServer::getPublicInbox($uid, $page, !empty($request['max_id']) ? (int) $request['max_id'] : null);
		}

		// Relaxed CORS header already authorized
		header('Access-Control-Allow-Origin: *');

		$this->earlyJsonExit($inbox, 'application/activity+json');
	}

	protected function post(array $request = [])
	{
		$postdata = Network::postdata();

		if (empty($postdata)) {
			throw new \Friendica\Base\Network\HTTPException\BadRequestException();
		}

		if (!HTTPSignature::isValidContentType($this->server['CONTENT_TYPE'] ?? '')) {
			$this->logger->notice('Unexpected content type', ['content-type' => $this->server['CONTENT_TYPE'] ?? '', 'agent' => $this->server['HTTP_USER_AGENT'] ?? '']);
			throw new \Friendica\Base\Network\HTTPException\UnsupportedMediaTypeException();
		}

		if (DI::config()->get('debug', 'ap_inbox_log')) {
			if (HTTPSignature::getSigner($postdata, $_SERVER)) {
				$filename = 'signed-activitypub';
			} else {
				$filename = 'failed-activitypub';
			}
			$tempfile = tempnam(System::getTempPath(), $filename);
			file_put_contents($tempfile, json_encode(['parameters' => $this->parameters, 'header' => $_SERVER, 'body' => $postdata], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
			$this->logger->notice('Incoming message stored', ['file' => $tempfile]);
		}

		if (!empty($this->parameters['nickname'])) {
			$user = DBA::selectFirst('user', ['uid'], ['nickname' => $this->parameters['nickname']]);
			if (!DBA::isResult($user)) {
				throw new \Friendica\Base\Network\HTTPException\NotFoundException();
			}
			$uid = $user['uid'];
		} else {
			$uid = 0;
		}

		Item::incrementInbound(Protocol::ACTIVITYPUB);
		Receiver::processInbox($postdata, $_SERVER, $uid);

		throw new \Friendica\Base\Network\HTTPException\AcceptedException();
	}
}
