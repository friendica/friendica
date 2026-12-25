<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Core\Container;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * The services an addon has asked for, by their contract
 *
 * @internal
 */
final readonly class AddonContainer implements ContainerInterface
{
	/**
	 * @param array<class-string, class-string> $services  requested contract => service of the core
	 * @param array<class-string, object>       $instances Services that exist once per addon
	 */
	public function __construct(private Container $container, private array $services, private array $instances = []) {}

	public function get(string $id): object
	{
		if (!$this->has($id)) {
			throw new class (sprintf('No entry was found for "%s"', $id)) extends \RuntimeException implements NotFoundExceptionInterface {};
		}

		return $this->instances[$id] ?? $this->container->create($this->services[$id]);
	}

	public function has(string $id): bool
	{
		return isset($this->services[$id]);
	}
}
