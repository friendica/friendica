<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Federation;

/**
 * A server software, identified by the key that is used in the URL of its statistics page
 */
final readonly class Platform
{
	/** Collects the platforms that are too rare to be listed on their own */
	public const OTHER = 'other';

	private const NAMES = [
		'activitypub-dot-bot'     => 'activitypub.bot',
		'akkoma'                  => 'Akkoma',
		'atprotocol'              => 'AT Protocol',
		'birdsitelive'            => 'BirdsiteLIVE',
		'bluesky'                 => 'Bluesky',
		'bonfire'                 => 'Bonfire',
		'bookwyrm'                => 'BookWyrm',
		'calckey'                 => 'Calckey/Firefish',
		'castopod'                => 'Castopod',
		'cherrypick'              => 'CherryPick',
		'diaspora'                => 'Diaspora',
		'forgejo'                 => 'Forgejo',
		'friendica'               => 'Friendica',
		'funkwhale'               => 'Funkwhale',
		'gancio'                  => 'Gancio',
		'ghost'                   => 'Ghost',
		'glitchsoc'               => 'Mastodon Glitch Edition',
		'gnusocial'               => 'GNU Social/Statusnet',
		'gotosocial'              => 'GoToSocial',
		'hollo'                   => 'Hollo',
		'hometown'                => 'Hometown',
		'honk'                    => 'Honk',
		'hubzilla'                => 'Hubzilla/Red Matrix',
		'iceshrimp'               => 'Iceshrimp',
		'kbin'                    => 'kbin',
		'lemmy'                   => 'Lemmy',
		'littlefedi'              => 'littleFedi',
		'mastodon'                => 'Mastodon',
		'mbin'                    => 'mbin',
		'microblog'               => 'Microblog',
		'misskey'                 => 'Misskey',
		'mitra'                   => 'Mitra',
		'mobilizon'               => 'Mobilizon',
		'nextcloud'               => 'Nextcloud',
		'nodebb'                  => 'NodeBB',
		'nomad'                   => 'Nomad projects (Mistpark, Osada, Roadhouse, Streams, Zap)',
		'owncast'                 => 'Owncast',
		'peertube'                => 'PeerTube',
		'piefed'                  => 'PieFed',
		'pixelfed'                => 'Pixelfed',
		'pleroma'                 => 'Pleroma',
		'plume'                   => 'Plume',
		'postmarks'               => 'Postmarks',
		'relay'                   => 'ActivityPub Relay',
		'sharkey'                 => 'Sharkey',
		'snac'                    => 'snac',
		'socialhome'              => 'SocialHome',
		'sutty-distributed-press' => 'Sutty Distributed Press',
		'takahe'                  => 'Takahē',
		'threads'                 => 'Threads',
		'wafrn'                   => 'Wafrn',
		'wordpress'               => 'WordPress',
		'writefreely'             => 'WriteFreely',
	];

	private const ALIASES = [
		'activityrelay'   => 'relay',
		'aoderelay'       => 'relay',
		'firefish'        => 'calckey',
		'friendika'       => 'friendica',
		'gnu social'      => 'gnusocial',
		'mistpark'        => 'nomad',
		'osada'           => 'nomad',
		'pub-relay'       => 'relay',
		'red'             => 'hubzilla',
		'red matrix'      => 'hubzilla',
		'redmatrix'       => 'hubzilla',
		'roadhouse'       => 'nomad',
		'selective-relay' => 'relay',
		'streams'         => 'nomad',
		'takahē'          => 'takahe',
		'zap'             => 'nomad',
	];

	/** Parts of a name that are enough to recognise the platform */
	private const PARTS = [
		'pleroma'       => 'pleroma',
		'glitchsoc'     => 'glitchsoc',
		'iceshrimp.net' => 'iceshrimp',
		'statusnet'     => 'gnusocial',
		'nextcloud'     => 'nextcloud',
		'wordpress'     => 'wordpress',
	];

	public function __construct(public string $key) {}

	/**
	 * @param string $name Platform name like it is stored in the gserver table
	 */
	public static function fromServerName(string $name): self
	{
		$name = mb_strtolower(trim($name));

		if (isset(self::ALIASES[$name])) {
			return new self(self::ALIASES[$name]);
		}

		foreach (self::PARTS as $part => $key) {
			if (str_contains($name, $part)) {
				return new self($key);
			}
		}

		return new self($name);
	}

	public function getName(): string
	{
		return self::NAMES[$this->key] ?? $this->key;
	}

	/**
	 * The version without build information, several projects under one key are told apart by their name
	 */
	public function formatVersion(string $serverName, string $version): string
	{
		if ($this->key === 'friendica') {
			// Early versions had the database version as last part
			$release = (string) preg_replace('/\.\d{4}$/', '', trim($version));
		} else {
			$release = $this->extractNumber($version);
		}

		return $this->addProject($serverName, $release);
	}

	/**
	 * The first two parts of the version number, like "4.5" for "4.5.2"
	 */
	public function formatVersionSeries(string $serverName, string $version): string
	{
		$parts = explode('.', $this->extractNumber($version));

		return $this->addProject($serverName, implode('.', array_slice($parts, 0, 2)));
	}

	private function extractNumber(string $version): string
	{
		// Pleroma and its forks report "2.7.2 (compatible; Pleroma 2.5.1)"
		$compatible = stripos($version, 'compatible;');
		if ($compatible !== false) {
			$version = substr($version, $compatible);
		}

		return preg_match('/\d+(?:\.\d+)*/', $version, $matches) ? $matches[0] : '';
	}

	private function addProject(string $serverName, string $version): string
	{
		$serverName = mb_strtolower(trim($serverName));
		if ($serverName === $this->key || !in_array($this->key, ['calckey', 'hubzilla', 'nomad', 'relay'], true)) {
			return $version;
		}

		return trim($serverName . ' ' . $version);
	}
}
