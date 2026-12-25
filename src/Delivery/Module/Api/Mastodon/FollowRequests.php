<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Feature\Relationship\ContactIntroduction;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

/**
 * @see https://docs.joinmastodon.org/methods/accounts/follow_requests
 */
class FollowRequests extends BaseApi
{
	/**
	 * @throws BadRequestException
	 * @throws InternalServerErrorException
	 * @throws NotFoundException
	 * @throws UnauthorizedException
	 * @throws \ImagickException
	 *
	 * @see https://docs.joinmastodon.org/methods/accounts/follow_requests#accept-follow
	 * @see https://docs.joinmastodon.org/methods/accounts/follow_requests#reject-follow
	 */
	protected function post(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_FOLLOW);
		$uid = self::getCurrentUserID();

		$ucid = Contact::getUserContactId($this->parameters['id'], $uid);
		if (!$ucid) {
			throw new NotFoundException('Contact not found');
		}

		$introduction = DI::intro()->selectForContact($ucid);

		$contactId = $introduction->cid;

		switch ($this->parameters['action']) {
			case 'authorize':
				ContactIntroduction::confirm($introduction);
				$relationship = DI::mstdnRelationship()->createFromContactId($contactId, $uid);

				DI::intro()->delete($introduction);
				break;
			case 'ignore':
				$introduction->ignore();
				$relationship = DI::mstdnRelationship()->createFromContactId($contactId, $uid);

				DI::intro()->save($introduction);
				break;
			case 'reject':
				ContactIntroduction::discard($introduction);
				$relationship = DI::mstdnRelationship()->createFromContactId($contactId, $uid);

				DI::intro()->delete($introduction);
				break;
			default:
				throw new BadRequestException('Unexpected action parameter, expecting "authorize", "ignore" or "reject"');
		}

		$this->earlyJsonExit($relationship);
	}

	/**
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 * @see https://docs.joinmastodon.org/methods/accounts/follow_requests/
	 */
	protected function rawContent(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'min_id' => 0,
			'max_id' => 0,
			'limit'  => 40, // Maximum number of results to return. Defaults to 40. Paginate using the HTTP Link header.
		], $request);

		$introductions = DI::intro()->selectForUser($uid, $request['min_id'], $request['max_id'], $request['limit']);

		$return = [];

		foreach ($introductions as $key => $introduction) {
			try {
				self::setBoundaries($introduction->id);
				// Suggestions are shown with the introductions, but they aren't follow requests
				if ($introduction->sid) {
					continue;
				}
				$return[] = DI::mstdnAccount()->createFromContactId($introduction->cid, $introduction->uid);
			} catch (
				InternalServerErrorException|NotFoundException|\ImagickException
			) {
				DI::intro()->delete($introduction);
				unset($introductions[$key]);
			}
		}

		$this->setPaginationLinkHeader();
		$this->earlyJsonExit($return);
	}
}
