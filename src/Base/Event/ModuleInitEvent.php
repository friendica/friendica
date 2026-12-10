<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Base\Event;

/**
 * Allow modules to react on initialization.
 *
 * @internal
 */
final class ModuleInitEvent extends AbstractEvent
{
	public const NAME = 'friendica.module_init';

	/**
	 * @param class-string<\Friendica\Delivery\Module\BaseModule> $moduleClass
	 */
	public function __construct(private readonly string $moduleName, private readonly string $moduleClass)
	{
		parent::__construct(self::NAME);
	}

	public function getModuleName(): string
	{
		return $this->moduleName;
	}

	/**
	 * @return class-string<\Friendica\Delivery\Module\BaseModule>
	 */
	public function getModuleClass(): string
	{
		return $this->moduleClass;
	}
}
