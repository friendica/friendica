<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\Conversation;

use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The tree handling behind the targeted insert of a freshly posted reply (Module\Item\Comment)
 * and the per-user rendering options.
 *
 * Runs without a database or templates: only private helpers are used, on plain arrays and stubbed settings.
 */
class ConversationRendererTest extends TestCase
{
	private ConversationRenderer $renderer;

	protected function setUp(): void
	{
		parent::setUp();

		$this->renderer = (new ReflectionClass(ConversationRenderer::class))->newInstanceWithoutConstructor();
	}

	private function call(string $method, array $args): mixed
	{
		return (new ReflectionMethod(ConversationRenderer::class, $method))->invoke($this->renderer, ...$args);
	}

	/**
	 * Root 1 with the comments 2 (answered by 4, which is answered by 5) and 3.
	 */
	private function thread(): array
	{
		return [
			'uriid'    => 1,
			'children' => [
				[
					'uriid'    => 2,
					'children' => [
						['uriid' => 4, 'children' => [['uriid' => 5, 'children' => []]]],
					],
				],
				['uriid' => 3, 'children' => []],
			],
		];
	}

	public function testFindNodeFindsRootAndNestedNodes(): void
	{
		self::assertSame(1, $this->call('findNodeByUriId', [$this->thread(), 1])['uriid']);
		self::assertSame(3, $this->call('findNodeByUriId', [$this->thread(), 3])['uriid']);
		self::assertSame(5, $this->call('findNodeByUriId', [$this->thread(), 5])['uriid']);
	}

	public function testFindNodeReturnsNullForUnknownNode(): void
	{
		self::assertNull($this->call('findNodeByUriId', [$this->thread(), 99]));
	}

	public function testIsolateReplyKeepsOnlyTheReplyBelowTheRoot(): void
	{
		$result = $this->call('isolateReply', [$this->thread(), 3]);

		self::assertSame(1, $result['uriid']);
		self::assertCount(1, $result['children']);
		self::assertSame(3, $result['children'][0]['uriid']);
		self::assertSame([], $result['children'][0]['children']);
	}

	public function testIsolateReplyDropsTheRepliesOfTheReply(): void
	{
		$result = $this->call('isolateReply', [$this->thread(), 2]);

		self::assertCount(1, $result['children']);
		self::assertSame(2, $result['children'][0]['uriid']);
		self::assertSame([], $result['children'][0]['children']);
	}

	public function testIsolateReplyReturnsNullForUnknownReply(): void
	{
		self::assertNull($this->call('isolateReply', [$this->thread(), 99]));
	}

	public function testSelectInsertNodeIsolatesAReplyToTheThreadStarter(): void
	{
		$comment = ['uri-id' => 3, 'thr-parent-id' => 1, 'parent-uri-id' => 1];

		$result = $this->call('selectInsertNode', [$this->thread(), $comment]);

		self::assertSame(1, $result['uriid']);
		self::assertCount(1, $result['children']);
		self::assertSame(3, $result['children'][0]['uriid']);
	}

	public function testSelectInsertNodeReturnsTheParentSubtreeOfANestedReply(): void
	{
		$comment = ['uri-id' => 5, 'thr-parent-id' => 4, 'parent-uri-id' => 1];

		$result = $this->call('selectInsertNode', [$this->thread(), $comment]);

		self::assertSame(4, $result['uriid']);
		self::assertSame(5, $result['children'][0]['uriid']);
	}

	public function testSelectInsertNodeReturnsNullForUnknownParent(): void
	{
		$comment = ['uri-id' => 8, 'thr-parent-id' => 99, 'parent-uri-id' => 1];

		self::assertNull($this->call('selectInsertNode', [$this->thread(), $comment]));
	}

	public function testIsolateReplyLeavesTheSuppliedThreadUntouched(): void
	{
		$thread = $this->thread();

		$this->call('isolateReply', [$thread, 3]);

		self::assertSame($this->thread(), $thread);
	}

	public static function commentsModeProvider(): array
	{
		return [
			'string compact' => ['1', ConversationRenderer::COMMENTS_MODE_COMPACT],
			'string hidden'  => ['2', ConversationRenderer::COMMENTS_MODE_HIDDEN],
			'true'           => [true, ConversationRenderer::COMMENTS_MODE_COMPACT],
			'int hidden'     => [2, ConversationRenderer::COMMENTS_MODE_HIDDEN],
			'zero'           => [0, ConversationRenderer::COMMENTS_MODE_ALL],
			'unknown value'  => [3, ConversationRenderer::COMMENTS_MODE_ALL],
			'null'           => [null, ConversationRenderer::COMMENTS_MODE_ALL],
			'false'          => [false, ConversationRenderer::COMMENTS_MODE_ALL],
		];
	}

	#[DataProvider('commentsModeProvider')]
	public function testNormalizeCommentsMode(mixed $stored, int $expected): void
	{
		self::assertSame($expected, ConversationRenderer::normalizeCommentsMode($stored));
	}

	public static function clickToDisplayProvider(): array
	{
		return [
			'enabled, all comments'     => [1042, true, ConversationRenderer::COMMENTS_MODE_ALL, true],
			'enabled, compact comments' => [1042, true, ConversationRenderer::COMMENTS_MODE_COMPACT, true],
			'enabled, hidden comments'  => [1042, true, ConversationRenderer::COMMENTS_MODE_HIDDEN, true],
			'setting off'               => [1042, false, ConversationRenderer::COMMENTS_MODE_COMPACT, false],
			'not logged in'             => [0, true, ConversationRenderer::COMMENTS_MODE_COMPACT, false],
		];
	}

	#[DataProvider('clickToDisplayProvider')]
	public function testIsClickToDisplayEnabled(int $uid, bool $clickToDisplay, int $commentsMode, bool $expected): void
	{
		$pConfig = $this->createStub(IManagePersonalConfigValues::class);
		$pConfig->method('get')->willReturnCallback(fn (int $uid, string $cat, string $key): bool|int|null => match ($key) {
			'click_to_display' => $clickToDisplay,
			'compact_timeline' => $commentsMode,
			default            => null,
		});
		(new ReflectionProperty(ConversationRenderer::class, 'pConfig'))->setValue($this->renderer, $pConfig);

		self::assertSame($expected, $this->call('isClickToDisplayEnabled', [$uid]));
	}
}
