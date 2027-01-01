<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Model\Photo;
use Friendica\Model\User;

/**
 * Checks and stores the theme and the options that a user chooses for the own blog.
 */
final readonly class ThemeSettings
{
	public function __construct(
		private Themes $themes,
		private ThemeOptions $options,
	) {}

	/**
	 * Stores an uploaded theme and selects it
	 *
	 * @return bool false if the HTML isn't a theme
	 */
	public function saveTheme(int $uid, string $html): bool
	{
		if (!mb_check_encoding($html, 'UTF-8') || stripos($html, '{block:Posts') === false) {
			return false;
		}

		$this->themes->saveOwn($uid, $html);
		$this->themes->select($uid, Themes::OWN);

		return true;
	}

	/**
	 * Stores the options of the selected theme, invalid values and options that aren't provided keep their stored value
	 *
	 * @param TumblrTheme           $theme  The selected theme
	 * @param array<string, string> $values The key is "type:name" in lower case
	 *
	 * @return array{invalid: list<string>, hiddenPhotos: list<string>} Names of the options with invalid values and with photos that visitors can't see
	 */
	public function saveOptions(int $uid, TumblrTheme $theme, array $values): array
	{
		$result = ['invalid' => [], 'hiddenPhotos' => []];
		$stored = $this->themes->getOptions($uid);

		foreach (array_intersect_key($this->options->getEditable($theme), $values) as $key => $option) {
			// The values of a list have to match exactly
			$value = $option['type'] === 'select' ? $values[$key] : str_replace("\r\n", "\n", trim($values[$key]));

			if (!$this->options->isValid($option, $value)) {
				$result['invalid'][] = $option['name'];
				continue;
			}

			$stored[$key] = $value;
			if ($option['type'] === 'image' && $value !== '' && !$this->publishPhoto($uid, $value)) {
				$result['hiddenPhotos'][] = $option['name'];
			}
		}

		$this->themes->saveOptions($uid, $this->themes->getSelected($uid), $this->options->getChanged($theme, $stored));

		return $result;
	}

	/**
	 * Uploaded photos are only visible for their owner until they are used in a post. For the blog they have to be public.
	 *
	 * @return bool false if the photo had been shared with selected contacts, then it keeps its permissions
	 */
	private function publishPhoto(int $uid, string $url): bool
	{
		$photo = ['resource-id' => Photo::ridFromURI($url), 'uid' => $uid];
		if ($photo['resource-id'] === '' || !Photo::exists($photo)) {
			return true;
		}

		$public = ['allow_cid' => '', 'allow_gid' => '', 'deny_cid' => '', 'deny_gid' => ''];
		if (Photo::exists($photo + $public)) {
			return true;
		}

		$onlyOwner = ['allow_cid' => '<' . User::getOwnerDataById($uid)['id'] . '>'] + $public;
		if (!Photo::exists($photo + $onlyOwner)) {
			return false;
		}

		Photo::setPermissionForResource($photo['resource-id'], $uid, '', '', '', '');

		return true;
	}
}
