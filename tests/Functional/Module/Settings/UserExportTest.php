<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\DI;
use Friendica\Delivery\Module\Settings\UserExport;
use Friendica\Test\FixtureTestCase;

final class UserExportTest extends FixtureTestCase
{
	public function testAccountExportContainsProfilePhotosOnly(): void
	{
		DI::dba()->insert('photo', ['uid' => 1042, 'resource-id' => 'avatar', 'profile' => true, 'data' => 'a']);
		DI::dba()->insert('photo', ['uid' => 1042, 'resource-id' => 'holiday', 'profile' => false, 'data' => 'b']);

		$module = $this->dice->create(UserExport::class, [[]]);

		// The download route ends the process, so the export is called directly
		ob_start();
		(new \ReflectionMethod($module, 'echoAccount'))->invoke($module, 1042);
		$export = json_decode((string) ob_get_clean(), true);

		self::assertSame(['avatar'], array_column($export['photo'], 'resource-id'));
	}
}
