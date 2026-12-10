<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Item;

use Friendica\Delivery\Http\Router;
use Friendica\Base\App\EarlyExitException;
use Friendica\Delivery\Content\Post\PollRenderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Delivery\Module\Item\Vote;
use Friendica\Feature\Poll\PollVoting;
use Friendica\Base\Session\FormSecurityToken;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\UnprocessableEntityException;

final class VoteTest extends FixtureTestCase
{
	// Post 20001 of the fixture (post-user 1501), visible to user 1042
	private const ITEM_ID = 1501;
	private const URI_ID  = 20001;
	private const UID     = 1042;

	private FormSecurityToken $formSecurityToken;

	protected function setUp(): void
	{
		parent::setUp();

		$this->useHttpMethod(Router::POST);

		Question::update(self::URI_ID, ['multiple' => false, 'end-time' => DateTimeFormat::utc('now + 1 day')]);
		QuestionOption::update(self::URI_ID, 0, ['name' => 'Yes', 'replies' => 0]);
		QuestionOption::update(self::URI_ID, 1, ['name' => 'No', 'replies' => 0]);

		// The author of a poll can't vote on it, so the local poll gets another author
		foreach (['post', 'post-user', 'post-thread', 'post-thread-user'] as $table) {
			DBA::update($table, ['author-id' => 3043], ['uri-id' => self::URI_ID]);
		}

		$this->formSecurityToken = $this->dice->create(FormSecurityToken::class);
	}

	private function vote(array $body, int $uid = self::UID): ResponseInterface
	{
		$session = $this->createMock(IHandleUserSessions::class);
		$session->method('isAuthenticated')->willReturn($uid > 0);
		$session->method('getLocalUserId')->willReturn($uid ?: false);

		$request = (new ServerRequest('POST', 'https://friendica.local/item/' . self::ITEM_ID . '/vote'))->withParsedBody($body);

		$module = new Vote($session, $this->formSecurityToken, DI::pollVoting(), $this->dice->create(PollRenderer::class), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), [], ['id' => (string) self::ITEM_ID], DI::eventDispatcher());

		try {
			return $module->handleRequest($request);
		} catch (EarlyExitException $e) { // @phpstan-ignore catch.neverThrown
			return $e->getResponse();
		}
	}

	private function validToken(): string
	{
		return $this->formSecurityToken->create(PollVoting::FORM_TOKEN);
	}

	private function ownChoices(): array
	{
		return DI::pollVoteRepository()->getChoices(self::URI_ID, Contact::getPublicIdByUserId(self::UID));
	}

	public function testValidVoteIsRecorded(): void
	{
		$response = $this->vote(['choices' => ['1'], 'form_security_token' => $this->validToken()]);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame('ok', json_decode((string) $response->getBody(), true)['status']);
		self::assertSame([1], $this->ownChoices());
	}

	public function testVoteReturnsThePollWithTheCurrentCounts(): void
	{
		$response = $this->vote(['choices' => ['1'], 'form_security_token' => $this->validToken()]);

		$html = json_decode((string) $response->getBody(), true)['html'];
		self::assertStringContainsString('class="poll"', $html);
		self::assertStringContainsString('No (100%, 1 vote)', $html);
		self::assertStringContainsString('1 voter.', $html);
		self::assertStringNotContainsString('poll-form', $html);
	}

	public function testVoteReturnsThePollWithTheOwnChoiceMarked(): void
	{
		$response = $this->vote(['choices' => ['1'], 'form_security_token' => $this->validToken()]);

		$html = json_decode((string) $response->getBody(), true)['html'];
		self::assertSame(1, substr_count($html, 'poll-option-own-marker'));
		self::assertMatchesRegularExpression('/poll-option-own">.*?No \(100%, 1 vote\)/s', $html);
	}

	public function testSecondVoteIsRejected(): void
	{
		$this->vote(['choices' => ['0'], 'form_security_token' => $this->validToken()]);

		try {
			$this->vote(['choices' => ['1'], 'form_security_token' => $this->validToken()]);
			self::fail('The second vote has been accepted');
		} catch (UnprocessableEntityException) {
			self::assertSame([0], $this->ownChoices());
		}
	}

	public function testAnonymousRequestIsForbidden(): void
	{
		$this->expectException(ForbiddenException::class);
		$this->vote(['choices' => ['0'], 'form_security_token' => $this->validToken()], 0);
	}

	public function testMissingFormTokenIsForbidden(): void
	{
		try {
			$this->vote(['choices' => ['0']]);
			self::fail('The vote has been accepted without a form token');
		} catch (ForbiddenException) {
			self::assertSame([], $this->ownChoices());
		}
	}

	public function testFormTokenOfAnotherFormIsForbidden(): void
	{
		$this->expectException(ForbiddenException::class);
		$this->vote(['choices' => ['0'], 'form_security_token' => $this->formSecurityToken->create('other_form')]);
	}
}
