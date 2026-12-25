<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FriendicaThemes\Frio;

use Friendica\Base\App\Mode;
use Friendica\Delivery\Http\Page;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleSessions;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\DI;
use Friendica\Base\Event\ContactPhotoMenuEvent;
use Friendica\Base\Event\DisplayItemEvent;
use Friendica\Base\Event\ItemPhotoMenuEvent;
use Friendica\Base\Event\NavInfoEvent;
use Friendica\Base\Event\PreparePostEndEvent;
use Friendica\Delivery\Theme\Event\ThemeStartEvent;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/FrioTheme.php';

/**
 * What the deprecated `frio_*` functions of theme.php do, for child themes that call them in hooks of their own.
 * The work is done by the listeners of FrioTheme, this class only translates the data of the hooks.
 *
 * @internal Remove together with the functions
 */
final class DeprecatedHooks
{
	private static ?FrioTheme $theme = null;

	/**
	 * An instance of frio that works although frio is not the theme in use
	 */
	private static function theme(): FrioTheme
	{
		if (self::$theme === null) {
			$theme = new FrioTheme();
			$theme->initTheme(new ThemeStartEvent(self::container()));
			self::$theme = $theme;
		}

		return self::$theme;
	}

	private static function container(): ContainerInterface
	{
		return new class () implements ContainerInterface {
			public function get(string $id): object
			{
				return match ($id) {
					LoggerInterface::class               => DI::logger(),
					IManageConfigValues::class           => DI::config(),
					IManagePersonalConfigValues::class   => DI::pConfig(),
					IHandleUserSessions::class           => DI::userSession(),
					IHandleSessions::class               => DI::session(),
					L10n::class                          => DI::l10n(),
					Mode::class                          => DI::mode(),
					Page::class                          => DI::page(),
					\Friendica\Base\App\AppHelper::class => DI::appHelper(),
					default                              => throw new \InvalidArgumentException('FrioTheme does not ask for ' . $id),
				};
			}

			public function has(string $id): bool
			{
				return true;
			}
		};
	}

	public static function preparePage(): void
	{
		self::theme()->initPage();
	}

	/** @param array<string, mixed> $data */
	public static function itemPhotoLinks(array &$data): void
	{
		$event = new PreparePostEndEvent($data['item'] ?? [], (string) $data['html']);
		self::theme()->onPreparePostEnd($event);
		$data['html'] = $event->getHtml();
	}

	/** @param array<string, mixed> $data */
	public static function itemPhotoMenu(array &$data): void
	{
		$event = new ItemPhotoMenuEvent($data['item'] ?? [], $data['menu']);
		self::theme()->onItemPhotoMenu($event);
		$data['menu'] = $event->getMenuArray();
	}

	/** @param array<string, mixed> $data */
	public static function contactPhotoMenu(array &$data): void
	{
		$event = new ContactPhotoMenuEvent($data['contact'], $data['menu']);
		self::theme()->onContactPhotoMenu($event);
		$data['menu'] = $event->getMenu();
	}

	/** @param array<string, mixed> $data */
	public static function remoteNav(array &$data): void
	{
		$event = new NavInfoEvent((string) ($data['banner'] ?? ''), $data['nav'] ?? [], (string) ($data['sitelocation'] ?? ''), $data['userinfo'] ?? null);
		self::theme()->onNavInfo($event);
		$data['nav'] = $event->getNavArray();

		if ($event->getUserinfoArray() !== null) {
			$data['userinfo'] = $event->getUserinfoArray();
		}
	}

	/** @param array<string, mixed> $data */
	public static function displayItem(array &$data): void
	{
		$event = new DisplayItemEvent($data['item'], $data['output'] ?? []);
		self::theme()->onDisplayItem($event);
		$data['output'] = $event->getTemplateDataArray();
	}
}
