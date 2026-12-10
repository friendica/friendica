<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\App;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Addon\AddonHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\KeyValueStorage\Capability\IManageKeyValuePairs;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Maintenance\PostUpdate;
use Friendica\Base\Event\HtmlFilterEvent;
use Friendica\Domain\User\User;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;

/**
 * Prints information about the current node
 * Either in human-readable form or in JSON
 */
class Friendica extends BaseModule
{
	public function __construct(
		private readonly AddonHelper $addonHelper,
		private readonly EventDispatcherInterface $eventDispatcher,
		private readonly IHandleUserSessions $session,
		private readonly IManageKeyValuePairs $keyValue,
		private readonly IManageConfigValues $config,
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

	protected function content(array $request = []): string
	{
		$visibleAddonList = $this->addonHelper->getVisibleEnabledAddons();
		if (!empty($visibleAddonList)) {

			$sorted = $visibleAddonList;
			sort($sorted);

			$sortedAddonList = '';

			foreach ($sorted as $addon) {
				if (strlen($addon)) {
					if (strlen($sortedAddonList)) {
						$sortedAddonList .= ', ';
					}
					$sortedAddonList .= $addon;
				}
			}
			$addon = [
				'title' => $this->t('Installed addons/apps:'),
				'list'  => $sortedAddonList,
			];
		} else {
			$addon = [
				'title' => $this->t('No installed addons/apps'),
			];
		}

		$tos = ($this->config->get('system', 'tosdisplay'))
			? $this->t('Read about the <a href="%1$s/tos">Terms of Service</a> of this node.', $this->baseUrl)
			: '';

		$blockList = $this->config->get('system', 'blocklist') ?? [];

		if (!empty($blockList) && ($this->config->get('blocklist', 'public') || $this->session->isAuthenticated())) {
			$blocked = [
				'title'  => $this->t('On this server the following remote servers are blocked.'),
				'header' => [
					$this->t('Blocked domain'),
					$this->t('Reason for the block'),
				],
				'download' => $this->t('Download this list in CSV format'),
				'list'     => $blockList,
			];
		} else {
			$blocked = null;
		}

		$hooked = '';

		$hooked = $this->eventDispatcher->dispatch(
			new HtmlFilterEvent(HtmlFilterEvent::MOD_ABOUT_CONTENT, $hooked),
		)->getHtml();

		$tpl = Renderer::getMarkupTemplate('friendica.tpl');

		return Renderer::replaceMacros($tpl, [
			'about' => $this->t(
				'This is Friendica, version %s that is running at the web location %s. The database version is %s, the post update version is %s.',
				'<strong>' . App::version() . '</strong>',
				$this->baseUrl,
				'<strong>' . $this->config->get('system', 'build') . '/' . DB_UPDATE_VERSION . '</strong>',
				'<strong>' . $this->keyValue->get('post_update_version') . '/' . PostUpdate::VERSION . '</strong>',
			),
			'friendica' => $this->t('Please visit <a href="https://friendi.ca">Friendi.ca</a> to learn more about the Friendica project.'),
			'bugs'      => $this->t('Bug reports and issues: please visit') . ' ' . '<a href="https://github.com/friendica/friendica/issues?state=open">' . $this->t('the bugtracker at github') . '</a>',
			'info'      => $this->t('Suggestions, praise, etc. - please email "info" at "friendi - dot - ca'),

			'visible_addons' => $addon,
			'tos'            => $tos,
			'block_list'     => $blocked,
			'hooked'         => $hooked,
		]);
	}

	protected function rawContent(array $request = [])
	{
		if (empty($this->parameters['format']) || $this->parameters['format'] !== 'json') {
			if (!ActivityPub::isRequest()) {
				return;
			}

			try {
				$data = Transmitter::getProfile(0);
				header('Access-Control-Allow-Origin: *');
				header('Cache-Control: max-age=23200, stale-while-revalidate=23200');
				$this->earlyJsonExit($data, 'application/activity+json');
			} catch (NotFoundException) {
				$this->earlyJsonError(404, ['error' => 'Record not found']);
			}
		}

		$register_policies = [
			Register::CLOSED  => 'REGISTER_CLOSED',
			Register::APPROVE => 'REGISTER_APPROVE',
			Register::OPEN    => 'REGISTER_OPEN',
		];

		$register_policy_int = Register::getPolicy();
		if ($register_policy_int !== Register::CLOSED && $this->config->get('config', 'invitation_only')) {
			$register_policy = 'REGISTER_INVITATION';
		} else {
			$register_policy = $register_policies[$register_policy_int];
		}

		$admin         = [];
		$administrator = User::getFirstAdmin(['username', 'nickname']);
		if (!empty($administrator)) {
			$admin = [
				'name'    => $administrator['username'],
				'profile' => $this->baseUrl . '/profile/' . $administrator['nickname'],
			];
		}

		$visible_addons = $this->addonHelper->getVisibleEnabledAddons();

		$this->config->reload();
		$locked_features = [];
		$featureLocks    = $this->config->get('config', 'feature_lock');
		if (isset($featureLocks)) {
			foreach ($featureLocks as $feature => $lock) {
				if ($feature === 'config_loaded') {
					continue;
				}

				$locked_features[$feature] = intval($lock);
			}
		}

		$data = [
			'version'          => App::version(),
			'url'              => (string) $this->baseUrl,
			'addons'           => $visible_addons,
			'locked_features'  => $locked_features,
			'explicit_content' => intval($this->config->get('system', 'explicit_content', 0)),
			'language'         => $this->config->get('system', 'language'),
			'register_policy'  => $register_policy,
			'admin'            => $admin,
			'site_name'        => $this->config->get('config', 'sitename'),
			'platform'         => strtolower(App::PLATFORM),
			'info'             => $this->config->get('config', 'info'),
			'no_scrape_url'    => $this->baseUrl . '/noscrape',
		];

		$this->earlyJsonExit($data);
	}
}
