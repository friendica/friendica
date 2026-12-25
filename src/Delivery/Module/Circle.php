<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Content\Widget;
use Friendica\Delivery\Content\Widget\SidebarMenu;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\System\System;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Domain\PermissionSet\ContactCircle;

class Circle extends BaseModule
{
	public function __construct(
		private readonly SidebarMenu $sidebarMenu,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters,
		EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function post(array $request = [])
	{
		if (DI::mode()->isAjax()) {
			$this->ajaxPost();
		}

		if (!DI::userSession()->getLocalUserId()) {
			DI::sysmsg()->addNotice(DI::l10n()->t('Permission denied.'));
			DI::baseUrl()->redirect();
		}

		// @TODO: Replace with parameter from router
		if ((DI::args()->getArgc() == 2) && (DI::args()->getArgv()[1] === 'new')) {
			BaseModule::checkFormSecurityTokenRedirectOnError('/circle/new', 'circle_edit');

			$name = trim($request['circle_name']);
			$r    = \Friendica\Domain\PermissionSet\Circle::create(DI::userSession()->getLocalUserId(), $name);
			if ($r) {
				$r = \Friendica\Domain\PermissionSet\Circle::getIdByName(DI::userSession()->getLocalUserId(), $name);
				if ($r) {
					DI::baseUrl()->redirect('circle/' . $r);
				}
			} else {
				DI::sysmsg()->addNotice(DI::l10n()->t('Could not create circle.'));
			}
			DI::baseUrl()->redirect('circle');
		}

		// @TODO: Replace with parameter from router
		if ((DI::args()->getArgc() == 2) && intval(DI::args()->getArgv()[1])) {
			BaseModule::checkFormSecurityTokenRedirectOnError('/circle', 'circle_edit');

			$circle = DBA::selectFirst('group', ['id', 'name', 'public'], ['id' => DI::args()->getArgv()[1], 'uid' => DI::userSession()->getLocalUserId()]);
			if (!DBA::isResult($circle)) {
				DI::sysmsg()->addNotice(DI::l10n()->t('Circle not found.'));
				DI::baseUrl()->redirect('contact');
			}

			$circlename = trim($request['circle_name'] ?? '');
			if ($circlename === '') {
				$circlename = $circle['name'];
			}

			$public = !empty($request['circle_visible']);
			if (($circlename != $circle['name']) || ($public != (bool) $circle['public'])) {
				if (!\Friendica\Domain\PermissionSet\Circle::update($circle['id'], $circlename, $public)) {
					DI::sysmsg()->addNotice(DI::l10n()->t('Circle settings were not changed.'));
				}
			}
		}
	}

	public function ajaxPost()
	{
		try {
			if (!DI::userSession()->getLocalUserId()) {
				throw new \Exception(DI::l10n()->t('Permission denied.'), 403);
			}

			$message = '';

			if (isset($this->parameters['command'])) {
				$circle_id  = $this->parameters['circle'];
				$contact_id = $this->parameters['contact'];

				if (!\Friendica\Domain\PermissionSet\Circle::exists($circle_id, DI::userSession()->getLocalUserId())) {
					throw new \Exception(DI::l10n()->t('Unknown circle.'), 404);
				}

				// @TODO Backward compatibility with user contacts, remove by version 2022.03
				$cdata = \Friendica\Domain\Contact\Contact::getPublicAndUserContactID($contact_id, DI::userSession()->getLocalUserId());
				if (empty($cdata['public'])) {
					throw new \Exception(DI::l10n()->t('Contact not found.'), 404);
				}

				if (empty($cdata['user'])) {
					throw new \Exception(DI::l10n()->t('Invalid contact.'), 404);
				}

				$contact = \Friendica\Domain\Contact\Contact::getById($cdata['user'], ['deleted']);
				if (!DBA::isResult($contact)) {
					throw new \Exception(DI::l10n()->t('Contact not found.'), 404);
				}

				if ($contact['deleted']) {
					throw new \Exception(DI::l10n()->t('Contact is deleted.'), 410);
				}

				switch ($this->parameters['command']) {
					case 'add':
						if (!\Friendica\Domain\PermissionSet\Circle::addMember($circle_id, $cdata['user'])) {
							throw new \Exception(DI::l10n()->t('Unable to add the contact to the circle.'), 500);
						}

						$message = DI::l10n()->t('Contact successfully added to circle.');
						break;
					case 'remove':
						if (!\Friendica\Domain\PermissionSet\Circle::removeMember($circle_id, $cdata['user'])) {
							throw new \Exception(DI::l10n()->t('Unable to remove the contact from the circle.'), 500);
						}

						$message = DI::l10n()->t('Contact successfully removed from circle.');
						break;
				}
			} else {
				throw new \Exception(DI::l10n()->t('Bad request.'), 400);
			}

			DI::sysmsg()->addInfo($message);
		} catch (\Exception $e) {
			DI::sysmsg()->addNotice($e->getMessage());
			$this->earlyJsonError(500, ['status' => 'error', 'message' => $e->getMessage()]);
		}

		$this->earlyJsonExit(['status' => 'OK', 'message' => $message]);
	}

	protected function content(array $request = []): string
	{
		DI::page()['title'] = DI::l10n()->t("Circles");
		$change             = false;
		$relation           = $request['rel'] ?? '';

		if (!DI::userSession()->getLocalUserId()) {
			throw new \Friendica\Base\Network\HTTPException\ForbiddenException();
		}

		DI::page()['aside'] = $this->sidebarMenu->getHTML(DI::userSession()->getLocalUserId(), SidebarMenu::CIRCLES);
		DI::page()['aside'] .= \Friendica\Domain\PermissionSet\Circle::sidebarWidget('contact', 'circle', 'extended', ((DI::args()->getArgc() > 1) ? DI::args()->getArgv()[1] : 'everyone'));
		DI::page()['aside'] .= Widget::contactRels($this->server['REQUEST_URI'], $relation);

		// With no circle number provided we jump to the unassigned contacts as a starting point
		// @TODO: Replace with parameter from router
		if (DI::args()->getArgc() === 1) {
			DI::baseUrl()->redirect('circle/none');
		}

		// Switch to text mode interface if we have more than 'n' contacts or circle members
		$switchtotext
			= DI::pConfig()->get(DI::userSession()->getLocalUserId(), 'system', 'circle_edit_image_limit')
			?? DI::pConfig()->get(DI::userSession()->getLocalUserId(), 'system', 'groupedit_image_limit')
			?? DI::config()->get('system', 'groupedit_image_limit')
			?? DI::config()->get('system', 'circle_edit_image_limit');

		$tpl = Renderer::getMarkupTemplate('circle_edit.tpl');


		$context = [
			'$submit'        => DI::l10n()->t('Save Circle'),
			'$submit_filter' => DI::l10n()->t('Filter'),
		];

		// @TODO: Replace with parameter from router
		if ((DI::args()->getArgc() == 2) && (DI::args()->getArgv()[1] === 'new')) {
			return Renderer::replaceMacros($tpl, $context + [
				'$title'               => DI::l10n()->t('Create a circle of contacts/friends.'),
				'$gname'               => ['circle_name', DI::l10n()->t('Circle Name: '), '', ''],
				'$gid'                 => 'new',
				'$form_security_token' => BaseModule::getFormSecurityToken('circle_edit'),
			]);
		}

		$nocircle    = false;
		$members     = [];
		$preselected = [];
		$circle      = null;

		// @TODO: Replace with parameter from router
		if (
			DI::args()->getArgc() === 2
			&& (DI::args()->getArgv()[1] === 'none')
		) {
			$id       = -1;
			$nocircle = true;
			$circle   = [
				'id'   => $id,
				'name' => DI::l10n()->t('Contacts not in any circle'),
			];

			$context = $context + [
				'$title'    => $circle['name'],
				'$gname'    => ['circle_name', DI::l10n()->t('Circle Name: '), $circle['name'], ''],
				'$gid'      => $id,
				'$editable' => 0,
			];
		}

		// @TODO: Replace with parameter from router
		if ((DI::args()->getArgc() == 3) && (DI::args()->getArgv()[1] === 'drop')) {
			BaseModule::checkFormSecurityTokenRedirectOnError('/circle', 'circle_drop', 't');

			// @TODO: Replace with parameter from router
			if (intval(DI::args()->getArgv()[2])) {
				if (!\Friendica\Domain\PermissionSet\Circle::exists(DI::args()->getArgv()[2], DI::userSession()->getLocalUserId())) {
					DI::sysmsg()->addNotice(DI::l10n()->t('Circle not found.'));
					DI::baseUrl()->redirect('contact');
				}

				if (!\Friendica\Domain\PermissionSet\Circle::remove(DI::args()->getArgv()[2])) {
					DI::sysmsg()->addNotice(DI::l10n()->t('Unable to remove circle.'));
				}
			}
			DI::baseUrl()->redirect('circle');
		}

		// @TODO: Replace with parameter from router
		if ((DI::args()->getArgc() == 3) && (DI::args()->getArgv()[1] === 'markread')) {
			BaseModule::checkFormSecurityTokenRedirectOnError('/circle', 'circle_markread', 't');

			$circle_id = intval(DI::args()->getArgv()[2]);
			if ($circle_id && \Friendica\Domain\PermissionSet\Circle::exists($circle_id, DI::userSession()->getLocalUserId())) {
				DBA::update('post-user', ['unseen' => false], ["`uid` = ? AND `unseen` AND `contact-id` IN (SELECT `contact-id` FROM `group_member` WHERE `gid` = ?)", DI::userSession()->getLocalUserId(), $circle_id]);
			}
			DI::baseUrl()->redirect('circle/' . $circle_id);
		}

		// @TODO: Replace with parameter from router
		if ((DI::args()->getArgc() > 2) && intval(DI::args()->getArgv()[1]) && intval(DI::args()->getArgv()[2])) {
			BaseModule::checkFormSecurityTokenForbiddenOnError('circle_member_change', 't');

			if (DBA::exists('contact', ['id' => DI::args()->getArgv()[2], 'uid' => DI::userSession()->getLocalUserId(), 'self' => false, 'pending' => false, 'blocked' => false])) {
				$change = intval(DI::args()->getArgv()[2]);
			}
		}

		// @TODO: Replace with parameter from router
		if ((DI::args()->getArgc() > 1) && intval(DI::args()->getArgv()[1])) {
			$circle = DBA::selectFirst('group', ['id', 'name', 'public'], ['id' => DI::args()->getArgv()[1], 'uid' => DI::userSession()->getLocalUserId(), 'deleted' => false]);
			if (!DBA::isResult($circle)) {
				DI::sysmsg()->addNotice(DI::l10n()->t('Circle not found.'));
				DI::baseUrl()->redirect('contact');
			}

			$members     = ContactCircle::getById($circle['id']);
			$preselected = [];

			if (count($members)) {
				foreach ($members as $member) {
					$preselected[] = $member['id'];
				}
			}

			if ($change) {
				if (in_array($change, $preselected)) {
					\Friendica\Domain\PermissionSet\Circle::removeMember($circle['id'], $change);
				} else {
					\Friendica\Domain\PermissionSet\Circle::addMember($circle['id'], $change);
				}

				$members     = ContactCircle::getById($circle['id']);
				$preselected = [];
				if (count($members)) {
					foreach ($members as $member) {
						$preselected[] = $member['id'];
					}
				}
			}

			$drop_tpl = Renderer::getMarkupTemplate('circle_drop.tpl');
			$drop_txt = Renderer::replaceMacros($drop_tpl, [
				'$id'                  => $circle['id'],
				'$delete'              => DI::l10n()->t('Delete Circle'),
				'$form_security_token' => BaseModule::getFormSecurityToken('circle_drop'),
			]);

			$context = $context + [
				'$title'                        => $circle['name'],
				'$gname'                        => ['circle_name', DI::l10n()->t('Circle Name: '), $circle['name'], ''],
				'$public'                       => ['circle_visible', DI::l10n()->t('Public circle'), $circle['public'], DI::l10n()->t('Public circles can be downloaded by others as CSV files.')],
				'$gid'                          => $circle['id'],
				'$drop'                         => $drop_txt,
				'$form_security_token'          => BaseModule::getFormSecurityToken('circle_edit'),
				'$form_security_token_markread' => BaseModule::getFormSecurityToken('circle_markread'),
				'$edit_name'                    => DI::l10n()->t('Edit Circle Name'),
				'$markread_label'               => DI::l10n()->t('Mark all as read'),
				'$editable'                     => 1,
			];
		}

		if (!isset($circle)) {
			throw new \Friendica\Base\Network\HTTPException\BadRequestException();
		}

		$circle_editor = [
			'label_members'   => DI::l10n()->t('Members'),
			'members'         => [],
			'label_contacts'  => DI::l10n()->t('All Contacts'),
			'circle_is_empty' => DI::l10n()->t('Circle is empty'),
			'contacts'        => [],
		];

		$sec_token = addslashes(BaseModule::getFormSecurityToken('circle_member_change'));

		// Format the data of the circle members
		foreach ($members as $member) {
			if (!self::matchRelation($relation, $member['rel'])) {
				continue;
			}
			if ($member['url']) {
				$entry                  = Contact::getContactTemplateVars($member);
				$entry['label']         = 'members';
				$entry['photo_menu']    = '';
				$entry['change_member'] = [
					'title'     => DI::l10n()->t('Remove contact from circle'),
					'gid'       => $circle['id'],
					'cid'       => $member['id'],
					'sec_token' => $sec_token,
				];

				$circle_editor['members'][] = $entry;
			} else {
				\Friendica\Domain\PermissionSet\Circle::removeMember($circle['id'], $member['id']);
			}
		}

		if ($nocircle) {
			$contacts = ContactCircle::listUncircled(DI::userSession()->getLocalUserId());
		} else {
			$networks = Widget::unavailableNetworks();
			$query    = "`uid` = ? AND NOT `self` AND NOT `deleted` AND NOT `blocked` AND NOT `pending` AND (`failed` IS NULL OR NOT `failed`)
				AND `rel` IN (?, ?, ?)
				AND NOT `network` IN (" . substr(str_repeat('?, ', count($networks)), 0, -2) . ")";
			$condition = array_merge([$query], [DI::userSession()->getLocalUserId(), \Friendica\Domain\Contact\Contact::FOLLOWER, \Friendica\Domain\Contact\Contact::FRIEND, \Friendica\Domain\Contact\Contact::SHARING], $networks);

			$contacts_stmt    = DBA::select('contact', [], $condition, ['order' => ['name']]);
			$contacts         = DBA::toArray($contacts_stmt);
			$context['$desc'] = DI::l10n()->t('Click on a contact to add or remove.');
		}

		if (DBA::isResult($contacts)) {
			// Format the data of the contacts who aren't in the contact circle
			foreach ($contacts as $member) {
				if (!self::matchRelation($relation, $member['rel'])) {
					continue;
				}
				if (!in_array($member['id'], $preselected)) {
					$entry          = Contact::getContactTemplateVars($member);
					$entry['label'] = 'contacts';
					if (!$nocircle) {
						$entry['photo_menu'] = [];
					}

					if (!$nocircle) {
						$entry['change_member'] = [
							'title'     => DI::l10n()->t('Add contact to circle'),
							'gid'       => $circle['id'],
							'cid'       => $member['id'],
							'sec_token' => $sec_token,
						];
					}

					$circle_editor['contacts'][] = $entry;
				}
			}
		}

		$context['$circle_editor'] = $circle_editor;

		// If there are to many contacts we could provide an alternative view mode
		$total                 = count($circle_editor['members']) + count($circle_editor['contacts']);
		$context['$shortmode'] = (($switchtotext && ($total > $switchtotext)) ? true : false);

		if ($change) {
			$tpl = Renderer::getMarkupTemplate('circle_editor.tpl');
			echo Renderer::replaceMacros($tpl, $context);
			System::exit();
		}

		return Renderer::replaceMacros($tpl, $context);
	}

	private static function matchRelation(string $relation, int $rel)
	{
		return match ($relation) {
			'followers' => $rel == \Friendica\Domain\Contact\Contact::FOLLOWER,
			'following' => $rel == \Friendica\Domain\Contact\Contact::SHARING,
			'mutuals'   => $rel == \Friendica\Domain\Contact\Contact::FRIEND,
			'nothing'   => $rel == \Friendica\Domain\Contact\Contact::NOTHING,
			default     => true,
		};
	}
}
