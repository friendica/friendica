<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\DFRN;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Conversation;
use Friendica\Domain\Post\Item;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Protocol\DFRN;
use Friendica\Delivery\Protocol\Diaspora;
use Friendica\Base\Util\Network;
use Friendica\Base\Util\XML;
use Friendica\Base\Network\HTTPException\BadRequestException;

/**
 * DFRN Notify
 */
class Notify extends BaseModule
{
	protected function post(array $request = [])
	{
		$postdata = Network::postdata();

		if (empty($postdata)) {
			throw new BadRequestException();
		}

		Item::incrementInbound(Protocol::DFRN);

		$data = json_decode($postdata);
		if (is_object($data) && !empty($this->parameters['nickname'])) {
			$user = User::getByNickname($this->parameters['nickname']);
			if (empty($user)) {
				throw new \Friendica\Base\Network\HTTPException\InternalServerErrorException();
			}
			$this->dispatchPrivate($user, $postdata);
		} else {
			$this->dispatchPublic($postdata);
		}
	}

	private function dispatchPublic(string $postdata): bool
	{
		$msg = Diaspora::decodeRaw($postdata, '', true);
		if (!is_array($msg)) {
			$this->logger->warning('Diaspora::decodeRaw() has failed for some reason.', ['post-data' => $postdata]);
			return false;
		}

		// Fetch the corresponding public contact
		$contact_id = Contact::getIdForURL($msg['author']);
		if (empty($contact_id)) {
			$this->logger->notice('Contact not found', ['address' => $msg['author']]);
			$this->xmlExit(3, 'Contact ' . $msg['author'] . ' not found');
		}

		// Fetch the importer (Mixture of sender and receiver)
		$importer = DFRN::getImporter($contact_id);
		if (empty($importer)) {
			$this->logger->notice('Importer contact not found', ['address' => $msg['author']]);
			$this->xmlExit(3, 'Contact ' . $msg['author'] . ' not found');
		}

		$this->logger->debug('Importing post with the public envelope.', ['transmitter' => $msg['author']]);

		// Now we should be able to import it
		$ret = DFRN::import($msg['message'], $importer, Conversation::PARCEL_DIASPORA_DFRN, Conversation::RELAY);
		$this->xmlExit($ret, 'Done');

		return true;
	}

	private function dispatchPrivate(array $user, string $postdata)
	{
		$msg = Diaspora::decodeRaw($postdata, $user['prvkey'] ?? '');
		if (!is_array($msg)) {
			$this->xmlExit(4, 'Unable to parse message');
		}

		// Fetch the contact
		$contact = Contact::getByURLForUser($msg['author'], $user['uid'], null, ['id', 'blocked', 'pending']);
		if (empty($contact['id'])) {
			$this->logger->notice('Contact not found', ['address' => $msg['author']]);
			$this->xmlExit(3, 'Contact ' . $msg['author'] . ' not found');
		}

		if ($contact['pending'] || $contact['blocked']) {
			$this->logger->notice('Contact is blocked or pending', ['address' => $msg['author'], 'contact' => $contact]);
			$this->xmlExit(3, 'Contact ' . $msg['author'] . ' not found');
		}

		// Fetch the importer (Mixture of sender and receiver)
		$importer = DFRN::getImporter($contact['id'], $user['uid']);
		if (empty($importer)) {
			$this->logger->notice('Importer contact not found for user', ['uid' => $user['uid'], 'cid' => $contact['id'], 'address' => $msg['author']]);
			$this->xmlExit(3, 'Contact ' . $msg['author'] . ' not found');
		}

		$this->logger->debug('Importing post with the private envelope.', ['transmitter' => $msg['author'], 'receiver' => $user['nickname']]);

		// Now we should be able to import it
		$ret = DFRN::import($msg['message'], $importer, Conversation::PARCEL_DIASPORA_DFRN, Conversation::PUSH);
		$this->xmlExit($ret, 'Done');
	}


	/**
	 * Generic XML return
	 * Outputs a basic dfrn XML status structure to STDOUT, with a <status> variable
	 * of $st and an optional text <message> of $message and terminates the current process.
	 *
	 * @param mixed $status
	 * @param string $message
	 * @throws \Exception
	 */
	private function xmlExit($status, string $message = '')
	{
		$result = ['status' => $status];

		if ($message != '') {
			$result['message'] = $message;
		}

		if ($status) {
			$this->logger->notice('xml_status returning non_zero: ' . $status . " message=" . $message);
		}

		$this->earlyHttpExit(XML::fromArray(['result' => $result]), Response::TYPE_XML);
	}
}
