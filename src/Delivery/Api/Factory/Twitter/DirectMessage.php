<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Twitter;

use Friendica\Base\BaseFactory;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Delivery\Content\Text\HTML;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Api\Factory\Twitter\User as TwitterUser;
use Friendica\Domain\Contact\Contact;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\NotFoundException;

class DirectMessage extends BaseFactory
{
	public function __construct(LoggerInterface $logger, private readonly Database $dba, /** @var twitterUser entity */
		private readonly TwitterUser $twitterUser)
	{
		parent::__construct($logger);
	}

	/**
	 * Create a direct message from a given mail id
	 *
	 * @todo Processing of "getUserObjects" (true/false) and "getText" (html/plain)
	 *
	 * @param int    $id        Mail id
	 * @param int    $uid       Mail user
	 * @param string $text_mode Either empty, "html" or "plain"
	 *
	 * @return \Friendica\Delivery\Api\Object\Twitter\DirectMessage
	 */
	public function createFromMailId(int $id, int $uid, string $text_mode = ''): \Friendica\Delivery\Api\Object\Twitter\DirectMessage
	{
		$mail = $this->dba->selectFirst('mail', [], ['id' => $id, 'uid' => $uid]);
		if (!$mail) {
			throw new NotFoundException('Direct message with ID ' . $mail . ' not found.');
		}

		$title = '';
		$text  = '';

		if (!empty($text_mode)) {
			$title = $mail['title'];
			if ($text_mode == 'html') {
				$text = BBCode::convertForUriId($mail['uri-id'], $mail['body'], BBCode::TWITTER_API);
			} elseif ($text_mode == 'plain') {
				$text = HTML::toPlaintext(BBCode::convertForUriId($mail['uri-id'], $mail['body'], BBCode::TWITTER_API), 0);
			}
		} else {
			$text = $mail['title'] . "\n" . HTML::toPlaintext(BBCode::convertForUriId($mail['uri-id'], $mail['body'], BBCode::TWITTER_API), 0);
		}

		$pcid = Contact::getPublicIdByUserId($uid);

		if ($mail['author-id'] == $pcid) {
			$sender    = $this->twitterUser->createFromUserId($uid, true);
			$recipient = $this->twitterUser->createFromContactId($mail['contact-id'], $uid, true);
		} else {
			$sender    = $this->twitterUser->createFromContactId($mail['author-id'], $uid, true);
			$recipient = $this->twitterUser->createFromUserId($uid, true);
		}

		return new \Friendica\Delivery\Api\Object\Twitter\DirectMessage($mail, $sender, $recipient, $text, $title);
	}
}
