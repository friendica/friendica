<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Item;

use Friendica\App\Arguments;
use Friendica\App\Router;
use Friendica\AppHelper;
use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Module\Item\Compose;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class ComposeTest extends FixtureTestCase
{
	private const UID         = 1042; // Local user from api.fixture.php
	private const SELF_PUBLIC = 3048;
	private const FRIEND      = 3046;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	protected function tearDown(): void
	{
		DI::session()->clear();
		$_REQUEST = [];

		parent::tearDown();
	}

	public function testFormHasAValidToken(): void
	{
		self::assertSame(1, preg_match('/name="form_security_token" value="([^"]+)"/', $this->show(), $matches));

		$_REQUEST['form_security_token'] = $matches[1];
		self::assertTrue(BaseModule::checkFormSecurityToken('action'));
	}

	public function testPostWithoutAValidTokenKeepsTheInput(): void
	{
		$posts = DBA::count('post-user');

		$page = $this->submit([
			'title'        => 'Submitted title',
			'body'         => 'Submitted text',
			'visibility'   => 'public',
			'scheduled_at' => '2030-05-06 07:08',
			'created_at'   => 'invalid',
		]);

		self::assertSame($posts, DBA::count('post-user'));
		self::assertContains(BaseModule::getFormSecurityStandardErrorMessage(), DI::sysmsg()->flushNotices());
		self::assertStringContainsString('Submitted title', $page);
		self::assertStringContainsString('Submitted text', $page);
		self::assertStringContainsString('2030-05-06 07:08', $page);
	}

	public static function dataVisibility(): iterable
	{
		yield 'public' => [['visibility' => 'public', 'contact_allow' => (string) self::FRIEND], 'public', ''];
		yield 'custom with a contact' => [['visibility' => 'custom', 'contact_allow' => (string) self::FRIEND], 'custom', (string) self::FRIEND];
		yield 'custom without a contact' => [['visibility' => 'custom'], 'custom', (string) self::SELF_PUBLIC];
	}

	#[DataProvider('dataVisibility')]
	public function testPostWithoutAValidTokenKeepsTheVisibility(array $request, string $visibility, string $contacts): void
	{
		// The default of the account must not win over the submitted choice.
		DBA::update('user', ['allow_cid' => '<3044>'], ['uid' => self::UID]);

		$page = $this->submit($request + ['body' => 'Submitted text']);

		self::assertSame($visibility, $this->getCheckedVisibility($page));
		self::assertStringContainsString('name="contact_allow" value="' . $contacts . '"', $page);
	}

	public function testLinkDoesNotSetTheVisibility(): void
	{
		DBA::update('user', ['allow_cid' => '<3044>'], ['uid' => self::UID]);

		self::assertSame('custom', $this->getCheckedVisibility($this->show(['visibility' => 'public', 'body' => 'Text'])));
	}

	private function getCheckedVisibility(string $page): string
	{
		self::assertSame(1, preg_match_all('/<input[^>]*name="visibility"[^>]*value="(\w+)"[^>]*\schecked/', $page, $matches));

		return $matches[1][0];
	}

	private function show(array $query = []): string
	{
		return (string) $this->module(Router::GET)->handleRequest((new ServerRequest('GET', 'https://friendica.local/compose'))->withQueryParams($query))->getBody();
	}

	private function submit(array $body): string
	{
		$_REQUEST = $body;

		return (string) $this->module(Router::POST)->handleRequest((new ServerRequest('POST', 'https://friendica.local/compose'))->withParsedBody($body))->getBody();
	}

	private function module(string $method): Compose
	{
		$appHelper = $this->createStub(AppHelper::class);
		$appHelper->method('getCurrentTheme')->willReturn('frio');

		return $this->dice->create(Compose::class, [$appHelper, new Arguments('compose', 'compose', 'compose', ['compose'], 1, $method), [], []]);
	}
}
