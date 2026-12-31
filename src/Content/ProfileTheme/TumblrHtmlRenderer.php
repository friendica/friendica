<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\ValueObject\Photo;
use Friendica\Core\Renderer;

/**
 * Renders the elements that Tumblr themes get as HTML instead of plain values.
 */
readonly class TumblrHtmlRenderer
{
	/**
	 * @param list<Photo> $photos
	 */
	public function renderPhotoset(array $photos): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate('profile_theme/photoset.tpl'), ['$photos' => $photos]);
	}

	/**
	 * Themes can't use scripts, so the button leads to the page where the visitor can interact with the post
	 */
	public function renderButton(string $class, string $symbol, string $url, string $label): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate('profile_theme/button.tpl'), [
			'$class'  => $class,
			'$symbol' => $symbol,
			'$url'    => $url,
			'$label'  => $label,
		]);
	}
}
