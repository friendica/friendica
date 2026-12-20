<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Theme;

use Friendica\Core\Container;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * The part of the container a theme has asked for
 *
 * @internal
 */
final readonly class ThemeContainer implements ContainerInterface
{
	/**
	 * @param class-string[]              $services
	 * @param array<class-string, object> $instances Services that already exist and are handed out as they are
	 */
	public function __construct(private Container $container, private array $services, private array $instances = []) {}

	public function get(string $id): object
	{
		if (!$this->has($id)) {
			throw new class (sprintf('No entry was found for "%s"', $id)) extends \RuntimeException implements NotFoundExceptionInterface {};
		}

		return $this->instances[$id] ?? $this->container->create($id);
	}

	public function has(string $id): bool
	{
		return in_array($id, $this->services, true);
	}
}
