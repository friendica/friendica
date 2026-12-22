<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Theme;

use Friendica\Theme\Event\ThemeStartEvent;

/**
 * Entry point of a theme, returned by its bootstrap.php
 *
 * The constructor must be cheap: the bootstrap of every allowed theme is created on every request.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface ThemeBootstrap
{
	/**
	 * Returns the class names of the services the theme needs.
	 *
	 * @return class-string[]
	 */
	public function getRequiredDependencies(): array;

	/**
	 * Returns the events the theme listens to. The listeners only run while the theme is in use.
	 *
	 * The events have to be dispatched after the user is known. A listener of an earlier one,
	 * like ConfigLoadedEvent, would fix the theme of the request too soon.
	 *
	 * @return array<string, string> event name => method of this object
	 */
	public function getSubscribedEvents(): array;

	/**
	 * Called once when the theme is needed: before its first listener, when the page is set up,
	 * on install and uninstall or for its settings.
	 */
	public function initTheme(ThemeStartEvent $event): void;
}
