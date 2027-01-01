<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\Repository;

use Friendica\AppHelper;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;

/**
 * The themes that a user can choose for the own blog.
 *
 * The administration provides themes in "view/profile_themes", every user can upload one more.
 * The files contain HTML, but use the extension "tpl", because web servers don't deliver these files.
 * Otherwise scripts in a theme would have access to the session of the visitor.
 */
final readonly class Themes
{
	/** Name of the uploaded theme, it can't be the name of a file */
	public const OWN = ':own';

	private const DIRECTORY = '/view/profile_themes/';
	private const EXTENSION = '.tpl';
	private const FALLBACK  = 'default';

	public function __construct(
		private AppHelper $appHelper,
		private IManagePersonalConfigValues $pConfig,
	) {}

	/**
	 * @return list<string> Names of the themes that are provided for all users
	 */
	public function getProvided(): array
	{
		return array_map(fn (string $file): string => basename($file, self::EXTENSION), glob($this->getDirectory() . '*' . self::EXTENSION) ?: []);
	}

	public function hasOwn(int $uid): bool
	{
		return $this->getOwn($uid) !== '';
	}

	/**
	 * @return string Name of the theme, empty if the user has none or if it doesn't exist anymore
	 */
	public function getSelected(int $uid): string
	{
		$name = (string) $this->pConfig->get($uid, 'system', 'profile_theme', '');

		return $this->exists($uid, $name) ? $name : '';
	}

	/**
	 * @param string $name Name of the theme, empty for none
	 */
	public function select(int $uid, string $name): void
	{
		if ($this->exists($uid, $name)) {
			$this->pConfig->set($uid, 'system', 'profile_theme', $name);
		} else {
			$this->pConfig->delete($uid, 'system', 'profile_theme');
		}
	}

	/**
	 * @return string HTML of the selected theme
	 */
	public function getHtml(int $uid): string
	{
		$name = $this->getSelected($uid);

		return $name === self::OWN ? $this->getOwn($uid) : $this->read($name);
	}

	/**
	 * @return string HTML of the theme that is used when the selected one can't be rendered
	 */
	public function getFallbackHtml(): string
	{
		return $this->read(self::FALLBACK);
	}

	public function saveOwn(int $uid, string $html): void
	{
		$this->pConfig->set($uid, 'profile_theme', 'html', $html);
	}

	public function deleteOwn(int $uid): void
	{
		$this->pConfig->delete($uid, 'profile_theme', 'html');
		$this->saveOptions($uid, self::OWN, []);
	}

	/**
	 * @return array<string, string> Values of the user for the options of the selected theme
	 */
	public function getOptions(int $uid): array
	{
		return $this->pConfig->get($uid, 'profile_theme', 'options', [])[$this->getSelected($uid)] ?? [];
	}

	/**
	 * @param string                $name   Name of the theme, every theme has its own values
	 * @param array<string, string> $values
	 */
	public function saveOptions(int $uid, string $name, array $values): void
	{
		$options        = $this->pConfig->get($uid, 'profile_theme', 'options', []);
		$options[$name] = $values;

		$options = array_filter($options);
		if ($options) {
			$this->pConfig->set($uid, 'profile_theme', 'options', $options);
		} else {
			$this->pConfig->delete($uid, 'profile_theme', 'options');
		}
	}

	private function exists(int $uid, string $name): bool
	{
		return $name === self::OWN ? $this->hasOwn($uid) : in_array($name, $this->getProvided(), true);
	}

	private function getOwn(int $uid): string
	{
		return (string) $this->pConfig->get($uid, 'profile_theme', 'html', '');
	}

	private function read(string $name): string
	{
		return (string) file_get_contents($this->getDirectory() . $name . self::EXTENSION);
	}

	private function getDirectory(): string
	{
		return $this->appHelper->getBasePath() . self::DIRECTORY;
	}
}
