<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Util\EMailer;

use Friendica\App\BaseURL;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Test\Util\VFSTrait;
use Friendica\Util\EMailer\MailBuilder;
use Friendica\Util\EMailer\SystemMailBuilder;
use Psr\Log\NullLogger;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class SystemMailBuilderTest extends TestCase
{
	use VFSTrait;

	/** @var IManageConfigValues&Stub */
	private $config;
	/** @var L10n&Stub */
	private $l10n;
	/** @var BaseURL&Stub */
	private $baseUrl;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setUpVfsDir();

		$this->config = $this->createStub(IManageConfigValues::class);
		$this->config->method('get')->willReturnCallback(fn (string $cat, string $key): string => match ([$cat, $key]) {
			['config', 'admin_name'] => 'Admin',
			default                  => self::fail('Unexpected call'),
		});
		$this->l10n = $this->createStub(L10n::class);
		$this->l10n->method('t')->willReturnArgument(0);
		$this->baseUrl = $this->createStub(BaseURL::class);
		$this->baseUrl->method('getHost')->willReturn('friendica.local');
		$this->baseUrl->method('__toString')->willReturn('http://friendica.local');
	}

	/**
	 * Test if the builder instance can get created
	 */
	public function testBuilderInstance(): void
	{
		$builder = new SystemMailBuilder($this->l10n, $this->baseUrl, $this->config, new NullLogger(), 'moreply@friendica.local', 'FriendicaSite');

		self::assertInstanceOf(MailBuilder::class, $builder); // @phpstan-ignore staticMethod.alreadyNarrowedType
		self::assertInstanceOf(SystemMailBuilder::class, $builder); // @phpstan-ignore staticMethod.alreadyNarrowedType
	}
}
