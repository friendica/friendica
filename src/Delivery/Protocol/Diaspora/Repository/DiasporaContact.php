<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Protocol\Diaspora\Repository;

use DateTime;
use DateTimeZone;
use Exception;
use Friendica\Base\BaseRepository;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Domain\Contact\APContact;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\ItemURI;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Delivery\Protocol\Diaspora\Entity\DiasporaContact as DiasporaContactEntity;
use Friendica\Delivery\Protocol\Diaspora\Factory\DiasporaContact as DiasporaContactFactory;
use Friendica\Delivery\Protocol\WebFingerUri;
use Friendica\Base\Util\DateTimeFormat;
use InvalidArgumentException;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;

class DiasporaContact extends BaseRepository
{
	public const ALWAYS_UPDATE                 = true;
	public const NEVER_UPDATE                  = false;
	public const UPDATE_IF_MISSING_OR_OUTDATED = null;

	protected static $table_name = 'diaspora-contact-view';

	public function __construct(
		private readonly DbaDefinition $definition,
		Database $database,
		LoggerInterface $logger,
		private readonly DiasporaContactFactory $entityFactory,
	) {
		parent::__construct($database, $logger, $entityFactory);
	}

	/**
	 * @throws NotFoundException
	 */
	public function selectOne(array $condition, array $params = []): DiasporaContactEntity
	{
		$fields = $this->_selectFirstRowAsArray($condition, $params);

		return $this->getFactory()->createFromTableRow($fields);
	}

	/**
	 * @throws NotFoundException
	 */
	public function selectOneByUriId(int $uriId): DiasporaContactEntity
	{
		return $this->selectOne(['uri-id' => $uriId]);
	}

	/**
	 * @throws NotFoundException
	 */
	public function selectOneByUri(UriInterface $uri): DiasporaContactEntity
	{
		try {
			return $this->selectOne(['url' => (string) $uri]);
		} catch (NotFoundException) {
		}

		try {
			return $this->selectOne(['addr' => (string) $uri]);
		} catch (NotFoundException) {
		}

		return $this->selectOne(['alias' => (string) $uri]);
	}

	/**
	 * @throws NotFoundException
	 */
	public function selectOneByAddr(WebFingerUri $uri): DiasporaContactEntity
	{
		return $this->selectOne(['addr' => $uri->getAddr()]);
	}

	/**
	 * @throws Exception
	 */
	public function existsByUriId(int $uriId): bool
	{
		return $this->db->exists(self::$table_name, ['uri-id' => $uriId]);
	}

	public function save(DiasporaContactEntity $DiasporaContact): DiasporaContactEntity
	{
		$uriId = $DiasporaContact->uriId ?? ItemURI::insert(['uri' => $DiasporaContact->url, 'guid' => $DiasporaContact->guid]);

		$fields = [
			'uri-id'            => $uriId,
			'addr'              => $DiasporaContact->addr,
			'alias'             => (string) $DiasporaContact->alias,
			'nick'              => $DiasporaContact->nick,
			'name'              => $DiasporaContact->name,
			'given-name'        => $DiasporaContact->givenName,
			'family-name'       => $DiasporaContact->familyName,
			'photo'             => (string) $DiasporaContact->photo,
			'photo-medium'      => (string) $DiasporaContact->photoMedium,
			'photo-small'       => (string) $DiasporaContact->photoSmall,
			'batch'             => (string) $DiasporaContact->batch,
			'notify'            => (string) $DiasporaContact->notify,
			'poll'              => (string) $DiasporaContact->poll,
			'subscribe'         => (string) $DiasporaContact->subscribe,
			'searchable'        => $DiasporaContact->searchable,
			'pubkey'            => $DiasporaContact->pubKey,
			'gsid'              => $DiasporaContact->gsid,
			'created'           => $DiasporaContact->created->format(DateTimeFormat::MYSQL),
			'updated'           => DateTimeFormat::utcNow(),
			'interacting_count' => $DiasporaContact->interacting_count,
			'interacted_count'  => $DiasporaContact->interacted_count,
			'post_count'        => $DiasporaContact->post_count,
		];

		// Limit the length on incoming fields
		$fields = $this->definition->truncateFieldsForTable('diaspora-contact', $fields);

		$this->db->insert('diaspora-contact', $fields, Database::INSERT_UPDATE);

		return $this->selectOneByUriId($uriId);
	}

	/**
	 * Fetch a Diaspora profile from a given WebFinger address and updates it depending on the mode
	 *
	 * @param WebFingerUri $uri    Profile address
	 * @param boolean      $update true = always update, false = never update, null = update when not found or outdated
	 * @throws NotFoundException
	 */
	public function getByAddr(WebFingerUri $uri, ?bool $update = self::UPDATE_IF_MISSING_OR_OUTDATED): DiasporaContactEntity
	{
		if ($update !== self::ALWAYS_UPDATE) {
			try {
				$dcontact = $this->selectOneByAddr($uri);
				if ($update === self::NEVER_UPDATE) {
					return $dcontact;
				}
			} catch (NotFoundException $e) {
				if ($update === self::NEVER_UPDATE) {
					throw $e;
				}

				// This is necessary for Contact::getByURL in case the base contact record doesn't need probing,
				// but we still need the result of a probe to create the missing diaspora-contact record.
				$update = self::ALWAYS_UPDATE;
			}
		}

		$contact = Contact::getByURL($uri, $update, ['uri-id']);
		if (empty($contact['uri-id'])) {
			throw new NotFoundException('Diaspora profile with URI ' . $uri . ' not found');
		}

		return self::selectOneByUriId($contact['uri-id']);
	}

	/**
	 * Fetch a Diaspora profile from a given profile URL and updates it depending on the mode
	 *
	 * @param UriInterface $uri    Profile URL
	 * @param boolean      $update true = always update, false = never update, null = update when not found or outdated
	 * @throws NotFoundException
	 */
	public function getByUrl(UriInterface $uri, ?bool $update = self::UPDATE_IF_MISSING_OR_OUTDATED): DiasporaContactEntity
	{
		if ($update !== self::ALWAYS_UPDATE) {
			try {
				$dcontact = $this->selectOneByUriId(ItemURI::getIdByURI($uri));
				if ($update === self::NEVER_UPDATE) {
					return $dcontact;
				}
			} catch (NotFoundException $e) {
				if ($update === self::NEVER_UPDATE) {
					throw $e;
				}

				// This is necessary for Contact::getByURL in case the base contact record doesn't need probing,
				// but we still need the result of a probe to create the missing diaspora-contact record.
				$update = self::ALWAYS_UPDATE;
			}
		}

		$contact = Contact::getByURL($uri, $update, ['uri-id']);
		if (empty($contact['uri-id'])) {
			throw new NotFoundException('Diaspora profile with URI ' . $uri . ' not found');
		}

		return self::selectOneByUriId($contact['uri-id']);
	}

	/**
	 * Update or create a diaspora-contact entry via a probe array
	 *
	 * @param array $data Probe array
	 * @throws Exception
	 */
	public function updateFromProbeArray(array $data): DiasporaContactEntity
	{
		if (empty($data['url'])) {
			throw new InvalidArgumentException('Missing url key in Diaspora probe data array');
		}

		if (empty($data['guid'])) {
			throw new InvalidArgumentException('Missing guid key in Diaspora probe data array');
		}

		if (empty($data['pubkey'])) {
			throw new InvalidArgumentException('Missing pubkey key in Diaspora probe data array');
		}

		$uriId = ItemURI::insert(['uri' => $data['url'], 'guid' => $data['guid']]);

		$contact   = Contact::getByUriId($uriId, ['id', 'created']);
		$apcontact = APContact::getByURL($data['url'], false);

		if (!empty($apcontact)) {
			$interacting_count = $apcontact['followers_count'];
			$interacted_count  = $apcontact['following_count'];
			$post_count        = $apcontact['statuses_count'];
		} elseif (!empty($contact['id'])) {
			$last_interaction = DateTimeFormat::utc('now - 180 days');

			$interacting_count = $this->db->count('contact-relation', ["`relation-cid` = ? AND NOT `follows` AND `last-interaction` > ?", $contact['id'], $last_interaction]);
			$interacted_count  = $this->db->count('contact-relation', ["`cid` = ? AND NOT `follows` AND `last-interaction` > ?", $contact['id'], $last_interaction]);
			$post_count        = $this->db->count('post', ['author-id' => $contact['id'], 'gravity' => [Item::GRAVITY_PARENT, Item::GRAVITY_COMMENT]]);
		}

		$DiasporaContact = $this->getFactory()->createfromProbeData(
			$data,
			$uriId,
			new DateTime($contact['created'] ?? 'now', new DateTimeZone('UTC')),
			$interacting_count ?? 0,
			$interacted_count  ?? 0,
			$post_count        ?? 0,
		);

		$DiasporaContact = $this->save($DiasporaContact);

		$this->logger->info('Updated diaspora-contact', ['url' => (string) $DiasporaContact->url]);

		return $DiasporaContact;
	}

	/**
	 * get a url (scheme://domain.tld/u/user) from a given contact guid
	 *
	 * @param string $guid Hexadecimal string guid
	 *
	 * @return string the contact url or null
	 * @throws Exception
	 */
	public function getUrlByGuid(string $guid): ?string
	{
		$diasporaContact = $this->db->selectFirst(self::$table_name, ['url'], ['guid' => $guid]);

		return $diasporaContact['url'] ?? null;
	}

	/** @not-deprecated */
	protected function getFactory(): DiasporaContactFactory
	{
		return $this->entityFactory;
	}
}
