<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Base\L10n\L10n;
use Friendica\DI;
use Friendica\Feature\Channel\Factory\Channel as ChannelFactory;
use Friendica\Feature\Channel\Repository;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Domain\PermissionSet\Circle;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * @see https://docs.joinmastodon.org/methods/timelines/lists/
 */
class Lists extends BaseApi
{
	/** @var ChannelFactory */
	protected $channel;
	/** @var Repository\UserDefinedChannel */
	protected $userDefinedChannel;

	public function __construct(Repository\UserDefinedChannel $userDefinedChannel, ChannelFactory $channel, private readonly GroupManager $groupManager, \Friendica\Delivery\Api\Factory\Mastodon\Error $errorFactory, AppHelper $appHelper, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, array $server, array $parameters = [])
	{
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->channel            = $channel;
		$this->userDefinedChannel = $userDefinedChannel;
	}

	protected function delete(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		if (!Circle::exists($this->parameters['id'], $uid)) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		if (!Circle::remove($this->parameters['id'])) {
			$this->logAndJsonError(500, $this->errorFactory->InternalError());
		}

		$this->earlyJsonExit([]);
	}

	protected function post(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'title' => '',
		], $request);

		if (empty($request['title'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		Circle::create($uid, $request['title']);

		$id = Circle::getIdByName($uid, $request['title']);
		if (!$id) {
			$this->logAndJsonError(500, $this->errorFactory->InternalError());
		}

		$this->earlyJsonExit(DI::mstdnList()->createFromCircleId($id));
	}

	public function put(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'title'          => '', // The title of the list to be updated.
			'replies_policy' => '', // One of: "followed", "list", or "none".
		], $request);

		if (empty($request['title']) || empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		if (!Circle::exists((int) $this->parameters['id'], $uid)) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		Circle::update($this->parameters['id'], $request['title']);
	}

	/**
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	protected function get(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid        = self::getCurrentUserID();
		$enabled    = DI::pConfig()->get($uid, 'system', 'enabled_timelines', []);
		$bookmarked = DI::pConfig()->get($uid, 'system', 'network_timelines', []);

		if (empty($this->parameters['id'])) {
			$lists = [];

			foreach (Circle::getByUserId($uid) as $circle) {
				$lists[] = DI::mstdnList()->createFromCircleId($circle['id']);
			}

			foreach ($this->channel->getTimelines($uid) as $channel) {
				if (empty($enabled) || in_array($channel->code, $enabled) || in_array($channel->code, $bookmarked)) {
					$lists[] = DI::mstdnList()->createFromChannel($channel);
				}
			}

			foreach ($this->userDefinedChannel->selectByUid($uid) as $channel) {
				if (empty($enabled) || in_array($channel->code, $enabled) || in_array($channel->code, $bookmarked)) {
					$lists[] = DI::mstdnList()->createFromChannel($channel);
				}
			}

			foreach ($this->groupManager->getList($uid, true, true, true) as $group) {
				$lists[] = DI::mstdnList()->createFromGroup($group);
			}
		} else {
			$id = $this->parameters['id'];

			if (!Circle::exists($id, $uid)) {
				$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
			}
			$lists = DI::mstdnList()->createFromCircleId($id);
		}

		$this->earlyJsonExit($lists);
	}
}
