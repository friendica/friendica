<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Domain\User\User;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

class Tos extends BaseModule
{
	// Some text elements we need more than once to keep updating them easy.
	public $privacy_operate;
	public $privacy_distribute;
	public $privacy_delete;
	public $privacy_complete;

	/** @var IManageConfigValues */
	protected $config;

	/**
	 * constructor for the module, initializing the text variables
	 *
	 * To make the text variables available outside of the module, they need to
	 * be properties of the class, however cannot be set directly as the property
	 * cannot depend on a function result when declaring the variable.
	 **/
	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, IManageConfigValues $config, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->config = $config;

		$this->privacy_operate    = $this->t('At the time of registration, and for providing communications between the user account and their contacts, the user has to provide a display name, a username and a working email address. The names will be accessible on the profile page of the account by any visitor of the page, even if other profile details are not displayed. The email address will only be used to send the user notifications about interactions, but wont be visibly displayed. The listing of an account in the node\'s user directory or the global user directory is optional and can be controlled in the user settings, it is not necessary for communication.');
		$this->privacy_distribute = $this->t('This data is required for communication and is passed on to the nodes of the communication partners and is stored there. Users can enter additional private data that may be transmitted to the communication partners accounts.');
		$this->privacy_delete     = $this->t('At any point in time a logged in user can export their account data from the <a href="%1$s">account settings</a>. If the user wants to delete their account they can do so at <a href="%2$s">%2$s</a>. The deletion of the account will be permanent. Deletion of the data will also be requested from the nodes of the communication partners.', $this->baseUrl . "/settings/userexport", $this->baseUrl . "/settings/removeme");
		// In some cases we don't need every single one of the above separate, but all in one block.
		// So here is an array to look over
		$this->privacy_complete = [$this->t('Privacy Statement'), $this->privacy_operate,
			$this->privacy_distribute, $this->privacy_delete];
	}

	/**
	 * generate the content of the /tos page
	 *
	 * The content of the /tos page is generated from two parts.
	 * (1) a free form part the admin of the node can set in the admin panel
	 * (2) an optional privacy statement that gives some transparency about
	 *     what information are needed by the software to provide the service.
	 *     This privacy statement has fixed text, so it can be translated easily.
	 *
	 * @return string
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	protected function content(array $request = []): string
	{
		if ($this->config->get('system', 'singleuser')) {
			$this->baseUrl->redirect('profile/' . $this->config->get('system', 'singleuser'));
		}

		$displayTos              = false;
		$displayPrivateStatement = false;

		if ($this->config->get('system', 'tosdisplay')) {
			$lines = $this->config->get('system', 'tosrules', '');
			if (isset($lines)) {
				$displayTos = true;
				$tosTitle   = $this->t('Terms of Service');
				$tosText    = BBCode::convertForUriId(User::getSystemUriId(), $this->config->get('system', 'tostext'));
				$rulesTitle = $this->t('Rules');

				$rules = "[ol]";
				foreach (explode("\n", $lines) as $line) {
					if (trim($line)) {
						$rules .= "\n[li]" . trim($line);
					}
				}
				$rules .= "\n[/ol]\n";
				$tosRules = BBCode::convertForUriId(User::getSystemUriId(), $rules);
			}
		}

		if ($this->config->get('system', 'tosprivstatement')) {
			$displayPrivateStatement = true;
			$privTitle               = $this->t('Privacy Statement');
			$privOperate             = $this->t('At the time of registration, and for providing communications between the user account and their contacts, the user has to provide a display name, a username and a working email address. The names will be accessible on the profile page of the account by any visitor of the page, even if other profile details are not displayed. The email address will only be used to send the user notifications about interactions, but wont be visibly displayed. The listing of an account in the node\'s user directory or the global user directory is optional and can be controlled in the user settings, it is not necessary for communication.');
			$privDistribute          = $this->t('This data is required for communication and is passed on to the nodes of the communication partners and is stored there. Users can enter additional private data that may be transmitted to the communication partners accounts.');
			$privDelete              = $this->t('At any point in time a logged in user can export their account data from the <a href="%1$s">account settings</a>. If the user wants to delete their account they can do so at <a href="%1$s">%1$s</a>. The deletion of the account will be permanent. Deletion of the data will also be requested from the nodes of the communication partners.', $this->baseUrl . '/settings/userexport', $this->baseUrl . '/settings/removeme', );
		}

		if ($displayTos || $displayPrivateStatement) {
			return Renderer::replaceMacros(Renderer::getMarkupTemplate('tos.tpl'), [
				'$title'                => $tosTitle   ?? '',
				'$tostext'              => $tosText    ?? '',
				'$rulestitle'           => $rulesTitle ?? '',
				'$rules'                => $tosRules   ?? '',
				'$displayprivstatement' => $displayPrivateStatement,
				'$privstatementtitle'   => $privTitle      ?? '',
				'$privacy_operate'      => $privOperate    ?? '',
				'$privacy_distribute'   => $privDistribute ?? '',
				'$privacy_delete'       => $privDelete     ?? '',
			]);
		} else {
			return '';
		}
	}
}
