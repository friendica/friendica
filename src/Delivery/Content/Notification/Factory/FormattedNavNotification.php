<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Content\Notification\Factory;

use Friendica\Base\BaseFactory;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Contact\Contact;
use Friendica\Feature\Notification\Entity;
use Friendica\Feature\Notification\Exception\NoMessageException;
use Friendica\Delivery\Content\Notification\ValueObject;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Proxy;
use Friendica\Base\Util\Temporal;
use GuzzleHttp\Psr7\Uri;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Feature\Notification\Factory\Notification;
use Friendica\Base\Network\HTTPException\ServiceUnavailableException;

/**
 * Factory for creating notification objects based on items
 */
class FormattedNavNotification extends BaseFactory
{
	private static $contacts = [];
	/** @var string */
	private $tpl;

	public function __construct(private readonly Notification $notification, private readonly \Friendica\Base\App\BaseURL $baseUrl, private readonly \Friendica\Base\L10n\L10n $l10n, LoggerInterface $logger, private readonly IHandleUserSessions $userSession)
	{
		parent::__construct($logger);

		$this->tpl = Renderer::getMarkupTemplate('notifications/nav/notify.tpl');
	}

	/**
	 * @param string    $contact_name
	 * @param string    $contact_url
	 * @param string    $message A notification message with the {0} placeholder for the contact name
	 * @param \DateTime $date
	 * @param Uri       $href
	 * @param bool      $seen
	 * @return ValueObject\FormattedNavNotification
	 * @throws ServiceUnavailableException
	 */
	public function createFromParams(string $contact_name, string $contact_url, string $message, \DateTime $date, Uri $href, bool $seen = false): ValueObject\FormattedNavNotification
	{
		$contact_photo = Contact::getAvatarUrlForUrl($contact_url, $this->userSession->getLocalUserId(), Proxy::SIZE_MICRO);

		// Removing the RTL Override character to prevent a garbled notification message
		// See https://github.com/friendica/friendica/issues/12084
		$contact_name = str_replace("\xE2\x80\xAE", '', $contact_name);

		$dateMySQL = $date->format(DateTimeFormat::MYSQL);

		$templateNotify = [
			'contact' => [
				'name'  => $contact_name,
				'url'   => $contact_url,
				'photo' => $contact_photo,
			],
			'href'      => $href->__toString(),
			'message'   => $message,
			'seen'      => $seen,
			'localdate' => DateTimeFormat::local($dateMySQL),
			'ago'       => Temporal::getRelativeDate($dateMySQL),
			'richtext'  => Entity\Notify::formatMessage($contact_name, $message),
		];

		return new ValueObject\FormattedNavNotification(
			$contact_name,
			$contact_url,
			$contact_photo,
			(string) $date->getTimestamp(),
			strip_tags($templateNotify['richtext']),
			Renderer::replaceMacros($this->tpl, ['notify' => $templateNotify]),
			$href,
			$seen,
		);
	}

	/**
	 * @param Entity\Notification $notification
	 * @return ValueObject\FormattedNavNotification
	 * @throws NoMessageException
	 * @throws InternalServerErrorException
	 * @throws NotFoundException
	 * @throws ServiceUnavailableException
	 */
	public function createFromNotification(Entity\Notification $notification): ValueObject\FormattedNavNotification
	{
		$message = $this->notification->getMessageFromNotification($notification);

		if (empty($message)) {
			throw new NoMessageException();
		}

		self::$contacts[$notification->actorId] ??= Contact::getById($notification->actorId, ['name', 'url', 'pending']);

		return $this->createFromParams(
			self::$contacts[$notification->actorId]['name'],
			self::$contacts[$notification->actorId]['url'],
			$message['notification'],
			$notification->created,
			new Uri($this->baseUrl . '/notification/' . $notification->id),
			$notification->seen,
		);
	}

	/**
	 * @param \Friendica\Feature\Relationship\Introduction\Entity\Introduction $intro
	 * @return ValueObject\FormattedNavNotification
	 * @throws NotFoundException when the contact record couldn't be located
	 * @throws ServiceUnavailableException
	 */
	public function createFromIntro(\Friendica\Feature\Relationship\Introduction\Entity\Introduction $intro): ValueObject\FormattedNavNotification
	{
		if (empty(self::$contacts[$intro->cid])) {
			if ($contact = Contact::getById($intro->cid, ['name', 'url', 'pending'])) {
				self::$contacts[$intro->cid] = $contact;
			} else {
				throw new NotFoundException('Contact not found with id' . $intro->cid);
			}
		}

		if ($intro->sid) {
			$msg = $this->l10n->t('{0} sent you a friend suggestion');
		} elseif (self::$contacts[$intro->cid]['pending']) {
			$msg = $this->l10n->t('{0} wants to follow you');
		} else {
			$msg = $this->l10n->t('{0} has started following you');
		}

		return $this->createFromParams(
			self::$contacts[$intro->cid]['name'],
			self::$contacts[$intro->cid]['url'],
			$msg,
			$intro->datetime,
			new Uri($this->baseUrl . '/notifications/intros/' . $intro->id),
		);
	}
}
