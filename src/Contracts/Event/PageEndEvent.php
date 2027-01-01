<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * Fired when a page is finished rendering, to allow addons to add or change the HTML at the end of the page.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface PageEndEvent
{
	final public const NAME = 'friendica.html.page_end';

	public function getHtml(): string;

	public function setHtml(string $html): void;
}
