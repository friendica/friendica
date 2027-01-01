<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Session\Capability\IHandleUserSessions;

/**
 * Decides who can see the blog of a user.
 */
final readonly class BlogAccess
{
	public function __construct(
		private Themes $themes,
		private IManageConfigValues $config,
		private IHandleUserSessions $session,
	) {}

	/**
	 * Checks if the owner uses a theme and if the current visitor is allowed to see the blog
	 *
	 * @param array $owner Result of User::getOwnerDataByNick()
	 */
	public function isAvailable(array $owner): bool
	{
		if ($owner['account_removed'] || $this->themes->getSelected($owner['uid']) === '') {
			return false;
		}

		return $this->session->isAuthenticated() || (!$this->config->get('system', 'block_public') && !$owner['hidewall']);
	}
}
