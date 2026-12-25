<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Console;

use Friendica\Domain\Contact\Avatar;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Contact;
use Friendica\Base\Config\Capability\IManageConfigValues;

/**
 * tool to clear the avatar file cache.
 */
class ClearAvatarCache extends \Asika\SimpleConsole\Console
{
	protected $helpOptions = ['h', 'help', '?'];

	protected function getHelp()
	{
		$help = <<<HELP
console clearavatarcache - Clear the file based avatar cache
Synopsis
	bin/console clearavatarcache [--legacy]

Description
	bin/console clearavatarcache
		Clear the file based avatar cache

	bin/console clearavatarcache --legacy
		Only clear the cache files in the old folder structure. The avatar cache can stay enabled.
		The files of failed contacts are moved to the current folder structure, since they can't be fetched again.

Options
	--legacy     Only clear the cache files in the old folder structure
	-h|--help|-? Show help information
HELP;
		return $help;
	}

	public function __construct(
		private readonly \Friendica\Base\Database\Database $dba,
		private readonly L10n $l10n,
		private readonly IManageConfigValues $config,
		?array $argv = null,
	) {
		parent::__construct($argv);
	}

	protected function doExecute(): int
	{
		if ($this->getOption('legacy')) {
			return $this->clearLegacy();
		}

		if ($this->config->get('system', 'avatar_cache')) {
			$this->err($this->l10n->t('The avatar cache needs to be disabled in local.config.php to use this command.'));
			return 2;
		}

		// Contacts (but not self contacts) with cached avatars.
		$condition = ["NOT `self` AND (`photo` != ? OR `thumb` != ? OR `micro` != ?)", '', '', ''];
		$total     = $this->dba->count('contact', $condition);
		$count     = 0;
		$contacts  = $this->dba->select('contact', ['id', 'uri-id', 'url', 'uid', 'photo', 'thumb', 'micro'], $condition);
		while ($contact = $this->dba->fetch($contacts)) {
			if (Avatar::deleteCache($contact) || $this->isAvatarCache($contact)) {
				Contact::update(['photo' => '', 'thumb' => '', 'micro' => ''], ['id' => $contact['id']]);
			}
			$this->out(++$count . '/' . $total . "\t" . $contact['id'] . "\t" . $contact['url'] . "\t" . $contact['photo']);
		}
		$this->dba->close($contacts);
		return 0;
	}

	/**
	 * Clear the cache files in the old folder structure and remove the old folders
	 */
	private function clearLegacy(): int
	{
		$baseurl = Avatar::baseUrl() . '%';
		$count   = 0;
		$moved   = 0;
		$kept    = [];
		$last_id = 0;
		do {
			$condition = ["`id` > ? AND NOT `self` AND (`photo` LIKE ? OR `thumb` LIKE ? OR `micro` LIKE ?)", $last_id, $baseurl, $baseurl, $baseurl];
			$contacts  = $this->dba->selectToArray('contact', ['id', 'url', 'nurl', 'failed', 'photo', 'thumb', 'micro'], $condition, ['order' => ['id'], 'limit' => 1000]);
			foreach ($contacts as $contact) {
				$last_id = $contact['id'];
				if (!Avatar::isLegacyCacheFile($contact['photo']) && !Avatar::isLegacyCacheFile($contact['thumb']) && !Avatar::isLegacyCacheFile($contact['micro'])) {
					continue;
				}

				// The files had been moved with another contact that shares the links, the data in this batch is outdated
				if (isset($kept[$contact['photo']])) {
					continue;
				}

				// Failed contacts never get a successful update, so their files are never moved out of the old folders
				if ($contact['failed'] && Avatar::keepFailedCache($contact)) {
					$kept[$contact['photo']] = true;
					++$moved;
					continue;
				}

				Avatar::deleteCache($contact);
				Contact::update(['photo' => '', 'thumb' => '', 'micro' => ''], ['id' => $contact['id'], 'photo' => $contact['photo']]);
				$this->out(++$count . "\t" . $contact['id'] . "\t" . $contact['url'] . "\t" . $contact['photo']);
			}
		} while (count($contacts) == 1000);

		$folders = Avatar::deleteLegacyFolders();
		$this->out($this->l10n->t('%d contacts cleared, %d failed contacts moved, %d old folders removed.', $count, $moved, $folders));
		return 0;
	}

	private function isAvatarCache(array $contact): bool
	{
		if (!empty($contact['photo']) && str_starts_with((string) $contact['photo'], Avatar::baseUrl())) {
			return true;
		}
		if (!empty($contact['thumb']) && str_starts_with((string) $contact['thumb'], Avatar::baseUrl())) {
			return true;
		}
		if (!empty($contact['micro']) && str_starts_with((string) $contact['micro'], Avatar::baseUrl())) {
			return true;
		}
		return false;
	}
}
