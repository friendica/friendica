<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired when a message is encapsulated with an unknown algorithm, to allow addons to provide the encapsulated result.
 *
 * @internal
 */
final class OtherEncapsulateEvent extends AbstractEvent
{
	public const NAME = 'friendica.data.other_encapsulate';

	/** @var array<string, mixed>|string */
	private array|string $result;

	/**
	 * @internal
	 */
	public function __construct(
		private readonly string $data,
		private readonly string $pubkey,
		private readonly string $alg,
	) {
		$this->result = $data;

		parent::__construct(self::NAME);
	}

	public function getData(): string
	{
		return $this->data;
	}

	public function getPubkey(): string
	{
		return $this->pubkey;
	}

	public function getAlg(): string
	{
		return $this->alg;
	}

	/**
	 * @return array<string, mixed>|string
	 */
	public function getResult(): array|string
	{
		return $this->result;
	}

	/**
	 * @param array<string, mixed>|string $result
	 */
	public function setResult(array|string $result): void
	{
		$this->result = $result;
	}
}
