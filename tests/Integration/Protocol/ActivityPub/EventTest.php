<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol\ActivityPub;

use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\Model\Event;
use Friendica\Model\Item;
use Friendica\Model\ItemURI;
use Friendica\Model\Post;
use Friendica\Protocol\ActivityPub;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\JsonLD;
use Friendica\Util\Strings;
use PHPUnit\Framework\Attributes\DataProvider;

class EventTest extends FixtureTestCase
{
	private const UID = 1042;

	protected function setUp(): void
	{
		parent::setUp();
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
	}

	private static function fixture(string $software): array
	{
		return json_decode((string) file_get_contents(__DIR__ . '/../../../Fixtures/protocol/' . $software . '/event.json'), true);
	}

	private function createContact(string $url): void
	{
		if (!DBA::exists('contact', ['uid' => 0, 'nurl' => Strings::normaliseLink($url)])) {
			DBA::insert('contact', ['uid' => 0, 'url' => $url, 'nurl' => Strings::normaliseLink($url), 'uri-id' => ItemURI::getIdByURI($url), 'network' => 'apub', 'blocked' => false]);
		}
	}

	/**
	 * Processes the activity like a fetched one, so that the age of the fixtures doesn't matter
	 */
	private function receive(string $type, array $object): void
	{
		$actor = $object['attributedTo'];
		$this->createContact($actor);

		$activity = JsonLD::compact([
			'@context' => $object['@context'],
			'id'       => $object['id'] . '#' . $type . '-' . $object['updated'],
			'type'     => $type,
			'actor'    => $actor,
			'to'       => $object['to'],
			'object'   => array_diff_key($object, ['@context' => true]),
		]);

		$trustSource = true;
		$data        = Receiver::prepareObjectData($activity, 0, false, $trustSource);

		$data['completion-mode'] = Receiver::COMPLETION_MANUAL;
		$data['raw']             = (string) json_encode($object);

		if ($type === 'Update') {
			Processor::updateItem($data);
		} else {
			Processor::postItem($data, Processor::createItem($data, false));
		}
	}

	private function getPost(string $uri): array
	{
		$post = Post::selectFirst([], ['uri' => $uri, 'uid' => 0]);
		self::assertIsArray($post);

		return $post;
	}

	public static function dataReceivedEvents(): array
	{
		return [
			'mobilizon' => [
				'mobilizon',
				[
					'event-summary'  => 'Climbing evening',
					'event-desc'     => 'Bring your [strong]own shoes[/strong].',
					'event-start'    => '2027-01-08 16:30:00',
					'event-finish'   => '2027-01-08 20:30:00',
					'event-nofinish' => 0,
					'event-location' => 'Climbing Hall, 1 Example Street, 1010 Vienna, Austria',
				],
			],
			'gancio' => [
				'gancio',
				[
					'event-summary'  => 'Guitar workshop',
					'event-desc'     => 'Build your [strong]own guitar[/strong].',
					'event-start'    => '2027-01-29 07:00:00',
					'event-finish'   => '2027-01-31 17:00:00',
					'event-nofinish' => 0,
					'event-location' => 'Graz, Steiermark, Österreich',
				],
			],
			'wordpress' => [
				'wordpress-event-bridge',
				[
					'event-summary'  => 'Concert',
					'event-desc'     => 'Free entry',
					'event-start'    => '2027-02-05 18:00:00',
					'event-finish'   => '2027-02-05 20:00:00',
					'event-nofinish' => 0,
					'event-location' => 'Concert Hall, 15 Example Street, 8010 Graz, Steiermark, Austria',
				],
			],
			'fep-8a8e with open end' => [
				'fep-8a8e',
				[
					'event-summary'  => 'New years party',
					'event-desc'     => 'Open end',
					'event-start'    => '2026-12-31 21:00:00',
					'event-finish'   => DBA::NULL_DATETIME,
					'event-nofinish' => 1,
					'event-location' => 'Town Hall, 1 Example Square, 1010 Vienna, Austria',
				],
			],
		];
	}

	#[DataProvider('dataReceivedEvents')]
	public function testReceivedEventIsStored(string $software, array $expected): void
	{
		$object = self::fixture($software);

		$this->receive('Create', $object);

		$post = $this->getPost($object['id']);
		self::assertSame($expected, array_intersect_key(array_merge($expected, $post), $expected));
		self::assertSame('', (string) $post['content-warning']);
	}

	public static function dataCoordinates(): array
	{
		return [
			'mobilizon' => ['mobilizon', 48.2081743, 16.3738189],
			'gancio'    => ['gancio', 47.0708678, 15.4382786],
		];
	}

	#[DataProvider('dataCoordinates')]
	public function testReceivedCoordinates(string $software, float $latitude, float $longitude): void
	{
		$data = Receiver::getObjectDataFromActivity(JsonLD::compact(self::fixture($software)));

		self::assertSame($latitude, $data['latitude']);
		self::assertSame($longitude, $data['longitude']);
	}

	public function testUpdateMovesTheEvent(): void
	{
		$object = self::fixture('mobilizon');
		$this->receive('Create', $object);

		$object['updated']   = '2026-12-05T10:00:00Z';
		$object['startTime'] = '2027-01-09T17:30:00+01:00';
		$object['endTime']   = '2027-01-09T22:00:00+01:00';
		$this->receive('Update', $object);

		$post = $this->getPost($object['id']);
		self::assertSame('2027-01-09 16:30:00', $post['event-start']);
		self::assertSame('2027-01-09 21:00:00', $post['event-finish']);
		self::assertSame(0, (int) $post['event-nofinish']);
		self::assertSame('', (string) $post['content-warning']);
	}

	public function testUpdateRemovesTheEnd(): void
	{
		$object = self::fixture('gancio');
		$this->receive('Create', $object);

		$object['updated'] = '2026-12-05T10:00:00Z';
		unset($object['endTime']);
		$this->receive('Update', $object);

		$post = $this->getPost($object['id']);
		self::assertSame(DBA::NULL_DATETIME, $post['event-finish']);
		self::assertSame(1, (int) $post['event-nofinish']);
		self::assertStringNotContainsString('[event-finish]', $post['body']);
	}

	public function testUpdateKeepsTheOpenEnd(): void
	{
		$object = self::fixture('fep-8a8e');
		$this->receive('Create', $object);

		$object['updated'] = '2026-12-05T10:00:00Z';
		$object['name']    = 'New year party';
		$this->receive('Update', $object);

		$post = $this->getPost($object['id']);
		self::assertSame('New year party', $post['event-summary']);
		self::assertSame(1, (int) $post['event-nofinish']);
	}

	/**
	 * The summary of other objects is still the content warning, this is how Mastodon transmits it
	 */
	public function testSummaryOfNotesIsContentWarning(): void
	{
		$object = array_merge(self::fixture('fep-8a8e'), ['type' => 'Note', 'summary' => 'Spoiler']);

		$this->receive('Create', $object);

		self::assertSame('Spoiler', $this->getPost($object['id'])['content-warning']);
	}

	private function createOwnEvent(array $fields = [], array $user = []): array
	{
		DBA::update('user', array_merge(['timezone' => 'Europe/Vienna', 'language' => 'de'], $user), ['uid' => self::UID]);

		$eventId = Event::store(array_merge([
			'uid'      => self::UID,
			'summary'  => 'Kletterabend',
			'desc'     => 'Bitte [b]Schuhe[/b] mitbringen',
			'location' => "Kletterhalle\nBeispielgasse 1, Wien",
			'start'    => '2027-01-08 16:30:00',
			'finish'   => '2027-01-08 20:30:00',
			'nofinish' => 0,
		], $fields));

		$item = Event::getItemArrayForId($eventId, ['network' => 'dfrn', 'protocol' => 1, 'direction' => 0, 'source' => '']);
		self::assertGreaterThan(0, Item::insert($item));

		$post = Post::selectFirst(Item::DELIVER_FIELDLIST, ['event-id' => $eventId, 'uid' => self::UID]);
		self::assertIsArray($post);

		return $post;
	}

	private static function normalizeSpaces(string $text): string
	{
		// The ICU versions use different kinds of spaces
		return (string) preg_replace('/\s+/u', ' ', $text);
	}

	/**
	 * Mastodon displays only the name, the summary and the link
	 */
	public function testOwnEventContainsFieldsForOtherSystems(): void
	{
		$note = Transmitter::createNote($this->createOwnEvent());

		self::assertSame('Event', $note['type']);
		self::assertSame('Kletterabend', $note['name']);
		self::assertSame('Freitag, 8. Januar 2027 um 17:30 MEZ - Kletterhalle Beispielgasse 1, Wien', self::normalizeSpaces($note['summary']));
		self::assertSame('2027-01-08T16:30:00+00:00', $note['startTime']);
		self::assertSame('2027-01-08T20:30:00+00:00', $note['endTime']);
		self::assertSame('Europe/Vienna', $note['timezone']);
	}

	public function testOwnEventWithoutEndAndLocation(): void
	{
		$note = Transmitter::createNote($this->createOwnEvent(['finish' => '', 'nofinish' => 1, 'location' => ''], ['language' => 'en']));

		self::assertArrayNotHasKey('endTime', $note);
		self::assertStringStartsWith('Friday, January 8, 2027', $note['summary']);
		self::assertStringEndsNotWith('- ', $note['summary']);
	}

	public function testOwnEventKeepsItsContentWarning(): void
	{
		$note = Transmitter::createNote(array_merge($this->createOwnEvent(), ['content-warning' => 'Spoiler']));

		self::assertSame('Spoiler', $note['summary']);
	}

	public function testUnknownTimezoneFallsBackToUtc(): void
	{
		$note = Transmitter::createNote($this->createOwnEvent([], ['timezone' => 'Mars/Olympus']));

		self::assertSame('UTC', $note['timezone']);
		self::assertStringContainsString('16:30', $note['summary']);
	}

	/**
	 * The API also creates objects out of the posts of other systems
	 */
	public function testForeignEventGetsNoLocalValues(): void
	{
		$object = self::fixture('mobilizon');
		$this->receive('Create', $object);

		$note = Transmitter::createNote(Post::selectFirst(Item::DELIVER_FIELDLIST, ['uri' => $object['id'], 'uid' => 0]), true);

		self::assertSame('Event', $note['type']);
		self::assertArrayNotHasKey('timezone', $note);
		self::assertArrayNotHasKey('summary', $note);
	}

	public function testOwnEventIsReadableByFriendica(): void
	{
		$note = Transmitter::createNote($this->createOwnEvent());
		$data = Receiver::getObjectDataFromActivity(JsonLD::compact(['@context' => ActivityPub::CONTEXT] + $note));

		self::assertSame('as:Event', $data['object_type']);
		self::assertSame('Kletterabend', $data['name']);
		self::assertSame('2027-01-08T16:30:00+00:00', $data['start-time']);
		self::assertSame('2027-01-08T20:30:00+00:00', $data['end-time']);
		self::assertStringContainsString('Beispielgasse 1, Wien', $data['location']);
	}

	public function testTimezoneTermIsTheOneOfTheProposal(): void
	{
		$note = Transmitter::createNote($this->createOwnEvent());
		$json = JsonLD::compact(['@context' => ActivityPub::CONTEXT] + $note);

		self::assertSame('Europe/Vienna', JsonLD::fetchElement($json, 'fep8a8e:timezone', '@value'));
	}
}
