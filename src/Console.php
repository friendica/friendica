<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica;

use Friendica;
use Friendica\Delivery\Console\Addon;
use Friendica\Delivery\Console\ArchiveContact;
use Friendica\Delivery\Console\AutomaticInstallation;
use Friendica\Delivery\Console\Cache;
use Friendica\Delivery\Console\ClearAvatarCache;
use Friendica\Delivery\Console\Config;
use Friendica\Delivery\Console\Contact;
use Friendica\Delivery\Console\CreateDoxygen;
use Friendica\Delivery\Console\Daemon;
use Friendica\Delivery\Console\DatabaseStructure;
use Friendica\Delivery\Console\DocBloxErrorChecker;
use Friendica\Delivery\Console\EJabberdAuthDaemon;
use Friendica\Delivery\Console\Extract;
use Friendica\Delivery\Console\FediBuzzRelay;
use Friendica\Delivery\Console\FixAPDeliveryWorkerTaskParameters;
use Friendica\Delivery\Console\GlobalCommunityBlock;
use Friendica\Delivery\Console\GlobalCommunitySilence;
use Friendica\Delivery\Console\JetstreamDaemon;
use Friendica\Delivery\Console\Lock;
use Friendica\Delivery\Console\Maintenance;
use Friendica\Delivery\Console\MergeContacts;
use Friendica\Delivery\Console\MoveToAvatarCache;
use Friendica\Delivery\Console\PhpToPo;
use Friendica\Delivery\Console\PostUpdate;
use Friendica\Delivery\Console\PoToPhp;
use Friendica\Delivery\Console\Relay;
use Friendica\Delivery\Console\Relocate;
use Friendica\Delivery\Console\ServerBlock;
use Friendica\Delivery\Console\Storage;
use Friendica\Delivery\Console\Test;
use Friendica\Delivery\Console\Typo;
use Friendica\Delivery\Console\User;
use Friendica\Delivery\Console\Worker;

/**
 * Description of Console
 */
class Console extends \Asika\SimpleConsole\Console
{
	/** @var string The default executable for a console call */
	private const CONSOLE_EXECUTABLE = 'bin/console.php';

	/**
	 * @return string The default executable for a console call
	 */
	public static function getDefaultExecutable(): string
	{
		return self::CONSOLE_EXECUTABLE;
	}

	// Disables the default help handling
	protected $helpOptions             = [];
	protected array $customHelpOptions = ['h', 'help', '?'];

	protected function getHelp()
	{
		$help = <<<HELP
Usage: bin/console [--version] [-h|--help|-?] <command> [<args>] [-v]

Commands:
	daemon                 Interact with the Friendica daemon
	help                   Show help about a command, e.g (bin/console help config)
	jetstream              Interact with the Jetstream daemon
	worker                 Start worker process
	fedibuzzrelay          Interact with the FediBuzz relay daemon
	auth_ejabberd          Daemon that communicates with the ejabberd server

	node management
		archivecontact         Archive a contact when you know that it isn't existing anymore
		cache                  Manage node cache
		contact                Contact management
		globalcommunityblock   Block remote profile from interacting with this node
		globalcommunitysilence Silence a profile from the global community page
		lock                   Edit site locks
		mergecontacts          Merge duplicated contact entries
		serverblock            Manage blocked servers
		relay                  Manage ActivityPub relay servers
		user                   User management

	node configuration
		addon                  Addon management
		autoinstall            Starts automatic installation of friendica based on values from htconfig.php
		clearavatarcache       Clear the file based avatar cache
		config                 Edit site config
		dbstructure            Do database updates
		maintenance            Set maintenance mode for this node
		movetoavatarcache      Move cached avatars to the file based avatar cache
		postupdate             Execute pending post update scripts (can last days)
		relocate               Update node base URL
		storage                Manage storage backend

	developer
		createdoxygen          Generate Doxygen headers
		docbloxerrorchecker    Check the file tree for DocBlox errors
		extract                Generate translation string file for the Friendica project (deprecated)
		php2po                 Generate a messages.po file from a strings.php file
		po2php                 Generate a strings.php file from a messages.po file
		typo                   Checks for parse errors in Friendica files

Options:
	-h|--help|-? Show help information
	-v           Show more debug information.
HELP;
		return $help;
	}

	protected array $subConsoles = [
		'addon'                             => Addon::class,
		'archivecontact'                    => ArchiveContact::class,
		'autoinstall'                       => AutomaticInstallation::class,
		'auth_ejabberd'                     => EJabberdAuthDaemon::class,
		'cache'                             => Cache::class,
		'clearavatarcache'                  => ClearAvatarCache::class,
		'config'                            => Config::class,
		'contact'                           => Contact::class,
		'createdoxygen'                     => CreateDoxygen::class,
		'daemon'                            => Daemon::class,
		'jetstream'                         => JetstreamDaemon::class,
		'worker'                            => Worker::class,
		'docbloxerrorchecker'               => DocBloxErrorChecker::class,
		'dbstructure'                       => DatabaseStructure::class,
		'extract'                           => Extract::class,
		'fedibuzzrelay'                     => FediBuzzRelay::class,
		'fixapdeliveryworkertaskparameters' => FixAPDeliveryWorkerTaskParameters::class,
		'globalcommunityblock'              => GlobalCommunityBlock::class,
		'globalcommunitysilence'            => GlobalCommunitySilence::class,
		'lock'                              => Lock::class,
		'maintenance'                       => Maintenance::class,
		'mergecontacts'                     => MergeContacts::class,
		'movetoavatarcache'                 => MoveToAvatarCache::class,
		'php2po'                            => PhpToPo::class,
		'postupdate'                        => PostUpdate::class,
		'po2php'                            => PoToPhp::class,
		'relay'                             => Relay::class,
		'relocate'                          => Relocate::class,
		'serverblock'                       => ServerBlock::class,
		'storage'                           => Storage::class,
		'test'                              => Test::class,
		'typo'                              => Typo::class,
		'user'                              => User::class,
	];

	/**
	 * CliInput Friendica constructor.
	 *
	 * @param Container $container The Friendica container
	 */
	public function __construct(protected Container $container, ?array $argv = null)
	{
		parent::__construct($argv);
	}

	public static function create(Container $container, ?array $argv = null): Console
	{
		return new self($container, $argv);
	}

	protected function doExecute(): int
	{
		if ($this->getOption('v')) {
			$this->out('Executable: ' . $this->executable);
			$this->out('Arguments: ' . var_export($this->args, true));
			$this->out('Options: ' . var_export($this->options, true));
		}

		$subHelp = false;
		$command = null;

		if ($this->getOption('version')) {
			$this->out('Friendica Console version ' . App::version());

			return 0;
		} elseif ((count($this->options) === 0 || $this->getOption($this->customHelpOptions) === true || $this->getOption($this->customHelpOptions) === 1) && count($this->args) === 0
		) {
		} elseif (count($this->args) >= 2 && $this->getArgument(0) == 'help') {
			$command = $this->getArgument(1);
			$subHelp = true;
			array_shift($this->args);
			array_shift($this->args);
		} elseif (count($this->args) >= 1) {
			$command = $this->getArgument(0);
			array_shift($this->args);
		}

		if (is_null($command)) {
			$this->out($this->getHelp());
			return 0;
		}

		$console = $this->getSubConsole($command);

		if ($subHelp) {
			$console->setOption($this->customHelpOptions, true);
		}

		return $console->execute();
	}

	private function getSubConsole($command)
	{
		if ($this->getOption('v')) {
			$this->out('Command: ' . $command);
		}

		if (!isset($this->subConsoles[$command])) {
			throw new \Asika\SimpleConsole\CommandArgsException('Command ' . $command . ' doesn\'t exist');
		}

		$subargs = $this->args;
		array_unshift($subargs, $this->executable);

		$className = $this->subConsoles[$command];

		/** @var Console $subconsole */
		$subconsole = $this->container->create($className, [$subargs]);

		foreach ($this->options as $name => $value) {
			$subconsole->setOption($name, $value);
		}

		return $subconsole;
	}
}
