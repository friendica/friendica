<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Video;

/**
 * State of the fetching of the latest videos of a channel
 */
enum FetchState
{
	case None;
	case Queued;
	case Running;
}
