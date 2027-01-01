<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Console;

use Friendica\App;
use Friendica\Console\Lock;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\Lock\Capability\ICanLock;
use Friendica\Test\ConsoleTestCase;
use PHPUnit\Framework\MockObject\MockObject;

class LockTest extends ConsoleTestCase
{
	private App\Mode $appMode;

	private ICanLock&MockObject $lockMock;

	protected function setUp(): void
	{
		parent::setUp();

		$appMode = $this->createStub(App\Mode::class);
		$appMode->method('has')->willReturn(true);
		$this->appMode = $appMode;

		// Without return value generation a call that no test expects fails the test
		$this->lockMock = $this->getMockBuilder(ICanLock::class)
			->disableAutoReturnValueGeneration()
			->getMock();
	}

	public function testList(): void
	{
		$this->lockMock->expects(self::once())->method('getLocks')->willReturn(['test', 'test2']);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'list');
		$txt = $this->dumpExecute($console);
		self::assertEquals("Listing all Locks:\ntest\ntest2\n2 locks found\n", $txt);
	}

	public function testListPrefix(): void
	{
		$this->lockMock->expects(self::once())->method('getLocks')->with('test')->willReturn(['test', 'test2']);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'list');
		$console->setArgument(1, 'test');
		$txt = $this->dumpExecute($console);
		self::assertEquals("Listing all Locks starting with \"test\":\ntest\ntest2\n2 locks found\n", $txt);
	}

	public function testDelLock(): void
	{
		$this->lockMock->expects(self::once())->method('release')->with('test', true)->willReturn(true);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'del');
		$console->setArgument(1, 'test');
		$txt = $this->dumpExecute($console);
		self::assertEquals("Lock 'test' released.\n", $txt);
	}

	public function testDelUnknownLock(): void
	{
		$this->lockMock->expects(self::once())->method('release')->with('test', true)->willReturn(false);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'del');
		$console->setArgument(1, 'test');
		$txt = $this->dumpExecute($console);
		self::assertEquals("Couldn't release Lock 'test'\n", $txt);
	}

	public function testSetLock(): void
	{
		$this->lockMock->expects(self::once())->method('isLocked')->with('test')->willReturn(false);
		$this->lockMock->expects(self::once())->method('acquire')->with('test', 120, Duration::FIVE_MINUTES)->willReturn(true);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'set');
		$console->setArgument(1, 'test');
		$txt = $this->dumpExecute($console);
		self::assertEquals("Lock 'test' acquired.\n", $txt);
	}

	public function testSetLockIsLocked(): void
	{
		$this->lockMock->expects(self::once())->method('isLocked')->with('test')->willReturn(true);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'set');
		$console->setArgument(1, 'test');
		$txt = $this->dumpExecute($console);
		self::assertEquals("[Error] 'test' is already set.\n", $txt);
	}

	public function testSetLockNotWorking(): void
	{
		$this->lockMock->expects(self::once())->method('isLocked')->with('test')->willReturn(false);
		$this->lockMock->expects(self::once())->method('acquire')->with('test', 120, Duration::FIVE_MINUTES)->willReturn(false);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'set');
		$console->setArgument(1, 'test');
		$txt = $this->dumpExecute($console);
		self::assertEquals("[Error] Unable to lock 'test'.\n", $txt);
	}

	public function testReleaseAll(): void
	{
		$this->lockMock->expects(self::once())->method('releaseAll')->willReturn(true);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'clear');
		$txt = $this->dumpExecute($console);
		self::assertEquals("Locks successfully cleared.\n", $txt);
	}

	public function testReleaseAllFailed(): void
	{
		$this->lockMock->expects(self::once())->method('releaseAll')->willReturn(false);

		$console = new Lock($this->appMode, $this->lockMock, $this->consoleArgv);
		$console->setArgument(0, 'clear');
		$txt = $this->dumpExecute($console);
		self::assertEquals("[Error] Unable to clear the locks.\n", $txt);
	}

	public function testGetHelp(): void
	{
		// Usable to purposely fail if new commands are added without taking tests into account
		$theHelp = <<<HELP
console lock - Manage node locks
Synopsis
	bin/console lock list [<prefix>] [-h|--help|-?] [-v]
	bin/console lock set <lock> [<timeout> [<ttl>]] [-h|--help|-?] [-v]
	bin/console lock del <lock> [-h|--help|-?] [-v]
	bin/console lock clear [-h|--help|-?] [-v]

Description
	bin/console lock list [<prefix>]
		List all locks, optionally filtered by a prefix

	bin/console lock set <lock> [<timeout> [<ttl>]]
		Sets manually a lock, optionally with the provided TTL (time to live) with a default of five minutes.

	bin/console lock del <lock>
		Deletes a lock.

	bin/console lock clear
		Clears all locks

Options
    -h|--help|-? Show help information
    -v           Show more debug information.

HELP;
		$console = new Lock($this->appMode, $this->lockMock, [$this->consoleArgv]);
		$console->setOption('help', true);

		$txt = $this->dumpExecute($console);

		self::assertEquals($txt, $theHelp);
	}
}
