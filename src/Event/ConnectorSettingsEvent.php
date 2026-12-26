<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired when the social network settings page is shown, to collect the sections of the connectors
 *
 * @internal
 */
final class ConnectorSettingsEvent extends AbstractEvent implements \Friendica\Contracts\Event\ConnectorSettingsEvent
{
	/** @var list<array{connector: string, title: string, html: string, image: string, enabled: bool, submit: string|array<string, ?string>|null}> */
	private array $sections = [];

	/**
	 * @internal
	 */
	public function __construct()
	{
		parent::__construct(self::NAME);
	}

	/**
	 * Adds a section with a form. Saving it dispatches the ConnectorSettingsPostEvent.
	 *
	 * @param string                            $connector ID of the connector
	 * @param string                            $image     Path of the icon
	 * @param bool                              $enabled   Whether the user has enabled the connector
	 * @param string|array<string, ?string>|null $submit    Label of the button or button name => label. A button with the label null is hidden.
	 *                                                     null for the default button, '' for none
	 */
	public function addPanel(string $connector, string $title, string $html = '', string $image = '', bool $enabled = true, string|array|null $submit = null): void
	{
		$this->sections[] = ['connector' => $connector, 'title' => $title, 'html' => $html, 'image' => $image, 'enabled' => $enabled, 'submit' => $submit];
	}

	/**
	 * @return list<array{connector: string, title: string, html: string, image: string, enabled: bool, submit: string|array<string, ?string>|null}>
	 */
	public function getSections(): array
	{
		return $this->sections;
	}
}
