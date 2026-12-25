<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Contact;

use Friendica\Delivery\Content\ContactSelector;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Contact\Probe;
use Friendica\Base\Util\Network;
use GuzzleHttp\Psr7\Uri;

/**
 * Checks an address before it is followed from a page that only lets the user follow a certain kind of contact
 */
class FollowTargetCheck
{
	public function __construct(
		private readonly L10n $l10n,
	) {}

	/**
	 * The address is probed without a given network, since many accounts (e.g. on Mastodon) provide a feed as well.
	 * Probing it with the network of the target would then find the feed instead of the account.
	 *
	 * @param string       $url    Address that the user entered
	 * @param int          $uid    User id
	 * @param FollowTarget $target Kind of contact that is expected
	 *
	 * @return string Error message, empty when the address belongs to the expected kind of contact
	 * @throws \Exception
	 */
	public function check(string $url, int $uid, FollowTarget $target): string
	{
		// Disallowed and blocked addresses aren't probed, Contact::createFromProbeForUser() returns the reason for them
		if (!Network::isUrlAllowed($url) || Network::isUriBlocked(new Uri($url))) {
			return '';
		}

		return $this->checkProbed(Probe::uri($url, '', $uid), $target);
	}

	/**
	 * Checks the probed data of an address
	 *
	 * @param array        $probed Result of Probe::uri()
	 * @param FollowTarget $target Kind of contact that is expected
	 *
	 * @return string Error message, empty when the address belongs to the expected kind of contact
	 * @throws \Exception
	 */
	public function checkProbed(array $probed, FollowTarget $target): string
	{
		if ($target->matches($probed)) {
			return '';
		}

		$network = $probed['network'] ?? Protocol::PHANTOM;
		if ($network === Protocol::PHANTOM) {
			return $this->getNotFoundMessage($target);
		}

		// Addresses that can be followed on one of the other pages
		foreach (FollowTarget::cases() as $other) {
			if ($other !== $target && $other->matches($probed)) {
				return $this->getOtherPageMessage($other);
			}
		}

		return $this->getMismatchMessage($target, ContactSelector::networkToName($network));
	}

	/**
	 * Message for addresses where nothing could be found, most likely the address is wrong
	 *
	 * @param FollowTarget $target
	 */
	public function getNotFoundMessage(FollowTarget $target): string
	{
		return match ($target) {
			FollowTarget::Feed  => $this->l10n->t('No feed was found at this address. Please check the address.'),
			FollowTarget::Group => $this->l10n->t('No group was found at this address. Please check the address.'),
			FollowTarget::Video => $this->l10n->t('No video channel was found at this address. Please check the address.'),
		};
	}

	/**
	 * Message for addresses that belong to a kind of contact that is followed on another page
	 *
	 * @param FollowTarget $other Kind of contact that the address belongs to
	 */
	private function getOtherPageMessage(FollowTarget $other): string
	{
		return match ($other) {
			FollowTarget::Feed  => $this->l10n->t('This address belongs to a feed. Feeds can be subscribed to on the feeds page.'),
			FollowTarget::Group => $this->l10n->t('This address belongs to a group. Groups can be joined on the groups page.'),
			FollowTarget::Video => $this->l10n->t('This address belongs to a video channel or a video feed. They can be subscribed to on the videos page.'),
		};
	}

	/**
	 * Message for addresses that belong to another kind of contact or to another network
	 *
	 * @param FollowTarget $target
	 * @param string       $network Name of the network that the address belongs to
	 */
	private function getMismatchMessage(FollowTarget $target, string $network): string
	{
		return match ($target) {
			FollowTarget::Feed  => $this->l10n->t('This address doesn\'t belong to a feed, but to an account on %s. Only RSS and Atom feeds can be subscribed to here.', $network),
			FollowTarget::Group => $this->l10n->t('This address doesn\'t belong to a group, but to an account on %s. Only groups can be joined here.', $network),
			FollowTarget::Video => $this->l10n->t('This address doesn\'t belong to a video channel, but to an account on %s. Only video channels can be subscribed to here.', $network),
		};
	}
}
