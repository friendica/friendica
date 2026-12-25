<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Content\Text;

use Friendica\Base\Util\Strings;
use Michelf\MarkdownExtra;
use ReflectionClass;
use TypeError;
use UnexpectedValueException;

class MarkdownParser extends MarkdownExtra
{
	/**
	 * The library ignores a failing preg_split(), e.g. on a PCRE backtrack or JIT stack limit, and then dies with a TypeError.
	 *
	 * @throws UnexpectedValueException if the library failed on the text
	 */
	public function transform($text): string
	{
		try {
			return parent::transform($text);
		} catch (TypeError $e) {
			if (!str_starts_with($e->getFile(), dirname((new ReflectionClass(MarkdownExtra::class))->getFileName()))) {
				throw $e;
			}

			throw new UnexpectedValueException('Markdown parsing failed: ' . $e->getMessage(), 0, $e);
		}
	}

	protected function doAutoLinks($text)
	{
		$text = parent::doAutoLinks($text);

		$text = preg_replace_callback(
			Strings::autoLinkRegEx(),
			$this->_doAutoLinks_url_callback(...),
			$text,
		);

		return $text;
	}
}
