<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Factory\Api\Mastodon;

use Friendica\Core\Hook;
use Friendica\Core\Hooks\HookEventBridge;
use Friendica\DI;
use Friendica\Model\Post;
use Friendica\Test\FixtureTestCase;

class StatusTest extends FixtureTestCase
{
	// "post-user" entries of the fixture
	private const SIMPLE_POST_ID = 1513;
	private const EMOJI_POST_ID  = 1514;

	protected $status;

	protected function setUp(): void
	{
		parent::setUp();

		DI::config()->set('system', 'no_smilies', false);

		$this->status = DI::mstdnStatus();

		/** @var \Friendica\Core\Event\EventDispatcher */
		$eventDispatcher = DI::eventDispatcher();

		foreach (HookEventBridge::getStaticSubscribedEvents() as $eventName => $methodName) {
			$eventDispatcher->addListener($eventName, [HookEventBridge::class, $methodName]);
		}

		Hook::register('smilie', 'tests/Util/SmileyWhitespaceAddon.php', 'add_test_unicode_smilies');
		Hook::loadHooks();
	}

	public function testSimpleStatus(): void
	{
		$post = Post::selectFirst([], ['id' => self::SIMPLE_POST_ID]);
		$this->assertNotNull($post);
		$result = $this->status->createFromUriId($post['uri-id']);
		$this->assertNotNull($result);
	}

	public function testSimpleEmojiStatus(): void
	{
		$post = Post::selectFirst([], ['id' => self::EMOJI_POST_ID]);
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
