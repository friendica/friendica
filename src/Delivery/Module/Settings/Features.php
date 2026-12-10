<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Settings;

use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Delivery\Content\Feature;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\BaseSettings;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;

class Features extends BaseSettings
{
	public function __construct(private readonly IManagePersonalConfigValues $pConfig, IHandleUserSessions $session, Page $page, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		BaseSettings::checkFormSecurityTokenRedirectOnError('/settings/features', 'settings_features');
		foreach ($request as $k => $v) {
			if (str_starts_with((string) $k, 'feature_')) {
				$key = substr((string) $k, 8);
				if ($key == 'widgetorder') { // not boolean, stringified array
					$this->pConfig->set($this->session->getLocalUserId(), 'feature', 'widgetorder', $v);
				} elseif ($key == 'resetorder' && $v) {
					$this->pConfig->delete($this->session->getLocalUserId(), 'feature', 'widgetorder');
				} else {
					$this->pConfig->set($this->session->getLocalUserId(), 'feature', $key, $v);
				}
			}
		}
	}

	protected function content(array $request = []): string
	{
		parent::content($request);

		$arr = [];
		foreach (Feature::get() as $name => $feature) {
			$arr[$name]    = [];
			$arr[$name][0] = $feature[0];
			foreach (array_slice($feature, 1) as $f) {
				$arr[$name][1][] = ['feature_' . $f[0], $f[1], Feature::isEnabled($this->session->getLocalUserId(), $f[0]), $f[2]];
			}
		}
		// try to get widget order preference
		$widgetorder = json_decode((string) $this->pConfig->get($this->session->getLocalUserId(), 'feature', 'widgetorder'));
		if (!empty($widgetorder)) {
			$tmp = [];
			// iterate through widgetorder and network items
			foreach ($widgetorder as $widget) {
				foreach ($arr['network'][1] as $list_item) {
					if ($list_item[0] == 'feature_' . $widget) {
						$tmp[] = $list_item;
					}
				}
			}
			// replace network order with temp array order
			$arr['network'][1] = $tmp;
		};

		$tpl = Renderer::getMarkupTemplate('settings/features.tpl');
		return Renderer::replaceMacros($tpl, [
			'$form_security_token' => BaseSettings::getFormSecurityToken('settings_features'),
			'$title'               => $this->t('Additional Features'),
			'$sortable'            => $this->t('Drag to reorder, use arrow buttons on each item, or tab to item with keyboard and move up/down with arrow keys'),
			'$network_mode'        => ConversationRenderer::MODE_NETWORK,
			'$reset'               => [
				'0' => 'feature_resetorder',
				'1' => $this->t('Reset order'),
			],
			'$features' => $arr,
			'$submit'   => $this->t('Save Settings'),
		]);
	}
}
