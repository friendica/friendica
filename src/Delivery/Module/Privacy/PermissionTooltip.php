<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Privacy;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Base\Event\ArrayFilterEvent;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Feature\Privacy\Entity;
use Friendica\Domain\PermissionSet\Repository\PermissionSet;
use Friendica\Domain\PermissionSet\ACLFormatter;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Domain\Contact\APContact;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Domain\PermissionSet\Circle;
use Friendica\Domain\Post\Item;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;
use Friendica\Domain\User\User;

/**
 * Outputs the permission tooltip HTML content for the provided item, photo or event id.
 */
class PermissionTooltip extends BaseModule
{
	public function __construct(
		private readonly PermissionSet $permissionSet,
		private readonly IManageConfigValues $config,
		private readonly IHandleUserSessions $session,
		private readonly ACLFormatter $aclFormatter,
		private readonly Database $dba,
		private readonly EventDispatcherInterface $eventDispatcher,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		$type        = $this->parameters['type'];
		$referenceId = $this->parameters['id'];

		$expectedTypes = ['item', 'photo', 'event'];
		if (!in_array($type, $expectedTypes)) {
			throw new BadRequestException($this->t('Wrong type "%s", expected one of: %s', $type, implode(', ', $expectedTypes)));
		}

		$condition = ['id' => $referenceId, 'uid' => [0, $this->session->getLocalUserId()]];
		if ($type == 'item') {
			$fields = ['uid', 'psid', 'private', 'uri-id', 'origin', 'network'];
			$model  = Post::selectFirst($fields, $condition, ['order' => ['uid' => true]]);

			if ($model['origin'] || ($model['network'] != Protocol::ACTIVITYPUB)) {
				$permissionSet      = $this->permissionSet->selectOneById($model['psid'], $model['uid']);
				$model['allow_cid'] = $permissionSet->allow_cid;
				$model['allow_gid'] = $permissionSet->allow_gid;
				$model['deny_cid']  = $permissionSet->deny_cid;
				$model['deny_gid']  = $permissionSet->deny_gid;
			} else {
				$model['allow_cid'] = [];
				$model['allow_gid'] = [];
				$model['deny_cid']  = [];
				$model['deny_gid']  = [];
			}
		} else {
			$fields             = ['uid', 'allow_cid', 'allow_gid', 'deny_cid', 'deny_gid'];
			$model              = $this->dba->selectFirst($type, $fields, $condition);
			$model['allow_cid'] = $this->aclFormatter->expand($model['allow_cid']);
			$model['allow_gid'] = $this->aclFormatter->expand($model['allow_gid']);
			$model['deny_cid']  = $this->aclFormatter->expand($model['deny_cid']);
			$model['deny_gid']  = $this->aclFormatter->expand($model['deny_gid']);
		}

		if (!$this->dba->isResult($model)) {
			throw new NotFoundException($this->t('Model not found'));
		}

		$hook_data = [
			'model' => $model,
		];

		$hook_data = $this->eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::PERMISSION_TOOLTIP_CONTENT, $hook_data),
		)->getArray();

		$model = $hook_data['model'] ?? $model;

		$aclReceivers       = new Entity\AclReceivers();
		$addressedReceivers = new Entity\AddressedReceivers();
		if (!empty($model['allow_cid']) || !empty($model['allow_gid']) || !empty($model['deny_cid']) || !empty($model['deny_gid'])) {
			$aclReceivers = $this->fetchReceiversFromACL($model);
		} elseif ($type == 'item') {
			$addressedReceivers = $this->fetchAddressedReceivers($model['uri-id']);
		}

		$privacy = '';
		switch ($model['private'] ?? null) {
			case Item::PUBLIC:
				$privacy = $this->t('Public');
				break;
			case Item::UNLISTED:
				$privacy = $this->t('Unlisted');
				break;
			case Item::PRIVATE:
				$privacy = $this->t('Limited/Private');
				break;
		}

		if ($aclReceivers->isEmpty() && $addressedReceivers->isEmpty() && empty($privacy)) {
			echo $this->t('Remote privacy information not available.');
			exit;
		}

		$tpl    = Renderer::getMarkupTemplate('privacy/permission_tooltip.tpl');
		$output = Renderer::replaceMacros($tpl, [
			'$l10n' => [
				'visible_to' => $this->t('Visible to:'),
				'to'         => $this->t('To:'),
				'cc'         => $this->t('CC:'),
				'bcc'        => $this->t('BCC:'),
				'audience'   => $this->t('Audience:'),
				'attributed' => $this->t('Attributed To:'),
			],
			'$aclReceivers'       => $aclReceivers,
			'$addressedReceivers' => $addressedReceivers,
			'$privacy'            => $privacy,
		]);

		$this->earlyHttpExit($output);
	}

	/**
	 * @throws \Exception
	 */
	private function fetchReceiversFromACL(array $model): Entity\AclReceivers
	{
		$allow_cid = $model['allow_cid'];
		$allow_gid = $model['allow_gid'];
		$deny_cid  = $model['deny_cid'];
		$deny_gid  = $model['deny_gid'];

		$allowContacts = [];
		$allowCircles  = [];
		$denyContacts  = [];
		$denyCircles   = [];

		if (count($allow_gid)) {
			$key = array_search(Circle::FOLLOWERS, $allow_gid);
			if ($key !== false) {
				$allowCircles[] = $this->t('Followers');
				unset($allow_gid[$key]);
			}

			$key = array_search(Circle::MUTUALS, $allow_gid);
			if ($key !== false) {
				$allowCircles[] = $this->t('Mutuals');
				unset($allow_gid[$key]);
			}

			foreach ($this->dba->selectToArray('group', ['name'], ['id' => $allow_gid]) as $circle) {
				$allowCircles[] = $circle['name'];
			}
		}

		foreach ($this->dba->selectToArray('contact', ['name'], ['id' => $allow_cid]) as $contact) {
			$allowContacts[] = $contact['name'];
		}

		if (count($deny_gid)) {
			$key = array_search(Circle::FOLLOWERS, $deny_gid);
			if ($key !== false) {
				$denyCircles[] = $this->t('Followers');
				unset($deny_gid[$key]);
			}

			$key = array_search(Circle::MUTUALS, $deny_gid);
			if ($key !== false) {
				$denyCircles[] = $this->t('Mutuals');
				unset($deny_gid[$key]);
			}

			foreach ($this->dba->selectToArray('group', ['name'], ['id' => $allow_gid]) as $circle) {
				$denyCircles[] = $circle['name'];
			}
		}

		foreach ($this->dba->selectToArray('contact', ['name'], ['id' => $deny_cid]) as $contact) {
			$denyContacts[] = $contact['name'];
		}

		return new Entity\AclReceivers($allowContacts, $allowCircles, $denyContacts, $denyCircles);
	}

	/**
	 * @throws InternalServerErrorException
	 */
	private function fetchAddressedReceivers(int $uriId): Entity\AddressedReceivers
	{
		$own_url = '';
		$uid     = $this->session->getLocalUserId();
		if ($uid) {
			$owner = User::getOwnerDataById($uid);
			if (!empty($owner['url'])) {
				$own_url = $owner['url'];
			}
		}

		$receivers = [];
		foreach (Tag::getByURIId($uriId, [Tag::TO, Tag::CC, Tag::BCC, Tag::AUDIENCE, Tag::ATTRIBUTED]) as $receiver) {
			// We only display BCC when it contains the current user
			if (($receiver['type'] == Tag::BCC) && ($receiver['url'] != $own_url)) {
				continue;
			}

			switch (Tag::getTargetType($receiver['url'], false)) {
				case Tag::PUBLIC_COLLECTION:
					$receivers[$receiver['type']][] = $this->t('Public');
					break;
				case Tag::GENERAL_COLLECTION:
					$receivers[$receiver['type']][] = $this->t('Collection (%s)', $receiver['name']);
					break;
				case Tag::FOLLOWER_COLLECTION:
					$apcontact                      = $this->dba->selectFirst('apcontact', ['name'], ['followers' => $receiver['url']]);
					$receivers[$receiver['type']][] = $this->t('Followers (%s)', $apcontact['name'] ?? $receiver['name']);
					break;
				case Tag::ACCOUNT:
					$apcontact                      = APContact::getByURL($receiver['url'], false);
					$receivers[$receiver['type']][] = $apcontact['name'] ?? $receiver['name'];
					break;
				default:
					$receivers[$receiver['type']][] = $receiver['name'];
					break;
			}
		}

		foreach ($receivers as $type => $receiver) {
			$max   = $this->config->get('system', 'max_receivers');
			$total = count($receiver);
			if ($total > $max) {
				$receivers[$type]   = array_slice($receiver, 0, $max);
				$receivers[$type][] = $this->t('%d more', $total - $max);
			}
		}

		return new Entity\AddressedReceivers(
			$receivers[Tag::TO]         ?? [],
			$receivers[Tag::CC]         ?? [],
			$receivers[Tag::BCC]        ?? [],
			$receivers[Tag::AUDIENCE]   ?? [],
			$receivers[Tag::ATTRIBUTED] ?? [],
		);
	}
}
