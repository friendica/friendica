<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Core\Hook;
use Friendica\Core\Hooks\HookEventBridge;
use Friendica\Core\Theme;
use Friendica\DI;
use Friendica\Event\ContactPhotoMenuEvent;
use Friendica\Event\DisplayItemEvent;
use Friendica\Event\ItemPhotoMenuEvent;
use Friendica\Event\NavInfoEvent;
use Friendica\Event\PreparePostEndEvent;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the theme frio does with the events it listens to.
 *
 * The behaviour stays the same as before the hooks of the theme were replaced by the listeners of its bootstrap.
 */
class FrioHooksTest extends FixtureTestCase
{
	private const USER_ID = 1042; // Local user from api.fixture.php.

	private const THEME_FILE = 'view/theme/frio/theme.php';

	protected function setUp(): void
	{
		parent::setUp();

		/** @var \Friendica\Core\Event\EventDispatcher */
		$eventDispatcher = DI::eventDispatcher();
		foreach (HookEventBridge::getStaticSubscribedEvents() as $eventName => $method) {
			$eventDispatcher->addListener($eventName, [HookEventBridge::class, $method]);
		}

		Theme::install('frio');
		Hook::loadHooks();
		DI::themeHelper()->bootThemes($eventDispatcher);
		DI::appHelper()->setCurrentTheme('frio');
	}

	protected function tearDown(): void
	{
		Theme::uninstall('frio');
		Hook::loadHooks();
		parent::tearDown();
	}

	private function logIn(): void
	{
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::USER_ID);
	}

	public function testInstallRegistersNoHooksForTheTheme(): void
	{
		$this->assertSame([], DI::dba()->selectToArray('hook', ['hook'], ['file' => self::THEME_FILE]));
		$this->assertContains('frio', Theme::getAllowedList());
	}

	public function testUninstallRemovesTheTheme(): void
	{
		Theme::uninstall('frio');

		$this->assertSame([], DI::dba()->selectToArray('hook', ['hook'], ['file' => self::THEME_FILE]));
		$this->assertNotContains('frio', Theme::getAllowedList());
	}

	public function testInstallRemovesRowsOfAnOlderHookBasedVersion(): void
	{
		Hook::register('item_photo_menu', self::THEME_FILE, 'frio_item_photo_menu');

		Theme::install('frio');

		$this->assertSame([], DI::dba()->selectToArray('hook', ['hook'], ['file' => self::THEME_FILE]));
	}

	public function testStaleHookRowsOfTheThemeAreNotCalled(): void
	{
		Hook::register('item_photo_menu', self::THEME_FILE, 'zzfrio_stale_hook');
		Hook::loadHooks();

		if (!function_exists('zzfrio_stale_hook')) {
			eval('function zzfrio_stale_hook(&$data) { $data["menu"]["stale"] = "called"; }');
		}

		$event = DI::eventDispatcher()->dispatch(new ItemPhotoMenuEvent(['id' => 1], ['profile' => 'profile/nick']));

		$this->assertSame(['profile' => 'profile/nick'], $event->getMenuArray());

		Hook::delete(['file' => self::THEME_FILE]);
	}

	public function testItemPhotoMenuOpensTheMessageInAModal(): void
	{
		$event = DI::eventDispatcher()->dispatch(new ItemPhotoMenuEvent(['id' => 1], [
			'pm'      => 'message/new/42',
			'profile' => 'profile/nick',
		]));

		$this->assertSame([
			'pm'      => "javascript:addToModal('message/new/42'); return false;",
			'profile' => 'profile/nick',
		], $event->getMenuArray());
	}

	public function testContactPhotoMenuOpensTheMessageInAModalAndKeepsDfrnLinksInTheTab(): void
	{
		$menu = [
			'status'  => ['Status', 'https://example.test/status', true],
			'profile' => ['Profile', 'https://example.test/profile', true],
			'photos'  => ['Photos', 'https://example.test/photos', true],
			'pm'      => ['Message', 'message/new/42', false],
			'other'   => ['Other', 'https://example.test/other', true],
		];

		$dfrn = DI::eventDispatcher()->dispatch(new ContactPhotoMenuEvent(['id' => 42, 'network' => 'dfrn'], $menu))->getMenu();
		$apub = DI::eventDispatcher()->dispatch(new ContactPhotoMenuEvent(['id' => 42, 'network' => 'apub'], $menu))->getMenu();

		$this->assertFalse($dfrn['status'][2]);
		$this->assertFalse($dfrn['profile'][2]);
		$this->assertFalse($dfrn['photos'][2]);
		$this->assertTrue($dfrn['other'][2]);
		$this->assertSame('modal', $dfrn['pm'][3]);

		$this->assertTrue($apub['status'][2]);
		$this->assertTrue($apub['profile'][2]);
		$this->assertTrue($apub['photos'][2]);
		$this->assertSame('modal', $apub['pm'][3]);
	}

	public function testContactPhotoMenuLeavesAMessageLinkToOtherContactsAlone(): void
	{
		$menu = ['pm' => ['Message', 'message/new/7', false]];

		$result = DI::eventDispatcher()->dispatch(new ContactPhotoMenuEvent(['id' => 42, 'network' => 'apub'], $menu))->getMenu();

		$this->assertArrayNotHasKey(3, $result['pm']);
	}

	public function testPhotoLinksOfFriendicaPointToThePhotoFile(): void
	{
		$html = '<a href="https://example.test/photos/nick/image/abc123" class="x"><img src="https://example.test/photo/abc123-1"></a>'
			. '<a href="https://example.test/other">other</a>';

		$result = DI::eventDispatcher()->dispatch(new PreparePostEndEvent(['id' => 1], $html))->getHtml();

		$this->assertStringContainsString('href="https://example.test/photo/abc123"', $result);
		$this->assertStringNotContainsString('/photos/nick/image/abc123', $result);
		$this->assertStringContainsString('<a href="https://example.test/other">other</a>', $result);
	}

	public function testNavInfoIsKeptForAnonymousVisitors(): void
	{
		$event = DI::eventDispatcher()->dispatch(new NavInfoEvent('banner', ['nav' => 1], 'site', null));

		$this->assertSame('banner', $event->getBanner());
		$this->assertSame(['nav' => 1], $event->getNavArray());
		$this->assertNull($event->getUserinfoArray());
	}

	public function testNavInfoShowsTheLocalUser(): void
	{
		$this->logIn();

		$event = DI::eventDispatcher()->dispatch(new NavInfoEvent('banner', ['nav' => 1], 'site', null));

		$userinfo = $event->getUserinfoArray();
		$this->assertIsArray($userinfo);
		$this->assertNotEmpty($userinfo['name']);
		$this->assertNotEmpty($userinfo['icon']);
		$this->assertStringContainsString('/profile/', $userinfo['link'][0]);
		$this->assertSame('Profile', $userinfo['link'][1]);
		$this->assertSame(['nav' => 1], $event->getNavArray());
	}

	public function testNavInfoShowsTheHomeOfAGuest(): void
	{
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('visitor_id', 3049);

		$event = DI::eventDispatcher()->dispatch(new NavInfoEvent('banner', ['nav' => 1], 'site', null));

		$this->assertSame('Guest', $event->getNavArray()['remote']);
		$this->assertSame('Remote user', $event->getUserinfoArray()['name']);
		// The fixture contact 3049 has no baseurl, so the links back to the home instance of the guest are not set.
		$this->assertArrayNotHasKey('back', $event->getNavArray());
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: bool, 2: bool}>
	 */
	public static function displayItemProvider(): array
	{
		return [
			'parent post of ActivityPub' => [['gravity' => 0, 'network' => 'apub', 'uid' => 0, 'self' => false, 'mention' => false], true, true],
			'parent post of another net' => [['gravity' => 0, 'network' => 'dfrn', 'uid' => 0, 'self' => false, 'mention' => false], true, false],
			'own post'                   => [['gravity' => 0, 'network' => 'apub', 'uid' => 0, 'self' => true, 'mention' => false], false, false],
			'mentioned post'             => [['gravity' => 0, 'network' => 'apub', 'uid' => 0, 'self' => false, 'mention' => true], false, true],
			'comment'                    => [['gravity' => 6, 'network' => 'apub', 'uid' => 0, 'self' => false, 'mention' => false], false, false],
			'post of another local user' => [['gravity' => 0, 'network' => 'apub', 'uid' => 7, 'self' => false, 'mention' => false], false, false],
			'post of the local user'     => [['gravity' => 0, 'network' => 'apub', 'uid' => 1042, 'self' => false, 'mention' => false], true, true],
		];
	}

	#[DataProvider('displayItemProvider')]
	public function testDisplayItemAddsTheThreadActionsForLoggedInUsers(array $item, bool $follow, bool $complete): void
	{
		$this->logIn();

		$item += ['id' => 5, 'uri-id' => 55];

		$output = DI::eventDispatcher()->dispatch(new DisplayItemEvent($item, []))->getTemplateDataArray();

		if ($follow) {
			$this->assertSame('follow_thread', $output['follow_thread']['menu']);
			$this->assertSame('doFollowThread(5);', $output['follow_thread']['action']);
		} else {
			$this->assertSame([], $output['follow_thread']);
		}

		if ($complete) {
			$this->assertSame('complete_thread', $output['complete_thread']['menu']);
			$this->assertSame('doCompleteThread(55);', $output['complete_thread']['action']);
		} else {
			$this->assertSame([], $output['complete_thread']);
		}
	}

	public function testDisplayItemAddsNoThreadActionsForAnonymousVisitors(): void
	{
		$item = ['id' => 5, 'uri-id' => 55, 'gravity' => 0, 'network' => 'apub', 'uid' => 0, 'self' => false, 'mention' => false];

		$output = DI::eventDispatcher()->dispatch(new DisplayItemEvent($item, []))->getTemplateDataArray();

		$this->assertSame([], $output['follow_thread']);
		$this->assertSame([], $output['complete_thread']);
	}

	public function testTheHooksOfFrioDoNothingWhenAnotherThemeIsInUse(): void
	{
		DI::appHelper()->setCurrentTheme('vier');

		$event = DI::eventDispatcher()->dispatch(new ItemPhotoMenuEvent(['id' => 1], ['pm' => 'message/new/42']));

		$this->assertSame(['pm' => 'message/new/42'], $event->getMenuArray());
	}
}
