<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Contact;

use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Delivery\Theme\Theme;

/**
 * Dialog to follow a contact of a certain kind by its address, like on the overviews of the feeds, groups and video channels.
 * The address is checked with FollowTargetCheck before it is followed.
 */
class FollowDialog
{
	public function __construct(
		private readonly L10n $l10n,
		private readonly Page $page,
	) {}

	/**
	 * Registers the stylesheet and the script of the dialog
	 */
	public function registerAssets(): void
	{
		$this->page->registerStylesheet(Theme::getPathForFile('css/module/follow-dialog.css'));
		$this->page->registerFooterScript(Theme::getPathForFile('js/module/contact/follow-dialog.js'));
	}

	/**
	 * Prepares the button and the dialog for the templates follow/button.tpl and follow/dialog.tpl
	 *
	 * @param FollowTarget $target     Kind of contact that can be followed
	 * @param string       $returnPath Page the user is sent back to when the form is sent without JavaScript
	 *
	 * @return array{target: string, return: string, title: string, label: string, placeholder: string, submit: string, error: string, form_token: string}
	 */
	public function getData(FollowTarget $target, string $returnPath): array
	{
		return array_merge($this->getTexts($target), [
			'target'     => $target->value,
			'return'     => $returnPath,
			'error'      => $this->l10n->t('The contact could not be added.'),
			'form_token' => BaseModule::getFormSecurityToken('contact_follow'),
		]);
	}

	/**
	 * @param FollowTarget $target
	 *
	 * @return array{title: string, label: string, placeholder: string, submit: string}
	 */
	private function getTexts(FollowTarget $target): array
	{
		return match ($target) {
			FollowTarget::Feed => [
				'title'       => $this->l10n->t('Subscribe to a feed'),
				'label'       => $this->l10n->t('Feed URL'),
				'placeholder' => $this->l10n->t('Address of an RSS or Atom feed'),
				'submit'      => $this->l10n->t('Subscribe'),
			],
			FollowTarget::Group => [
				'title'       => $this->l10n->t('Join a group'),
				'label'       => $this->l10n->t('Group address'),
				'placeholder' => $this->l10n->t('Address or handle of the group'),
				'submit'      => $this->l10n->t('Join'),
			],
			FollowTarget::Video => [
				'title'       => $this->l10n->t('Subscribe to a video channel'),
				'label'       => $this->l10n->t('Channel address'),
				'placeholder' => $this->l10n->t('Address or handle of the channel, or of a video feed'),
				'submit'      => $this->l10n->t('Subscribe'),
			],
		};
	}
}
