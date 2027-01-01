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
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Photo;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Forms of the photo page in mod/photos.php
 */
final class PhotosTest extends FixtureTestCase
{
	private const UID          = 1042; // Local user from api.fixture.php
	private const SELF_CONTACT = 3042;
	private const ALBUM        = 'album';
	private const ALBUM_PATH   = 'photos/selfcontact/album/616c62756d'; // bin2hex(self::ALBUM)
	private const PHOTO        = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
	private const OTHER_PHOTO  = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

	protected function setUp(): void
	{
		parent::setUp();

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
		DI::session()->set('nickname', 'selfcontact');

		foreach ([self::PHOTO => self::ALBUM, self::OTHER_PHOTO => 'other'] as $resourceId => $album) {
			DI::dba()->insert('photo', ['uid' => self::UID, 'contact-id' => self::SELF_CONTACT, 'guid' => $album, 'resource-id' => $resourceId, 'album' => $album, 'photo-type' => Photo::DEFAULT, 'data' => '']);
		}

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
	 * @return iterable<string, array{array<string, string>, string, array<string, string>}>
	 */
	public static function dataAlbumForms(): iterable
	{
		$unchanged = [self::PHOTO => self::ALBUM, self::OTHER_PHOTO => 'other'];

		yield 'delete' => [['dropalbum' => 'dropalbum'], 'profile/selfcontact/photos', [self::OTHER_PHOTO => 'other']];
		yield 'cancel the deletion' => [['canceled' => 'Cancel'], self::ALBUM_PATH, $unchanged];
		yield 'rename' => [['albumname' => ' renamed '], 'photos/selfcontact/album/' . bin2hex('renamed'), [self::PHOTO => 'renamed'] + $unchanged];
		yield 'rename to the same name' => [['albumname' => self::ALBUM], 'profile/selfcontact/photos', $unchanged];
		yield 'rename to an empty name' => [['albumname' => ' '], 'profile/selfcontact/photos', $unchanged];
	}

	/**
	 * @param array<string, string> $body
	 * @param array<string, string> $albums Album per photo
	 */
	#[DataProvider('dataAlbumForms')]
	public function testAlbumForm(array $body, string $redirect, array $albums): void
	{
		self::assertSame($redirect, $this->post(self::ALBUM_PATH, $body));
		self::assertSame($albums, $this->getAlbums());
	}

	public function testPhotoIsSavedWithoutAReturnPath(): void
	{
		self::assertSame('profile/selfcontact/photos', $this->post('photos/selfcontact/image/' . self::PHOTO . '/edit', ['albname' => 'moved']));
		self::assertSame([self::PHOTO => 'moved', self::OTHER_PHOTO => 'other'], $this->getAlbums());
	}

	public function testMissingPhotoIsIgnored(): void
	{
		self::assertNull($this->post('photos/selfcontact/image', ['desc' => 'text']));
	}

	public function testMissingNicknameIsNotFound(): void
	{
		// The system user only gets its nickname when the system account is first used.
		DI::dba()->update('user', ['nickname' => 'friendica'], ['uid' => 0]);

		$this->expectException(NotFoundException::class);

		$this->post('photos', []);
	}

	/**
	 * @return array<string, string>
	 */
	private function getAlbums(): array
	{
		return array_column(DBA::selectToArray('photo', ['resource-id', 'album'], ['uid' => self::UID, 'photo-type' => Photo::DEFAULT], ['order' => ['resource-id']]), 'album', 'resource-id');
	}

	/**
	 * @param array<string, string> $body
	 *
	 * @return string|null Target of the redirect, null if there was none
	 */
	private function post(string $path, array $body): ?string
	{
		$_POST    = $body + ['form_security_token' => BaseModule::getFormSecurityToken('photos')];
		$_REQUEST = $_POST;

		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('redirect')->willReturnCallback(function (string $to): never {
			throw new FoundException($to);
		});

		$argv = explode('/', $path);
		$args = new Arguments($path, $path, $argv[0], $argv, count($argv), Router::POST);

		// mod/photos.php uses the static registry.
		$dice = $this->createStub(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name, array $params = []): object => match ($name) {
			BaseURL::class   => $baseUrl,
			Arguments::class => $args,
			default          => $this->dice->create($name, $params),
		});
		DI::init($dice, true);

		try {
			photos_post();
		} catch (FoundException $redirect) {
			return $redirect->getMessage();
		} finally {
			DI::init($this->dice);
		}

		return null;
	}
}
