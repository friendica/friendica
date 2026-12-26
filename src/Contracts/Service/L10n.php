<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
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
	 * @param bool|float|int|string ...$vars values for the placeholders of the string
	 */
	public function t(string $s, ...$vars): string;

	/**
	 * Converts a language code to ISO 639-1
	 */
	public function toISO6391(string $code): string;

	/**
	 * @return array<string, string> code => name
	 */
	public function getLanguageCodes(bool $international = false, bool $sentence_start_capitalization = false): array;
}
