<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Friendica\DI;
use Friendica\Module\Group;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Test\FixtureTestCase;
use ReflectionMethod;

final class GroupMailingListTest extends FixtureTestCase
{
	public function testMailingListIsNotFoundForVisitors(): void
	{
		$this->loadFixture(__DIR__ . '/../../Fixtures/media-type/fixture.php', DI::dba());
		DI::config()->set('system', 'block_public', false);

		$module = $this->dice->create(Group::class, [['REQUEST_URI' => '/group/3921'] + $_SERVER, ['id' => '3921']]);

		$this->expectException(NotFoundException::class);

		(new ReflectionMethod($module, 'content'))->invoke($module, []);
	}
}
