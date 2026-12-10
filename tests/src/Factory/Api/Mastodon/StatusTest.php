<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Factory\Api\Mastodon;

use Friendica\Base\Hooks\Hook;
use Friendica\Base\Hooks\HookEventBridge;
use Friendica\DI;
use Friendica\Domain\Post\Post;
use Friendica\Test\FixtureTestCase;

class StatusTest extends FixtureTestCase
{
	protected $status;

	protected function setUp(): void
	{
		parent::setUp();

		DI::config()->set('system', 'no_smilies', false);

		$this->status = DI::mstdnStatus();

		/** @var \Friendica\Base\Event\EventDispatcher */
		$eventDispatcher = DI::eventDispatcher();

		foreach (HookEventBridge::getStaticSubscribedEvents() as $eventName => $methodName) {
			$eventDispatcher->addListener($eventName, [HookEventBridge::class, $methodName]);
		}

		Hook::register('smilie', 'tests/Util/SmileyWhitespaceAddon.php', 'add_test_unicode_smilies');
		Hook::loadHooks();
	}

	public function testSimpleStatus(): void
	{
		$post = Post::selectFirst([], ['id' => 1513]);
		$this->assertNotNull($post);
		$result = $this->status->createFromUriId($post['uri-id']);
		$this->assertNotNull($result);
	}

	public function testSimpleEmojiStatus(): void
	{
		$post = Post::selectFirst([], ['id' => 1514]);
		$this->assertNotNull($post);
		$result = $this->status->createFromUriId($post['uri-id'])->toArray();
		$this->assertEquals(':like: :friendica: no <code>:dislike</code> :p: :embarrassed: 🤗 ❤ :smileyheart333: 🔥', $result['content']);
		$emojis = array_fill_keys(['like', 'friendica', 'p', 'embarrassed', 'smileyheart333'], true);
		$this->assertEquals(count($emojis), count($result['emojis']));
		foreach ($result['emojis'] as $emoji) {
			$this->assertArrayHasKey($emoji['shortcode'], $emojis);
			$this->assertEquals(0, strpos((string) $emoji['url'], 'http'));
		}
	}
}
