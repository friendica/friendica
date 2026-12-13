<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\Contact;

use Friendica\App\BaseURL;

/**
 * Creates the addresses of pages that show an owner contact, like a group or a video channel, and its posts
 */
class OwnerLink
{
	public function __construct(
		private readonly BaseURL $baseUrl,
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
}
