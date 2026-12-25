<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\App\BaseURL;
use Friendica\Base\BaseFactory;
use Friendica\Delivery\Api\Collection\Mastodon\Fields;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Delivery\Content\Text\RenderedContent;
use Friendica\Delivery\Content\Widget;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\User;
use Friendica\Feature\Profile\ProfileField\Repository\ProfileField as ProfileFieldRepository;
use ImagickException;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\NotFoundException;

class Account extends BaseFactory
{
	public function __construct(private readonly IManagePersonalConfigValues $pConfig, LoggerInterface $logger, private readonly BaseURL $baseUrl, private readonly ProfileFieldRepository $profileFieldRepo, private readonly Field $mstdnFieldFactory, private readonly RenderedContent $renderedContent)
	{
		parent::__construct($logger);
	}

	/**
	 * @param int $contactId
	 * @param int $uid        Public contact (=0) or owner user id
	 *
	 * @return \Friendica\Delivery\Api\Object\Mastodon\Account
	 * @throws InternalServerErrorException
	 * @throws ImagickException|NotFoundException
	 */
	public function createFromContactId(int $contactId, int $uid = 0): \Friendica\Delivery\Api\Object\Mastodon\Account
	{
		$contact = Contact::getById($contactId, ['uri-id']);

		if (empty($contact)) {
			throw new NotFoundException('Contact ' . $contactId . ' not found');
		}
		if (empty($contact['uri-id'])) {
			throw new NotFoundException('Contact ' . $contactId . ' has no uri-id set');
		}

		return self::createFromUriId($contact['uri-id'], $uid);
	}

	/**
	 * @param int $contactUriId
	 * @param int $uid          Public contact (=0) or owner user id
	 *
	 * @return \Friendica\Delivery\Api\Object\Mastodon\Account
	 * @throws InternalServerErrorException
	 * @throws ImagickException|NotFoundException
	 */
	public function createFromUriId(int $contactUriId, int $uid = 0): \Friendica\Delivery\Api\Object\Mastodon\Account
	{
		$account = DBA::selectFirst('account-user-view', [], ['uri-id' => $contactUriId, 'uid' => [0, $uid]], ['order' => ['id' => true]]);
		if (empty($account)) {
			throw new NotFoundException('Contact ' . $contactUriId . ' not found');
		}

		$fields = new Fields();
		$source = null;

		if (Contact::isLocal($account['url'])) {
			$profile_uid = User::getIdForContactId($account['id']);
			if ($profile_uid) {
				$profileFields = $this->profileFieldRepo->selectPublicFieldsByUserId($profile_uid);
				$fields        = $this->mstdnFieldFactory->createFromProfileFields($profileFields);

				if ($profile_uid == $uid) {
					$account['ap-followers_count'] = $this->getContactRelationCountForUid($uid, [Contact::FOLLOWER, Contact::FRIEND]);
					$account['ap-following_count'] = $this->getContactRelationCountForUid($uid, [Contact::SHARING, Contact::FRIEND]);
				}
				// Create a default source object if the request is done by the profile owner
				// Friendica doesn't support roles, so we create a dummy role object
				$role = new \Friendica\Delivery\Api\Object\Mastodon\Role(1, 'User', '#000000', '0000000', false);
				$note = BBCode::toPlaintext($account['about'] ?? '', true);

				$user = User::getById($profile_uid, ['allow_gid', 'allow_cid', 'deny_gid', 'deny_cid']);
				if ($user['allow_gid'] || $user['allow_cid'] || $user['deny_gid'] || $user['deny_cid']) {
					$privacy = 'private';
				} elseif ($this->pConfig->get($uid, 'system', 'unlisted')) {
					$privacy = 'unlisted';
				} else {
					$privacy = 'public';
				}

				$requests = count(\Friendica\Feature\Account\Register::getPending());

				$source = new \Friendica\Delivery\Api\Object\Mastodon\Source([''], $note, $fields, $privacy, false, '', $requests, null, !$account['unsearchable'], !$account['unsearchable'], $role);
			}
		}

		return new \Friendica\Delivery\Api\Object\Mastodon\Account($this->baseUrl, $account, $fields, $source, $this->renderedContent->convert($account['uri-id'], $account['about'], BBCode::EXTERNAL));
	}

	private function getContactRelationCountForUid(int $uid, array $rel): int
	{
		$condition = [
			'uid'     => $uid,
			'rel'     => $rel,
			'self'    => false,
			'deleted' => false,
			'archive' => false,
			'pending' => false,
			'blocked' => false,
			'network' => Widget::availableNetworks(),
		];

		return DBA::count('contact', $condition);
	}
}
