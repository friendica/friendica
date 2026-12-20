<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Core\Theme;

/**
 * Information about a theme, read from the comment block at the top of its theme.php
 *
 * The block may also hold the keys "Extends", "Template-Engine" and "Item-Image-Size".
 *
 * @internal Proof of concept, use `Friendica\Core\Theme::getInfo()`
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
		private ?string $extends,
		private ?string $templateEngine,
		private ?int $itemImageSize,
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
			} elseif ($key === 'template-engine' || $key === 'extends' || $key === 'item-image-size') {
				$data[$key] = $value;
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
			isset($data['extends']) && $data['extends'] !== '' ? $data['extends'] : null,
			isset($data['template-engine']) && $data['template-engine'] !== '' ? $data['template-engine'] : null,
			isset($data['item-image-size']) && is_numeric($data['item-image-size']) ? (int) $data['item-image-size'] : null,
		);
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getExtends(): ?string
	{
		return $this->extends;
	}

	public function getTemplateEngine(): ?string
	{
		return $this->templateEngine;
	}

	public function getItemImageSize(): ?int
	{
		return $this->itemImageSize;
	}

	/**
	 * The info in the shape of the old `Theme::getInfo()`. The optional keys only exist if the theme sets them.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		$info = [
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

		if ($this->extends !== null) {
			$info['extends'] = $this->extends;
		}

		if ($this->templateEngine !== null) {
			$info['template_engine'] = $this->templateEngine;
		}

		if ($this->itemImageSize !== null) {
			$info['item_image_size'] = $this->itemImageSize;
		}

		return $info;
	}
}
