<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Settings\Profile;

use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Module\Settings\Profile\Theme;
use Friendica\Network\HTTPException\ForbiddenException;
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
		DI::userSession()->set('nickname', 'selfcontact');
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

	public function testLoginIsRequired(): void
	{
		DI::userSession()->set('authenticated', false);

		$this->expectException(ForbiddenException::class);
		$this->post(['theme' => 'default']);
	}

	public function testDeleteOwnTheme(): void
	{
		$this->themes->saveOwn(self::UID, '{block:Posts}{/block:Posts}');
		$this->themes->select(self::UID, Themes::OWN);

		$this->post(['theme' => Themes::OWN, 'delete_own' => '1']);

		self::assertFalse($this->themes->hasOwn(self::UID));
		self::assertSame('', $this->themes->getSelected(self::UID));
	}

	public function testPageWithoutTheme(): void
	{
		$html = $this->get();

		self::assertStringContainsString('<option value="default"', $html);
		self::assertStringNotContainsString('<option value="' . Themes::OWN . '"', $html);
		self::assertStringNotContainsString('name="delete_own"', $html);
		self::assertStringNotContainsString('id="profile-theme-options"', $html);
	}

	public function testPageWithOptions(): void
	{
		$this->themes->saveOwn(self::UID, '<meta name="text:Intro <b>" content="Hi"><meta name="color:Link" content="#FFF"><meta name="color:Title" content="red"><meta name="if:Show tags" content="1">{block:Posts}{/block:Posts}');
		$this->themes->select(self::UID, Themes::OWN);
		$this->themes->saveOptions(self::UID, Themes::OWN, ['text:intro <b>' => 'Hello']);

		$html = $this->get();

		self::assertMatchesRegularExpression('~<option value="' . Themes::OWN . '"[^>]* selected~', $html);
		self::assertStringContainsString('name="delete_own"', $html);
		self::assertStringContainsString('Intro &lt;b&gt;</label>', $html);
		self::assertStringContainsString('>Hello</textarea>', $html);
		// Browsers only support colors with six digits, other values need a text field
		self::assertMatchesRegularExpression('~type="color" name="option_' . md5('color:link') . '"[^>]* value="#ffffff"~', $html);
		self::assertMatchesRegularExpression('~type="text" name="option_' . md5('color:title') . '"[^>]* value="red"~', $html);
		self::assertStringContainsString('name="option_' . md5('if:show tags') . '"', $html);
	}

	/** @return array<string, array{int, string}> */
	public static function uploadErrors(): array
	{
		return [
			'limit of the server' => [UPLOAD_ERR_INI_SIZE, 'File exceeds size limit of'],
			'incomplete'          => [UPLOAD_ERR_PARTIAL, 'File upload failed.'],
		];
	}

	#[DataProvider('uploadErrors')]
	public function testUploadError(int $error, string $message): void
	{
		$_FILES = ['themefile' => ['name' => 'theme.html', 'tmp_name' => '', 'size' => 0, 'type' => '', 'error' => $error]];

		$this->post(['theme' => 'default']);

		self::assertStringStartsWith($message, implode("\n", DI::sysmsg()->flushNotices()));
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
		self::assertSame(['The value for "Link" is invalid and was not saved.'], DI::sysmsg()->flushNotices());

		$this->post(['options_theme' => 'default', $intro => 'Other theme']);
		self::assertSame(['text:intro' => 'Hello'], $this->themes->getOptions(self::UID));
		self::assertSame(['The theme has been changed in the meantime. The options were not saved.'], DI::sysmsg()->flushNotices());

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
		self::assertCount($after === '' ? 0 : 1, DI::sysmsg()->flushNotices());
	}

	private function get(): string
	{
		DI::args()->setMethod('GET');
		$module = $this->dice->create(Theme::class, [['REQUEST_METHOD' => 'GET']]);

		return (string) $module->handleRequest(new ServerRequest('GET', DI::baseUrl() . '/settings/profile/theme'))->getBody();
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
