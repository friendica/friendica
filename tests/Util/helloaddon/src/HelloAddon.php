<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FriendicaAddons\HelloAddon;

use Friendica\Addon\AddonBootstrap;
use Friendica\Addon\Event\AddonStartEvent;
use Friendica\Addon\InstallableAddon;
use Friendica\Addon\JobProvider;
use Friendica\Event\PageEndEvent;
use Psr\Log\LoggerInterface;

class HelloAddon implements AddonBootstrap, InstallableAddon, JobProvider
{
	private LoggerInterface $logger;

	public function getRequiredDependencies(): array
	{
		return [LoggerInterface::class];
	}

	public function getSubscribedEvents(): array
	{
		return [PageEndEvent::NAME => 'onPageEnd'];
	}

	public function initAddon(AddonStartEvent $event): void
	{
		$this->logger = $event->getContainer()->get(LoggerInterface::class);
	}

	public function getJobs(): array
	{
		return ['greet' => 'greet'];
	}

	public function greet(string $name): void
	{
		$this->logger->info('Hello, ' . $name);
	}

	public function install(): void
	{
		$this->logger->info('HelloAddon installed');
	}

	public function uninstall(): void
	{
		$this->logger->info('HelloAddon uninstalled');
	}

	public function onPageEnd(PageEndEvent $event): void
	{
		$event->setHtml($event->getHtml() . '<p>Hello, World!</p>');
	}
}
