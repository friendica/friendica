<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\DI;
use Friendica\Test\FixtureTestCase;

final class MailListTest extends FixtureTestCase
{
	public function testConversationIsSeenOnlyWithoutUnseenMails(): void
	{
		require_once __DIR__ . '/../../../mod/message.php';

		foreach ([['read', true], ['read', true], ['unread', true], ['unread', false]] as [$conversation, $seen]) {
			DI::dba()->insert('mail', ['uid' => 1042, 'parent-uri' => $conversation, 'seen' => $seen]);
		}

		$seen = array_column(get_messages(1042, 0, 10), 'mailseen', 'parent-uri');

		self::assertEquals(['read' => 1, 'unread' => 0], $seen);
	}
}
