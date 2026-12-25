<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Contact;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Base\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Base\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Base\Image\Image;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\HTTPSignature;
use Friendica\Base\Util\Proxy;

/**
 * functions for handling contact avatar caching
 */
class Avatar
{
	public const BASE_PATH = '/avatar/';

	private const SECONDS_PER_DAY = 86400;

	/**
	 * Returns a field array with locally cached avatar pictures
	 *
	 * @param array $contact Contact array
	 * @param string $avatar Link to avatar picture
	 * @param bool   $force  force picture update
	 * @return array
	 */
	public static function fetchAvatarContact(array $contact, string $avatar, bool $force = false): array
	{
		$fields = ['avatar' => $avatar, 'avatar-date' => DateTimeFormat::utcNow(), 'photo' => '', 'thumb' => '', 'micro' => ''];

		if (!DI::config()->get('system', 'avatar_cache')) {
			self::deleteCache($contact);
			return $fields;
		}

		if (DI::baseUrl()->isLocalUrl($avatar) || empty($avatar)) {
			self::deleteCache($contact);
			return $fields;
		}

		if (($avatar != $contact['avatar']) || $force) {
			self::deleteCache($contact);
			DI::logger()->debug('Avatar file name changed', ['new' => $avatar, 'old' => $contact['avatar']]);
		} elseif (self::isCacheFile($contact['photo']) && self::isCacheFile($contact['thumb']) && self::isCacheFile($contact['micro'])) {
			if (self::needsRefresh($contact['photo'])) {
				$moved = self::moveToCurrentFolder($contact);
				if (!empty($moved)) {
					DI::logger()->debug('Moved cache files to the current folder', ['uri-id' => $contact['uri-id'], 'fields' => $moved]);
					return array_merge($fields, $moved);
				}
				self::deleteCache($contact);
				DI::logger()->notice('Cache files could not be moved, fetching them again', ['uri-id' => $contact['uri-id'], 'photo' => $contact['photo']]);
			} else {
				// The avatar date has to match the folder of the cache files
				unset($fields['avatar-date']);
				$fields['photo'] = $contact['photo'];
				$fields['thumb'] = $contact['thumb'];
				$fields['micro'] = $contact['micro'];
				DI::logger()->debug('Using existing cache files', ['uri-id' => $contact['uri-id'], 'fields' => $fields]);
				return $fields;
			}
		}

		try {
			$fetchResult = HTTPSignature::fetchRaw($avatar, 0, [HttpClientOptions::ACCEPT_CONTENT => [HttpClientAccept::IMAGE]]);
		} catch (\Exception $exception) {
			DI::logger()->notice('Avatar is invalid', ['avatar' => $avatar, 'exception' => $exception]);
			return $fields;
		}

		if (!$fetchResult->isSuccess()) {
			DI::logger()->debug('Fetching was unsuccessful', ['avatar' => $avatar]);
			return $fields;
		}

		$img_str = $fetchResult->getBodyString();
		if (empty($img_str)) {
			DI::logger()->debug('Avatar is invalid', ['avatar' => $avatar]);
			return $fields;
		}

		$image = new Image($img_str, $fetchResult->getContentType(), $avatar);
		if (!$image->isValid()) {
			DI::logger()->debug('Avatar picture is invalid', ['avatar' => $avatar]);
			return $fields;
		}

		$timestamp = time();
		$filename  = self::getFilename($contact['url'], $timestamp);

		$fields['avatar-date'] = gmdate(DateTimeFormat::MYSQL, $timestamp);
		$fields['blurhash']    = $image->getBlurHash($img_str);

		$fields['photo'] = self::storeAvatarCache($image, $filename, Proxy::PIXEL_SMALL, $timestamp);
		$fields['thumb'] = self::storeAvatarCache($image, $filename, Proxy::PIXEL_THUMB, $timestamp);
		$fields['micro'] = self::storeAvatarCache($image, $filename, Proxy::PIXEL_MICRO, $timestamp);

		DI::logger()->debug('Storing new avatar cache', ['uri-id' => $contact['uri-id'], 'fields' => $fields]);

		return $fields;
	}

	public static function storeAvatarByImage(array $contact, Image $image): array
	{
		$fields = ['photo' => '', 'thumb' => '', 'micro' => ''];

		if (!DI::config()->get('system', 'avatar_cache')) {
			self::deleteCache($contact);
			return $fields;
		}

		if (DI::baseUrl()->isLocalUrl($contact['avatar']) || empty($contact['avatar'])) {
			self::deleteCache($contact);
			return $fields;
		}

		$timestamp = time();
		$filename  = self::getFilename($contact['url'], $timestamp);

		$fields['avatar-date'] = gmdate(DateTimeFormat::MYSQL, $timestamp);

		$fields['photo'] = self::storeAvatarCache($image, $filename, Proxy::PIXEL_SMALL, $timestamp);
		$fields['thumb'] = self::storeAvatarCache($image, $filename, Proxy::PIXEL_THUMB, $timestamp);
		$fields['micro'] = self::storeAvatarCache($image, $filename, Proxy::PIXEL_MICRO, $timestamp);

		return $fields;
	}

	/**
	 * The first folder of the path is the day of the creation, so that complete folders can be expired.
	 */
	private static function getFilename(string $url, int $timestamp): string
	{
		$guid = hash('ripemd128', $url);
		return self::getDay($timestamp) . '/' . substr($guid, 0, 3) . '/' . substr($guid, 4) . '-';
	}

	/**
	 * Number of days since the Unix epoch
	 */
	private static function getDay(int $timestamp): int
	{
		return intdiv($timestamp, self::SECONDS_PER_DAY);
	}

	/**
	 * Number of days after which cache files are removed, 0 means never
	 */
	private static function getMaxAge(): int
	{
		return max(0, (int) DI::config()->get('system', 'avatar_cache_max_age'));
	}

	/**
	 * Check if cache files should be moved to the folder of the current day.
	 * This keeps the avatars of active contacts from expiring.
	 *
	 * @param string $avatar URL of a cached avatar file
	 * @return boolean
	 */
	private static function needsRefresh(string $avatar): bool
	{
		$max_age = self::getMaxAge();
		if ($max_age == 0) {
			return false;
		}

		$day = self::getFolderDay($avatar);

		// Files in the old folder structure are moved as well
		return is_null($day) || ($day <= self::getDay(time()) - max(1, intdiv($max_age, 2)));
	}

	/**
	 * Move the cache files of a contact to the folder of the current day
	 *
	 * @param array $contact Contact array
	 * @return array Fields with the new links, empty on failure
	 */
	private static function moveToCurrentFolder(array $contact): array
	{
		$basepath = self::basePath();
		if (empty($basepath)) {
			return [];
		}

		$timestamp = time();
		$fields    = ['avatar-date' => gmdate(DateTimeFormat::MYSQL, $timestamp)];

		foreach (['photo', 'thumb', 'micro'] as $field) {
			$oldfile = self::getCacheFile($contact[$field]);
			if (empty($oldfile)) {
				return [];
			}

			$path = self::getDay($timestamp) . '/' . basename(dirname($oldfile)) . '/' . basename($oldfile);
			if (!self::createFolders($basepath, dirname($path))) {
				return [];
			}

			DI::profiler()->startRecording('file');
			$moved = ($oldfile == $basepath . $path) || rename($oldfile, $basepath . $path);
			DI::profiler()->stopRecording();

			if (!$moved) {
				DI::logger()->warning('File could not be moved', ['old' => $oldfile, 'new' => $basepath . $path]);
				return [];
			}

			$fields[$field] = self::baseUrl() . $path . '?ts=' . $timestamp;
		}

		return $fields;
	}

	private static function storeAvatarCache(Image $image, string $filename, int $size, int $timestamp): string
	{
		// PNG, GIF and BMP pictures need much more space than WebP
		if (in_array($image->getImageType(), [IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP])) {
			$image->convertTo(IMAGETYPE_WEBP, (int) DI::config()->get('system', 'avatar_cache_quality'));
		}

		$image->scaleDown($size);
		if (!$image->isValid()) {
			return '';
		}

		$path = $filename . $size . $image->getExt();

		$basepath = self::basePath();
		if (empty($basepath)) {
			return '';
		}

		$filepath = $basepath . $path;

		self::createFolders($basepath, dirname($filename));

		DI::profiler()->startRecording('file');

		// Fetch the permission and group ownership of the "avatar" path and apply to all files
		$file_perm = fileperms($basepath) & 0666;
		$group     = filegroup($basepath);

		if (!file_put_contents($filepath, $image->asString())) {
			DI::logger()->warning('File could not be created', ['file' => $filepath]);
		}

		$old_perm  = fileperms($filepath) & 0666;
		$old_group = filegroup($filepath);

		if (($old_perm != $file_perm) && !chmod($filepath, $file_perm)) {
			DI::logger()->warning('File permissions could not be changed', ['file' => $filepath, 'old' => $old_perm, 'new' => $file_perm]);
		}

		if (($old_group != $group) && !chgrp($filepath, $group)) {
			DI::logger()->warning('File group could not be changed', ['file' => $filepath, 'old' => $old_group, 'new' => $group]);
		}

		DI::profiler()->stopRecording();

		if (!file_exists($filepath)) {
			DI::logger()->warning('Avatar cache file could not be stored', ['file' => $filepath]);
			return '';
		}

		return self::baseUrl() . $path . '?ts=' . $timestamp;
	}

	/**
	 * Create all folders of the given path below the base path.
	 * The permission and group ownership of the base path are applied to all folders.
	 *
	 * @param string $basepath Base path of the avatar cache
	 * @param string $path     Relative path
	 * @return boolean
	 */
	private static function createFolders(string $basepath, string $path): bool
	{
		$dirpath = $basepath;
		$success = true;

		DI::profiler()->startRecording('file');

		$dir_perm = fileperms($dirpath) & 0777;
		$group    = filegroup($dirpath);

		// Check directory permissions of all parts of the path
		foreach (explode('/', $path) as $part) {
			$dirpath .= $part . '/';

			if (!file_exists($dirpath)) {
				if (!@mkdir($dirpath, $dir_perm) && !file_exists($dirpath)) {
					DI::logger()->warning('Directory could not be created', ['directory' => $dirpath]);
					$success = false;
					break;
				}
			} elseif ((($old_perm = fileperms($dirpath) & 0777) != $dir_perm) && !chmod($dirpath, $dir_perm)) {
				DI::logger()->warning('Directory permissions could not be changed', ['directory' => $dirpath, 'old' => $old_perm, 'new' => $dir_perm]);
			}

			if ((($old_group = filegroup($dirpath)) != $group) && !chgrp($dirpath, $group)) {
				DI::logger()->warning('Directory group could not be changed', ['directory' => $dirpath, 'old' => $old_group, 'new' => $group]);
			}
		}

		DI::profiler()->stopRecording();

		return $success;
	}

	/**
	 * Check if the avatar cache file is locally stored
	 *
	 * @param string $avatar
	 * @return boolean
	 */
	private static function isCacheFile(string $avatar): bool
	{
		return !empty(self::getCacheFile($avatar));
	}

	/**
	 * Fetch the name of locally cached avatar pictures
	 *
	 * @param string $avatar
	 * @return string
	 */
	private static function getCacheFile(string $avatar): string
	{
		$path = self::getRelativePath($avatar);
		if (empty($path)) {
			return '';
		}

		$filename = self::basePath() . $path;

		DI::profiler()->startRecording('file');
		$exists = file_exists($filename);
		DI::profiler()->stopRecording();

		if (!$exists) {
			return '';
		}
		return $filename;
	}

	/**
	 * Fetch the path of a cached avatar picture relative to the base path
	 *
	 * @param string $avatar
	 * @return string
	 */
	private static function getRelativePath(string $avatar): string
	{
		$parts = parse_url($avatar);
		if (empty($parts['host']) || empty($parts['path']) || ($parts['host'] != parse_url(self::baseUrl(), PHP_URL_HOST))) {
			return '';
		}

		$avatarpath = (string) parse_url(self::baseUrl(), PHP_URL_PATH);
		if (!str_starts_with($parts['path'], $avatarpath)) {
			return '';
		}

		return substr($parts['path'], strlen($avatarpath));
	}

	/**
	 * Fetch the day of the folder of a cached avatar picture
	 *
	 * @param string $avatar
	 * @return integer|null Day or null when the file is in the old folder structure
	 */
	private static function getFolderDay(string $avatar): ?int
	{
		if (!preg_match('#^(\d{5,})/#', self::getRelativePath($avatar), $matches)) {
			return null;
		}
		return (int) $matches[1];
	}

	/**
	 * Check if a cached avatar picture is in the old folder structure
	 *
	 * @param string $avatar
	 * @return boolean
	 */
	public static function isLegacyCacheFile(string $avatar): bool
	{
		return !empty(self::getRelativePath($avatar)) && is_null(self::getFolderDay($avatar));
	}

	/**
	 * Remove expired avatar cache files.
	 * Contacts with an avatar date before the oldest valid day lose their cached links,
	 * so that the avatar is fetched again on the next access.
	 * Contacts whose cache files are all in the old folder structure are skipped, since their
	 * avatar date only tells when the picture had changed. They are moved with their next update.
	 * The files of failed contacts are moved to the folder of the current day, since they can't be fetched again.
	 * When the move fails, their links are removed as well.
	 * Afterwards the folders of the expired days are removed.
	 */
	public static function expireCache(): void
	{
		if (!DI::config()->get('system', 'avatar_cache')) {
			return;
		}

		$max_age = self::getMaxAge();
		if ($max_age == 0) {
			return;
		}

		$basepath = self::basePath();
		if (empty($basepath)) {
			return;
		}

		$cutoff_day = self::getDay(time()) - $max_age;
		$cutoff     = gmdate(DateTimeFormat::MYSQL, $cutoff_day * self::SECONDS_PER_DAY);
		$baseurl    = self::baseUrl() . '%';

		DI::logger()->notice('Start expiring avatar cache', ['cutoff' => $cutoff]);

		$count   = 0;
		$moved   = 0;
		$kept    = [];
		$last_id = 0;
		do {
			$condition = ["`id` > ? AND `avatar-date` < ? AND NOT `self` AND (`photo` LIKE ? OR `thumb` LIKE ? OR `micro` LIKE ?)", $last_id, $cutoff, $baseurl, $baseurl, $baseurl];
			$contacts  = DBA::selectToArray('contact', ['id', 'nurl', 'failed', 'photo', 'thumb', 'micro'], $condition, ['order' => ['id'], 'limit' => 1000]);
			foreach ($contacts as $contact) {
				$last_id = $contact['id'];

				// Contacts with only files in the old folder structure are skipped (see above)
				if (self::isLegacyCacheFile($contact['photo']) && self::isLegacyCacheFile($contact['thumb']) && self::isLegacyCacheFile($contact['micro'])) {
					continue;
				}

				// The files had been moved with another contact that shares the links, the data in this batch is outdated
				if (isset($kept[$contact['photo']])) {
					continue;
				}

				if ($contact['failed'] && self::keepFailedCache($contact)) {
					$kept[$contact['photo']] = true;
					++$moved;
					continue;
				}

				self::deleteCache($contact);
				DBA::update('contact', ['photo' => '', 'thumb' => '', 'micro' => ''], ['id' => $contact['id'], 'photo' => $contact['photo']]);
				++$count;
			}
		} while (count($contacts) == 1000);

		$folders = 0;
		foreach (scandir($basepath) ?: [] as $folder) {
			if (preg_match('#^\d{5,}$#', $folder) && is_dir($basepath . $folder) && ((int) $folder < $cutoff_day)) {
				self::deleteFolder($basepath . $folder);
				++$folders;
			}
		}

		DI::logger()->notice('Avatar cache expired', ['cutoff' => $cutoff, 'contacts' => $count, 'moved' => $moved, 'folders' => $folders]);
	}

	/**
	 * Keep the cached avatar of a failed contact, since it can't be fetched again.
	 * The files are moved to the folder of the current day.
	 * The links are shared with the user contacts, so they are updated as well.
	 *
	 * @param array $contact Contact array with nurl, photo, thumb and micro
	 * @return boolean true when the files had been moved
	 */
	public static function keepFailedCache(array $contact): bool
	{
		$fields = self::moveToCurrentFolder($contact);
		if (empty($fields)) {
			DI::logger()->notice('Cache files of failed contact could not be moved', ['nurl' => $contact['nurl'], 'photo' => $contact['photo']]);
			return false;
		}

		DBA::update('contact', $fields, ['nurl' => $contact['nurl'], 'photo' => $contact['photo'], 'self' => false]);
		return true;
	}

	/**
	 * Remove the folders of the old folder structure with all remaining files
	 *
	 * @return integer Number of removed folders
	 */
	public static function deleteLegacyFolders(): int
	{
		$basepath = self::basePath();
		if (empty($basepath)) {
			return 0;
		}

		$folders = 0;
		foreach (scandir($basepath) ?: [] as $folder) {
			if (preg_match('#^[0-9a-f]{2,3}$#', $folder) && is_dir($basepath . $folder)) {
				self::deleteFolder($basepath . $folder);
				++$folders;
			}
		}
		return $folders;
	}

	/**
	 * Remove a folder with all its content
	 *
	 * @param string $path
	 * @return void
	 */
	private static function deleteFolder(string $path)
	{
		DI::profiler()->startRecording('file');

		$entries = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST,
		);
		foreach ($entries as $entry) {
			if ($entry->isDir()) {
				@rmdir($entry->getPathname());
			} else {
				@unlink($entry->getPathname());
			}
		}
		if (!@rmdir($path)) {
			DI::logger()->warning('Folder could not be removed', ['folder' => $path]);
		}

		DI::profiler()->stopRecording();
	}

	/**
	 * Delete locally cached avatar pictures of a contact
	 */
	public static function deleteCache(array $contact): bool
	{
		$existed = (self::isCacheFile($contact['photo']) || self::isCacheFile($contact['thumb']) || self::isCacheFile($contact['micro']));
		self::deleteCacheFile($contact['photo']);
		self::deleteCacheFile($contact['thumb']);
		self::deleteCacheFile($contact['micro']);

		return $existed;
	}

	/**
	 * Delete a locally cached avatar picture
	 *
	 * @param string $avatar
	 * @return void
	 */
	private static function deleteCacheFile(string $avatar)
	{
		$localFile = self::getCacheFile($avatar);
		if (!empty($localFile)) {
			@unlink($localFile);
			DI::logger()->debug('Unlink avatar', ['avatar' => $avatar, 'local' => $localFile]);
		}
	}

	/**
	 * Fetch the avatar base path
	 *
	 * @return string
	 */
	private static function basePath(): string
	{
		$basepath = DI::config()->get('system', 'avatar_cache_path');
		if (empty($basepath)) {
			$basepath = DI::basePath() . self::BASE_PATH;
		}
		$basepath = rtrim((string) $basepath, '/') . '/';

		if (!file_exists($basepath)) {
			// We only automatically create the folder when it is in the web root
			if (!str_starts_with($basepath, DI::basePath())) {
				DI::logger()->warning('Base directory does not exist', ['directory' => $basepath]);
				return '';
			}
			if (!mkdir($basepath, 0775)) {
				DI::logger()->warning('Base directory could not be created', ['directory' => $basepath]);
				return '';
			}
		}

		return $basepath;
	}

	/**
	 * Fetch the avatar base url
	 *
	 * @return string
	 */
	public static function baseUrl(): string
	{
		$baseurl = DI::config()->get('system', 'avatar_cache_url');
		if (!empty($baseurl)) {
			return rtrim((string) $baseurl, '/') . '/';
		}

		return DI::baseUrl() . self::BASE_PATH;
	}
}
