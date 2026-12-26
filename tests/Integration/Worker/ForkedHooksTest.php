<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Worker;

use Friendica\Core\Hook;
use Friendica\Core\Hooks\HookEventBridge;
use Friendica\Core\Worker;
use Friendica\DI;
use Friendica\Protocol\Delivery;
use Friendica\Test\FixtureTestCase;
use Friendica\Worker\Cron;
use Friendica\Worker\Expire;
use Friendica\Worker\Notifier;

/**
 * The hooks `cron`, `notifier_normal` and `expire` run in one worker job per hook.
 */
class ForkedHooksTest extends FixtureTestCase
{
	private const POST_URI_ID = 20001; // Public post of the local user from api.fixture.php.

	private const USER_ID = 1042;

	private const HOOK_FILE = __DIR__ . '/../../Util/hooks/fork_hooks.php';

	protected function setUp(): void
	{
		parent::setUp();

		/** @var \Friendica\Core\Event\EventDispatcher */
		$eventDispatcher = DI::eventDispatcher();
		foreach (HookEventBridge::getStaticSubscribedEvents() as $eventName => $method) {
			$eventDispatcher->addListener($eventName, [HookEventBridge::class, $method]);
		}

		DI::appHelper()->setQueue(['priority' => Worker::PRIORITY_HIGH, 'created' => '2026-01-01 00:00:00']);
		DI::dba()->delete('workerqueue', ['done' => false]);
	}

	protected function tearDown(): void
	{
		DI::dba()->delete('hook', ['file' => self::HOOK_FILE]);
		Hook::loadHooks();
		parent::tearDown();
	}

	private function registerHook(string $hook, string $function): void
	{
		DI::dba()->insert('hook', ['hook' => $hook, 'file' => self::HOOK_FILE, 'function' => $function]);
		Hook::loadHooks();
	}

	/**
	 * @return list<array{priority: int, parameter: array<int, mixed>}>
	 */
	private function jobs(string $command): array
	{
		$jobs = [];
		foreach (DI::dba()->selectToArray('workerqueue', ['priority', 'parameter'], ['command' => $command]) as $job) {
			$jobs[] = ['priority' => (int) $job['priority'], 'parameter' => json_decode((string) $job['parameter'], true)];
		}

		return $jobs;
	}

	public function testCronQueuesAJobPerHook(): void
	{
		$this->registerHook('cron', 'forktest_cron');

		// Keep the hourly and daily work of the cron out of the test
		DI::keyValue()->set('last_cron', 0);
		DI::keyValue()->set('last_cron_hourly', time());
		DI::keyValue()->set('last_cron_daily', time());
		file_put_contents(DI::appHelper()->getBasePath() . '/.htaccess', '');

		Cron::execute();

		self::assertSame(
			[['priority' => Worker::PRIORITY_MEDIUM, 'parameter' => ['cron', [self::HOOK_FILE, 'forktest_cron'], null]]],
			$this->jobs('ForkHook'),
		);
	}

	public function testExpireQueuesAJobPerHook(): void
	{
		$this->registerHook('expire', 'forktest_expire');

		Expire::execute();

		self::assertContains(
			['priority' => Worker::PRIORITY_HIGH, 'parameter' => ['hook', 'forktest_expire']],
			$this->jobs('Expire'),
		);
	}

	public function testNotifierQueuesAJobPerHookWithTheItem(): void
	{
		$this->registerHook('notifier_normal', 'forktest_notifier');

		Notifier::execute(Delivery::POST, self::POST_URI_ID, self::USER_ID);

		$jobs = $this->jobs('ForkHook');

		self::assertCount(1, $jobs);
		self::assertSame(Worker::PRIORITY_HIGH, $jobs[0]['priority']);
		self::assertSame('notifier_normal', $jobs[0]['parameter'][0]);
		self::assertSame(self::POST_URI_ID, (int) $jobs[0]['parameter'][2]['uri-id']);
	}

	public function testNotifierWithoutConnectorsQueuesNoHookJob(): void
	{
		$this->registerHook('notifier_normal', 'forktest_notifier');

		Notifier::execute(Delivery::POST, self::POST_URI_ID, self::USER_ID, false);

		self::assertSame([], $this->jobs('ForkHook'));
	}

	public function testHookForkCanPreventTheNotifierJob(): void
	{
		$this->registerHook('notifier_normal', 'forktest_notifier');
		$this->registerHook('hook_fork', 'forktest_hook_fork');

		Notifier::execute(Delivery::POST, self::POST_URI_ID, self::USER_ID);

		self::assertSame([], $this->jobs('ForkHook'));
	}
}
