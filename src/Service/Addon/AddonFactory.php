<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

/**
 * Creates the object for an addon
 *
 * @internal
 */
final readonly class AddonFactory
{
	public function __construct(private string $addonPath) {}

	public function getAddonPath(): string
	{
		return $this->addonPath;
	}

	public function addonExists(string $addonId): bool
	{
		return is_file($this->getMainFile($addonId));
	}

	/**
	 * Returns the file that holds the description of the addon
	 */
	public function getMainFile(string $addonId): string
	{
		return $this->addonPath . '/' . $addonId . '/' . $addonId . '.php';
	}

	public function create(string $addonId): ManagedAddon
	{
		return new LegacyAddonProxy($addonId, $this->getMainFile($addonId));
	}
}
