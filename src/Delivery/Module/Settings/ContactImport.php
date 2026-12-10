<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Settings;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Contact\APContact;
use Friendica\Domain\Contact\Contact;
use Friendica\Delivery\Module\BaseSettings;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Base\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Base\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Base\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Queue\Worker;
use Friendica\Delivery\Worker\AddContact;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Delivery\Http\Page;

/**
 * Module to export user data
 **/
class ContactImport extends BaseSettings
{
	public function __construct(private readonly ICanSendHttpRequests $httpClient, protected SystemMessages $systemMessages, private readonly IManageConfigValues $config, IHandleUserSessions $session, Page $page, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		if (!$this->session->getLocalUserId()) {
			throw new ForbiddenException($this->l10n->t('Permission denied.'));
		}

		self::checkFormSecurityTokenRedirectOnError($this->args->getQueryString(), 'contactimport');

		parent::post();

		if (!empty($request['importcontact-submit'])) {
			if (isset($request['legacy_contact'])) {
				$this->import($request['legacy_contact']);
				$this->systemMessages->addInfo($this->l10n->t('Importing Contacts done'));
			}

			// Import Contacts from CSV file
			if (isset($_FILES['importcontact-filename']) && !empty($_FILES['importcontact-filename']['tmp_name'])) {
				// was there an error
				if ($_FILES['importcontact-filename']['error'] > 0) {
					$this->logger->notice('Contact CSV file upload error', ['error' => $_FILES['importcontact-filename']['error']]);
					$this->systemMessages->addNotice($this->l10n->t('Contact CSV file upload error'));
				} else {
					$csvArray = array_map(str_getcsv(...), file($_FILES['importcontact-filename']['tmp_name']));
					$this->logger->notice('Import started', ['lines' => count($csvArray)]);
					// detect Mastodon-style CSV with 'List name' and 'Account address' headers
					// @see https://github.com/mastodon/mastodon/blob/main/app/models/form/import.rb
					$uid = $this->session->getLocalUserId();
					if (!empty($csvArray[0]) && isset($csvArray[0][0], $csvArray[0][1])
						&& strtolower(trim($csvArray[0][0])) === 'list name'
						&& strtolower(trim($csvArray[0][1])) === 'account address'
					) {
						// skip header row, col[0] = circle name, col[1] = contact address
						$added  = 0;
						$failed = 0;
						foreach (array_slice($csvArray, 1) as $csvRow) {
							$circleName = isset($csvRow[0]) ? trim($csvRow[0]) : '';
							$url        = isset($csvRow[1]) ? trim($csvRow[1], '@') : '';
							if ($url !== '' && (str_contains($url, '@') || \Friendica\Base\Util\Network::isValidHttpUrl($url) || \Friendica\Base\Util\Network::isValidAtUrl($url))) {
								AddContact::add(Worker::PRIORITY_MEDIUM, $uid, $url, $circleName);
								$added++;
							} else {
								$this->logger->notice('Invalid account in circle CSV', ['url' => $url]);
								$failed++;
							}
						}
						$this->logger->notice('Circle CSV import done', ['added' => $added, 'failed' => $failed]);
					} else {
						// import contacts
						$urls = [];
						foreach ($csvArray as $csvRow) {
							$urls[] = $csvRow[0];
						}
						AddContact::addByArray($urls, $uid);
					}

					$this->systemMessages->addInfo($this->l10n->t('Importing Contacts done'));
					// delete temp file
					unlink($_FILES['importcontact-filename']['tmp_name']);
				}
			}
		}
		$this->baseUrl->redirect($this->args->getQueryString());
	}

	protected function content(array $request = []): string
	{
		if (!$this->session->getLocalUserId()) {
			throw new ForbiddenException($this->l10n->t('Permission denied.'));
		}

		parent::content();

		$tpl = Renderer::getMarkupTemplate('settings/contactimport.tpl');
		return Renderer::replaceMacros($tpl, [
			'$title'                 => $this->l10n->t('Import Contacts'),
			'$submit'                => $this->l10n->t('Save Settings'),
			'$form_security_token'   => self::getFormSecurityToken('contactimport'),
			'$importcontact_text'    => $this->l10n->t('Upload a CSV file that contains the handle of your followed accounts in the first column you exported from the old account. Your contacts will be added in the background. This can take some time.'),
			'$importcontact_button'  => $this->l10n->t('Upload File'),
			'$importcontact_maxsize' => $this->config->get('system', 'max_csv_file_size', 30720),
			'$legacy_contact'        => ['legacy_contact', $this->t('Your legacy ActivityPub/GNU Social account'), '', $this->t('If you enter your old account name from an ActivityPub based system or your GNU Social/Statusnet account name here (in the format user@domain.tld), your contacts will be added in the background. This can take some time.')],
		]);
	}

	private function import(string $url)
	{
		$contact = Contact::getByURL($url);
		if (!$contact) {
			$this->logger->notice('Couldn\'t fetch information for contact.', ['url' => $url]);
			return;
		}

		$urls = [];
		if ($contact['network'] == Protocol::OSTATUS) {
			$api = $contact['baseurl'] . '/api/';

			// Fetching friends
			$curlResult = $this->httpClient->get($api . 'statuses/friends.json?screen_name=' . $contact['nick'], HttpClientAccept::JSON, [HttpClientOptions::REQUEST => HttpClientRequest::OSTATUS]);

			if (!$curlResult->isSuccess()) {
				$this->logger->notice('Couldn\'t fetch friends for contact.', ['url' => $url]);
				return;
			}

			$friends = $curlResult->getBodyString();
			if (empty($friends)) {
				$this->logger->notice('Couldn\'t fetch following contacts.', ['url' => $url]);
				return;
			}
			foreach (json_decode($friends) as $friend) {
				$urls[] = $friend->statusnet_profile_url;
			}
		} elseif ($apcontact = APContact::getByURL($contact['url'])) {
			if (empty($apcontact['following'])) {
				$this->logger->notice('Couldn\'t fetch remote profile.', ['url' => $url]);
				return;
			}
			$urls = ActivityPub::fetchItems($apcontact['following']);
			if (empty($urls)) {
				$this->logger->notice('Couldn\'t fetch following contacts.', ['url' => $url]);
				return;
			}
		} else {
			$this->logger->notice('Unsupported network', ['url' => $url]);
			return;
		}

		if (!$urls) {
			$this->logger->notice('No contacts to import.', ['url' => $url]);
			return;
		}

		AddContact::addByArray($urls, $this->session->getLocalUserId());
		return;
	}
}
