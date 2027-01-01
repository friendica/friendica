<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Worker;

use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Core\Protocol;
use Friendica\Core\System;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Circle;
use Friendica\Model\Contact;
use Friendica\Model\Conversation;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\User;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Protocol\Activity;
use Friendica\Protocol\Email;
use Friendica\Protocol\Feed;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Network;
use Friendica\Util\Strings;

class OnePoll
{
	/**
	 * @param int    $contact_id
	 * @param string $command "force" to probe the contact before it is polled, "all" to import all entries of a feed
	 */
	public static function execute(int $contact_id = 0, string $command = '')
	{
		DI::logger()->notice('Start polling/probing contact', ['id' => $contact_id, 'command' => $command]);

		$force = ($command == 'force');

		if (empty($contact_id)) {
			DI::logger()->notice('no contact provided');
			return;
		}

		$contact = DBA::selectFirst('contact', [], ['id' => $contact_id]);
		if (!DBA::isResult($contact)) {
			DI::logger()->warning('Contact not found', ['id' => $contact_id]);
			return;
		}

		// We never probe mail contacts since their probing demands a mail from the contact in the inbox.
		// We don't probe feed accounts by default since they are polled in a higher frequency, but forced probes are okay.
		if ($force && ($contact['network'] == Protocol::FEED)) {
			$success = Contact::updateFromProbe($contact_id);
		} else {
			$success = true;
		}

		$importer_uid = $contact['uid'];

		$updated = DateTimeFormat::utcNow();

		$contact = DBA::selectFirst('contact', [], ['id' => $contact_id]);

		if ($success && ($importer_uid != 0) && in_array($contact['rel'], [Contact::SHARING, Contact::FRIEND])
			&& in_array($contact['network'], [Protocol::FEED, Protocol::MAIL])) {
			$importer = User::getOwnerDataById($importer_uid);
			if (empty($importer)) {
				DI::logger()->warning('No self contact for user', ['uid' => $importer_uid]);

				// set the last-update so we don't keep polling
				Contact::update(['last-update' => $updated], ['id' => $contact['id']]);
				return;
			}

			DI::logger()->info('Start polling/subscribing', ['protocol' => $contact['network'], 'id' => $contact['id']]);
			if ($contact['network'] === Protocol::FEED) {
				$success = self::pollFeed($contact, $importer, $command === 'all');
			} elseif ($contact['network'] === Protocol::MAIL) {
				$success = self::pollMail($contact, $importer_uid, $updated);
			} else {
				$success = self::subscribeToHub($contact['url'], $importer, $contact, $contact['blocked'] ? 'unsubscribe' : 'subscribe');
			}
			if (!$success) {
				DI::logger()->notice('Probing had been successful, polling/subscribing failed', ['protocol' => $contact['network'], 'id' => $contact['id'], 'url' => $contact['url']]);
			}
		}

		if ($success) {
			self::updateContact($contact, ['failed' => false, 'last-update' => $updated, 'success_update' => $updated]);
			Contact::unmarkForArchival($contact);
		} else {
			self::updateContact($contact, ['failed' => true, 'last-update' => $updated, 'failure_update' => $updated]);
			Contact::markForArchival($contact);
		}

		DI::logger()->notice('End');
		return;
	}

	/**
	 * Updates a personal contact entry and the public contact entry
	 *
	 * @param array $contact The personal contact entry
	 * @param array $fields  The fields that are updated
	 *
	 * @return void
	 * @throws \Exception
	 */
	private static function updateContact(array $contact, array $fields)
	{
		if (in_array($contact['network'], [Protocol::FEED, Protocol::MAIL])) {
			// Update the user's contact
			Contact::update($fields, ['id' => $contact['id']]);

			// Update the public contact
			Contact::update($fields, ['uid' => 0, 'nurl' => $contact['nurl']]);

			// Update the rest of the contacts that aren't polled
			Contact::update($fields, ['rel' => Contact::FOLLOWER, 'nurl' => $contact['nurl']]);
		} else {
			// Update all contacts
			Contact::update($fields, ['nurl' => $contact['nurl']]);
		}
	}

	/**
	 * Poll Feed contacts
	 *
	 * @param  array $contact The personal contact entry
	 * @param  array $importer
	 * @param  bool  $allEntries Import all entries of the feed
	 *
	 * @return bool   Success
	 * @throws \Exception
	 */
	private static function pollFeed(array $contact, array $importer, bool $allEntries): bool
	{
		// Are we allowed to import from this person?
		if ($contact['rel'] == Contact::FOLLOWER || $contact['blocked']) {
			DI::logger()->notice('Contact is blocked or only a follower');
			return false;
		}

		// All entries would be published as posts of the user
		if ($allEntries && ((int) $contact['remote_self'] === LocalRelationship::MIRROR_OWN_POST)) {
			DI::logger()->notice('Contact is mirrored, only the latest entries are imported', ['id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
			$allEntries = false;
		}

		if (!Network::isValidHttpUrl($contact['poll'])) {
			DI::logger()->warning('Poll address is not valid', ['id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url'], 'poll' => $contact['poll']]);
			return false;
		}

		$cookiejar = tempnam(System::getTempPath(), 'cookiejar-onepoll-');
		Item::incrementInbound(Protocol::FEED);
		try {
			$curlResult = DI::httpClient()->get($contact['poll'], HttpClientAccept::FEED_XML, [HttpClientOptions::COOKIEJAR => $cookiejar, HttpClientOptions::REQUEST => HttpClientRequest::FEEDFETCHER]);
		} catch (\Throwable $th) {
			DI::logger()->notice('Got exception', ['code' => $th->getCode(), 'message' => $th->getMessage()]);
			return false;
		} finally {
			if ($cookiejar !== false && file_exists($cookiejar)) {
				unlink($cookiejar);
			}
		}
		DI::logger()->debug('Polled feed', ['url' => $contact['poll'], 'http-code' => $curlResult->getReturnCode(), 'redirect-url' => $curlResult->getRedirectUrl()]);

		if ($curlResult->isTimeout()) {
			DI::logger()->notice('Polling timed out', ['id' => $contact['id'], 'url' => $contact['poll']]);
			return false;
		}

		if ($curlResult->isGone()) {
			DI::logger()->notice('URL is permanently gone', ['id' => $contact['id'], 'url' => $contact['poll']]);
			Contact::remove($contact['id']);
			return false;
		}

		if ($curlResult->redirectIsPermanent()) {
			DI::logger()->notice('Poll address permanently changed', [
				'id'  => $contact['id'],
				'uid' => $contact['uid'],
				'old' => $contact['poll'],
				'new' => $curlResult->getRedirectUrl(),
			]);
			$success = Contact::updatePollUrl($contact['id'], $curlResult->getRedirectUrl());
		}

		$xml = $curlResult->getBodyString();
		if (empty($xml)) {
			DI::logger()->notice('Empty content', ['id' => $contact['id'], 'url' => $contact['poll']]);
			return false;
		}

		if (!str_contains($curlResult->getContentType(), 'xml')) {
			DI::logger()->notice('Unexpected content type.', ['id' => $contact['id'], 'url' => $contact['poll'], 'content-type' => $curlResult->getContentType()]);
			return false;
		}

		if (!strstr($xml, '<')) {
			DI::logger()->notice('response did not contain XML.', ['id' => $contact['id'], 'url' => $contact['poll']]);
			return false;
		}

		DI::logger()->notice('Consume feed of contact', ['id' => $contact['id'], 'url' => $contact['poll'], 'Content-Type' => $curlResult->getHeader('Content-Type')]);

		return !empty($allEntries ? Feed::importAll($xml, $importer, $contact) : Feed::import($xml, $importer, $contact));
	}

	/**
	 * Poll Mail contacts
	 *
	 * @param  array   $contact      The personal contact entry
	 * @param  integer $importer_uid The UID of the importer
	 * @param  string  $updated      The updated date
	 *
	 * @return bool Success
	 * @throws \Exception
	 */
	private static function pollMail(array $contact, int $importer_uid, string $updated): bool
	{
		DI::logger()->info('Fetching mails', ['addr' => $contact['addr']]);

		$mail_disabled = ((function_exists('imap_open') && !DI::config()->get('system', 'imap_disabled')) ? 0 : 1);
		if ($mail_disabled) {
			DI::logger()->notice('Mail is disabled');
			return false;
		}

		DI::logger()->info('Mail is enabled');

		$mbox = false;
		$user = DBA::selectFirst('user', ['prvkey'], ['uid' => $importer_uid]);

		$condition = ["`server` != ? AND `user` != ? AND `port` != ? AND `uid` = ?", '', '', 0, $importer_uid];
		$mailconf  = DBA::selectFirst('mailacct', [], $condition);
		if (DBA::isResult($user) && DBA::isResult($mailconf)) {
			$mailbox  = Email::constructMailboxName($mailconf);
			$password = '';
			openssl_private_decrypt(hex2bin((string) $mailconf['pass']), $password, $user['prvkey']);
			$mbox = Email::connect($mailbox, $mailconf['user'], $password);
			unset($password);
			DI::logger()->notice('Connect', ['user' => $mailconf['user']]);

			if ($mbox === false) {
				DI::logger()->notice('Connection error', ['user' => $mailconf['user'], 'error' => imap_errors()]);
				return false;
			}

			$fields = ['last_check' => $updated];
			DBA::update('mailacct', $fields, ['id' => $mailconf['id']]);
			DI::logger()->notice('Connected', ['user' => $mailconf['user']]);
		}

		if ($mbox === false) {
			return false;
		}

		$msgs = Email::poll($mbox, $contact['addr']);

		if (count($msgs)) {
			DI::logger()->info('Parsing mails', ['count' => count($msgs), 'addr' => $contact['addr'], 'user' => $mailconf['user']]);

			$metas = Email::messageMeta($mbox, implode(',', $msgs));

			if (count($metas) != count($msgs)) {
				DI::logger()->info("for " . $mailconf['user'] . " there are " . count($msgs) . " messages but received " . count($metas) . " metas");
			} else {
				$msgs = array_combine($msgs, $metas);

				foreach ($msgs as $msg_uid => $meta) {
					if (empty($meta->message_id)) {
						continue;
					}

					DI::logger()->info('Parsing mail', ['message-uid' => $msg_uid]);

					$datarray = [
						'uid'         => $importer_uid,
						'contact-id'  => $contact['id'],
						'verb'        => Activity::POST,
						'object-type' => Activity\ObjectType::NOTE,
						'network'     => Protocol::MAIL,
						'protocol'    => Conversation::PARCEL_IMAP,
						'direction'   => Conversation::PULL,
					];
					$datarray['thr-parent'] = $datarray['uri'] = Email::msgid2iri(trim((string) $meta->message_id, '<>'));

					// $meta = Email::messageMeta($mbox, $msg_uid);

					// Have we seen it before?
					$fields    = ['deleted', 'id'];
					$condition = ['uid' => $importer_uid, 'uri' => $datarray['uri']];
					$item      = Post::selectFirst($fields, $condition);
					if (DBA::isResult($item)) {
						DI::logger()->info('Mail: Seen before ' . $msg_uid . ' for ' . $mailconf['user'] . ' UID: ' . $importer_uid . ' URI: ' . $datarray['uri']);

						// Only delete when mails aren't automatically moved or deleted
						if (($mailconf['action'] != 1) && ($mailconf['action'] != 3)) {
							if ($meta->deleted && ! $item['deleted']) {
								$fields = ['deleted' => true, 'changed' => $updated];
								Item::update($fields, ['id' => $item['id']]);
							}
						}

						switch ($mailconf['action']) {
							case 0:
								DI::logger()->info('Mail: Seen before ' . $msg_uid . ' for ' . $mailconf['user'] . '. Doing nothing.');
								break;

							case 1:
								DI::logger()->notice('Mail: Deleting ' . $msg_uid . ' for ' . $mailconf['user']);
								imap_delete($mbox, $msg_uid, FT_UID);
								break;

							case 2:
								DI::logger()->notice('Mail: Mark as seen ' . $msg_uid . ' for ' . $mailconf['user']);
								imap_setflag_full($mbox, $msg_uid, "\\Seen", ST_UID);
								break;

							case 3:
								DI::logger()->notice('Mail: Moving ' . $msg_uid . ' to ' . $mailconf['movetofolder'] . ' for ' . $mailconf['user']);
								imap_setflag_full($mbox, $msg_uid, "\\Seen", ST_UID);
								if ($mailconf['movetofolder'] != '') {
									imap_mail_move($mbox, $msg_uid, $mailconf['movetofolder'], FT_UID);
								}
								break;
						}
						continue;
					}

					// look for a 'references' or an 'in-reply-to' header and try to match with a parent item we have locally.
					$raw_refs = (property_exists($meta, 'references') ? str_replace("\t", '', $meta->references) : '');
					if (!trim($raw_refs)) {
						$raw_refs = (property_exists($meta, 'in_reply_to') ? str_replace("\t", '', $meta->in_reply_to) : '');
					}
					$raw_refs = trim($raw_refs);  // Don't allow a blank reference in $refs_arr

					if ($raw_refs) {
						$refs_arr = explode(' ', $raw_refs);

						for ($x = 0; $x < count($refs_arr); $x++) {
							$refs_arr[$x] = Email::msgid2iri(str_replace(['<', '>', ' '], ['', '', ''], $refs_arr[$x]));
						}

						$condition = ['uri' => $refs_arr, 'uid' => $importer_uid];
						$parent    = Post::selectFirst(['uri'], $condition);
						if (DBA::isResult($parent)) {
							$datarray['thr-parent'] = $parent['uri'];
						}
					}

					// Decoding the header
					$subject           = imap_mime_header_decode($meta->subject ?? '');
					$datarray['title'] = "";
					foreach ($subject as $subpart) {
						if ($subpart->charset != "default") {
							$datarray['title'] .= iconv((string) $subpart->charset, 'UTF-8//IGNORE', (string) $subpart->text);
						} else {
							$datarray['title'] .= $subpart->text;
						}
					}
					$datarray['title'] = trim($datarray['title']);

					//$datarray['title'] = Strings::escapeTags(trim($meta->subject));
					$datarray['created'] = DateTimeFormat::utc($meta->date);

					// Is it a reply?
					$reply = ((str_starts_with(strtolower($datarray['title']), 're:'))
						|| (str_starts_with(strtolower($datarray['title']), 're-'))
						|| ($raw_refs != ''));

					// Remove Reply-signs in the subject
					$datarray['title'] = self::removeReply($datarray['title']);

					// If it seems to be a reply but a header couldn't be found take the last message with matching subject
					if (empty($datarray['thr-parent']) && $reply) {
						$condition = ['title' => $datarray['title'], 'uid' => $importer_uid, 'network' => Protocol::MAIL];
						$params    = ['order' => ['created' => true]];
						$parent    = Post::selectFirst(['uri'], $condition, $params);
						if (DBA::isResult($parent)) {
							$datarray['thr-parent'] = $parent['uri'];
						}
					}

					$headers = imap_headerinfo($mbox, $meta->msgno);

					$object = [];

					if (!empty($headers->from)) {
						$object['from'] = $headers->from;
					}

					if (!empty($headers->to)) {
						$object['to'] = $headers->to;
					}

					if (!empty($headers->reply_to)) {
						$object['reply_to'] = $headers->reply_to;
					}

					if (!empty($headers->sender)) {
						$object['sender'] = $headers->sender;
					}

					if (!empty($object)) {
						$datarray['object'] = json_encode($object);
					}

					$fromname = $frommail = $headers->from[0]->mailbox . '@' . $headers->from[0]->host;
					if (!empty($headers->from[0]->personal)) {
						$fromname = $headers->from[0]->personal;
					}

					$datarray['author-name']   = $fromname;
					$datarray['author-link']   = 'mailto:' . $frommail;
					$datarray['author-avatar'] = $contact['photo'];

					// Like the audience of a group post, the mailing list is the owner of the post, no matter which contact the mail was fetched for
					$list  = self::getMailingList($importer_uid, Email::getMailingListAddress((string) imap_fetchheader($mbox, $msg_uid, FT_UID)));
					$owner = $list ?: $contact;

					$datarray['contact-id']   = $owner['id'];
					$datarray['owner-name']   = $owner['name'];
					$datarray['owner-link']   = 'mailto:' . $owner['addr'];
					$datarray['owner-avatar'] = $owner['photo'];

					if (empty($datarray['thr-parent']) || ($datarray['thr-parent'] === $datarray['uri'])) {
						$datarray['private'] = Item::PRIVATE;
					}

					if (!DI::pConfig()->get($importer_uid, 'system', 'allow_public_email_replies')) {
						$datarray['private']   = Item::PRIVATE;
						$datarray['allow_cid'] = '<' . $owner['id'] . '>';
					}

					$datarray = Email::getMessage($mbox, $msg_uid, (string) $reply, $datarray);
					if (empty($datarray['body'])) {
						DI::logger()->warning('Cannot fetch mail', ['msg-id' => $msg_uid, 'uid' => $mailconf['user']]);
						continue;
					}

					DI::logger()->notice('Mail: Importing ' . $msg_uid . ' for ' . $mailconf['user']);

					$inserted = Item::insert($datarray);

					// The public contact is created with the first post, so the type is set afterwards
					if ($inserted) {
						self::updateMailingListType($importer_uid, $list, $frommail);
					}

					switch ($mailconf['action']) {
						case 0:
							DI::logger()->info('Mail: Seen before ' . $msg_uid . ' for ' . $mailconf['user'] . '. Doing nothing.');
							break;

						case 1:
							DI::logger()->notice('Mail: Deleting ' . $msg_uid . ' for ' . $mailconf['user']);
							imap_delete($mbox, $msg_uid, FT_UID);
							break;

						case 2:
							DI::logger()->notice('Mail: Mark as seen ' . $msg_uid . ' for ' . $mailconf['user']);
							imap_setflag_full($mbox, $msg_uid, "\\Seen", ST_UID);
							break;

						case 3:
							DI::logger()->notice('Mail: Moving ' . $msg_uid . ' to ' . $mailconf['movetofolder'] . ' for ' . $mailconf['user']);
							imap_setflag_full($mbox, $msg_uid, "\\Seen", ST_UID);
							if ($mailconf['movetofolder'] != '') {
								imap_mail_move($mbox, $msg_uid, $mailconf['movetofolder'], FT_UID);
							}
							break;
					}
				}
			}
		} else {
			DI::logger()->notice('No mails', ['user' => $mailconf['user']]);
		}


		DI::logger()->info('Closing connection', ['user' => $mailconf['user']]);
		imap_close($mbox);

		return true;
	}

	/**
	 * Fetches the contact of a mailing list that the user is connected with
	 *
	 * @param int    $uid  User id
	 * @param string $addr Address of the mailing list
	 *
	 * @return array User contact, empty if the user has no contact for this list
	 * @throws \Exception
	 */
	private static function getMailingList(int $uid, string $addr): array
	{
		if ($addr === '') {
			return [];
		}

		return DBA::selectFirst('contact', [], [
			'uid'     => $uid,
			'network' => Protocol::MAIL,
			'addr'    => $addr,
			'rel'     => [Contact::SHARING, Contact::FRIEND],
			'blocked' => false,
			'pending' => false,
			'deleted' => false,
		]) ?: [];
	}

	/**
	 * Detects from a received mail if contacts of the user are mailing lists or persons
	 *
	 * The list headers aren't authenticated, so a person can be detected as a list by mistake.
	 * This is reverted with the next mail from this address that wasn't distributed by the list.
	 *
	 * @param int    $uid    User id
	 * @param array  $list   User contact of the mailing list that distributed the mail, empty for other mails
	 * @param string $sender Address of the sender
	 *
	 * @throws \Exception
	 */
	private static function updateMailingListType(int $uid, array $list, string $sender): void
	{
		if (!empty($list) && ($list['contact-type'] != Contact::TYPE_COMMUNITY)) {
			self::setMailingListType($list);
		}

		$contact = self::getMailingList($uid, $sender);
		if (!empty($contact) && ($contact['contact-type'] == Contact::TYPE_COMMUNITY) && (empty($list) || ($contact['id'] != $list['id']))) {
			self::resetMailingListType($contact);
		}
	}

	/**
	 * Turns the contact of a mailing list into a group
	 *
	 * It is a private group, so that posts to the list are only sent to the list and not to the followers of the user.
	 * The contacts of other users aren't changed, they are detected with their own mails.
	 *
	 * @param array $contact User contact of the mailing list
	 *
	 * @throws \Exception
	 */
	private static function setMailingListType(array $contact): void
	{
		DI::logger()->info('Mailing list detected', ['id' => $contact['id'], 'uid' => $contact['uid'], 'addr' => $contact['addr']]);

		Contact::update(
			['contact-type' => Contact::TYPE_COMMUNITY, 'manually-approve' => true, 'forum' => false, 'prv' => true],
			['nurl' => $contact['nurl'], 'network' => Protocol::MAIL, 'uid' => [0, $contact['uid']]],
		);

		self::moveToCircle($contact['id'], User::getDefaultCircle($contact['uid']), User::getDefaultGroupCircle($contact['uid']));
	}

	/**
	 * Turns a contact that had been detected as a mailing list back into a person
	 *
	 * @param array $contact User contact
	 *
	 * @throws \Exception
	 */
	private static function resetMailingListType(array $contact): void
	{
		DI::logger()->info('Contact is no mailing list', ['id' => $contact['id'], 'uid' => $contact['uid'], 'addr' => $contact['addr']]);

		$fields = ['contact-type' => Contact::TYPE_PERSON, 'manually-approve' => null, 'forum' => false, 'prv' => false];
		Contact::update($fields, ['id' => $contact['id']]);

		// The public contact is shared, so it is kept as long as it is a mailing list for other users
		if (!DBA::exists('contact', ["`nurl` = ? AND `network` = ? AND `contact-type` = ? AND `uid` != ?", $contact['nurl'], Protocol::MAIL, Contact::TYPE_COMMUNITY, 0])) {
			Contact::update($fields, ['nurl' => $contact['nurl'], 'network' => Protocol::MAIL, 'uid' => 0]);
		}

		self::moveToCircle($contact['id'], User::getDefaultGroupCircle($contact['uid']), User::getDefaultCircle($contact['uid']));
	}

	/**
	 * Moves a contact between the default circles, contacts that the user removed from the circle stay unchanged
	 *
	 * @param int $cid  User contact id
	 * @param int $from Id of the previous circle
	 * @param int $to   Id of the new circle
	 *
	 * @throws \Exception
	 */
	private static function moveToCircle(int $cid, int $from, int $to): void
	{
		if (($from === $to) || !DBA::exists('group_member', ['gid' => $from, 'contact-id' => $cid])) {
			return;
		}

		Circle::removeMember($from, $cid);
		Circle::addMember($to, $cid);
	}

	private static function removeReply(string $subject): string
	{
		while (in_array(strtolower(substr($subject, 0, 3)), ['re:', 'aw:'])) {
			$subject = trim(substr($subject, 4));
		}

		return $subject;
	}

	/**
	 * @param string $url
	 * @param array  $importer
	 * @param array  $contact
	 * @param string $hubmode
	 *
	 * @return bool Success
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function subscribeToHub(string $url, array $importer, array $contact, string $hubmode = 'subscribe'): bool
	{
		$push_url = DI::baseUrl() . '/pubsub/' . $importer['nick'] . '/' . $contact['id'];

		// Use a single verify token, even if multiple hubs
		$verify_token = $contact['hub-verify'] ?: Strings::getRandomHex();

		$params = 'hub.mode=' . $hubmode . '&hub.callback=' . urlencode($push_url) . '&hub.topic=' . urlencode((string) $contact['poll']) . '&hub.verify=async&hub.verify_token=' . $verify_token;

		DI::logger()->info('Hub subscription start', ['mode' => $hubmode, 'name' => $contact['name'], 'hub' => $url, 'endpoint' => $push_url, 'verifier' => $verify_token]);

		if (!strlen((string) $contact['hub-verify']) || ($contact['hub-verify'] != $verify_token)) {
			Contact::update(['hub-verify' => $verify_token], ['id' => $contact['id']]);
		}

		try {
			$postResult = DI::httpClient()->post($url, $params, [], 0, HttpClientRequest::PUBSUB);
		} catch (\Throwable $th) {
			DI::logger()->notice('Got exception', ['code' => $th->getCode(), 'message' => $th->getMessage()]);
			return false;
		}

		DI::logger()->info('Hub subscription done', ['result' => $postResult->getReturnCode()]);

		return $postResult->isSuccess();
	}
}
