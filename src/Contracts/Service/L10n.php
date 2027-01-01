<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * Translations and languages
 *
 * @internal Proof of concept, no BC promise yet
 */
interface L10n
{
	/**
	 * Translates the string into the language of the current request
	 *
	 * @param bool|float|int|string ...$vars values for the placeholders of the string
	 */
	public function t(string $s, ...$vars): string;

	/**
	 * Brings a language code into the form of ISO 639-1: "en-gb" becomes "en", the Norwegian "nb" and "nn" become "no"
	 * and some old codes their successors. Other codes, like the three letter ones, are returned unchanged.
	 */
	public function toISO6391(string $code): string;

	/**
	 * The languages the node can detect
	 *
	 * @param bool $international              add the English name to the native one
	 * @param bool $sentence_start_capitalization start the native name with a capital letter
	 *
	 * @return array<string, string> code => name
	 */
	public function getLanguageCodes(bool $international = false, bool $sentence_start_capitalization = false): array;
}
