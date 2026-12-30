<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Settings\Profile;

use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Module\Settings\Profile\Theme;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Security\FormSecurityToken;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

class ThemeTest extends FixtureTestCase
{
	private const UID = 1042; // Local user from api.fixture.php.

	private array $originalFiles;
	private Themes $themes;

	protected function setUp(): void
	{
		parent::setUp();
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		$this->originalFiles = $_FILES;
		$this->themes        = $this->dice->create(Themes::class);
		// The virtual file system of the tests doesn't contain the themes
		DI::config()->set('system', 'basepath', dirname(__DIR__, 5));
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::UID);
	}

	protected function tearDown(): void
	{
		$_FILES = $this->originalFiles;
		parent::tearDown();
	}

	public function testSelectAndDeselect(): void
	{
		$this->post(['theme' => 'default']);
		self::assertSame('default', $this->themes->getSelected(self::UID));

		$this->post(['theme' => '']);
		self::assertSame('', $this->themes->getSelected(self::UID));
	}

	public function testInvalidTokenChangesNothing(): void
	{
		$this->post(['theme' => 'default', 'form_security_token' => 'invalid']);

		self::assertSame('', $this->themes->getSelected(self::UID));
	}

	/** @return array<string, array{string, bool}> */
	public static function uploads(): array
	{
		return [
			'theme'     => ['<h1>{Title}</h1>{block:Posts}{Body}{/block:Posts}', true],
			'no theme'  => ['<h1>Title</h1>', false],
			'binary'    => ["{block:Posts}\xff\xfe", false],
			'too large' => ['{block:Posts}' . str_repeat('x', 512 * 1024), false],
		];
	}

	#[DataProvider('uploads')]
	public function testUpload(string $html, bool $accepted): void
	{
		$path = $this->root->url() . '/theme.html';
		file_put_contents($path, $html);
		$_FILES = ['themefile' => ['name' => 'theme.html', 'tmp_name' => $path, 'size' => strlen($html), 'type' => 'text/html', 'error' => UPLOAD_ERR_OK]];

		$this->post(['theme' => '']);

		self::assertSame($accepted ? Themes::OWN : '', $this->themes->getSelected(self::UID));
		self::assertSame($accepted, $this->themes->hasOwn(self::UID));
	}

	public function testOptions(): void
	{
		$this->themes->saveOwn(self::UID, '<meta name="text:Intro" content="Hi"><meta name="color:Link" content="#fff">{block:Posts}{/block:Posts}');
		$this->themes->select(self::UID, Themes::OWN);

		$intro = 'option_' . md5('text:intro');
		$color = 'option_' . md5('color:link');

		$this->post(['options_theme' => Themes::OWN, $intro => 'Hello', $color => 'red;}']);
		self::assertSame(['text:intro' => 'Hello'], $this->themes->getOptions(self::UID));

		$this->post(['options_theme' => 'default', $intro => 'Other theme']);
		self::assertSame(['text:intro' => 'Hello'], $this->themes->getOptions(self::UID));

		$this->post(['options_theme' => Themes::OWN, 'reset' => '1', $intro => 'Hello']);
		self::assertSame([], $this->themes->getOptions(self::UID));
	}

	/** @return array<string, array{string, string}> */
	public static function photoPermissions(): array
	{
		return [
			'only visible for the owner'    => ['<3042>', ''],
			'shared with selected contacts' => ['<3042><3044>', '<3042><3044>'],
			'public'                        => ['', ''],
		];
	}

	#[DataProvider('photoPermissions')]
	public function testPhotosOfOptionsArePublished(string $before, string $after): void
	{
		$photo = ['uid' => self::UID, 'resource-id' => 'themephoto'];
		DI::dba()->insert('photo', $photo + ['contact-id' => 3042, 'guid' => 'themephoto', 'data' => '', 'allow_cid' => $before, 'allow_gid' => '', 'deny_cid' => '', 'deny_gid' => '']);

		$this->themes->saveOwn(self::UID, '<meta name="image:Logo" content="">{block:Posts}{/block:Posts}');
		$this->themes->select(self::UID, Themes::OWN);

		$url = DI::baseUrl() . '/photo/themephoto-0.png';
		$this->post(['options_theme' => Themes::OWN, 'option_' . md5('image:logo') => $url]);

		self::assertSame(['image:logo' => $url], $this->themes->getOptions(self::UID));
		self::assertSame($after, DI::dba()->selectFirst('photo', ['allow_cid'], $photo)['allow_cid']);
	}

	private function post(array $request): void
	{
		$request += ['form_security_token' => $this->dice->create(FormSecurityToken::class)->create('settings_profile_theme')];

		DI::args()->setMethod('POST');
		$module = $this->dice->create(Theme::class, [['REQUEST_METHOD' => 'POST']]);

		try {
			$module->handleRequest((new ServerRequest('POST', DI::baseUrl() . '/settings/profile/theme'))->withParsedBody($request));
			self::fail('The form must redirect.');
		} catch (FoundException) {
			// The stored values are checked by the tests
		}
	}
}
