<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\src\Contact;

use Dice\Dice;
use Friendica\Domain\Contact\Avatar;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Base\Image\Image;
use Friendica\Test\DatabaseTestCase;
use Friendica\Test\Util\Database\StaticDatabase;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Delivery\Worker\ExpireAvatarCache;

class AvatarTest extends DatabaseTestCase
{
	private const BASE_URL = 'https://cache.example/avatar/';
	private const AVATAR   = 'https://remote.example/avatar.png';
	private const MAX_AGE  = 90;

	/** @var string */
	private $basepath;

	protected function setUp(): void
	{
		parent::setUp();

		$dice = (new Dice())
			->addRules(include __DIR__ . '/../../../static/dependencies.config.php')
			->addRule(Database::class, ['instanceOf' => StaticDatabase::class, 'shared' => true]);
		DI::init($dice);

		$this->basepath = sys_get_temp_dir() . '/friendica-avatar-test-' . bin2hex(random_bytes(8)) . '/';
		mkdir($this->basepath, 0775);

		DI::config()->set('system', 'avatar_cache', true);
		DI::config()->set('system', 'avatar_cache_path', $this->basepath);
		DI::config()->set('system', 'avatar_cache_url', self::BASE_URL);
		DI::config()->set('system', 'avatar_cache_max_age', self::MAX_AGE);

		DBA::e('SET FOREIGN_KEY_CHECKS = 0');
	}

	protected function tearDown(): void
	{
		DBA::e('SET FOREIGN_KEY_CHECKS = 1');

		$entries = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->basepath, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST,
		);
		foreach ($entries as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}
		rmdir($this->basepath);

		parent::tearDown();
	}

	public function testStoredFilesAreInTheFolderOfTheDay(): void
	{
		$fields = Avatar::storeAvatarByImage($this->getContact(), $this->getImage());

		$today = $this->getToday();
		foreach (['photo', 'thumb', 'micro'] as $field) {
			self::assertStringStartsWith(self::BASE_URL . $today . '/', $fields[$field]);
			self::assertFileExists($this->getFile($fields[$field]));
		}
		self::assertSame($today, intdiv(strtotime($fields['avatar-date'] . ' UTC'), 86400));
	}

	public function testPngPicturesAreStoredAsWebp(): void
	{
		$fields = Avatar::storeAvatarByImage($this->getContact(), $this->getImage());

		foreach (['photo', 'thumb', 'micro'] as $field) {
			self::assertStringContainsString('.webp?ts=', $fields[$field]);
			self::assertSame('WEBP', substr((string) file_get_contents($this->getFile($fields[$field])), 8, 4));
		}
	}

	public function testJpegPicturesAreStoredAsJpeg(): void
	{
		$fields = Avatar::storeAvatarByImage($this->getContact(), $this->getImage(IMAGETYPE_JPEG));

		foreach (['photo', 'thumb', 'micro'] as $field) {
			self::assertStringContainsString('.jpeg?ts=', $fields[$field]);
		}
	}

	public function testAnimatedGifPicturesAreStoredAsAnimatedWebp(): void
	{
		if (!class_exists('Imagick') || empty(\Imagick::queryFormats('WEBP'))) {
			self::markTestSkipped('Animated pictures need Imagick with WebP support.');
		}

		$animation = new \Imagick();
		foreach (['red', 'blue'] as $color) {
			$frame = new \Imagick();
			$frame->newImage(400, 400, new \ImagickPixel($color));
			$frame->setImageFormat('GIF');
			$frame->setImageDelay(50);
			$animation->addImage($frame);
		}
		$animation->setFormat('GIF');

		$fields = Avatar::storeAvatarByImage($this->getContact(), new Image($animation->getImagesBlob(), 'image/gif'));

		foreach (['photo', 'thumb', 'micro'] as $field) {
			self::assertStringContainsString('.webp?ts=', $fields[$field]);

			$stored = new \Imagick($this->getFile($fields[$field]));
			self::assertSame('WEBP', $stored->getImageFormat());
			self::assertSame(2, $stored->getNumberImages());
		}
	}

	public function testExistingFilesAreReusedWithoutChangingTheAvatarDate(): void
	{
		$contact = $this->getContact($this->createFiles((string) ($this->getToday() - 10)));

		$fields = Avatar::fetchAvatarContact($contact, self::AVATAR);

		self::assertArrayNotHasKey('avatar-date', $fields);
		self::assertSame($contact['photo'], $fields['photo']);
		self::assertSame($contact['thumb'], $fields['thumb']);
		self::assertSame($contact['micro'], $fields['micro']);
	}

	public function testOldFilesAreMovedToTheFolderOfTheDay(): void
	{
		$this->assertFilesAreMoved((string) ($this->getToday() - 60));
	}

	public function testFilesInTheOldFolderStructureAreMovedToTheFolderOfTheDay(): void
	{
		$this->assertFilesAreMoved('abc');
	}

	public function testOldFilesAreNotMovedWhenTheCacheDoesNotExpire(): void
	{
		DI::config()->set('system', 'avatar_cache_max_age', 0);

		$contact = $this->getContact($this->createFiles((string) ($this->getToday() - 60)));

		$fields = Avatar::fetchAvatarContact($contact, self::AVATAR);

		self::assertArrayNotHasKey('avatar-date', $fields);
		self::assertSame($contact['photo'], $fields['photo']);
		self::assertFileExists($this->getFile($contact['photo']));
	}

	public function testIsLegacyCacheFile(): void
	{
		self::assertTrue(Avatar::isLegacyCacheFile(self::BASE_URL . 'abc/def-320.png?ts=1'));
		self::assertTrue(Avatar::isLegacyCacheFile(self::BASE_URL . '123/def-320.png?ts=1'));
		self::assertFalse(Avatar::isLegacyCacheFile(self::BASE_URL . $this->getToday() . '/abc/def-320.png?ts=1'));
		self::assertFalse(Avatar::isLegacyCacheFile('https://remote.example/avatar/abc/def-320.png'));
		self::assertFalse(Avatar::isLegacyCacheFile(''));
	}

	public function testExpiredFilesAndLinksAreRemoved(): void
	{
		$today   = $this->getToday();
		$expired = DateTimeFormat::utc('now - ' . (self::MAX_AGE + 10) . ' days');

		$old    = $this->insertContact(9201, $this->createFiles((string) ($today - self::MAX_AGE - 10), 'old'), $expired);
		$legacy = $this->insertContact(9202, $this->createFiles('abc', 'legacy'), $expired);
		$active = $this->insertContact(9203, $this->createFiles((string) ($today - 10), 'active'), DateTimeFormat::utc('now - 10 days'));

		ExpireAvatarCache::execute();

		self::assertTrue(DBA::exists('contact', ['id' => 9201, 'photo' => '', 'thumb' => '', 'micro' => '']));
		self::assertFileDoesNotExist($this->getFile($old['photo']));
		self::assertDirectoryDoesNotExist($this->basepath . ($today - self::MAX_AGE - 10));

		// Contacts with files in the old folder structure are skipped
		self::assertTrue(DBA::exists('contact', ['id' => 9202, 'photo' => $legacy['photo']]));
		self::assertFileExists($this->getFile($legacy['photo']));

		self::assertTrue(DBA::exists('contact', ['id' => 9203, 'photo' => $active['photo']]));
		self::assertFileExists($this->getFile($active['photo']));
	}

	public function testFilesOfFailedContactsAreMoved(): void
	{
		$today   = $this->getToday();
		$folder  = (string) ($today - self::MAX_AGE - 10);
		$expired = DateTimeFormat::utc('now - ' . (self::MAX_AGE + 10) . ' days');
		$files   = $this->createFiles($folder, 'failed');
		$profile = ['url' => 'https://remote.example/profile/failed', 'nurl' => 'http://remote.example/profile/failed', 'failed' => true];

		$this->insertContact(9205, array_merge($files, $profile), $expired);
		$this->insertContact(9206, array_merge($files, $profile, ['uid' => 1]), $expired);

		ExpireAvatarCache::execute();

		// The public and the user contact point to the moved files
		foreach ([9205, 9206] as $id) {
			$contact = DBA::selectFirst('contact', ['photo', 'thumb', 'micro'], ['id' => $id]);
			foreach (['photo', 'thumb', 'micro'] as $field) {
				self::assertStringStartsWith(self::BASE_URL . $today . '/', $contact[$field]);
				self::assertFileExists($this->getFile($contact[$field]));
			}
		}
		self::assertDirectoryDoesNotExist($this->basepath . $folder);
	}

	public function testLinksOfFailedContactsAreRemovedWhenTheFilesCannotBeMoved(): void
	{
		$folder  = (string) ($this->getToday() - self::MAX_AGE - 10);
		$expired = DateTimeFormat::utc('now - ' . (self::MAX_AGE + 10) . ' days');
		$files   = $this->createFiles($folder, 'failed');
		$profile = ['url' => 'https://remote.example/profile/failed', 'nurl' => 'http://remote.example/profile/failed', 'failed' => true];
		unlink($this->getFile($files['thumb']));

		$this->insertContact(9207, array_merge($files, $profile), $expired);
		$this->insertContact(9208, array_merge($files, $profile, ['uid' => 1]), $expired);

		ExpireAvatarCache::execute();

		// The links don't point to the removed folder anymore, so the avatar is fetched again
		self::assertTrue(DBA::exists('contact', ['id' => 9207, 'photo' => '', 'thumb' => '', 'micro' => '']));
		self::assertTrue(DBA::exists('contact', ['id' => 9208, 'photo' => '', 'thumb' => '', 'micro' => '']));
		self::assertDirectoryDoesNotExist($this->basepath . $folder);
	}

	public function testLinksAreRemovedWhenOnlyTheUserContactIsFailed(): void
	{
		$folder  = (string) ($this->getToday() - self::MAX_AGE - 10);
		$expired = DateTimeFormat::utc('now - ' . (self::MAX_AGE + 10) . ' days');
		$files   = $this->createFiles($folder, 'shared');
		$profile = ['url' => 'https://remote.example/profile/shared', 'nurl' => 'http://remote.example/profile/shared'];

		$this->insertContact(9209, array_merge($files, $profile), $expired);
		$this->insertContact(9210, array_merge($files, $profile, ['uid' => 1, 'failed' => true]), $expired);

		ExpireAvatarCache::execute();

		// The public contact removes the shared files first, so the user contact loses its links as well
		self::assertTrue(DBA::exists('contact', ['id' => 9209, 'photo' => '', 'thumb' => '', 'micro' => '']));
		self::assertTrue(DBA::exists('contact', ['id' => 9210, 'photo' => '', 'thumb' => '', 'micro' => '']));
	}

	public function testOrphanedFilesInExpiredFoldersAreRemoved(): void
	{
		$today = $this->getToday();
		$this->createFiles((string) ($today - self::MAX_AGE - 1), 'orphan');
		$this->createFiles((string) ($today - self::MAX_AGE), 'kept');

		ExpireAvatarCache::execute();

		self::assertDirectoryDoesNotExist($this->basepath . ($today - self::MAX_AGE - 1));
		self::assertDirectoryExists($this->basepath . ($today - self::MAX_AGE));
	}

	public function testNothingIsExpiredWhenTheMaximumAgeIsZero(): void
	{
		DI::config()->set('system', 'avatar_cache_max_age', 0);

		$folder = (string) ($this->getToday() - 1000);
		$old    = $this->insertContact(9204, $this->createFiles($folder), DateTimeFormat::utc('now - 1000 days'));

		ExpireAvatarCache::execute();

		self::assertTrue(DBA::exists('contact', ['id' => 9204, 'photo' => $old['photo']]));
		self::assertDirectoryExists($this->basepath . $folder);
	}

	public function testDeleteLegacyFoldersKeepsTheFoldersOfTheDays(): void
	{
		$day = (string) $this->getToday();
		$this->createFiles('ab');
		$this->createFiles('abc');
		$this->createFiles('123');
		$this->createFiles($day);

		self::assertSame(3, Avatar::deleteLegacyFolders());

		self::assertDirectoryDoesNotExist($this->basepath . 'ab');
		self::assertDirectoryDoesNotExist($this->basepath . 'abc');
		self::assertDirectoryDoesNotExist($this->basepath . '123');
		self::assertDirectoryExists($this->basepath . $day);
	}

	private function assertFilesAreMoved(string $folder): void
	{
		$contact = $this->getContact($this->createFiles($folder));

		$fields = Avatar::fetchAvatarContact($contact, self::AVATAR);

		$today = $this->getToday();
		self::assertSame($today, intdiv(strtotime($fields['avatar-date'] . ' UTC'), 86400));
		foreach (['photo', 'thumb', 'micro'] as $field) {
			self::assertStringStartsWith(self::BASE_URL . $today . '/', $fields[$field]);
			self::assertFileExists($this->getFile($fields[$field]));
			self::assertFileDoesNotExist($this->getFile($contact[$field]));
		}
	}

	private function getToday(): int
	{
		return intdiv(time(), 86400);
	}

	/**
	 * Create cache files for all sizes in the given folder
	 *
	 * @return array Links to the files
	 */
	private function createFiles(string $folder, string $name = 'file'): array
	{
		$path = $folder;
		if (preg_match('#^\d{5,}$#', $folder)) {
			$path .= '/abc';
		}
		mkdir($this->basepath . $path, 0775, true);

		$fields = [];
		foreach (['photo' => 320, 'thumb' => 80, 'micro' => 48] as $field => $size) {
			$file = $path . '/' . $name . '-' . $size . '.png';
			file_put_contents($this->basepath . $file, 'image');
			$fields[$field] = self::BASE_URL . $file . '?ts=1';
		}
		return $fields;
	}

	private function getFile(string $avatar): string
	{
		return $this->basepath . substr((string) parse_url($avatar, PHP_URL_PATH), strlen((string) parse_url(self::BASE_URL, PHP_URL_PATH)));
	}

	private function getContact(array $fields = []): array
	{
		return array_merge([
			'uri-id' => 20001,
			'url'    => 'https://remote.example/profile/user',
			'avatar' => self::AVATAR,
			'photo'  => '',
			'thumb'  => '',
			'micro'  => '',
		], $fields);
	}

	private function insertContact(int $id, array $fields, string $avatar_date): array
	{
		DBA::insert('contact', array_merge([
			'id'          => $id,
			'uid'         => 0,
			'url'         => 'https://remote.example/profile/' . $id,
			'nurl'        => 'http://remote.example/profile/' . $id,
			'network'     => 'apub',
			'avatar'      => self::AVATAR,
			'avatar-date' => $avatar_date,
			'created'     => DateTimeFormat::utcNow(),
		], $fields));

		return $fields;
	}

	private function getImage(int $type = IMAGETYPE_PNG): Image
	{
		$gd = imagecreatetruecolor(400, 400);
		imagefilledellipse($gd, 200, 200, 300, 300, (int) imagecolorallocate($gd, 200, 50, 50));
		ob_start();
		if ($type == IMAGETYPE_JPEG) {
			imagejpeg($gd);
		} else {
			imagepng($gd);
		}
		$data = (string) ob_get_clean();

		return new Image($data, image_type_to_mime_type($type));
	}
}
