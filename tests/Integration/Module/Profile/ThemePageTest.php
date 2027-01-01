<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Profile;

use Friendica\BaseModule;
use Friendica\Core\EarlyExitException;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Tag;
use Friendica\Model\User;
use Friendica\Model\Verb;
use Friendica\Module\Profile\Index;
use Friendica\Module\Profile\ThemePage;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Protocol\Activity;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;

class ThemePageTest extends FixtureTestCase
{
	private const NICKNAME   = 'selfcontact'; // Local user from api.fixture.php.
	private const UID        = 1042;
	private const CONTACT_ID = 3042;

	// Post of the local user
	private const URI_ID = 20001;
	private const GUID   = '1';

	protected function setUp(): void
	{
		parent::setUp();
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		// Owner data is cached statically per uid, fixture changes would not be seen otherwise.
		(new \ReflectionProperty(User::class, 'owner'))->setValue(null, []);

		// Own posts belong to the self contact, the fixture uses the public one
		DI::dba()->update('post-user', ['contact-id' => self::CONTACT_ID], ['uri-id' => self::URI_ID, 'uid' => self::UID]);
		// The virtual file system of the tests doesn't contain the themes
		DI::config()->set('system', 'basepath', dirname(__DIR__, 4));
		DI::pConfig()->set(self::UID, 'system', 'profile_theme', 'default');
	}

	public function testIndex(): void
	{
		$response = $this->handleTheme(Index::class);

		self::assertSame(200, $response->getStatusCode());
		self::assertStringStartsWith('sandbox ', $response->getHeaderLine('Content-Security-Policy'));
		self::assertStringContainsString('/~' . self::NICKNAME . '/post/' . self::GUID . '"', (string) $response->getBody());
		self::assertStringContainsString('span.emoji.mastodon img', (string) $response->getBody());
	}

	public function testProfileKeepsTheRegularPage(): void
	{
		$response = $this->handle(Index::class, 'profile/' . self::NICKNAME);

		self::assertSame('', $response->getHeaderLine('Content-Security-Policy'));
	}

	public function testDisabledThemeKeepsTheRegularPage(): void
	{
		DI::pConfig()->delete(self::UID, 'system', 'profile_theme');

		$response = $this->handle(Index::class, '~' . self::NICKNAME);

		self::assertSame('', $response->getHeaderLine('Content-Security-Policy'));
	}

	public function testPost(): void
	{
		$response = $this->handleTheme(ThemePage::class, ['guid' => self::GUID]);

		self::assertStringStartsWith('sandbox ', $response->getHeaderLine('Content-Security-Policy'));
		self::assertStringContainsString('/~' . self::NICKNAME . '/post/' . self::GUID . '"', (string) $response->getBody());
	}

	public function testPrivatePostIsNotFound(): void
	{
		DI::dba()->update('post-origin', ['private' => Item::PRIVATE], ['uri-id' => self::URI_ID]);

		$this->expectException(NotFoundException::class);
		$this->handle(ThemePage::class, '~' . self::NICKNAME . '/post/' . self::GUID, ['guid' => self::GUID]);
	}

	public function testUnsearchableAuthorIsNotIndexed(): void
	{
		DI::dba()->update('profile', ['net-publish' => true], ['uid' => self::UID]);
		$author = DI::dba()->selectFirst('post-user', ['author-id'], ['uri-id' => self::URI_ID, 'uid' => self::UID]);

		DI::dba()->update('contact', ['unsearchable' => false], ['id' => $author['author-id']]);
		self::assertSame('', $this->handleTheme(ThemePage::class, ['guid' => self::GUID])->getHeaderLine('X-Robots-Tag'));

		DI::dba()->update('contact', ['unsearchable' => true], ['id' => $author['author-id']]);
		self::assertSame('noindex, noarchive', $this->handleTheme(ThemePage::class, ['guid' => self::GUID])->getHeaderLine('X-Robots-Tag'));
	}

	public function testTagOfResharedPost(): void
	{
		$reshared = DI::dba()->selectFirst('post-user-view', ['uri-id'], ["`uid` = ? AND `gravity` = ? AND `private` != ? AND `visible` AND NOT `deleted` AND `uri-id` != ?", 0, Item::GRAVITY_PARENT, Item::PRIVATE, self::URI_ID]);
		self::assertIsArray($reshared);

		// Turns the own post into a reshare
		$fields = ['gravity' => Item::GRAVITY_ACTIVITY, 'vid' => Verb::getID(Activity::ANNOUNCE), 'thr-parent-id' => $reshared['uri-id']];
		DI::dba()->update('post-user', $fields, ['uri-id' => self::URI_ID, 'uid' => self::UID]);
		DI::dba()->update('post-origin', $fields, ['uri-id' => self::URI_ID, 'uid' => self::UID]);
		Tag::store($reshared['uri-id'], Tag::HASHTAG, 'resharedtag');

		$body = (string) $this->handleTheme(ThemePage::class, ['tag' => 'resharedtag'])->getBody();

		self::assertStringContainsString('/~' . self::NICKNAME . '/post/', $body);
	}

	public function testTagWithoutPosts(): void
	{
		$body = (string) $this->handleTheme(ThemePage::class, ['tag' => 'unknown'])->getBody();

		self::assertStringContainsString('#unknown', $body);
		self::assertStringNotContainsString('<article', $body);
	}

	public function testDay(): void
	{
		$body = (string) $this->handleTheme(ThemePage::class, ['year' => '2020', 'month' => '01', 'day' => '01'])->getBody();

		self::assertStringContainsString('/~' . self::NICKNAME . '/post/' . self::GUID . '"', $body);
	}

	public function testInvalidDayIsNotFound(): void
	{
		$this->expectException(NotFoundException::class);
		$this->handle(ThemePage::class, '~' . self::NICKNAME . '/day/2020/02/31', ['year' => '2020', 'month' => '02', 'day' => '31']);
	}

	public function testDisabledThemeRedirects(): void
	{
		DI::pConfig()->delete(self::UID, 'system', 'profile_theme');

		$this->expectException(FoundException::class);
		$this->handle(ThemePage::class, '~' . self::NICKNAME . '/post/' . self::GUID, ['guid' => self::GUID]);
	}

	/** @param class-string<BaseModule> $class */
	private function handleTheme(string $class, array $parameters = []): ResponseInterface
	{
		try {
			$this->handle($class, '~' . self::NICKNAME, $parameters);
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}

		self::fail('Pages with a theme must exit early.');
	}

	/** @param class-string<BaseModule> $class */
	private function handle(string $class, string $command, array $parameters = []): ResponseInterface
	{
		$args   = DI::args()->determine(['QUERY_STRING' => 'pagename=' . $command, 'REQUEST_METHOD' => 'GET'], ['pagename' => $command]);
		$module = $this->dice->create($class, [$args, ['REQUEST_METHOD' => 'GET'], ['nickname' => self::NICKNAME] + $parameters]);

		return $module->handleRequest(new ServerRequest('GET', DI::baseUrl() . '/' . $command));
	}
}
