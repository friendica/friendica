<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Settings;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Hooks\Hook;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Event\ArrayFilterEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Post\Item;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\BaseSettings;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Delivery\Protocol\Email;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;

class Connectors extends BaseSettings
{
	public function __construct(
		private readonly SystemMessages $systemMessages,
		private readonly Database $database,
		private readonly IManagePersonalConfigValues $pconfig,
		private readonly IManageConfigValues $config,
		private readonly EventDispatcherInterface $eventDispatcher,
		IHandleUserSessions $session,
		Page $page,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		BaseSettings::checkFormSecurityTokenRedirectOnError($this->args->getQueryString(), 'settings_connectors');

		$user = User::getById($this->session->getLocalUserId());

		if (!empty($request['general-submit'])) {
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'accept_only_sharer', intval($request['accept_only_sharer']));
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'disable_cw', !intval($request['enable_cw']));
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'no_intelligent_shortening', !intval($request['enable_smart_shortening']));
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'simple_shortening', intval($request['simple_shortening']));
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'attach_link_title', intval($request['attach_link_title']));
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'api_spoiler_title', intval($request['api_spoiler_title']));
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'api_auto_attach', intval($request['api_auto_attach']));
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'article_mode', intval($request['article_mode']));
			$this->pconfig->set($this->session->getLocalUserId(), 'system', 'minimum_posting_interval', max(0, intval($request['minimum_posting_interval'] ?? 0)));
		} elseif (!empty($request['mail-submit']) && function_exists('imap_open') && !$this->config->get('system', 'imap_disabled')) {
			$mail_server       = $request['mail_server'] ?? '';
			$mail_port         = $request['mail_port']   ?? '';
			$mail_ssl          = Email::normalizeSslType(is_string($request['mail_ssl'] ?? null) ? $request['mail_ssl'] : '', (bool) $this->config->get('system', 'insecure_imap'));
			$mail_novalidate   = !empty($request['mail_novalidate_cert']);
			$mail_user         = $request['mail_user'] ?? '';
			$mail_pass         = trim($request['mail_pass'] ?? '');
			$mail_action       = trim($request['mail_action'] ?? '');
			$mail_movetofolder = trim($request['mail_movetofolder'] ?? '');
			$mail_replyto      = $request['mail_replyto'] ?? '';
			$mail_pubmail      = $request['mail_pubmail'] ?? '';

			if ($mail_ssl === null) {
				$this->systemMessages->addNotice($this->t('Invalid security setting for the email account.'));
				$this->baseUrl->redirect($this->args->getQueryString());
			}

			if (!$this->database->exists('mailacct', ['uid' => $this->session->getLocalUserId()])) {
				$this->database->insert('mailacct', ['uid' => $this->session->getLocalUserId()]);
			}

			if (strlen($mail_pass)) {
				$pass = '';
				openssl_public_encrypt($mail_pass, $pass, $user['pubkey']);
				$this->database->update('mailacct', ['pass' => bin2hex($pass)], ['uid' => $this->session->getLocalUserId()]);
			}

			$r = $this->database->update('mailacct', [
				'server'          => $mail_server,
				'port'            => $mail_port,
				'ssltype'         => $mail_ssl,
				'novalidate_cert' => $mail_novalidate,
				'user'            => $mail_user,
				'action'          => $mail_action,
				'movetofolder'    => $mail_movetofolder,
				'mailbox'         => 'INBOX',
				'reply_to'        => $mail_replyto,
				'pubmail'         => $mail_pubmail,
			], ['uid' => $this->session->getLocalUserId()]);

			$this->logger->debug('updating mailaccount', ['response' => $r]);
			$mailacct = $this->database->selectFirst('mailacct', [], ['uid' => $this->session->getLocalUserId()]);
			if ($this->database->isResult($mailacct)) {
				if (strlen((string) $mailacct['server'])) {
					$dcrpass = '';
					openssl_private_decrypt(hex2bin((string) $mailacct['pass']), $dcrpass, $user['prvkey']);
					$mbox = Email::connect(Email::constructMailboxName($mailacct), $mail_user, $dcrpass);
					unset($dcrpass);
					if (!$mbox) {
						$this->systemMessages->addNotice($this->t('Failed to connect with email account using the settings provided.'));
					}
				}
			}
		}

		$this->eventDispatcher->dispatch(new ArrayFilterEvent(ArrayFilterEvent::CONNECTOR_SETTINGS_POST, $request));
		$this->baseUrl->redirect($this->args->getQueryString());
	}

	protected function content(array $request = []): string
	{
		parent::content($request);

		$accept_only_sharer       = intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'accept_only_sharer'));
		$enable_cw                = !intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'disable_cw'));
		$enable_smart_shortening  = !intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'no_intelligent_shortening'));
		$simple_shortening        = intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'simple_shortening'));
		$attach_link_title        = intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'attach_link_title'));
		$api_spoiler_title        = intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'api_spoiler_title', true));
		$api_auto_attach          = intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'api_auto_attach', false));
		$article_mode             = intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'article_mode'));
		$minimum_posting_interval = max(0, intval($this->pconfig->get($this->session->getLocalUserId(), 'system', 'minimum_posting_interval', 0, true)));

		$connector_settings_forms = [];
		foreach ($this->database->selectToArray('hook', ['file', 'function'], ['hook' => 'connector_settings']) as $hook) {
			$data = [];
			Hook::callSingle('connector_settings', [$hook['file'], $hook['function']], $data);

			$tpl                                          = Renderer::getMarkupTemplate('settings/addons/connector.tpl');
			$connector_settings_forms[$data['connector']] = Renderer::replaceMacros($tpl, [
				'$connector' => $data['connector'],
				'$title'     => $data['title'],
				'$image'     => $data['image']   ?? '',
				'$enabled'   => $data['enabled'] ?? true,
				'$open'      => ($this->parameters['connector'] ?? '') === $data['connector'],
				'$html'      => $data['html']   ?? '',
				'$submit'    => $data['submit'] ?? $this->t('Save Settings'),
			]);
		}

		if ($this->session->isSiteAdmin()) {
			$diasp_enabled = $this->config->get('system', 'diaspora_enabled')
				? $this->t('Built-in support for %s connectivity is enabled', $this->t('Diaspora (Socialhome, Hubzilla)'))
				: $this->t('Built-in support for %s connectivity is disabled', $this->t('Diaspora (Socialhome, Hubzilla)'));
		} else {
			$diasp_enabled = '';
		}

		$mail_enabled = function_exists('imap_open') && !$this->config->get('system', 'imap_disabled');
		if ($mail_enabled) {
			$mail_account  = $this->database->selectFirst('mailacct', [], ['uid' => $this->session->getLocalUserId()]);
			$mail_disabled = '';
		} else {
			$mail_account  = null;
			$mail_disabled = $this->t('Email access is disabled on this site.');
		}

		$mail_server       = $mail_account['server'] ?? '';
		$mail_port         = (!empty($mail_account['port']) && is_numeric($mail_account['port'])) ? (int) $mail_account['port'] : '';
		$insecure_imap     = (bool) $this->config->get('system', 'insecure_imap');
		$mail_ssl_stored   = (string) ($mail_account['ssltype'] ?? '');
		$mail_ssl          = Email::normalizeSslType($mail_ssl_stored, $insecure_imap) ?? '';
		$mail_novalidate   = (bool) ($mail_account['novalidate_cert'] ?? false);
		$mail_user         = $mail_account['user']         ?? '';
		$mail_replyto      = $mail_account['reply_to']     ?? '';
		$mail_pubmail      = $mail_account['pubmail']      ?? 0;
		$mail_action       = $mail_account['action']       ?? 0;
		$mail_movetofolder = $mail_account['movetofolder'] ?? '';
		$mail_chk          = $mail_account['last_check']   ?? DBA::NULL_DATETIME;

		$ssl_labels  = [Email::SSLTYPE_TLS => 'TLS', Email::SSLTYPE_SSL => 'SSL', Email::SSLTYPE_NOTLS => $this->t('None')];
		$ssl_options = [];
		foreach (Email::getSslTypes($insecure_imap) as $ssltype) {
			$ssl_options[$ssltype] = $ssl_labels[$ssltype];
		}

		// Unencrypted connections can be disabled after an account was set up, the select can't show that value.
		$mail_ssl_help = '';
		if ($mail_ssl_stored !== '' && $mail_ssl === '') {
			$mail_ssl_help = $this->t('The current setting "%s" is not available on this site. Saving the form switches this account to TLS.', htmlspecialchars($mail_ssl_stored));
		}

		$article_modes = [
			ActivityPub::ARTICLE_DEFAULT     => $this->t('Default (Mastodon will display the title and a link to the post)'),
			ActivityPub::ARTICLE_USE_SUMMARY => $this->t('Use the summary (Mastodon and some others will treat it as content warning)'),
			ActivityPub::ARTICLE_EMBED_TITLE => $this->t('Embed the title in the body'),
		];

		$tpl = Renderer::getMarkupTemplate('settings/connectors.tpl');
		$o   = Renderer::replaceMacros($tpl, [
			'$form_security_token' => BaseSettings::getFormSecurityToken("settings_connectors"),

			'$title' => $this->t('Social Networks'),

			'$diasp_enabled' => $diasp_enabled,

			'$general_settings'   => $this->t('General Social Media Settings'),
			'$accept_only_sharer' => [
				'accept_only_sharer',
				$this->t('Followed content scope'),
				$accept_only_sharer,
				$this->t('By default, conversations in which your follows participated but didn\'t start will be shown in your timeline. You can turn this behavior off, or expand it to the conversations in which your follows liked a post.'),
				[
					Item::COMPLETION_NONE    => $this->t('Only conversations my follows started'),
					Item::COMPLETION_COMMENT => $this->t('Conversations my follows started or commented on (default)'),
					Item::COMPLETION_LIKE    => $this->t('Any conversation my follows interacted with, including likes'),
				],
			],
			'$enable_cw'                => ['enable_cw', $this->t("Collapse sensitive posts"), $enable_cw, $this->t('If a post is marked as "sensitive", it will be displayed in a collapsed state, if this option is enabled.')],
			'$enable_smart_shortening'  => ['enable_smart_shortening', $this->t('Enable intelligent shortening'), $enable_smart_shortening, $this->t('Normally the system tries to find the best link to add to shortened posts. If disabled, every shortened post will always point to the original friendica post.')],
			'$simple_shortening'        => ['simple_shortening', $this->t('Enable simple text shortening'), $simple_shortening, $this->t('Normally the system shortens posts at the next line feed. If this option is enabled then the system will shorten the text at the maximum character limit.')],
			'$attach_link_title'        => ['attach_link_title', $this->t('Attach the link title'), $attach_link_title, $this->t('When activated, the title of the attached link will be added as a title on posts to Diaspora. This is mostly helpful with "remote-self" contacts that share feed content.')],
			'$api_spoiler_title'        => ['api_spoiler_title', $this->t('API: Use spoiler field as title'), $api_spoiler_title, $this->t('When activated, the "spoiler_text" field in the API will be used for the title on standalone posts. When deactivated it will be used for spoiler text. For comments it will always be used for spoiler text.')],
			'$api_auto_attach'          => ['api_auto_attach', $this->t('API: Automatically links at the end of the post as attached posts'), $api_auto_attach, $this->t('When activated, added links at the end of the post react the same way as added links in the web interface.')],
			'$article_mode'             => ['article_mode', $this->t('Article Mode'), $article_mode, $this->t("Controls how posts with titles are transmitted. Mastodon and its forks don't display the content of these posts if the post is created in the correct (default) way."), $article_modes],
			'$minimum_posting_interval' => ['minimum_posting_interval', $this->t('Minimal Posting Interval'), $minimum_posting_interval, $this->t('The minimum interval in minutes between two posts. Default is 0. If enabled, your own posts are automatically delayed by the specified number of minutes.'), false, 'min="0" step="1"', 'number'],

			'$connector_settings_forms' => $connector_settings_forms,

			'$h_mail'            => $this->t('Email/Mailbox Setup'),
			'$mail_desc'         => $this->t("If you wish to communicate with email contacts using this service \x28optional\x29, please specify how to connect to your mailbox."),
			'$mail_lastcheck'    => ['mail_lastcheck', $this->t('Last successful email check:'), $mail_chk, ''],
			'$mail_disabled'     => $mail_disabled,
			'$mail_server'       => ['mail_server', $this->t('IMAP server name:'), $mail_server, ''],
			'$mail_port'         => ['mail_port', $this->t('IMAP port:'), $mail_port, ''],
			'$mail_ssl'          => ['mail_ssl', $this->t('Security:'), $mail_ssl, $mail_ssl_help, $ssl_options],
			'$mail_novalidate'   => ['mail_novalidate_cert', $this->t("Don't verify the server certificate"), $mail_novalidate, $this->t('Only for servers with a self-signed certificate. Otherwise an attacker between this server and the mail server can intercept your password.')],
			'$mail_user'         => ['mail_user', $this->t('Email login name:'), $mail_user, ''],
			'$mail_pass'         => ['mail_pass', $this->t('Email password:'), '', ''],
			'$mail_replyto'      => ['mail_replyto', $this->t('Reply-to address:'), $mail_replyto, 'Optional'],
			'$mail_pubmail'      => ['mail_pubmail', $this->t('Send public posts to all email contacts:'), $mail_pubmail, ''],
			'$mail_action'       => ['mail_action', $this->t('Action after import:'), $mail_action, '', [0 => $this->t('None'), 1 => $this->t('Delete'), 2 => $this->t('Mark as read'), 3 => $this->t('Move to folder')]],
			'$mail_movetofolder' => ['mail_movetofolder', $this->t('Move to folder:'), $mail_movetofolder, ''],
			'$submit'            => $this->t('Save Settings'),
		]);

		return $o;
	}
}
