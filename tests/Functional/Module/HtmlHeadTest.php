<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Friendica\App\Arguments;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Module\HCard;
use Friendica\Module\Item\Display;
use Friendica\Module\Profile\Profile;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;

/** Stored values have to arrive unchanged in the attributes of the HTML head. */
class HtmlHeadTest extends FixtureTestCase
{
	private const UID         = 1042;
	private const NICKNAME    = 'selfcontact';
	private const URI_ID      = 20001;
	private const GUID        = '1';
	private const RESOURCE_ID = '0123456789abcdef0123456789abcdef';
	private const SPECIAL     = 'a&amp;b&c"><i>';

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DI::page()['htmlhead'] = '';
	}

	public function testProfile(): void
	{
		$this->setOwnerValues();

		$this->dice->create(Profile::class, [[], ['nickname' => self::NICKNAME]])->handleRequest(new ServerRequest('GET', '/'));

		$this->assertHeadValue('https://server.example/' . self::SPECIAL, '//link[@rel="openid.server"]/@href');
		$this->assertHeadValue('https://id.example/' . self::SPECIAL, '//link[@rel="openid.delegate"]/@href');
		$this->assertHeadValue(self::SPECIAL, '//meta[@name="keywords"]/@content');
	}

	public function testHCard(): void
	{
		$this->setOwnerValues();
		DI::config()->set('system', 'block_public', true);

		$this->dice->create(HCard::class, [[], ['profile' => self::NICKNAME]])->handleRequest(new ServerRequest('GET', '/'));

		$this->assertHeadValue('https://server.example/' . self::SPECIAL, '//link[@rel="openid.server"]/@href');
		$this->assertHeadValue('https://id.example/' . self::SPECIAL, '//link[@rel="openid.delegate"]/@href');
		$this->assertHeadValue('https://feed.example/' . self::SPECIAL, '//link[@rel="alternate"]/@href');
		$this->assertHeadValue(self::SPECIAL, '//meta[@name="keywords"]/@content');
	}

	public function testDisplay(): void
	{
		$plink  = DI::baseUrl() . '/display/' . self::SPECIAL;
		$avatar = 'https://avatar.example/' . self::SPECIAL;
		DI::dba()->update('post-content', ['plink' => $plink], ['uri-id' => self::URI_ID]);
		DI::dba()->update('contact', ['thumb' => $avatar], ["`id` != ?", 0]);

		$this->display();

		$this->assertHeadValue($plink, '//meta[@name="twitter:url"]/@content');
		$this->assertHeadValue($plink, '//meta[@property="og:url"]/@content');
		$this->assertHeadValue($avatar, '//meta[@itemprop="image"]/@content');
		$this->assertHeadValue(DI::baseUrl() . '/' . $avatar, '//meta[@name="twitter:image"]/@content');
		$this->assertHeadValue(DI::baseUrl() . '/' . $avatar, '//meta[@property="og:image"]/@content');
	}

	public function testDisplayCutsDescriptionBetweenCharacters(): void
	{
		DI::dba()->update('post-content', ['body' => str_repeat('ä', 120)], ['uri-id' => self::URI_ID]);

		$this->display();

		$this->assertHeadValue(str_repeat('ä', 78) . '...', '//meta[@name="description"]/@content');
	}

	public function testPhoto(): void
	{
		DI::dba()->insert('photo', [
			'uid'         => self::UID,
			'resource-id' => self::RESOURCE_ID,
			'album'       => self::SPECIAL,
			'type'        => 'image/png',
			'height'      => 1,
			'width'       => 1,
			'scale'       => 0,
			'data'        => '',
			'allow_cid'   => '',
			'allow_gid'   => '',
			'deny_cid'    => '',
			'deny_gid'    => '',
		]);

		$path       = 'photos/' . self::NICKNAME . '/image/' . self::RESOURCE_ID;
		$this->dice = $this->dice->addRule(Arguments::class, [
			'constructParams' => [$path, $path, 'photos', explode('/', $path), 4],
			'call'            => null,
		]);
		DI::init($this->dice, true);
		DI::page()['htmlhead'] = '';

		require_once 'mod/photos.php';
		photos_content();

		$this->assertHeadValue(self::SPECIAL, '//meta[@name="twitter:title"]/@content');
	}

	public function testFrioThemeColor(): void
	{
		DI::appHelper()->setProfileOwner(self::UID);
		DI::pConfig()->set(self::UID, 'frio', 'scheme', '---');
		DI::pConfig()->set(self::UID, 'frio', 'nav_bg', self::SPECIAL);

		$a       = DI::appHelper();
		$page    = DI::page();
		$minimal = true;

		ob_start();
		try {
			require 'view/theme/frio/php/default.php';
		} finally {
			$html = (string) ob_get_clean();
		}

		self::assertSame([self::SPECIAL], $this->attributeValues($html, '//meta[@name="theme-color"]/@content'));
	}

	private function setOwnerValues(): void
	{
		DI::dba()->update('user', ['openid' => 'https://id.example/' . self::SPECIAL, 'openidserver' => 'https://server.example/' . self::SPECIAL], ['uid' => self::UID]);
		DI::dba()->update('profile', ['pub_keywords' => self::SPECIAL], ['uid' => self::UID]);
		DI::dba()->update('contact', ['poll' => 'https://feed.example/' . self::SPECIAL], ['uid' => self::UID, 'self' => true]);
	}

	private function display(): void
	{
		$this->dice->create(Display::class, [[], ['guid' => self::GUID]])->handleRequest(new ServerRequest('GET', '/'));
	}

	private function assertHeadValue(string $expected, string $xpath): void
	{
		self::assertContains($expected, $this->attributeValues((string) DI::page()['htmlhead'], $xpath));
	}

	/** @return string[] */
	private function attributeValues(string $html, string $xpath): array
	{
		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);

		$values = [];
		foreach ((new \DOMXPath($document))->query($xpath) ?: [] as $attribute) {
			$values[] = (string) $attribute->nodeValue;
		}

		return $values;
	}
}
