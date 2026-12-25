<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Contact;

use Friendica\Base\App\BaseURL;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Contact;

/**
 * Creates the addresses of pages that show an owner contact, like a group or a video channel, and its posts
 */
class OwnerLink
{
	public function __construct(
		private readonly BaseURL $baseUrl,
		private readonly L10n $l10n,
	) {}

	/**
	 * Fetches the identifier of an owner that is used in the addresses of its pages.
	 * Local owners are addressed by their nickname, remote ones by their address.
	 *
	 * @param array $contact Contact with id, url and addr fields
	 */
	public function getId(array $contact): string
	{
		$id = (string) $contact['addr'] ?: (string) $contact['id'];
		if ($this->baseUrl->isLocalUrl($contact['url'])) {
			$id = strstr($id, '@', true) ?: $id;
		}

		return $id;
	}

	/**
	 * Creates the link to a post that is shown in the context of an owner, with a back link to the page it is shown on
	 *
	 * @param string $guid     Guid of the post
	 * @param string $backLink Relative link of the page the post is shown on, so that the display page can link back to it without relying on the browser history
	 */
	public function getPostLink(string $guid, string $backLink): string
	{
		return 'display/' . $guid . '?from=' . rawurlencode($backLink);
	}

	/**
	 * Creates the link to the contact page of an owner, where the user can change the settings of the contact
	 *
	 * @param int $pcid Public contact id of the owner
	 */
	public function getContactPageLink(int $pcid): string
	{
		return 'contact/' . $pcid;
	}

	/**
	 * Creates the button to unfollow an owner, like in the hovercard
	 *
	 * @param string $url        Profile URL of the owner
	 * @param bool   $following  The user follows the owner, so that it can be unfollowed
	 * @param string $returnPath Relative path of the page the user is sent back to after unfollowing
	 *
	 * @return array{link: string, label: string} The link is empty when the user doesn't follow the owner
	 */
	public function getUnfollowButton(string $url, bool $following, string $returnPath): array
	{
		return [
			'link'  => $following ? Contact::getUnfollowLink($url, $returnPath) : '',
			'label' => $this->l10n->t('Unfollow'),
		];
	}
}
