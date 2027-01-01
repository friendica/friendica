<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Dice\Dice;
use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Module\Api\ApiResponse;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;

/**
 * Preview of a new post in mod/item.php
 */
final class ItemPreviewTest extends FixtureTestCase
{
	private const UID = 1042; // Local user from api.fixture.php

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
		DI::session()->set('my_address', 'selfcontact@friendica.local');

		// Without a recent date, the profile would be fetched.
		DI::dba()->update('apcontact', ['updated' => DateTimeFormat::utcNow()], ['url' => 'https://friendica.local/profile/selfcontact']);

		require_once 'mod/item.php';
	}

	protected function tearDown(): void
	{
		DI::session()->clear();
		$_REQUEST = [];

		parent::tearDown();
	}

	public function testPreviewIsRenderedWithoutWarnings(): void
	{
		$_REQUEST = ['preview' => '1', 'body' => 'Text for the preview', 'form_security_token' => BaseModule::getFormSecurityToken('action')];

		$warnings = [];
		set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
			$warnings[] = $message;
			return true;
		}, E_WARNING);

		try {
			$content = $this->getContent(item_post(...));
		} finally {
			restore_error_handler();
		}

		self::assertStringContainsString('Text for the preview', json_decode($content, true)['preview']);
		self::assertSame([], $warnings);
	}

	/**
	 * The exception prevents that System::jsonExit() ends the process.
	 */
	private function getContent(\Closure $handler): string
	{
		$response = $this->createStub(ApiResponse::class);
		$response->method('addContent')->willReturnCallback(static function (string $content): never {
			throw new \RuntimeException($content);
		});

		$dice = $this->createStub(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name, array $params = []): object => $name === ApiResponse::class ? $response : $this->dice->create($name, $params));
		DI::init($dice, true);

		try {
			$handler();
		} catch (\RuntimeException $exception) {
			return $exception->getMessage();
		} finally {
			DI::init($this->dice);
		}

		self::fail('The preview was not sent');
	}
}
