<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired when the addon settings page is shown, to collect the sections of the addons
 *
 * @internal
 */
final class AddonSettingsEvent extends AbstractEvent implements \Friendica\Contracts\Event\AddonSettingsEvent
{
	/** @var list<array{addon: string, title: string, href: string}|array{addon: string, title: string, html: string, submit: string|array<string, ?string>|null}> */
	private array $sections = [];

	/**
	 * @internal
	 */
	public function __construct()
	{
		parent::__construct(self::NAME);
	}

	/**
	 * Adds a section with a form. Saving it dispatches the AddonSettingsPostEvent.
	 *
	 * @param string                                    $addon  ID of the addon
	 * @param string|array<string, ?string>|null         $submit Label of the button or button name => label. A button with the label null is hidden.
	 *                                                          null for the default button, '' for none
	 */
	public function addPanel(string $addon, string $title, string $html = '', string|array|null $submit = null): void
	{
		$this->sections[] = ['addon' => $addon, 'title' => $title, 'html' => $html, 'submit' => $submit];
	}

	/**
	 * Adds a link to a settings page of the addon
	 */
	public function addLink(string $addon, string $title, string $href): void
	{
		$this->sections[] = ['addon' => $addon, 'title' => $title, 'href' => $href];
	}

	/**
	 * @return list<array{addon: string, title: string, href: string}|array{addon: string, title: string, html: string, submit: string|array<string, ?string>|null}>
	 */
	public function getSections(): array
	{
		return $this->sections;
	}
}
