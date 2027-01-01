<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\View;

use DOMElement;
use Friendica\Test\TemplateTestCase;

/** Tests which entries of the frio navbar are shown on small screens. */
class NavTemplateTest extends TemplateTestCase
{
	/** More icons don't fit next to the user menu on a 320px wide screen. */
	private const MAX_ICONS_ON_SMALL_SCREENS = 5;

	private const NAVBAR_ENTRY = '//nav[@id="topbar-first"]//li[contains(@class, "nav-segment")]';

	public function testOnlyFewIconsAreShownOnSmallScreens(): void
	{
		$icons = $this->elements($this->renderNav(), self::NAVBAR_ENTRY . '[not(contains(@class, "hidden-xs"))]');

		self::assertNotEmpty($icons);
		self::assertLessThanOrEqual(self::MAX_ICONS_ON_SMALL_SCREENS, count($icons));
	}

	public function testEntriesHiddenOnSmallScreensAreInTheUserMenu(): void
	{
		$html   = $this->renderNav();
		$hidden = $this->hrefs($html, self::NAVBAR_ENTRY . '[contains(@class, "hidden-xs")]/a');
		$menu   = $this->hrefs($html, '//ul[@id="nav-user-menu"]/li/a');

		self::assertNotEmpty($hidden);
		self::assertSame([], array_diff($hidden, $menu));
	}

	public function testCountersHiddenOnSmallScreensAreInTheUserMenu(): void
	{
		$html     = $this->renderNav();
		$counters = $this->elements($html, self::NAVBAR_ENTRY . '[contains(@class, "hidden-xs")]//span[contains(@class, "nav-notification")]');

		self::assertNotEmpty($counters);

		foreach ($counters as $counter) {
			// updateCounter() in main.js fills the element with this id and all elements with a class of the same name
			$this->element($html, sprintf('//ul[@id="nav-user-menu"]//span[contains(@class, "%s")]', $counter->getAttribute('id')));
		}
	}

	/** @return string[] */
	private function hrefs(string $html, string $query): array
	{
		return array_map(fn (DOMElement $link): string => $link->getAttribute('href'), $this->elements($html, $query));
	}

	/**
	 * Read from the template, so that the tests also cover entries that are added later.
	 *
	 * @return string[]
	 */
	private function navbarEntries(): array
	{
		$template = (string) file_get_contents($this->basePath() . '/view/theme/frio/templates/nav.tpl');
		preg_match_all('/{{if \$nav\.(\w+)}}\s*(?:<!--.*?-->\s*)?<li\b[^>]*\bnav-segment\b/', $template, $matches);

		self::assertContains('network', $matches[1]);

		// "back" is only shown to visitors, "channel" is never shown
		return array_diff($matches[1], ['back', 'channel']);
	}

	private function renderNav(): string
	{
		$nav = [];
		foreach ($this->navbarEntries() as $name) {
			$nav[$name] = [$name, $name, '', $name];
		}
		foreach (['all', 'mark', 'pause', 'resume'] as $action) {
			$nav['notifications'][$action] = ['notifications', $action, '', $action];
		}

		return $this->renderTemplate('nav.tpl', [
			'nav'      => $nav,
			'sel'      => array_fill_keys(array_keys($nav), ''),
			'userinfo' => ['icon' => 'avatar.png', 'name' => 'Alice', 'link' => ['profile/alice', 'Profile', '', 'My profile']],
		]);
	}
}
