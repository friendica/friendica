<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Dice\Dice;
use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Router;
use Friendica\BaseModule;
use Friendica\Content\Conversation\StatusEditor;
use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\ItemURI;
use Friendica\Model\Photo;
use Friendica\Model\Profile;
use Friendica\Model\User;
use Friendica\Module\Contact\Advanced;
use Friendica\Module\Contact\Follow;
use Friendica\Module\Contact\Profile as ContactProfile;
use Friendica\Module\Contact\Unfollow;
use Friendica\Module\FollowConfirm;
use Friendica\Module\Notifications\Introductions;
use Friendica\Module\Notifications\Notification;
use Friendica\Module\Post\Edit;
use Friendica\Module\Profile\Photos;
use Friendica\Module\Profile\Schedule;
use Friendica\Module\User\Delegation;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\Strings;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

/**
 * A form that changes data is only processed with a valid form security token
 */
final class FormSecurityTokenTest extends FixtureTestCase
{
	private const UID            = 1042; // Local user from api.fixture.php
	private const CHILD_UID      = 1043;
	private const SELF_CONTACT   = 3042;
	private const FRIEND_CONTACT = 3046; // mutualcontact of the local user
	private const FRIEND_PUBLIC  = 3047;
	private const FRIEND_URL     = 'https://friendica.local/profile/mutualcontact';
	private const FOLLOW_URL     = 'http://friendica.local/profile/othercontact';
	private const FOLLOWER       = 3050;
	private const INTRO_ID       = 1;
	private const DELAYED_ID     = 1;
	private const POST_ID        = 1501;
	private const ALBUM          = 'album';
	private const PHOTO          = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
		DI::session()->set('nickname', 'selfcontact');
		DI::session()->set('my_address', 'https://friendica.local/profile/selfcontact');
		DI::session()->set('photo_return', 'photos/selfcontact');

		require_once 'mod/photos.php';
	}

	protected function tearDown(): void
	{
		DI::session()->clear();
		$_REQUEST = [];
		$_POST    = [];

		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{class-string<BaseModule>, string, array, array, string, string, \Closure(): mixed, mixed, mixed}>
	 */
	public static function dataModules(): iterable
	{
		$intro = static fn (): bool => DBA::exists('intro', ['id' => self::INTRO_ID]);

		yield 'advanced contact settings' => [
			Advanced::class, 'contact/' . self::FRIEND_CONTACT . '/advanced', ['id' => self::FRIEND_CONTACT],
			['name' => 'Changed', 'url' => self::FRIEND_URL], 'contact_action', 'contact/' . self::FRIEND_CONTACT . '/advanced',
			static fn (): string => Contact::getById(self::FRIEND_CONTACT, ['name'])['name'], 'Mutual contact', 'Changed',
		];
		yield 'contact settings' => [
			ContactProfile::class, 'contact/' . self::FRIEND_PUBLIC, ['id' => self::FRIEND_PUBLIC],
			['info' => 'Changed'], 'contact_action', 'contact/' . self::FRIEND_PUBLIC,
			static fn (): string => (string) Contact::getById(self::FRIEND_CONTACT, ['info'])['info'], '', 'Changed',
		];
		yield 'unfollow' => [
			Unfollow::class, 'contact/unfollow', [],
			['url' => self::FRIEND_URL], 'contact_action', 'contact/unfollow?url=' . urlencode(self::FRIEND_URL),
			self::getFriendRelation(...), Contact::FRIEND, Contact::FOLLOWER,
		];
		yield 'approve a follower' => [
			FollowConfirm::class, 'follow_confirm', [],
			['intro_id' => self::INTRO_ID], 'contact_action', 'notifications/intros',
			static fn (): bool => (bool) Contact::getById(self::FOLLOWER, ['pending'])['pending'], true, false,
		];
		yield 'discard a contact request' => [
			Notification::class, 'notification/' . self::INTRO_ID, ['id' => self::INTRO_ID],
			['submit' => 'discard'], 'contact_action', 'notifications/intros',
			$intro, true, false,
		];
		yield 'switch the account' => [
			Delegation::class, 'delegation', [],
			['identity' => self::CHILD_UID], 'delegation', 'delegation',
			static fn (): int => (int) DI::userSession()->getLocalUserId(), self::UID, self::CHILD_UID,
		];
		yield 'delete a scheduled post' => [
			Schedule::class, 'profile/selfcontact/schedule', ['nickname' => 'selfcontact'],
			['delete' => self::DELAYED_ID], 'profile_schedule', 'profile/selfcontact/schedule',
			static fn (): bool => DBA::exists('delayed-post', ['id' => self::DELAYED_ID]), true, false,
		];
		yield 'upload a photo' => [
			Photos::class, 'profile/selfcontact/photos', ['nickname' => 'selfcontact'],
			['newalbum' => 'upload'], 'photos', 'profile/selfcontact/photos',
			static fn (): bool => DBA::exists('photo', ['uid' => self::UID, 'album' => 'upload']), false, true,
		];
	}

	#[DataProvider('dataModules')]
	public function testModuleNeedsAValidToken(string $class, string $path, array $parameters, array $body, string $type, string $errorPath, \Closure $state, mixed $before, mixed $after): void
	{
		$this->createData();
		self::assertSame($before, $state());

		foreach (['', time() . '.0123456789abcdef', BaseModule::getFormSecurityToken('other_form')] as $token) {
			self::assertSame($errorPath, $this->post($class, $path, $parameters, $body, $token));
			self::assertSame($before, $state());
		}

		$this->post($class, $path, $parameters, $body, BaseModule::getFormSecurityToken($type));
		self::assertSame($after, $state());
	}

	public static function dataPhotoRequests(): iterable
	{
		$album = static fn (): string => (string) (DBA::selectFirst('photo', ['album'], ['resource-id' => self::PHOTO])['album'] ?? '');

		yield 'rename an album' => ['photos/selfcontact/album/' . bin2hex(self::ALBUM), ['albumname' => 'renamed'], $album, 'renamed'];
		yield 'move a photo' => ['photos/selfcontact/image/' . self::PHOTO, ['albname' => 'moved', 'desc' => ''], $album, 'moved'];
		yield 'delete a photo' => ['photos/selfcontact/image/' . self::PHOTO, ['delete' => 'delete'], $album, ''];
	}

	#[DataProvider('dataPhotoRequests')]
	public function testPhotoPageNeedsAValidToken(string $path, array $body, \Closure $state, string $after): void
	{
		$this->createData();
		$_POST = $body;

		foreach (['', time() . '.0123456789abcdef'] as $token) {
			self::assertSame('profile/selfcontact/photos', $this->request($path, $token, photos_post(...)));
			self::assertSame(self::ALBUM, $state());
		}

		$this->request($path, BaseModule::getFormSecurityToken('photos'), photos_post(...));
		self::assertSame($after, $state());
	}

	public static function dataForms(): iterable
	{
		yield 'advanced contact settings' => [Advanced::class, 'contact/' . self::FRIEND_CONTACT . '/advanced', ['id' => self::FRIEND_CONTACT], [], 'contact_action'];
		yield 'contact settings' => [ContactProfile::class, 'contact/' . self::FRIEND_PUBLIC, ['id' => self::FRIEND_PUBLIC], [], 'contact_action'];
		yield 'follow' => [Follow::class, 'contact/follow', [], ['binurl' => bin2hex(self::FOLLOW_URL)], 'contact_action'];
		yield 'unfollow' => [Unfollow::class, 'contact/unfollow', [], ['url' => self::FRIEND_URL], 'contact_action'];
		yield 'switch the account' => [Delegation::class, 'delegation', [], [], 'delegation'];
		yield 'edit a post' => [Edit::class, 'post/' . self::POST_ID . '/edit', ['post_id' => self::POST_ID], [], 'action'];
	}

	#[DataProvider('dataForms')]
	public function testFormHasAValidToken(string $class, string $path, array $parameters, array $query, string $type): void
	{
		$this->createData();

		$this->assertFormToken($type, $this->show($class, $path, $parameters, $query));
	}

	public function testStatusEditorHasAValidToken(): void
	{
		$this->assertFormToken('action', $this->dice->create(StatusEditor::class)->renderEditor());
	}

	public function testContactRequestFormsHaveAValidToken(): void
	{
		$this->createData();

		$page = $this->show(Introductions::class, 'notifications/intros', [], []);

		// One form to ignore or discard the request and one to approve it
		self::assertSame(substr_count($page, 'method="post"'), preg_match_all('/name="form_security_token" value="([^"]+)"/', $page, $matches));
		self::assertCount(2, $matches[1]);

		foreach ($matches[1] as $token) {
			$_REQUEST['form_security_token'] = $token;
			self::assertTrue(BaseModule::checkFormSecurityToken('contact_action'));
		}
	}

	public function testPhotoMenuOnlySkipsTheConfirmationWithAToken(): void
	{
		$friend   = Contact::getById(self::FRIEND_CONTACT);
		$stranger = ['uid' => 0, 'rel' => Contact::NOTHING, 'pending' => false] + $friend;

		self::assertStringEndsWith('&auto=1&t=token', Contact::photoMenu($friend, self::UID, 'token')['unfollow'][1]);
		self::assertStringEndsWith('&auto=1&t=token', Contact::photoMenu($stranger, self::UID, 'token')['follow'][1]);
		self::assertStringNotContainsString('auto', Contact::photoMenu($friend, self::UID)['unfollow'][1]);
		self::assertStringNotContainsString('auto', Contact::photoMenu($stranger, self::UID)['follow'][1]);
	}

	public function testProfileSidebarOnlySkipsTheConfirmationWithAToken(): void
	{
		DI::session()->set('my_url', 'https://friendica.local/profile/selfcontact');

		$profile = ['uid' => 0, 'nurl' => Strings::normaliseLink(self::FRIEND_URL)] + User::getOwnerDataById(self::UID);
		$profile = ['url' => self::FRIEND_URL, 'uri-id' => Contact::getById(self::FRIEND_PUBLIC, ['uri-id'])['uri-id']] + $profile;

		self::assertStringContainsString('&amp;auto=1&amp;t=token', Profile::getVCardHtml($profile, false, false, formSecurityToken: 'token'));
		self::assertStringNotContainsString('&amp;t=', Profile::getVCardHtml($profile, false, false));

		// A visitor from another server is sent to that server
		DI::session()->remove('uid');
		self::assertStringNotContainsString('&amp;t=', Profile::getVCardHtml($profile, false, false, formSecurityToken: 'token'));
	}

	public function testUnfollowLinkWithoutAValidTokenShowsTheForm(): void
	{
		$page = $this->show(Unfollow::class, 'contact/unfollow', [], ['url' => self::FRIEND_URL, 'auto' => '1']);

		self::assertStringContainsString('name="url" value="' . self::FRIEND_URL . '"', preg_replace('/ (id|type)="[^"]*"/', '', $page));
		self::assertSame(Contact::FRIEND, self::getFriendRelation());
	}

	public function testUnfollowLinkWithAValidTokenIsProcessed(): void
	{
		$query = ['url' => self::FRIEND_URL, 'auto' => '1', 't' => BaseModule::getFormSecurityToken('contact_action')];

		self::assertSame('contact/' . self::FRIEND_PUBLIC, $this->request('contact/unfollow', '', fn (): string => $this->show(Unfollow::class, 'contact/unfollow', [], $query), ['t' => $query['t']]));
		self::assertSame(Contact::FOLLOWER, self::getFriendRelation());
	}

	public static function dataUnfollowWithoutAContact(): iterable
	{
		yield 'cancel' => [['url' => self::FRIEND_URL, 'cancel' => 'Cancel']];
		yield 'empty url' => [['url' => '']];
	}

	#[DataProvider('dataUnfollowWithoutAContact')]
	public function testUnfollowWithoutAContactChangesNothing(array $body): void
	{
		self::assertSame('contact', $this->post(Unfollow::class, 'contact/unfollow', [], $body, BaseModule::getFormSecurityToken('contact_action')));
		self::assertSame(Contact::FRIEND, self::getFriendRelation());
	}

	private function assertFormToken(string $type, string $page): void
	{
		self::assertSame(1, preg_match('/name="form_security_token" value="([^"]+)"/', $page, $matches));

		$_REQUEST['form_security_token'] = $matches[1];
		self::assertTrue(BaseModule::checkFormSecurityToken($type));
	}

	private static function getFriendRelation(): int
	{
		return Contact::getById(self::FRIEND_CONTACT, ['rel'])['rel'];
	}

	private function createData(): void
	{
		$dba = DI::dba();
		$dba->insert('user', ['uid' => self::CHILD_UID, 'parent-uid' => self::UID, 'nickname' => 'child', 'username' => 'Child', 'verified' => true]);
		$follower = ['name' => 'Follower', 'nick' => 'follower', 'url' => 'http://friendica.local/profile/follower', 'nurl' => 'http://friendica.local/profile/follower', 'network' => 'dfrn'];
		$dba->insert('contact', ['id' => self::FOLLOWER, 'uid' => self::UID, 'rel' => Contact::FOLLOWER, 'pending' => true] + $follower);
		$dba->insert('contact', ['id' => self::FOLLOWER + 1, 'uid' => 0, 'uri-id' => ItemURI::getIdByURI($follower['url'])] + $follower);
		$dba->insert('intro', ['id' => self::INTRO_ID, 'uid' => self::UID, 'contact-id' => self::FOLLOWER, 'hash' => 'hash', 'datetime' => '2026-01-01 00:00:00']);
		$dba->insert('workerqueue', ['id' => self::DELAYED_ID, 'command' => 'DelayedPublish']);
		$dba->insert('delayed-post', ['id' => self::DELAYED_ID, 'uid' => self::UID, 'wid' => self::DELAYED_ID, 'uri' => 'https://friendica.local/delayed', 'delayed' => '2030-01-01 00:00:00']);
		$dba->insert('photo', ['uid' => self::UID, 'contact-id' => self::SELF_CONTACT, 'guid' => 'photo', 'resource-id' => self::PHOTO, 'album' => self::ALBUM, 'photo-type' => Photo::DEFAULT, 'data' => '']);
	}

	/**
	 * @return string|null Target of the redirect, null if the page was shown
	 */
	private function post(string $class, string $path, array $parameters, array $body, string $token): ?string
	{
		$_POST = $body;

		$file = $this->getTempFile();
		copy('images/friendica-32.png', $file);
		$_FILES['userfile'] = ['tmp_name' => $file, 'name' => 'photo.png', 'size' => filesize($file), 'type' => 'image/png', 'error' => UPLOAD_ERR_OK];

		return $this->request($path, $token, fn (): ResponseInterface => $this->module($class, Router::POST, $path, $parameters)
			->handleRequest((new ServerRequest('POST', 'https://friendica.local/' . $path))->withParsedBody($body)), $body);
	}

	private function getTempFile(): string
	{
		$file = tempnam(sys_get_temp_dir(), 'photo');
		self::assertIsString($file);

		return $file;
	}

	private function show(string $class, string $path, array $parameters, array $query): string
	{
		$response = $this->module($class, Router::GET, $path, $parameters)->handleRequest((new ServerRequest('GET', 'https://friendica.local/' . $path))->withQueryParams($query));

		return (string) $response->getBody();
	}

	/**
	 * @return string|null Target of the redirect, null if there was none
	 */
	private function request(string $path, string $token, \Closure $handler, array $request = []): ?string
	{
		$_REQUEST = $request + ['form_security_token' => $token];

		// The token check and mod/photos.php use the static registry.
		$baseUrl = $this->getBaseUrl();
		$args    = $this->getArguments(Router::POST, $path);
		$dice    = $this->createStub(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name, array $params = []): object => match ($name) {
			BaseURL::class   => $baseUrl,
			Arguments::class => $args,
			default          => $this->dice->create($name, $params),
		});
		DI::init($dice, true);

		try {
			$handler();
		} catch (FoundException $redirect) {
			return $redirect->getMessage();
		} finally {
			DI::init($this->dice);
		}

		return null;
	}

	/**
	 * @return BaseURL Its redirect() throws a FoundException with the target as message
	 */
	private function getBaseUrl(): BaseURL
	{
		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('redirect')->willReturnCallback(function (string $to): never {
			throw new FoundException($to);
		});

		return $baseUrl;
	}

	private function getArguments(string $method, string $path): Arguments
	{
		$argv = explode('/', $path);

		return new Arguments($path, $path, $argv[0], $argv, count($argv), $method);
	}

	private function module(string $class, string $method, string $path, array $parameters): BaseModule
	{
		// Without the rule, the second call would return the module of the first request.
		return $this->dice->addRule($class, ['shared' => false])->create($class, [$this->getBaseUrl(), $this->getArguments($method, $path), [], $parameters]);
	}
}
