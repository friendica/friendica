<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Core\Addon;

use Friendica\Service\Addon\AddonManager;

/**
 * Passes everything to the AddonManager, which replaces the AddonHelper
 *
 * @internal
 */
final readonly class AddonManagerHelper implements AddonHelper
{
	public function __construct(private AddonManager $addonManager) {}

	public function getAddonPath(): string
	{
		return $this->addonManager->getAddonPath();
	}

	public function addonExists(string $addonId): bool
	{
		return $this->addonManager->addonExists($addonId);
	}

	public function getAvailableAddons(): array
	{
		return $this->addonManager->getAvailableAddons();
	}

	public function installAddon(string $addonId): bool
	{
		return $this->addonManager->installAddon($addonId);
	}

	public function uninstallAddon(string $addonId): void
	{
		$this->addonManager->uninstallAddon($addonId);
	}

	public function loadAddons(): void
	{
		$this->addonManager->loadAddons();
	}

	public function reloadAddons(): void
	{
		$this->addonManager->reloadAddons();
	}

	public function getAddonInfo(string $addonId): AddonInfo
	{
		return $this->addonManager->getAddonInfo($addonId);
	}

	public function getAddonDependencyConfig(string $addonId): array
	{
		return $this->addonManager->getAddonDependencyConfig($addonId);
	}

	public function isAddonEnabled(string $addonId): bool
	{
		return $this->addonManager->isAddonEnabled($addonId);
	}

	public function getEnabledAddons(): array
	{
		return $this->addonManager->getEnabledAddons();
	}

	public function getVisibleEnabledAddons(): array
	{
		return $this->addonManager->getVisibleEnabledAddons();
	}

	public function getEnabledAddonsWithAdminSettings(): array
	{
		return $this->addonManager->getEnabledAddonsWithAdminSettings();
	}
}
