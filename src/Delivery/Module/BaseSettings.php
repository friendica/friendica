<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Content\Feature;
use Friendica\Delivery\Content\Nav;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Delivery\Module\Settings\Account;
use Friendica\Delivery\Module\Settings\Addons;
use Friendica\Delivery\Module\Settings\TwoFactor\AppSpecific;
use Friendica\Delivery\Module\Settings\Attachments;
use Friendica\Delivery\Module\Settings\Channels;
use Friendica\Delivery\Module\Settings\Connectors;
use Friendica\Delivery\Module\Settings\ContactImport;
use Friendica\Delivery\Module\Settings\Profile\Photo\Crop;
use Friendica\Delivery\Module\Settings\Delegation;
use Friendica\Delivery\Module\Settings\Display;
use Friendica\Delivery\Module\Settings\Features;
use Friendica\Delivery\Module\Settings\Profile\Index;
use Friendica\Delivery\Module\Settings\OAuth;
use Friendica\Delivery\Module\Settings\TwoFactor\Recovery;
use Friendica\Delivery\Module\Settings\RemoveMe;
use Friendica\Delivery\Module\Settings\TwoFactor\Trusted;
use Friendica\Delivery\Module\Settings\UserExport;
use Friendica\Delivery\Module\Settings\TwoFactor\Verify;

class BaseSettings extends BaseModule
{
	/** @var Page */
	protected $page;
	/** @var IHandleUserSessions */
	protected $session;

	public function __construct(IHandleUserSessions $session, Page $page, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->page    = $page;
		$this->session = $session;

		if ($this->session->getSubManagedUserId()) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}
	}

	protected function content(array $request = []): string
	{
		Nav::setSelected('settings');

		if (!$this->session->getLocalUserId()) {
			$this->session->set('return_path', $this->args->getCommand());
			$this->baseUrl->redirect('login');
		}

		$this->createAside();

		return '';
	}

	public function createAside()
	{
		$tpl = Renderer::getMarkupTemplate('settings/head.tpl');
		$this->page['htmlhead'] .= Renderer::replaceMacros($tpl, [
			'$ispublic' => $this->t('everybody'),
		]);

		$tabs = [];

		$tabs[] = [
			'label'     => $this->t('Account'),
			'url'       => 'settings',
			'selected'  => ($this instanceof Account) ? 'active' : '',
			'accesskey' => 'o',
		];

		$tabs[] = [
			'label'    => $this->t('Two-factor authentication'),
			'url'      => 'settings/2fa',
			'selected' => in_array(static::class, [
				AppSpecific::class,
				\Friendica\Delivery\Module\Settings\TwoFactor\Index::class,
				Recovery::class,
				Trusted::class,
				Verify::class,
			]) ? 'active' : '',
			'accesskey' => '2',
		];

		$tabs[] = [
			'label'    => $this->t('Profile'),
			'url'      => 'settings/profile',
			'selected' => in_array(static::class, [
				Index::class,
				Crop::class,
				\Friendica\Delivery\Module\Settings\Profile\Photo\Index::class,
			]) ? 'active' : '',
			'accesskey' => 'p',
		];

		if (Feature::get()) {
			$tabs[] = [
				'label'     => $this->t('Additional features'),
				'url'       => 'settings/features',
				'selected'  => ($this instanceof Features) ? 'active' : '',
				'accesskey' => 't',
			];
		}

		$tabs[] = [
			'label'     => $this->t('Display'),
			'url'       => 'settings/display',
			'selected'  => ($this instanceof Display) ? 'active' : '',
			'accesskey' => 'i',
		];

		$tabs[] = [
			'label'     => $this->t('External content'),
			'url'       => 'settings/trustedhosts',
			'selected'  => ($this instanceof \Friendica\Delivery\Module\Settings\TrustedHosts\Index) ? 'active' : '',
			'accesskey' => '',
		];

		$tabs[] = [
			'label'     => $this->t('Channels'),
			'url'       => 'settings/channels',
			'selected'  => ($this instanceof Channels) ? 'active' : '',
			'accesskey' => '',
		];

		$tabs[] = [
			'label'     => $this->t('Social Networks'),
			'url'       => 'settings/connectors',
			'selected'  => ($this instanceof Connectors) ? 'active' : '',
			'accesskey' => 'w',
		];

		$tabs[] = [
			'label'     => $this->t('Addons'),
			'url'       => 'settings/addons',
			'selected'  => ($this instanceof Addons) ? 'active' : '',
			'accesskey' => 'l',
		];

		$tabs[] = [
			'label'     => $this->t('Manage Accounts'),
			'url'       => 'settings/delegation',
			'selected'  => ($this instanceof Delegation) ? 'active' : '',
			'accesskey' => 'd',
		];

		$tabs[] = [
			'label'     => $this->t('Connected apps'),
			'url'       => 'settings/oauth',
			'selected'  => ($this instanceof OAuth) ? 'active' : '',
			'accesskey' => 'b',
		];

		$tabs[] = [
			'label'     => $this->t('Files'),
			'url'       => 'settings/attachments',
			'selected'  => ($this instanceof Attachments) ? 'active' : '',
			'accesskey' => '',
		];

		$tabs[] = [
			'label'     => $this->t('Remote servers'),
			'url'       => 'settings/server',
			'selected'  => ($this instanceof \Friendica\Delivery\Module\Settings\Server\Index) ? 'active' : '',
			'accesskey' => 's',
		];

		$tabs[] = [
			'label'     => $this->t('Import Contacts'),
			'url'       => 'settings/importcontacts',
			'selected'  => ($this instanceof ContactImport) ? 'active' : '',
			'accesskey' => '',
		];

		$tabs[] = [
			'label'     => $this->t('Export personal data'),
			'url'       => 'settings/userexport',
			'selected'  => ($this instanceof UserExport) ? 'active' : '',
			'accesskey' => 'e',
		];

		$tabs[] = [
			'label'     => $this->t('Remove account'),
			'url'       => 'settings/removeme',
			'selected'  => ($this instanceof RemoveMe) ? 'active' : '',
			'accesskey' => 'r',
		];

		$tabtpl              = Renderer::getMarkupTemplate('generic_links_widget.tpl');
		$this->page['aside'] = Renderer::replaceMacros($tabtpl, [
			'$title' => $this->t('Settings'),
			'$class' => 'settings-widget',
			'$items' => $tabs,
		]);
	}
}
