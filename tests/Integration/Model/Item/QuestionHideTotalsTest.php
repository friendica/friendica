<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Item;

use Friendica\Core\Renderer;
use Friendica\Model\Item;
use Friendica\Model\Post\Question;
use Friendica\Model\Post\QuestionOption;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;

class QuestionHideTotalsTest extends FixtureTestCase
{
	// Post 1 of the fixture is a local post of user 42, post 7 is a remote post that is visible to user 42
	private const LOCAL_URI_ID  = 1;
	private const REMOTE_URI_ID = 7;
	private const UID           = 42;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
	}

	private function render(int $uri_id, bool $hide_totals, string $end_time): string
	{
		Question::update($uri_id, ['multiple' => false, 'hide-totals' => $hide_totals, 'voters' => 3, 'end-time' => $end_time]);
		QuestionOption::update($uri_id, 0, ['name' => 'Tacos', 'replies' => 2]);
		QuestionOption::update($uri_id, 1, ['name' => 'Pizza', 'replies' => 1]);

		$question = Question::getByURIId($uri_id);
		$item     = [
			'id'                => $uri_id,
			'uri-id'            => $uri_id,
			'question-id'       => $question['id'],
			'question-multiple' => $question['multiple'],
			'question-voters'   => $question['voters'],
			'question-end-time' => $question['end-time'],
		];

		$method = new \ReflectionMethod(Item::class, 'addQuestions');
		return $method->invoke(null, $item, '', self::UID);
	}

	public function testHiddenTotalsAreNotShownWhileThePollIsOpen(): void
	{
		$html = $this->render(self::REMOTE_URI_ID, true, DateTimeFormat::utc('now + 1 day'));

		self::assertStringContainsString('Tacos', $html);
		self::assertStringNotContainsString('votes', $html);
		self::assertStringContainsString('Results are shown when the poll ends.', $html);
	}

	public function testHiddenTotalsAreShownWhenThePollHasEnded(): void
	{
		$html = $this->render(self::REMOTE_URI_ID, true, DateTimeFormat::utc('now - 1 minute'));

		self::assertStringContainsString('Tacos (66%, 2 votes)', $html);
		self::assertStringNotContainsString('Results are shown when the poll ends.', $html);
	}

	public function testTheAuthorSeesHiddenTotals(): void
	{
		$html = $this->render(self::LOCAL_URI_ID, true, DateTimeFormat::utc('now + 1 day'));

		self::assertStringContainsString('Tacos (66%, 2 votes)', $html);
	}

	public function testVisibleTotalsAreShown(): void
	{
		$html = $this->render(self::REMOTE_URI_ID, false, DateTimeFormat::utc('now + 1 day'));

		self::assertStringContainsString('Pizza (33%, 1 vote)', $html);
	}
}
