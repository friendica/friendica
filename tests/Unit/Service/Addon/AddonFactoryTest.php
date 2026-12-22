<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Service\Addon;

use Friendica\Service\Addon\AddonFactory;
use Friendica\Service\Addon\LegacyAddonProxy;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;

class AddonFactoryTest extends TestCase
{
	public function testTheMainFileIsInTheFolderOfTheAddon(): void
	{
		$factory = new AddonFactory('/var/addon');

		$this->assertSame('/var/addon', $factory->getAddonPath());
		$this->assertSame('/var/addon/helloaddon/helloaddon.php', $factory->getMainFile('helloaddon'));
	}

	public function testAddonExistsOnlyWithAMainFile(): void
	{
		$root = vfsStream::setup('addons', 0777, [
			'helloaddon' => ['helloaddon.php' => '<?php'],
			'nofile'     => ['other.php' => '<?php'],
		]);

		$factory = new AddonFactory($root->url());

		$this->assertTrue($factory->addonExists('helloaddon'));
		$this->assertFalse($factory->addonExists('nofile'));
		$this->assertFalse($factory->addonExists('missing'));
	}

	public function testCreateBuildsTheProxyForTheMainFile(): void
	{
		$addon = (new AddonFactory('/var/addon'))->create('helloaddon');

		$this->assertInstanceOf(LegacyAddonProxy::class, $addon);
		$this->assertSame('/var/addon/helloaddon/helloaddon.php', $addon->getMainFile());
	}
}
