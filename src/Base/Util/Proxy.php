<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\Util;

use Friendica\Delivery\Content\Text\BBCode;
use Friendica\DI;
use GuzzleHttp\Psr7\Uri;

/**
 * Proxy utilities class
 */
class Proxy
{
	/**
	 * Sizes constants
	 */
	public const SIZE_MICRO  = 'micro'; // 48
	public const SIZE_THUMB  = 'thumb'; // 80
	public const SIZE_SMALL  = 'small'; // 320
	public const SIZE_MEDIUM = 'medium'; // 640
	public const SIZE_LARGE  = 'large'; // 1024

	/**
	 * Pixel Sizes
	 */
	public const PIXEL_MICRO  = 48;
	public const PIXEL_THUMB  = 80;
	public const PIXEL_SMALL  = 320;
	public const PIXEL_MEDIUM = 640;
	public const PIXEL_LARGE  = 1024;

	/**
	 * Private constructor
	 */
	private function __construct()
	{
		// No instances from utilities classes
	}

	/**
	 * "Proxifies" HTML code's image tags
	 *
	 * "Proxifies", means replaces image URLs in given HTML code with those from
	 * proxy storage directory.
	 *
	 * @param string $html Un-proxified HTML code
	 * @param int $uriid
	 *
	 * @return string Proxified HTML code
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	public static function proxifyHtml(string $html, int $uriid): string
	{
		$html = str_replace(Strings::normaliseLink(DI::baseUrl()) . '/', DI::baseUrl() . '/', $html);

		if (!preg_match_all('/(<img [^>]*src *= *["\'])([^"\']+)(["\'][^>]*>)/siU', $html, $matches, PREG_SET_ORDER)) {
			return $html;
		}

		foreach ($matches as $match) {
			$html = str_replace($match[0], self::replaceUrl($match, $uriid), $html);
		}

		return $html;
	}

	/**
	 * Checks if the URL is a local URL.
	 *
	 * @param string $url
	 *
	 * @return boolean
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	public static function isLocalImage(string $url): bool
	{
		if (str_starts_with($url, '/')) {
			return true;
		}

		if (strtolower(substr($url, 0, 5)) == 'data:') {
			return true;
		}

		return DI::baseUrl()->isLocalUrl($url);
	}

	/**
	 * Return the array of query string parameters from a URL
	 *
	 * @param string $url URL to parse
	 *
	 * @return array Associative array of query string parameters
	 */
	private static function parseQuery(string $url): array
	{
		try {
			$uri = new Uri($url);

			parse_str($uri->getQuery(), $arr);

			return $arr;
		} catch (\Throwable) {
			return [];
		}
	}

	/**
	 * Call-back method to replace the UR
	 *
	 * @param array $matches Matches from preg_replace_callback()
	 *
	 * @return string Proxified HTML image tag
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	private static function replaceUrl(array $matches, int $uriid): string
	{
		// if the picture seems to be from another picture cache then take the original source
		$queryvar = self::parseQuery($matches[2]);

		if (!empty($queryvar['url']) && str_starts_with((string) $queryvar['url'], 'http')) {
			$matches[2] = urldecode((string) $queryvar['url']);
		}

		// Following line changed per bug #431
		if (self::isLocalImage($matches[2])) {
			return $matches[1] . $matches[2] . $matches[3];
		}

		// Return proxified HTML
		return $matches[1] . BBCode::proxyUrl(htmlspecialchars_decode((string) $matches[2]), BBCode::INTERNAL, $uriid, Proxy::SIZE_MEDIUM) . $matches[3];
	}

	public static function getPixelsFromSize(string $size): int
	{
		return match ($size) {
			Proxy::SIZE_MICRO  => Proxy::PIXEL_MICRO,
			Proxy::SIZE_THUMB  => Proxy::PIXEL_THUMB,
			Proxy::SIZE_SMALL  => Proxy::PIXEL_SMALL,
			Proxy::SIZE_MEDIUM => Proxy::PIXEL_MEDIUM,
			Proxy::SIZE_LARGE  => Proxy::PIXEL_LARGE,
			default            => 0,
		};
	}
}
