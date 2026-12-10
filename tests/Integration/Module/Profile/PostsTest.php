<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Profile;

use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Profile\Posts;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;

class PostsTest extends FixtureTestCase
{
	private const NICKNAME = 'selfcontact'; // Local user from api.fixture.php.
	private const UID      = 1042;

	// Post 20007 of the fixture is a remote post, visible to user 1042
	private const URI_ID = 20007;
	private const BODY   = 'perspiciatis impedit voluptatem';

	protected function setUp(): void
	{
		parent::setUp();
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		// Owner data is cached statically per uid, fixture changes would not be seen otherwise.
		(new \ReflectionProperty(User::class, 'owner'))->setValue(null, []);

		Question::update(self::URI_ID, ['multiple' => false, 'voters' => 1]);
		foreach (['Tacos', 'Pizza'] as $id => $name) {
			QuestionOption::update(self::URI_ID, $id, ['name' => $name, 'replies' => 1 - $id]);
		}

		DI::pollVoteRepository()->insert(self::URI_ID, 0, Contact::getPublicIdByUserId(self::UID));
	}

	public function testOwnerSeesThePollsTheyVotedOn(): void
	{
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::UID);

		$response = $this->handle('votes');

		self::assertSame(200, $response->getStatusCode());
		self::assertStringContainsString(self::BODY, (string) $response->getBody());
	}

	public function testVisitorsDontSeeTheVotes(): void
	{
		$this->expectException(ForbiddenException::class);
		$this->handle('votes');
	}

	private function handle(string $filter): ResponseInterface
	{
		DI::args()->setMethod('GET');
		$module = $this->dice->create(Posts::class, [['REQUEST_METHOD' => 'GET'], ['nickname' => self::NICKNAME, 'filter' => $filter]]);

		return $module->handleRequest(new ServerRequest('GET', DI::baseUrl() . '/profile/' . self::NICKNAME . '/' . $filter));
	}
}
