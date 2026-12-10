<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Moderation\Entity\Report;

/**
 * @property-read int    $lineId Terms of service text line number
 * @property-read string $text   Terms of service rule text
 */
final class Rule extends \Friendica\Base\BaseEntity
{
	public function __construct(protected int $lineId, protected string $text) {}
}
