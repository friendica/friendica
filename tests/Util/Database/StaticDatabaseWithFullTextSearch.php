<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Util\Database;

use Friendica\Database\DBA;

/**
 * Test database that makes full text search queries work within the open test transaction
 *
 * InnoDB only indexes full text columns at commit time. Since the test harness rolls
 * back every transaction, MATCH ... AGAINST queries would never see rows inserted
 * during a test. This database searches with LIKE instead, which is visible within
 * the open transaction.
 */
class StaticDatabaseWithFullTextSearch extends StaticDatabase
{
	public function fulltextCondition(string $column, string $terms): array
	{
		return [DBA::quoteIdentifier($column) . ' LIKE ?', '%' . $terms . '%'];
	}
}
