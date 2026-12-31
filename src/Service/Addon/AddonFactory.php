<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Contracts\Addon\AddonBootstrap;

/**
 * Creates the object for an addon
 *
 * @internal
 */
final class AddonFactory
{
	/** Its presence makes a folder an addon that listens to events */
	public const BOOTSTRAP_FILE = 'bootstrap.php';

	/** @var array<string, AddonProxy> A bootstrap file must only be loaded once */
	private array $proxies = [];

	/** @var array<string, \Throwable> */
	private array $failures = [];

	public function __construct(private readonly string $addonPath) {}

	public function getAddonPath(): string
	{
		return $this->addonPath;
	}

	public function addonExists(string $addonId): bool
	{
		return is_file($this->getMainFile($addonId));
	}

	public function hasBootstrap(string $addonId): bool
	{
		return is_file($this->addonPath . '/' . $addonId . '/' . self::BOOTSTRAP_FILE);
	}

	/**
	 * Returns the file that holds the description of the addon
	 */
	public function getMainFile(string $addonId): string
	{
		return $this->addonPath . '/' . $addonId . '/' . ($this->hasBootstrap($addonId) ? self::BOOTSTRAP_FILE : $addonId . '.php');
	}

	/**
	 * @throws \UnexpectedValueException if the bootstrap file doesn't return an AddonBootstrap
	 * @throws \Throwable anything the bootstrap file throws
	 */
	public function create(string $addonId): ManagedAddon
	{
		if (isset($this->failures[$addonId])) {
			throw $this->failures[$addonId];
		}

		if (isset($this->proxies[$addonId])) {
			return $this->proxies[$addonId];
		}

		if (!$this->hasBootstrap($addonId)) {
			return new LegacyAddonProxy($addonId, $this->getMainFile($addonId));
		}

		$file = $this->getMainFile($addonId);

		try {
			// A scope of its own, so the file can't change the variables of this method
			$bootstrap = (static fn (string $file): mixed => require $file)($file);

			if (!$bootstrap instanceof AddonBootstrap) {
				throw new \UnexpectedValueException(sprintf('%s must return an instance of %s.', $file, AddonBootstrap::class));
			}
		} catch (\Throwable $th) {
			$this->failures[$addonId] = $th;

			throw $th;
		}

		return $this->proxies[$addonId] = new AddonProxy($bootstrap);
	}
}
