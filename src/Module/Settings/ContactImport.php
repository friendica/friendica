<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Settings;

use Friendica\App;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\APContact;
use Friendica\Model\Contact;
use Friendica\Module\BaseSettings;
use Friendica\Module\Response;
use Friendica\Navigation\SystemMessages;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Network\HTTPException;
use Friendica\Protocol\ActivityPub;
use Friendica\Util\Network;
use Friendica\Util\Profiler;
use Friendica\Core\Worker;
use Friendica\Worker\AddContact;
use Friendica\Worker\Contact\ImportBlocklistEntry;
use Psr\Log\LoggerInterface;

/**
 * Module to export user data
 **/
class ContactImport extends BaseSettings
{
	public function __construct(private readonly ICanSendHttpRequests $httpClient, protected SystemMessages $systemMessages, private readonly IManageConfigValues $config, IHandleUserSessions $session, App\Page $page, L10n $l10n, App\BaseURL $baseUrl, App\Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		if (!$this->session->getLocalUserId()) {
			throw new HTTPException\ForbiddenException($this->l10n->t('Permission denied.'));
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
							if ($url !== '' && (str_contains($url, '@') || Network::isValidHttpUrl($url) || Network::isValidAtUrl($url))) {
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
		} elseif (!empty($request['importblocklist-submit'])) {
			$this->importBlocklist($request);
		}
		$this->baseUrl->redirect($this->args->getQueryString());
	}

	protected function content(array $request = []): string
	{
		if (!$this->session->getLocalUserId()) {
			throw new HTTPException\ForbiddenException($this->l10n->t('Permission denied.'));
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
			'$blocklist_title'       => $this->t('Import Blocklist'),
			'$blocklist_text'        => $this->t('Upload a CSV file with the accounts you blocked or muted on another server, e.g. exported from Mastodon. The accounts will be processed in the background. This can take some time.'),
			'$blocklist_button'      => $this->t('Import Blocklist'),
			'$blocklist_file'        => ['importblocklist-filename', $this->t('Blocklist CSV file'), '', $this->t('The first column has to contain the handle or the URL of the account.'), $this->t('Required'), 'accept=".csv,text/csv"', 'file'],
			'$blocklist_action'      => ['importblocklist-action', $this->t('What to do with these accounts'), ImportBlocklistEntry::ACTION_BLOCK, $this->t('Blocking an account also ends an existing contact relationship with it.'), [
				ImportBlocklistEntry::ACTION_BLOCK  => $this->t('Block'),
				ImportBlocklistEntry::ACTION_IGNORE => $this->t('Ignore'),
			]],
		]);
	}

	/**
	 * Queue the accounts of an uploaded blocklist for blocking or ignoring
	 */
	private function importBlocklist(array $request): void
	{
		$action = $request['importblocklist-action'] ?? '';
		if (!in_array($action, [ImportBlocklistEntry::ACTION_BLOCK, ImportBlocklistEntry::ACTION_IGNORE], true)) {
			throw new HTTPException\BadRequestException();
		}

		$file  = $_FILES['importblocklist-filename'] ?? [];
		$error = $file['error']                      ?? UPLOAD_ERR_NO_FILE;
		$lines = $error === UPLOAD_ERR_OK ? file($file['tmp_name']) : false;
		if ($lines === false) {
			$this->logger->notice('Blocklist CSV file upload error', ['error' => $error]);
			$this->systemMessages->addNotice($this->t('Blocklist CSV file upload error'));
			return;
		}
		unlink($file['tmp_name']);

		$addresses = [];
		foreach ($lines as $line) {
			$address = trim((string) str_getcsv($line, escape: '')[0], " \n\r\t@");
			// This also skips the header that Mastodon writes into the list of muted accounts
			if (str_contains($address, '@') || Network::isValidHttpUrl($address) || Network::isValidAtUrl($address)) {
				$addresses[$address] = true;
			}
		}

		if (!$addresses) {
			$this->systemMessages->addNotice($this->t('No valid accounts found in the CSV file.'));
			return;
		}

		foreach (array_keys($addresses) as $address) {
			Worker::add(Worker::PRIORITY_LOW, 'Contact\ImportBlocklistEntry', $this->session->getLocalUserId(), $address, $action);
		}

		$this->logger->notice('Blocklist import queued', ['accounts' => count($addresses), 'action' => $action]);
		$this->systemMessages->addInfo($this->tt('%d account of the blocklist will be processed in the background.', '%d accounts of the blocklist will be processed in the background.', count($addresses)));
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
