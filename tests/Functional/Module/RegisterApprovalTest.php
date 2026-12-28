<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\Core\Storage\Capability\ICanWriteToStorage;
use Friendica\Core\Storage\Exception\StorageException;
use Friendica\Core\Storage\Type\Filesystem;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Register as RegisterModel;
use Friendica\Model\User;
use Friendica\Module\Register;
use Friendica\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Response\CurlResult;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Object\EMail\IEmail;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\OfflineHttpClient;
use Friendica\Util\Emailer;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

/**
 * A registration that needs approval either reaches the admin or leaves no user behind
 */
final class RegisterApprovalTest extends FixtureTestCase
{
	private const ADMIN_UID   = 1042;
	private const ADMIN_EMAIL = 'admin@example.com';
	private const NICKNAME    = 'newcomer';
	private const NOTE        = 'Please let me in';

	protected function setUp(): void
	{
		parent::setUp();

		$this->dice = $this->dice->addRule(Emailer::class, ['instanceOf' => RecordingEmailer::class, 'shared' => true]);
		DI::init($this->dice);

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DBA::update('user', ['email' => self::ADMIN_EMAIL, 'language' => 'en'], ['uid' => self::ADMIN_UID]);
		DI::config()->set('config', 'admin_email', self::ADMIN_EMAIL);
		DI::config()->set('config', 'register_policy', Register::APPROVE);
		DI::config()->set('system', 'admin_inactivity_limit', 0);
		DI::config()->set('system', 'disable_email_validation', true);
		DI::config()->set('system', 'disable_password_exposed', true);
		DI::session()->clear();
	}

	protected function tearDown(): void
	{
		$_POST    = [];
		$_REQUEST = [];

		parent::tearDown();
	}

	public function testRegistrationIsPendingAndReachesTheAdmin(): void
	{
		$this->register(['permonlybox' => ' ' . self::NOTE . "\r\n"]);

		$user = DBA::selectFirst('user', ['uid', 'blocked', 'verified'], ['nickname' => self::NICKNAME]);
		self::assertIsArray($user);
		self::assertSame([1, 0], [(int) $user['blocked'], (int) $user['verified']]);
		self::assertSame(self::NOTE, RegisterModel::getPendingForUser($user['uid'])['note']);
		self::assertCount(1, $this->adminMails());
	}

	public static function emptyNotes(): array
	{
		return [
			'missing'    => [[]],
			'empty'      => [['permonlybox' => '']],
			'whitespace' => [['permonlybox' => " \r\n\t"]],
			'array'      => [['permonlybox' => ['x']]],
		];
	}

	#[DataProvider('emptyNotes')]
	public function testRegistrationWithoutNoteCreatesNoUser(array $note): void
	{
		$this->register($note);

		self::assertFalse(DBA::exists('user', ['nickname' => self::NICKNAME]));
		self::assertStringContainsString(DI::l10n()->t('You have to leave a request note for the admin.'), implode(' ', DI::sysmsg()->flushNotices()));
		self::assertSame([], $this->adminMails());
	}

	public static function unstorableNotes(): array
	{
		return [
			'invalid UTF-8'         => ["spam \xff\xfe"],
			'longer than the field' => [str_repeat('a', 65536)],
		];
	}

	#[DataProvider('unstorableNotes')]
	public function testUnstorableNoteCreatesNoUser(string $note): void
	{
		$this->register(['permonlybox' => $note]);

		self::assertFalse(DBA::exists('user', ['nickname' => self::NICKNAME]));
		self::assertStringContainsString(DI::l10n()->t('Your request note is too long or contains invalid characters.'), implode(' ', DI::sysmsg()->flushNotices()));
		self::assertSame([], $this->adminMails());
	}

	public function testUserIsDeletedWhenTheRegistrationCannotBeStored(): void
	{
		$this->serveDefaultAvatar();
		$language = DI::config()->get('system', 'language');
		// Longer than register.language
		DI::config()->set('system', 'language', str_repeat('x', 17));

		$this->register(['permonlybox' => self::NOTE]);

		self::assertFalse(DBA::exists('user', ['nickname' => self::NICKNAME]));
		self::assertSame([], $this->adminMails());

		// The nickname is still available for a second try
		DI::config()->set('system', 'language', $language);
		$this->register(['permonlybox' => self::NOTE]);

		self::assertTrue(DBA::exists('user', ['nickname' => self::NICKNAME]));
		self::assertCount(1, $this->adminMails());
	}

	public function testAvatarIsStored(): void
	{
		$this->serveDefaultAvatar();

		$this->register(['permonlybox' => self::NOTE]);

		$uid = DBA::selectFirst('user', ['uid'], ['nickname' => self::NICKNAME])['uid'];
		self::assertSame(3, DBA::count('photo', ['uid' => $uid, 'profile' => true]));
	}

	public function testRegistrationIsPendingWhenTheAvatarCannotBeStored(): void
	{
		$this->serveDefaultAvatar();
		$this->useStorage(Filesystem::class, $this->root->url() . '/missing');

		$this->register(['permonlybox' => self::NOTE]);

		$uid = DBA::selectFirst('user', ['uid'], ['nickname' => self::NICKNAME])['uid'];
		self::assertSame(self::NOTE, RegisterModel::getPendingForUser($uid)['note']);
		self::assertSame(0, DBA::count('photo', ['uid' => $uid]));
		self::assertCount(1, $this->adminMails());
	}

	public function testRegistrationIsPendingWhenTheStorageBackendBreaks(): void
	{
		$storage = new class ($this->root->url()) extends Filesystem {
			public function put(string $data, string $reference = ''): string
			{
				throw new \RuntimeException('Backend broke');
			}
		};
		$this->serveDefaultAvatar();
		$this->useStorage($storage::class, $this->root->url());

		$this->register(['permonlybox' => self::NOTE]);

		$uid = DBA::selectFirst('user', ['uid'], ['nickname' => self::NICKNAME])['uid'];
		self::assertSame(self::NOTE, RegisterModel::getPendingForUser($uid)['note']);
		self::assertCount(1, $this->adminMails());
	}

	public function testIncompleteAvatarIsNotUsed(): void
	{
		$storage = new class ($this->root->url()) extends Filesystem {
			private bool $full = false;

			public function put(string $data, string $reference = ''): string
			{
				if ($this->full) {
					throw new StorageException('No space left');
				}
				$this->full = true;

				return parent::put($data, $reference);
			}
		};
		$this->serveDefaultAvatar();
		$this->useStorage($storage::class, $this->root->url());

		$this->register(['permonlybox' => self::NOTE]);

		$uid = DBA::selectFirst('user', ['uid'], ['nickname' => self::NICKNAME])['uid'];
		self::assertSame(self::NOTE, RegisterModel::getPendingForUser($uid)['note']);
		self::assertSame(1, DBA::count('photo', ['uid' => $uid]));
		self::assertFalse(DBA::exists('photo', ['uid' => $uid, 'profile' => true]));
	}

	public function testDenyDeletesUserAndRegistration(): void
	{
		$this->serveDefaultAvatar();

		$this->register(['permonlybox' => self::NOTE]);
		$uid = DBA::selectFirst('user', ['uid'], ['nickname' => self::NICKNAME])['uid'];

		self::assertTrue(User::deny(RegisterModel::getPendingForUser($uid)['hash']));

		self::assertFalse(DBA::exists('user', ['uid' => $uid]));
		self::assertFalse(DBA::exists('register', ['uid' => $uid]));
	}

	private function serveDefaultAvatar(): void
	{
		$client = new class (DI::logger()) extends OfflineHttpClient {
			public function get(string $url, string $accept_content = HttpClientAccept::DEFAULT, array $opts = []): ICanHandleHttpResponses
			{
				$image = (string) file_get_contents(dirname(__DIR__, 3) . Contact::DEFAULT_AVATAR_PHOTO);

				return new CurlResult(DI::logger(), $url, "HTTP/1.1 200 OK\r\nContent-Type: image/jpeg\r\n\r\n" . $image, ['http_code' => 200, 'content_type' => 'image/jpeg']);
			}
		};

		$this->dice = $this->dice->addRule(ICanSendHttpRequests::class, ['instanceOf' => $client::class, 'shared' => true, 'call' => null]);
		DI::init($this->dice);
	}

	/** @param class-string<ICanWriteToStorage> $class */
	private function useStorage(string $class, string $path): void
	{
		$this->dice = $this->dice->addRule(ICanWriteToStorage::class, ['instanceOf' => $class, 'constructParams' => [$path], 'shared' => true, 'call' => null]);
		DI::init($this->dice);
	}

	private function register(array $note): void
	{
		$module = DI::getDice()->create(Register::class, [$_SERVER, []]);

		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('register');
		$_POST                           = $note + [
			'register_type' => '',
			'username'      => 'New Comer',
			'nickname'      => self::NICKNAME,
			'field1'        => 'newcomer@example.org',
			'repeat'        => 'newcomer@example.org',
		];

		try {
			(new ReflectionMethod($module, 'post'))->invoke($module, []);
			self::fail('Expected a redirect, got: ' . implode(' ', DI::sysmsg()->flushNotices()));
		} catch (FoundException) {
		}
	}

	/** @return IEmail[] */
	private function adminMails(): array
	{
		$emailer = DI::emailer();
		self::assertInstanceOf(RecordingEmailer::class, $emailer);

		return array_values(array_filter($emailer->sent, static fn (IEmail $mail): bool => $mail->getToAddress() === self::ADMIN_EMAIL));
	}
}
