<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\App\Router;
use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\Core\Update;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\User;
use Friendica\Module\Response;
use Friendica\Module\Settings\Delegation;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class DelegationTest extends FixtureTestCase
{
	private const CHILD_UID       = 1042;
	private const PARENT_UID      = 1050;
	private const OTHER_UID       = 1051;
	private const EMAIL           = 'family@example.com';
	private const PARENT_PASSWORD = 'parent-password';

	private array $originalRequest;
	private array $originalTheme;

	protected function setUp(): void
	{
		parent::setUp();

		$this->originalRequest = $_REQUEST;
		$this->originalTheme   = Renderer::$theme;

		Renderer::registerTemplateEngine(RecordingTemplateEngine::class);
		Renderer::$theme['template_engine'] = RecordingTemplateEngine::$name;

		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::CHILD_UID);

		DBA::update('user', ['email' => self::EMAIL], ['uid' => self::CHILD_UID]);
		$this->insertUser(self::PARENT_UID, 'parentuser', self::EMAIL);
		$this->insertUser(self::OTHER_UID, 'otheruser', 'other@example.com');
	}

	protected function tearDown(): void
	{
		$_REQUEST        = $this->originalRequest;
		Renderer::$theme = $this->originalTheme;

		parent::tearDown();
	}

	public function testUnlinkedAccountCanSelectAccountsWithTheSameEmail(): void
	{
		self::assertSame(['selected' => null, 'options' => [0, self::PARENT_UID]], $this->parentSelection());
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function parentStates(): array
	{
		return [
			'same email'         => [[]],
			'other email'        => [['email' => 'new@example.com']],
			'blocked'            => [['blocked' => true]],
			'not verified'       => [['verified' => false]],
			'has its own parent' => [['parent-uid' => self::OTHER_UID]],
		];
	}

	/**
	 * @param array<string, mixed> $parentFields
	 */
	#[DataProvider('parentStates')]
	public function testCurrentParentIsPreselected(array $parentFields): void
	{
		DBA::update('user', ['parent-uid' => self::PARENT_UID], ['uid' => self::CHILD_UID]);
		if ($parentFields) {
			DBA::update('user', $parentFields, ['uid' => self::PARENT_UID]);
		}

		self::assertSame(['selected' => self::PARENT_UID, 'options' => [0, self::PARENT_UID]], $this->parentSelection());
	}

	public function testRevokingStoresNoParent(): void
	{
		DBA::update('user', ['parent-uid' => self::PARENT_UID], ['uid' => self::CHILD_UID]);

		$this->save('0', '');

		self::assertNull($this->storedParent(self::CHILD_UID));
	}

	public function testParentStaysSelectableAfterSavingNoParent(): void
	{
		DI::userSession()->set('uid', self::PARENT_UID);
		$this->save('0', '');
		DI::userSession()->set('uid', self::CHILD_UID);

		self::assertContains(self::PARENT_UID, $this->parentSelection()['options']);
	}

	public function testParentIsStoredWithItsPassword(): void
	{
		$this->save((string) self::PARENT_UID, self::PARENT_PASSWORD);

		self::assertSame(self::PARENT_UID, $this->storedParent(self::CHILD_UID));
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function rejectedInput(): array
	{
		return [
			'wrong password' => [(string) self::OTHER_UID, 'wrong'],
			'not a user id'  => ['invalid', self::PARENT_PASSWORD],
		];
	}

	#[DataProvider('rejectedInput')]
	public function testRejectedInputKeepsTheParent(string $parentUser, string $password): void
	{
		DBA::update('user', ['parent-uid' => self::PARENT_UID], ['uid' => self::CHILD_UID]);

		$this->save($parentUser, $password);

		self::assertSame(self::PARENT_UID, $this->storedParent(self::CHILD_UID));
	}

	public function testUpdateRemovesTheSystemUserAsParent(): void
	{
		DBA::update('user', ['parent-uid' => 0], ['uid' => self::PARENT_UID]);
		DBA::update('user', ['parent-uid' => self::PARENT_UID], ['uid' => self::CHILD_UID]);

		require_once dirname(__DIR__, 4) . '/update.php';

		self::assertTrue(Update::runUpdateFunction(1610, 'update', false));
		self::assertNull($this->storedParent(self::PARENT_UID));
		self::assertSame(self::PARENT_UID, $this->storedParent(self::CHILD_UID));
	}

	private function insertUser(int $uid, string $nickname, string $email): void
	{
		DBA::insert('user', [
			'uid'      => $uid,
			'guid'     => 'delegation-test-' . $uid,
			'username' => ucfirst($nickname),
			'nickname' => $nickname,
			'email'    => $email,
			'password' => User::hashPassword(self::PARENT_PASSWORD),
			'verified' => true,
		]);
	}

	private function storedParent(int $uid): ?int
	{
		$user = DBA::selectFirst('user', ['parent-uid'], ['uid' => $uid]);
		self::assertIsArray($user);

		return $user['parent-uid'];
	}

	private function save(string $parentUser, string $password): void
	{
		$_REQUEST = [
			'form_security_token' => BaseModule::getFormSecurityToken('delegate'),
			'parent_user'         => $parentUser,
			'parent_password'     => $password,
		];

		$this->useHttpMethod(Router::POST);
		$this->module()->handleRequest((new ServerRequest(Router::POST, '/settings/delegation'))->withParsedBody($_REQUEST));
	}

	/**
	 * @return array{selected: ?int, options: int[]}
	 */
	private function parentSelection(): array
	{
		RecordingTemplateEngine::reset();

		$this->useHttpMethod(Router::GET);
		$this->module()->handleRequest(new ServerRequest(Router::GET, '/settings/delegation'));

		[, , $selected, , $options] = RecordingTemplateEngine::$vars['settings/delegation.tpl']['$parent_user'];

		return ['selected' => $selected, 'options' => array_keys($options)];
	}

	private function module(): Delegation
	{
		return new Delegation(DI::dba(), DI::sysmsg(), DI::userSession(), DI::page(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), new Response(), []);
	}
}
