<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Dice\Dice;
use Friendica\Base\App\Arguments;
use Friendica\Delivery\Http\Router;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Media\Photo;
use Friendica\Delivery\Module\FriendSuggest;
use Friendica\Delivery\Module\Groups\Discover;
use Friendica\Delivery\Module\Moderation\Reports;
use Friendica\Delivery\Module\Profile\Photos;
use Friendica\Delivery\Module\Register;
use Friendica\Delivery\Module\Search\Acl;
use Friendica\Delivery\Module\User\Import;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use ReflectionMethod;

/**
 * Pages whose hand written queries page, count or compare against a date
 */
final class PortableSqlPagesTest extends FixtureTestCase
{
	private const UID = 1042;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	protected function tearDown(): void
	{
		unset($_GET['page'], $_GET['pagename'], $_POST['register_type'], $_POST['nickname'], $_POST['username'], $_REQUEST['username'], $_REQUEST['form_security_token']);

		parent::tearDown();
	}

	public function testFriendSuggestOffersOnlyContactsWithNotifyEndpoint(): void
	{
		$this->insertContact(9000, ['name' => 'Target person', 'notify' => 'https://remote.example/notify/9000']);
		$this->insertContact(9001, ['name' => 'Reachable person', 'notify' => 'https://remote.example/notify/9001']);
		$this->insertContact(9002, ['name' => 'Unreachable person', 'notify' => '']);
		// The page is addressed with the public contact of the person
		DBA::insert('contact', ['id' => 9003, 'uid' => 0, 'url' => 'https://remote.example/contact/9000', 'nurl' => 'http://remote.example/contact/9000', 'uri-id' => DBA::selectFirst('contact', ['uri-id'], ['id' => 9000])['uri-id']]);

		$html = $this->content(FriendSuggest::class, 'fsuggest/9003', ['contact' => '9003']);

		self::assertStringContainsString('Reachable person', $html);
		self::assertStringNotContainsString('Unreachable person', $html);
	}

	public function testGroupDiscoveryIsPaged(): void
	{
		DBA::insert('gserver', ['id' => 9010, 'url' => 'https://remote.example', 'nurl' => 'http://remote.example', 'blocked' => false, 'created' => DateTimeFormat::utcNow()]);
		$this->insertContact(9010, ['uid' => 0, 'gsid' => 9010, 'failed' => false, 'name' => 'Discoverable group', 'about' => '', 'contact-type' => Contact::TYPE_COMMUNITY]);

		self::assertStringContainsString('Discoverable group', $this->content(Discover::class, 'groups/discover'));

		$_GET['page'] = 2;
		self::assertStringNotContainsString('Discoverable group', $this->content(Discover::class, 'groups/discover'));
	}

	public function testReportOverviewIsPaged(): void
	{
		DI::config()->set('config', 'admin_email', 'admin@example.org');
		DBA::update('user', ['email' => 'admin@example.org'], ['uid' => self::UID]);
		for ($i = 10; $i < 21; $i++) {
			DBA::insert('report', ['reporter-id' => 3044, 'cid' => 3043, 'status' => 0, 'comment' => 'report-' . $i, 'created' => '2020-01-01 00:00:' . $i]);
		}

		$first = $this->content(Reports::class, 'moderation/reports');
		self::assertStringContainsString('report-20', $first);
		self::assertStringNotContainsString('report-10', $first);

		$_GET['page'] = 2;
		$second       = $this->content(Reports::class, 'moderation/reports');
		self::assertStringContainsString('report-10', $second);
		self::assertStringNotContainsString('report-20', $second);
	}

	public function testProfilePhotosArePaged(): void
	{
		$this->insertPhoto('profileresource', 'Holiday');
		$parameters = ['nickname' => 'selfcontact'];

		self::assertStringContainsString('profileresource', $this->content(Photos::class, 'profile/selfcontact/photos', $parameters));

		$_GET['page'] = 2;
		self::assertStringNotContainsString('profileresource', $this->content(Photos::class, 'profile/selfcontact/photos', $parameters));
	}

	public function testPhotoAlbumIsPaged(): void
	{
		$this->insertPhoto('albumresource', 'Holiday');
		require_once __DIR__ . '/../../../mod/photos.php';
		$path = 'photos/selfcontact/album/' . bin2hex('Holiday');
		$this->useQuery($path);

		self::assertStringContainsString('albumresource', (string) photos_content());

		$_GET['page'] = 2;
		self::assertStringNotContainsString('albumresource', (string) photos_content());
	}

	public function testMessageListIsPaged(): void
	{
		require_once __DIR__ . '/../../../mod/message.php';
		foreach ([10, 11, 12] as $i) {
			DBA::insert('mail', ['uid' => self::UID, 'contact-id' => 3044, 'title' => 'mail-' . $i, 'parent-uri' => 'urn:mail:' . $i, 'uri' => 'urn:mail:' . $i, 'created' => '2020-01-01 00:00:' . $i]);
		}

		self::assertSame(['mail-12', 'mail-11'], array_column(get_messages(self::UID, 0, 2), 'title'));
		self::assertSame(['mail-10'], array_column(get_messages(self::UID, 2, 2), 'title'));
	}

	public function testAclCircleSearchIsPaged(): void
	{
		foreach ([9200 => 'paged-a', 9201 => 'paged-b'] as $id => $name) {
			DBA::insert('group', ['id' => $id, 'uid' => self::UID, 'name' => $name]);
			DBA::insert('group_member', ['gid' => $id, 'contact-id' => 3044]);
		}
		$module = $this->module(Acl::class, 'search/acl');
		$search = new ReflectionMethod($module, 'regularContactSearch');

		$result = $search->invoke($module, ['search' => 'paged-', 'start' => 1, 'count' => 1], Acl::TYPE_MENTION_CIRCLE);

		self::assertSame(['paged-b'], array_column($result['items'], 'name'));
	}

	public function testRegistrationPageHonoursDailyLimit(): void
	{
		$this->limitRegistrations();
		$_REQUEST['username'] = 'newcomer';

		DBA::update('user', ['register_date' => DateTimeFormat::utc('now - 2 days')], ['uid' => self::UID]);
		self::assertStringContainsString('newcomer', $this->content(Register::class, 'register'));

		DBA::update('user', ['register_date' => DateTimeFormat::utcNow()], ['uid' => self::UID]);
		self::assertSame('', $this->content(Register::class, 'register'));
	}

	public function testRegistrationIsDroppedAboveDailyLimit(): void
	{
		$this->limitRegistrations();
		DI::session()->clear();
		DBA::update('user', ['register_date' => DateTimeFormat::utcNow()], ['uid' => self::UID]);
		$users  = DBA::count('user');
		$module = $this->module(Register::class, 'register');

		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('register');

		$_POST = ['register_type' => '', 'nickname' => 'newcomer', 'username' => 'newcomer'];
		(new ReflectionMethod($module, 'post'))->invoke($module, []);

		self::assertSame($users, DBA::count('user'));
	}

	public function testImportIsRefusedAboveDailyLimit(): void
	{
		$this->limitRegistrations();
		DBA::update('user', ['register_date' => DateTimeFormat::utcNow()], ['uid' => self::UID]);

		self::assertStringContainsString('exceeded', $this->content(Import::class, 'user/import') . implode('', DI::sysmsg()->flushNotices()));

		$module = $this->module(Import::class, 'user/import');
		$this->expectException(ForbiddenException::class);
		(new ReflectionMethod($module, 'post'))->invoke($module, []);
	}

	private function limitRegistrations(): void
	{
		DI::config()->set('config', 'register_policy', Register::OPEN);
		DI::config()->set('system', 'max_daily_registrations', 1);
	}

	private function insertContact(int $id, array $fields): void
	{
		DBA::insert('item-uri', ['uri' => 'https://remote.example/contact/' . $id, 'guid' => 'contact-' . $id]);
		DBA::insert('contact', $fields + [
			'id'      => $id,
			'uri-id'  => DBA::lastInsertId(),
			'uid'     => self::UID,
			'url'     => 'https://remote.example/contact/' . $id,
			'nurl'    => 'http://remote.example/contact/' . $id,
			'network' => Protocol::DFRN,
			'blocked' => false,
			'pending' => false,
		]);
	}

	private function insertPhoto(string $resourceId, string $album): void
	{
		DBA::insert('photo', ['uid' => self::UID, 'resource-id' => $resourceId, 'album' => $album, 'type' => 'image/png', 'photo-type' => Photo::DEFAULT, 'data' => '', 'created' => DateTimeFormat::utcNow()]);
	}

	private function useQuery(string $path): void
	{
		$_GET['pagename'] = $path;
		$server           = ['REQUEST_METHOD' => Router::GET, 'QUERY_STRING' => 'pagename=' . $path] + $_SERVER;

		$this->dice = $this->dice->addRule(Arguments::class, [
			'instanceOf' => Arguments::class,
			'call'       => [['determine', [$server, $_GET], Dice::CHAIN_CALL]],
		]);
		DI::init($this->dice);
	}

	private function module(string $class, string $path, array $parameters = []): object
	{
		$this->useQuery($path);

		return DI::getDice()->create($class, [$_SERVER, $parameters]);
	}

	private function content(string $class, string $path, array $parameters = []): string
	{
		$module = $this->module($class, $path, $parameters);

		return (new ReflectionMethod($module, 'content'))->invoke($module, []);
	}
}
