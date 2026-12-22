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

/**
 * Does nothing, it is only here so that child themes calling it don't end in a fatal error
 *
 * @deprecated 2026.11 The page is prepared by \FriendicaThemes\Frio\FrioTheme::initPage()
 */
function frio_init(): void {}

/**
 * Does nothing, it is only here so that child themes calling it don't end in a fatal error
 *
 * @deprecated 2026.11 frio registers no hooks anymore
 */
function frio_install(): void {}
