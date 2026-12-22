<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\User\AccountMove;

use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Worker;
use Friendica\Core\Worker\Enum\NotifierCommand;
use Friendica\Model\APContact;
use Friendica\Model\Profile;
use Friendica\Model\User;
use Friendica\User\AccountMove\Enum\MoveResult;
use Friendica\Util\HTTPSignature;
use Friendica\Util\JsonLD;
use Friendica\Util\Network;
use Psr\Log\LoggerInterface;

/**
 * Moves the ActivityPub followers of a local account to an account on another server.
 */
class AccountMover
{
	public function __construct(
		private readonly IManagePersonalConfigValues $pConfig,
		private readonly LoggerInterface $logger,
	) {}

	/**
	 * Redirect the account to the new address and tell the followers about it.
	 *
	 * @param string $address Handle (user@example.com) or profile URL of the new account
	 */
	public function move(int $uid, string $address): MoveResult
	{
		$target = $this->fetchActor($address, $uid);
		if ($target === []) {
			return MoveResult::NotFound;
		}

		$owner   = User::getOwnerDataById($uid);
		$aliases = JsonLD::fetchElementArray($target, 'as:alsoKnownAs', '@id') ?? [];
		if (!$owner || !in_array($owner['url'], $aliases, true)) {
			$this->logger->info('The new account has no alias for the old one', ['uid' => $uid, 'target' => $target['@id'], 'aliases' => $aliases]);
			return MoveResult::NotAliased;
		}

		$this->pConfig->set($uid, 'system', User::PCONFIG_MOVED_TO, $target['@id']);
		Worker::add(Worker::PRIORITY_HIGH, 'Notifier', NotifierCommand::Move->value, $uid);
		$this->logger->notice('Account is moved', ['uid' => $uid, 'target' => $target['@id']]);

		return MoveResult::Started;
	}

	/**
	 * Remove the redirect. Followers that already moved don't come back.
	 */
	public function cancel(int $uid): void
	{
		$this->pConfig->delete($uid, 'system', User::PCONFIG_MOVED_TO);
		Profile::publishUpdate($uid);
	}

	/**
	 * Fetches the actor from its server, since a stored one doesn't contain the aliases.
	 *
	 * @return array<string, mixed> Compacted actor, empty if it can't be fetched
	 */
	private function fetchActor(string $address, int $uid): array
	{
		$address = ltrim(trim($address), '@');
		if (!Network::isValidHttpUrl($address) && !filter_var($address, FILTER_VALIDATE_EMAIL)) {
			return [];
		}

		$url = APContact::getByURL($address)['url'] ?? '';
		if ($url === '') {
			return [];
		}

		$data  = HTTPSignature::fetch($url, $uid);
		$actor = $data === [] ? [] : JsonLD::compact($data);

		return ($actor['@id'] ?? '') === $url ? $actor : [];
	}
}
