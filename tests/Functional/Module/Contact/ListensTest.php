<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Contact;

use Friendica\Base\Render\Renderer;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Feature\Listen\Repository\Listen;
use Friendica\Feature\Listen\TrackMetadata;
use Friendica\Domain\Contact\Contact as ModelContact;
use Friendica\Delivery\Module\Contact;
use Friendica\Delivery\Module\Contact\Listens;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use ReflectionMethod;

final class ListensTest extends FixtureTestCase
{
	private const UID = 1042;

	// remotecontact (public)
	private const CONTACT = 3049;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	private function insertListen(string $artist, string $title, ?int $length, string $created): void
	{
		DBA::insert('item-uri', ['uri' => 'https://domain.tld/activities/' . uniqid()]);
		$this->dice->create(Listen::class)->insert(DBA::lastInsertId(), self::CONTACT, new TrackMetadata($artist, $title, null, $length), $created);
	}

	private function content(int $id): string
	{
		$module = $this->dice->create(Listens::class, [['REQUEST_URI' => '/contact/' . $id . '/listens'] + $_SERVER, ['id' => (string) $id]]);

		return (new ReflectionMethod($module, 'content'))->invoke($module, []);
	}

	public function testPageShowsTheTracks(): void
	{
		$this->insertListen('Rose Gray', 'Blink Twice', 200248, '2026-12-05 10:06:17');
		$this->insertListen('Jamie T', 'Waist 36 Leg 32', null, '2026-12-05 10:57:56');

		$html = $this->content(self::CONTACT);

		self::assertStringContainsString('Blink Twice', $html);
		self::assertStringContainsString('<td>3:20</td>', $html);
		self::assertStringContainsString('Waist 36 Leg 32', $html);
		self::assertLessThan(strpos($html, 'Blink Twice'), strpos($html, 'Waist 36 Leg 32'));
	}

	public function testPageWithoutTracks(): void
	{
		self::assertStringContainsString('No played tracks known.', $this->content(self::CONTACT));
	}

	public function testUnknownContactIsNotFound(): void
	{
		$this->expectException(NotFoundException::class);

		$this->content(999999);
	}

	public function testVisitorGetsTheLoginForm(): void
	{
		DI::session()->set('uid', 0);

		$html = $this->content(self::CONTACT);

		self::assertStringContainsString('id="id_password"', $html);
		self::assertStringContainsString('name="return_path" value="/contact/' . self::CONTACT . '/listens"', $html);
	}

	public function testTabIsOnlyShownWithListens(): void
	{
		$contact = ModelContact::getAccountById(self::CONTACT);

		self::assertStringNotContainsString('contact/' . self::CONTACT . '/listens', Contact::getTabsHTML($contact, Contact::TAB_PROFILE));

		$this->insertListen('Rose Gray', 'Blink Twice', null, '2026-12-05 10:06:17');

		self::assertStringContainsString('contact/' . self::CONTACT . '/listens', Contact::getTabsHTML($contact, Contact::TAB_LISTENS));
	}
}
