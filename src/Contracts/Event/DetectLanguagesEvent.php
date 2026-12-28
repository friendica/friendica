<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * Fired after the language detection, to allow alternative language detection
 * methods to modify the result.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface DetectLanguagesEvent
{
	final public const NAME = 'friendica.data.detect_languages';

	public function getText(): string;

	/** @return array<string, int|float> language code => probability */
	public function getDetected(): array;

	/** @param array<string, int|float> $detected language code => probability */
	public function setDetected(array $detected): void;

	public function getUriId(): int;

	public function getAuthorId(): int;
}
