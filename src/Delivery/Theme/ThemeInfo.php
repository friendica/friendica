<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Theme;

/**
 * Information about a theme, read from the comment block at the top of its theme.php
 *
 * @internal Use `Friendica\Delivery\Theme\Theme::getInfo()`
 */
final readonly class ThemeInfo
{
	/**
	 * @param array<int, array{name: string, link?: string}> $author
	 * @param array<int, array{name: string, link?: string}> $maintainer
	 * @param string[]                                       $features
	 */
	private function __construct(
		private string $name,
		private string $description,
		private array $author,
		private array $maintainer,
		private string $version,
		private string $credits,
		private bool $experimental,
		private bool $unsupported,
		private array $features,
	) {}

	/**
	 * @param string $themeId The name of the theme
	 * @param string $comment The comment block, may be empty
	 */
	public static function fromString(string $themeId, string $comment, bool $experimental = false, bool $unsupported = false): self
	{
		$data = [
			'name'        => $themeId,
			'description' => '',
			'version'     => '',
			'credits'     => '',
		];
		$author     = [];
		$maintainer = [];
		$features   = [];

		foreach (explode("\n", $comment) as $line) {
			$line = trim($line, "\t\n\r */");

			if (!str_contains($line, ':')) {
				continue;
			}

			[$key, $value] = array_map(trim(...), explode(':', $line, 2));
			$key           = strtolower($key);

			if ($key === 'author' || $key === 'maintainer') {
				$contributor = preg_match('|([^<]+)<([^>]+)>|', $value, $matches) ? ['name' => $matches[1], 'link' => $matches[2]] : ['name' => $value];

				if ($key === 'author') {
					$author[] = $contributor;
				} else {
					$maintainer[] = $contributor;
				}
			} elseif ($key === 'features') {
				foreach (explode(',', $value) as $index => $feature) {
					$features[$index] = trim($feature);
				}
			} elseif (array_key_exists($key, $data)) {
				$data[$key] = $value;
			}
		}

		return new self(
			$data['name'],
			$data['description'],
			$author,
			$maintainer,
			$data['version'],
			$data['credits'],
			$experimental,
			$unsupported,
			$features,
		);
	}

	public function getName(): string
	{
		return $this->name;
	}

	/**
	 * The info in the shape of the old `Theme::getInfo()`.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return [
			'name'         => $this->name,
			'description'  => $this->description,
			'author'       => $this->author,
			'maintainer'   => $this->maintainer,
			'version'      => $this->version,
			'credits'      => $this->credits,
			'experimental' => $this->experimental,
			'unsupported'  => $this->unsupported,
			'features'     => $this->features,
		];
	}
}
