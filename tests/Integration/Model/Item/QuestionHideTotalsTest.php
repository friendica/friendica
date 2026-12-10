<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Item;

use Friendica\Base\Render\Renderer;
use Friendica\Domain\Post\Item;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;

class QuestionHideTotalsTest extends FixtureTestCase
{
	// Post 20001 of the fixture is a local post of user 1042, post 20007 is a remote post that is visible to user 1042
	private const LOCAL_URI_ID  = 20001;
	private const REMOTE_URI_ID = 20007;
	private const UID           = 1042;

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
