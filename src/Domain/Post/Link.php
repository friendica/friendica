<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Post;

use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Base\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Base\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Base\Util\HTTPSignature;
use Friendica\Base\Util\Images;
use Friendica\Base\Util\Proxy;
use Friendica\Base\Image\Image;
use Friendica\Base\Util\Network;
use Friendica\Base\Util\ParseUrl;

/**
 * Class Link
 *
 * This Model class handles post related external links
 */
class Link
{
	/**
	 * Check if the link is stored
	 *
	 * @param int $uriId
	 * @param string $url URL
	 * @return bool Whether record has been found
	 */
	public static function exists(int $uriId, string $url): bool
	{
		return DBA::exists('post-link', ['uri-id' => $uriId, 'url' => $url]);
	}

	/**
	 * Returns URL by URI id and other URL
	 *
	 * @param int $uriId
	 * @param string $url
	 * @param string $size
	 * @return string Found link URL + id on success, $url on failure
	 */
	public static function getByLink(int $uriId, string $url, string $size = ''): string
	{
		if (empty($uriId) || empty($url) || Proxy::isLocalImage($url)) {
			return $url;
		}

		if (!in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'])) {
			DI::logger()->info('Bad URL, quitting', ['uri-id' => $uriId, 'url' => $url]);
			return $url;
		}

		$link = DBA::selectFirst('post-link', ['id', 'url'], ['uri-id' => $uriId, 'url' => $url]);
		if (!empty($link['id'])) {
			$id         = $link['id'];
			$stored_url = $link['url'];
			DI::logger()->info('Found', ['id' => $id, 'uri-id' => $uriId, 'url' => $url]);
		} else {
			$fields           = self::fetchMimeType($uriId, $url);
			$fields['uri-id'] = $uriId;
			$fields['url']    = Network::sanitizeUrl($url);

			DBA::insert('post-link', $fields, Database::INSERT_IGNORE);
			$id         = DBA::lastInsertId();
			$stored_url = $fields['url'];
			DI::logger()->info('Inserted', $fields);
		}

		if (empty($id)) {
			return $url;
		}

		$photoUrl = DI::baseUrl() . '/photo/link/';
		match ($size) {
			Proxy::SIZE_MICRO  => $photoUrl .= Proxy::PIXEL_MICRO . '/',
			Proxy::SIZE_THUMB  => $photoUrl .= Proxy::PIXEL_THUMB . '/',
			Proxy::SIZE_SMALL  => $photoUrl .= Proxy::PIXEL_SMALL . '/',
			Proxy::SIZE_MEDIUM => $photoUrl .= Proxy::PIXEL_MEDIUM . '/',
			Proxy::SIZE_LARGE  => $photoUrl .= Proxy::PIXEL_LARGE . '/',
			default            => $photoUrl,
		};
		return MediaUrlHash::append($photoUrl . $id, $stored_url);
	}

	/**
	 * Fetches MIME type by URL and Accept: header
	 *
	 * @param string $url URL to fetch
	 * @param string $accept Comma-separated list of expected response MIME type(s)
	 * @return array Discovered MIME type and blurhash or empty array on failure
	 */
	private static function fetchMimeType(int $uriId, string $url, string $accept = HttpClientAccept::DEFAULT): array
	{
		$timeout = DI::config()->get('system', 'xrd_timeout');

		$mimeType = ParseUrl::getContentType($url, $accept, $timeout);
		if (!$mimeType) {
			DI::logger()->notice('Mime type was not fetched', ['uri-id' => $uriId, 'url' => $url]);
			return [];
		}

		$fields = ['mimetype' => implode('/', $mimeType)];

		if (Images::isSupportedMimeType($fields['mimetype'])) {
			try {
				$curlResult = HTTPSignature::fetchRaw($url, 0, [HttpClientOptions::TIMEOUT => $timeout, HttpClientOptions::ACCEPT_CONTENT => $accept]);
			} catch (\Exception $exception) {
				DI::logger()->notice('Error fetching url', ['uri-id' => $uriId, 'url' => $url, 'exception' => $exception]);
				return [];
			}

			if (!$curlResult->isSuccess()) {
				DI::logger()->notice('Fetching unsuccessful', ['uri-id' => $uriId, 'url' => $url]);
				return [];
			}
			$img_str = $curlResult->getBodyString();
			$image   = new Image($img_str, $fields['mimetype'], $url, false);
			if ($image->isValid()) {
				$fields['mimetype'] = $image->getType();
				$fields['width']    = $image->getWidth();
				$fields['height']   = $image->getHeight();
				$fields['blurhash'] = $image->getBlurHash($img_str);
			}
		}

		DI::logger()->debug('Fetched mime type', ['uri-id' => $uriId, 'url' => $url, 'fields' => $fields]);

		return $fields;
	}

	/**
	 * Add external links and replace them in the body
	 *
	 * @param integer $uriId
	 * @param string $body Item body formatted with BBCodes
	 * @return string Body with replaced links
	 */
	public static function insertFromBody(int $uriId, string $body): string
	{
		if (preg_match_all("/\[img\=([0-9]*)x([0-9]*)\](http.*?)\[\/img\]/ism", $body, $pictures, PREG_SET_ORDER)) {
			foreach ($pictures as $picture) {
				$body = str_replace($picture[3], self::getByLink($uriId, $picture[3]), $body);
			}
		}

		if (preg_match_all("/\[img=(http[^\[\]]*)\]([^\[\]]*)\[\/img\]/Usi", $body, $pictures, PREG_SET_ORDER)) {
			foreach ($pictures as $picture) {
				$body = str_replace($picture[1], self::getByLink($uriId, $picture[1]), $body);
			}
		}

		if (preg_match_all("/\[img\](http[^\[\]]*)\[\/img\]/ism", $body, $pictures, PREG_SET_ORDER)) {
			foreach ($pictures as $picture) {
				$body = str_replace($picture[1], self::getByLink($uriId, $picture[1]), $body);
			}
		}

		return trim($body);
	}
}
