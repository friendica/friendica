<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon\Accounts;

use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Media\Photo;
use Friendica\Domain\User\Profile;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\BaseApi;

/**
 * @see https://docs.joinmastodon.org/methods/accounts/
 */
class UpdateCredentials extends BaseApi
{
	protected function patch(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		$owner = User::getOwnerDataById($uid);

		$request = $this->getRequest([
			'bot'               => ($owner['contact-type'] == Contact::TYPE_NEWS),
			'discoverable'      => $owner['net-publish'],
			'display_name'      => $owner['name'],
			'fields_attributes' => [],
			'locked'            => $owner['manually-approve'],
			'note'              => $owner['about'],
			'avatar'            => [],
			'header'            => [],
		], $request);

		$user    = [];
		$profile = [];

		if ($request['bot']) {
			$user['account-type'] = Contact::TYPE_NEWS;
			$user['page-flags']   = User::PAGE_FLAGS_SOAPBOX;
		} elseif ($owner['contact-type'] == Contact::TYPE_NEWS) {
			$user['account-type'] = Contact::TYPE_PERSON;
		} else {
			$user['account-type'] = $owner['contact-type'];
		}

		$profile['net-publish'] = $request['discoverable'];

		if (!empty($request['display_name'])) {
			$user['username'] = $request['display_name'];
		}

		if ($user['account-type'] == Contact::TYPE_COMMUNITY) {
			// @todo Support for PAGE_FLAGS_COMM_MAN
			$user['page-flags'] = $request['locked'] ? User::PAGE_FLAGS_PRVGROUP : User::PAGE_FLAGS_COMMUNITY;
		} elseif ($user['account-type'] == Contact::TYPE_PERSON) {
			if ($request['locked']) {
				$user['page-flags'] = User::PAGE_FLAGS_NORMAL;
			} elseif ($owner['page-flags'] == User::PAGE_FLAGS_NORMAL) {
				$user['page-flags'] = User::PAGE_FLAGS_SOAPBOX;
			}
		}

		if (!empty($request['note'])) {
			$profile['about'] = $request['note'];
		}

		$this->logger->debug('Patch data', ['data' => $request, 'files' => $_FILES]);

		$this->logger->info('Update profile and user', ['uid' => $uid, 'user' => $user, 'profile' => $profile]);

		if (!empty($request['avatar'])) {
			Photo::uploadAvatar($uid, $request['avatar']);
		}

		if (!empty($request['header'])) {
			Photo::uploadBanner($uid, $request['header']);
		}

		User::update($user, $uid);
		Profile::update($profile, $uid);

		$ucid = Contact::getUserContactId($owner['id'], $uid);
		if (!$ucid) {
			DI::mstdnError()->InternalError();
		}

		$account = DI::mstdnAccount()->createFromContactId($ucid, $uid);
		$this->earlyJsonExit($account->toArray());
	}
}
