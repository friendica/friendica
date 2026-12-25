<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\Delivery\Content\PageInfo;
use Friendica\DI;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Base\Util\Strings;
use Friendica\Base\Network\HTTPException\BadRequestException;

/**
 * Creates a bookmarklet
 * Shows either a editor browser or adds the given bookmarklet to the current user
 *
 * Also serves the "/share" route, which is the share intent URL that Mastodon
 * specifies (?title=&text=&url=), so links that other sites build for Mastodon
 * work here as well.
 */
class Bookmarklet extends BaseModule
{
	protected function content(array $request = []): string
	{
		$_GET['mode'] = 'minimal';

		$config = DI::config();

		if (!DI::userSession()->getLocalUserId()) {
			$output = '<h2>' . DI::l10n()->t('Sign in') . '</h2>';
			$output .= Login::form(DI::args()->getQueryString(), Register::getPolicy() !== Register::CLOSED);
			return $output;
		}

		$referer = Strings::normaliseLink($_SERVER['HTTP_REFERER'] ?? '');
		$page    = Strings::normaliseLink(DI::baseUrl() . '/' . DI::args()->getCommand());

		if (!str_starts_with($referer, $page)) {
			if (empty($_REQUEST['url']) && empty($_REQUEST['text'])) {
				throw new BadRequestException(DI::l10n()->t('This page is missing a url or text parameter.'));
			}

			$content = htmlspecialchars(trim($_REQUEST['text'] ?? ''));
			if (!empty($_REQUEST['url'])) {
				$content .= "\n" . PageInfo::getFooterFromUrl($_REQUEST['url']);
			}

			$x = [
				'title'   => trim($_REQUEST['title'] ?? '', '*'),
				'content' => $content,
			];
			$output = DI::statusEditor()->renderEditor($x, 0, false);
			$output .= "<script>window.resizeTo(800,550);</script>";
		} else {
			$output = '<h2>' . DI::l10n()->t('The post was created') . '</h2>';
			$output .= "<script>window.close()</script>";
		}

		return $output;
	}
}
