<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Addon\AddonBootstrap;

/**
 * Creates the object for an addon, depending on the files it ships
 *
 * @internal
 */
final class AddonFactory
{
	private const BOOTSTRAP_FILE = 'bootstrap.php';

	/** @var array<string, AddonProxy> A bootstrap file must only be loaded once */
	private array $proxies = [];

	public function __construct(private readonly string $addonPath) {}

	/**
	 * Returns the file that holds the description and the code of the addon
	 */
	public function getMainFile(string $addonId): string
	{
		$bootstrapFile = $this->addonPath . '/' . $addonId . '/' . self::BOOTSTRAP_FILE;

		return is_file($bootstrapFile) ? $bootstrapFile : $this->addonPath . '/' . $addonId . '/' . $addonId . '.php';
	}

	/**
	 * @throws \UnexpectedValueException if the bootstrap file doesn't return an AddonBootstrap
	 * @throws \Throwable anything the bootstrap file throws
	 */
	public function create(string $addonId): Addon
	{
		if (isset($this->proxies[$addonId])) {
			return $this->proxies[$addonId];
		}

		$file = $this->getMainFile($addonId);

		if (basename($file) !== self::BOOTSTRAP_FILE) {
			return new LegacyAddonProxy($addonId, $file);
		}

		$bootstrap = require $file;

		if (!$bootstrap instanceof AddonBootstrap) {
			throw new \UnexpectedValueException(sprintf('%s must return an instance of %s.', $file, AddonBootstrap::class));
		}

		return $this->proxies[$addonId] = new AddonProxy($bootstrap);
	}
}
