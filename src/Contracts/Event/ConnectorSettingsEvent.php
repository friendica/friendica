<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * @internal Proof of concept, no BC promise yet
 */
interface ConnectorSettingsEvent
{
	public const NAME = 'friendica.data.connector_settings';

	/**
	 * Adds a section with a form. Saving it dispatches the ConnectorSettingsPostEvent.
	 *
	 * @param string                            $connector ID of the connector
	 * @param string                            $image     Path of the icon
	 * @param bool                              $enabled   Whether the user has enabled the connector
	 * @param string|array<string, ?string>|null $submit    Label of the button or button name => label. A button with the label null is hidden.
	 *                                                     null for the default button, '' for none
	 */
	public function addPanel(string $connector, string $title, string $html = '', string $image = '', bool $enabled = true, string|array|null $submit = null): void;

	/**
	 * @return list<array{connector: string, title: string, html: string, image: string, enabled: bool, submit: string|array<string, ?string>|null}>
	 */
	public function getSections(): array;
}
