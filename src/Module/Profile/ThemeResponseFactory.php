<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Profile;

use Friendica\Content\ProfileTheme\ValueObject\RenderedPage;
use Friendica\Module\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * Creates the responses for the pages that are rendered with a theme.
 */
final readonly class ThemeResponseFactory
{
	/**
	 * Themes can contain any HTML. The sandbox gives the page an origin of its own, so that it has no access to the
	 * session of the visitor. Scripts, forms and frames are blocked.
	 */
	private const CONTENT_SECURITY_POLICY = 'sandbox allow-popups allow-popups-to-escape-sandbox allow-downloads; '
		. "default-src 'none'; img-src * data:; media-src *; style-src * 'unsafe-inline'; font-src * data:; "
		. "base-uri 'none'; form-action 'none'; frame-ancestors 'self'";

	public function create(RenderedPage $page): ResponseInterface
	{
		$response = new Response();
		$response->setType(Response::TYPE_BLANK, 'text/html; charset=utf-8');
		$response->setHeader(self::CONTENT_SECURITY_POLICY, 'Content-Security-Policy');
		if (!$page->isIndexable) {
			$response->setHeader('noindex, noarchive', 'X-Robots-Tag');
		}
		$response->addContent($page->html);

		return $response->generate();
	}
}
