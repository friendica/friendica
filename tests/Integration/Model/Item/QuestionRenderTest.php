<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Item;

use Friendica\Base\Render\Renderer;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;

class QuestionRenderTest extends FixtureTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
	}

	private function renderQuestion(bool $canVote, bool $multiple): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate('content/question.tpl'), [
			'$item_id'  => 42,
			'$question' => ['id' => 1, 'multiple' => $multiple, 'voters' => 5, 'endtime' => ''],
			'$options'  => [
				['id' => 1, 'name' => 'Tabs', 'replies' => 3, 'vote' => 'Tabs (60%, 3 votes)', 'percent' => 60],
				['id' => 2, 'name' => 'Spaces', 'replies' => 2, 'vote' => 'Spaces (40%, 2 votes)', 'percent' => 40],
			],
			'$summary'       => '5 voters.',
			'$can_vote'      => $canVote,
			'$multiple'      => $multiple,
			'$vote_label'    => 'Vote',
			'$vote_recorded' => 'Your vote has been recorded.',
			'$vote_failed'   => 'Your vote could not be recorded.',
			'$vote_legend'   => 'Poll options',
			'$vote_token'    => '1234.abcd',
		]);
	}

	public function testVotingFormWhenAllowedToVote(): void
	{
		$html = $this->renderQuestion(true, false);

		self::assertStringContainsString('poll-form-42', $html);
		self::assertStringContainsString('type="radio"', $html);
		self::assertStringNotContainsString('type="checkbox"', $html);
		self::assertStringContainsString('data-item="42"', $html);
		self::assertStringContainsString('data-token="1234.abcd"', $html);
		self::assertStringNotContainsString('onsubmit', $html);
		self::assertStringContainsString('<legend class="sr-only">Poll options</legend>', $html);
		self::assertStringContainsString('Tabs (60%, 3 votes)', $html);
	}

	public function testCheckboxesForMultipleChoice(): void
	{
		$html = $this->renderQuestion(true, true);

		self::assertStringContainsString('type="checkbox"', $html);
		self::assertStringNotContainsString('type="radio"', $html);
	}

	public function testReadOnlyWhenNotAllowedToVote(): void
	{
		$html = $this->renderQuestion(false, false);

		self::assertStringNotContainsString('poll-form-42', $html);
		self::assertStringNotContainsString('<form', $html);
		self::assertStringContainsString('Tabs (60%, 3 votes)', $html);
	}
}
