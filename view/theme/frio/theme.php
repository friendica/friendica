<?php

/**
 * Copyright (C) 2010-2026, the Friendica project
 * SPDX-FileCopyrightText: 2010-2026 the Friendica project
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Name: frio
 * Description: Responsive theme based on a modern HTML/CSS/JavaScript framework.
 * Version: V.1.0
 * Author: Rabuzarus <https://friendica.kommune4.de/profile/rabuzarus>
 * Maintainer: Hypolite Petovan <https://friendica.mrpetovan.com/profile/hypolite>
 * Features: compose_page, advanced_composer
 */

/*
 * The theme is started by its bootstrap.php. This file keeps the description of the theme, the constants that
 * style.php and php/scheme.php need and the deprecated functions below.
 */

const FRIO_SCHEME_ACCENT_BLUE   = '#1e87c2';
const FRIO_SCHEME_ACCENT_RED    = '#b50404';
const FRIO_SCHEME_ACCENT_PURPLE = '#a54bad';
const FRIO_SCHEME_ACCENT_GREEN  = '#218f39';
const FRIO_SCHEME_ACCENT_PINK   = '#d900a9';

const FRIO_DEFAULT_SCHEME = 'light';
const FRIO_CUSTOM_SCHEME  = '---';

/*
 * The functions below are only here for child themes that call them. frio itself listens to events now.
 */

/**
 * @deprecated 2026.11 The page is prepared by \FriendicaThemes\Frio\FrioTheme::initPage()
 */
function frio_init(): void
{
	require_once __DIR__ . '/src/DeprecatedHooks.php';
	\FriendicaThemes\Frio\DeprecatedHooks::preparePage();
}

/**
 * Does nothing, frio registers no hooks anymore
 *
 * @deprecated 2026.11
 */
function frio_install(): void {}

/**
 * @param array<string, mixed> $data The data of the hook
 *
 * @deprecated 2026.11 Listen to \Friendica\Base\Event\PreparePostEndEvent
 */
function frio_item_photo_links(array &$data): void
{
	require_once __DIR__ . '/src/DeprecatedHooks.php';
	\FriendicaThemes\Frio\DeprecatedHooks::itemPhotoLinks($data);
}

/**
 * @param array<string, mixed> $data The data of the hook
 *
 * @deprecated 2026.11 Listen to \Friendica\Base\Event\ItemPhotoMenuEvent
 */
function frio_item_photo_menu(array &$data): void
{
	require_once __DIR__ . '/src/DeprecatedHooks.php';
	\FriendicaThemes\Frio\DeprecatedHooks::itemPhotoMenu($data);
}

/**
 * @param array<string, mixed> $data The data of the hook
 *
 * @deprecated 2026.11 Listen to \Friendica\Base\Event\ContactPhotoMenuEvent
 */
function frio_contact_photo_menu(array &$data): void
{
	require_once __DIR__ . '/src/DeprecatedHooks.php';
	\FriendicaThemes\Frio\DeprecatedHooks::contactPhotoMenu($data);
}

/**
 * @param array<string, mixed> $data The data of the hook
 *
 * @deprecated 2026.11 Listen to \Friendica\Base\Event\NavInfoEvent
 */
function frio_remote_nav(array &$data): void
{
	require_once __DIR__ . '/src/DeprecatedHooks.php';
	\FriendicaThemes\Frio\DeprecatedHooks::remoteNav($data);
}

/**
 * @param array<string, mixed> $data The data of the hook
 *
 * @deprecated 2026.11 Listen to \Friendica\Base\Event\DisplayItemEvent
 */
function frio_display_item(array &$data): void
{
	require_once __DIR__ . '/src/DeprecatedHooks.php';
	\FriendicaThemes\Frio\DeprecatedHooks::displayItem($data);
}
