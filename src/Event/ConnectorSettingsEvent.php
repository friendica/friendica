<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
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

	public function addPanel(string $connector, string $title, string $html = '', string $image = '', bool $enabled = true, string|array|null $submit = null): void
	{
		$this->sections[] = ['connector' => $connector, 'title' => $title, 'html' => $html, 'image' => $image, 'enabled' => $enabled, 'submit' => $submit];
	}

	/** @return list<array{connector: string, title: string, html: string, image: string, enabled: bool, submit: string|array<string, ?string>|null}> */
	public function getSections(): array
	{
		return $this->sections;
	}
}
