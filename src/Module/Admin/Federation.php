<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Admin;

use Friendica\Content\ContactSelector;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\GServer;
use Friendica\Module\BaseAdmin;

class Federation extends BaseAdmin
{
	protected function content(array $request = []): string
	{
		parent::content();

		// get counts on active federation systems this node is knowing
		// We list the more common systems by name. The rest is counted as "other"
		$systems = [
			'friendica'    => ['name' => 'Friendica', 'color' => '#ffc018'], // orange from the logo
			'akkoma'       => ['name' => 'Akkoma', 'color' => '#9574cd'], // Color from the page
			'atprotocol'   => ['name' => 'AT Protocol', 'color' => '#3b82f5'], // Color from the logo
			'birdsitelive' => ['name' => 'BirdsiteLIVE', 'color' => '#1b6ec2'], // Color from the page
			'bookwyrm'     => ['name' => 'BookWyrm', 'color' => '#00d1b2'], // Color from the page
			'castopod'     => ['name' => 'Castopod', 'color' => '#00564a'], // Background color from the page
			'cherrypick'   => ['name' => 'Cherrypick', 'color' => 'pink'], // Color from one of the instabces
			'diaspora'     => ['name' => 'Diaspora', 'color' => '#a1a1a1'], // logo is black and white, makes a gray
			'calckey'      => ['name' => 'firefish (Calckey)', 'color' => '#1c4a5c'], // Color from the page
			'sharkey'      => ['name' => 'Sharkey', 'color' => 'lightpink'], // Font color from the homepage
			'foundkey'     => ['name' => 'Foundkey', 'color' => '#609926'], // Some random color from the repository
			'funkwhale'    => ['name' => 'Funkwhale', 'color' => '#4082B4'], // From the homepage
			'gancio'       => ['name' => 'Gancio', 'color' => '#7253ed'], // Fontcolor from the page
			'ghost'        => ['name' => 'Ghost', 'color' => '#d1ff10'], // A color from their website
			'glitchsoc'    => ['name' => 'Mastodon Glitch Edition', 'color' => '#82dcb9'], // Color from their site
			'gnusocial'    => ['name' => 'GNU Social/Statusnet', 'color' => '#a22430'], // dark red from the logo
			'gotosocial'   => ['name' => 'GoToSocial', 'color' => '#df8958'], // Some color from their mascot
			'hollo'        => ['name' => 'Hollo', 'color' => '#3d50f5'], // Accent color from the homepage
			'hometown'     => ['name' => 'Hometown', 'color' => '#1f70c1'], // Color from the Patreon page
			'honk'         => ['name' => 'Honk', 'color' => '#0d0d0d'], // Background color from the page
			'hubzilla'     => ['name' => 'Hubzilla/Red Matrix', 'color' => '#43488a'], // blue from the logo
			'iceshrimp'    => ['name' => 'iceshrimp', 'color' => 'mediumslateblue'], // Color that is used in their software
			'kbin'         => ['name' => 'kbin', 'color' => '#61366b'], // Color from their main instance
			'lemmy'        => ['name' => 'Lemmy', 'color' => '#00c853'], // Green from the page
			'littlefedi'   => ['name' => 'littleFedi', 'color' => '#0e7d72'], // Theme color of the homepage
			'mastodon'     => ['name' => 'Mastodon', 'color' => '#1a9df9'], // blue from the Mastodon logo
			'mbin'         => ['name' => 'mbin', 'color' => '#3c3c3c'], // Color from one of their instances
			'microblog'    => ['name' => 'Microblog', 'color' => '#fdb52b'], // Color from the page
			'misskey'      => ['name' => 'Misskey', 'color' => '#ccfefd'], // Font color of the homepage
			'mitra'        => ['name' => 'Mitra', 'color' => '#ff4d4d'], // Color from the homepage
			'mobilizon'    => ['name' => 'Mobilizon', 'color' => '#ffd599'], // Background color of parts of the homepage
			'nextcloud'    => ['name' => 'Nextcloud', 'color' => '#1cafff'], // Logo color
			'nodebb'       => ['name' => 'NodeBB', 'color' => '#1851be'], // Color from the logo
			'nomad'        => ['name' => 'Nomad projects (Mistpark, Osada, Roadhouse, Streams. Zap)', 'color' => '#348a4a'], // Green like the Mistpark green
			'owncast'      => ['name' => 'Owncast', 'color' => '#007bff'], // Font color of the homepage
			'peertube'     => ['name' => 'Peertube', 'color' => '#ffad5c'], // One of the logo colors
			'pixelfed'     => ['name' => 'Pixelfed', 'color' => '#11da47'], // One of the logo colors
			'piefed'       => ['name' => 'PieFed', 'color' => '#007bbf'], // Theme color of their main instance
			'pleroma'      => ['name' => 'Pleroma', 'color' => '#E46F0F'], // Orange from the text that is used on Pleroma instances
			'plume'        => ['name' => 'Plume', 'color' => '#7765e3'], // From the homepage
			'postmarks'    => ['name' => 'Postmarks', 'color' => 'darkblue'], // Header color from the homepage
			'relay'        => ['name' => 'ActivityPub Relay', 'color' => '#888888'], // Grey like the second color of the ActivityPub logo
			'socialhome'   => ['name' => 'SocialHome', 'color' => '#52056b'], // lilac from the Django Image used at the Socialhome homepage
			'snac'         => ['name' => 'Snac', 'color' => '#2966a8'], // Color from one of their themes
			'takahe'       => ['name' => 'Takahē', 'color' => '#26323c'], // Background color of the homepage
			'wildebeest'   => ['name' => 'Wildebeest', 'color' => '#0055dc'], // Color of the mascot
			'wordpress'    => ['name' => 'WordPress', 'color' => '#016087'], // Background color of the homepage
			'write.as'     => ['name' => 'Write.as', 'color' => '#00ace3'], // Border color of the homepage
			'writefreely'  => ['name' => 'WriteFreely', 'color' => '#292929'], // Font color of the homepage
			'other'        => ['name' => DI::l10n()->t('Other'), 'color' => '#F1007E'], // ActivityPub main color
		];

		$platforms = array_keys($systems);

		$counts = [];
		foreach ($platforms as $platform) {
			$counts[$platform] = [];
		}

		$total    = 0;
		$users    = 0;
		$month    = 0;
		$halfyear = 0;
		$posts    = 0;

		$gservers = [];
		$versions = DBA::p(
			"SELECT COUNT(*) AS `total`, SUM(`registered-users`) AS `users`,
			SUM(IFNULL(`local-posts`, 0) + IFNULL(`local-comments`, 0)) AS `posts`,
			SUM(IFNULL(`active-month-users`, `active-week-users`)) AS `month`,
			SUM(IFNULL(`active-halfyear-users`, `active-week-users`)) AS `halfyear`, `platform`,
			MIN(`network`) AS `network`, `version`
			FROM `gserver` WHERE NOT `failed` AND `platform` != ? AND `detection-method` != ? AND NOT `network` IN (?, ?)
			GROUP BY `platform`, `version` ORDER BY `platform`, `version`",
			'',
			GServer::DETECT_MANUAL,
			Protocol::PHANTOM,
			Protocol::FEED,
		);
		while ($version = DBA::fetch($versions)) {
			$key = strtolower((string) $version['platform']);
			$gservers[$key] ??= ['total' => 0, 'users' => 0, 'posts' => 0, 'month' => 0, 'halfyear' => 0, 'platform' => $version['platform'], 'network' => $version['network'], 'versions' => []];

			foreach (['total', 'users', 'posts', 'month', 'halfyear'] as $field) {
				$gservers[$key][$field] += $version[$field];
			}
			$gservers[$key]['network']    = min($gservers[$key]['network'], $version['network']);
			$gservers[$key]['versions'][] = ['total' => $version['total'], 'version' => $version['version']];
		}
		DBA::close($versions);

		foreach ($gservers as $gserver) {
			$total += $gserver['total'];
			$users += $gserver['users'];
			$month += $gserver['month'];
			$halfyear += $gserver['halfyear'];
			$posts += $gserver['posts'];

			$versionCounts = [];
			foreach ($gserver['versions'] as $version) {
				$version['version'] = str_replace(["\n", "\r", "\t"], " ", $version['version']);

				if (in_array($gserver['platform'], ['Red Matrix', 'redmatrix', 'red'])) {
					$version['version'] = 'Red ' . $version['version'];
				} elseif (in_array($gserver['platform'], ['osada', 'mistpark', 'roadhouse', 'streams', 'zap'])) {
					$version['version'] = $gserver['platform'] . ' ' . $version['version'];
				} elseif (in_array($gserver['platform'], ['activityrelay', 'pub-relay', 'selective-relay', 'aoderelay'])) {
					$version['version'] = $gserver['platform'] . '-' . $version['version'];
				} elseif (in_array($gserver['platform'], ['calckey', 'firefish'])) {
					$version['version'] = $gserver['platform'] . '-' . $version['version'];
				}

				$versionCounts[] = $version;
			}
			unset($gserver['versions']);

			$platform = $gserver['platform'] = strtolower((string) $gserver['platform']);

			if ($platform == 'friendika') {
				$platform = 'friendica';
			} elseif (in_array($platform, ['calckey', 'firefish'])) {
				$platform = 'calckey';
			} elseif (in_array($platform, ['red matrix', 'redmatrix', 'red'])) {
				$platform = 'hubzilla';
			} elseif (in_array($platform, ['osada', 'mistpark', 'roadhouse', 'streams', 'zap'])) {
				$platform = 'nomad';
			} elseif (stristr($platform, 'pleroma')) {
				$platform = 'pleroma';
			} elseif (stristr($platform, 'glitchsoc')) {
				$platform = 'glitchsoc';
			} elseif (stristr($platform, 'iceshrimp.net')) {
				$platform = 'iceshrimp';
			} elseif (stristr($platform, 'statusnet')) {
				$platform = 'gnusocial';
			} elseif (stristr($platform, 'nextcloud')) {
				$platform = 'nextcloud';
			} elseif (stristr($platform, 'wordpress')) {
				$platform = 'wordpress';
			} elseif (in_array($platform, ['activityrelay', 'pub-relay', 'selective-relay', 'aoderelay'])) {
				$platform = 'relay';
			} elseif (!in_array($platform, $platforms)) {
				$platform = 'other';
			}

			if ($platform != $gserver['platform']) {
				if ($platform == 'other') {
					$versionCounts   = $counts[$platform][1] ?? [];
					$versionCounts[] = ['version' => $gserver['platform'] ?: DI::l10n()->t('unknown'), 'total' => $gserver['total']];
				} else {
					$versionCounts = array_merge($versionCounts, $counts[$platform][1] ?? []);
				}

				$gserver['platform'] = $platform;
				$gserver['total'] += $counts[$platform][0]['total']       ?? 0;
				$gserver['users'] += $counts[$platform][0]['users']       ?? 0;
				$gserver['month'] += $counts[$platform][0]['month']       ?? 0;
				$gserver['halfyear'] += $counts[$platform][0]['halfyear'] ?? 0;
				$gserver['posts'] += $counts[$platform][0]['posts']       ?? 0;
			}

			if ($platform == 'friendica') {
				$versionCounts = self::reformaFriendicaVersions($versionCounts);
			} elseif (in_array($platform, ['pleroma', 'akkoma'])) {
				$versionCounts = self::reformaPleromaVersions($versionCounts);
			} elseif ($platform == 'diaspora') {
				$versionCounts = self::reformaDiasporaVersions($versionCounts);
			} elseif ($platform == 'relay') {
				$versionCounts = self::reformatRelayVersions($versionCounts);
			} elseif (in_array($platform, ['funkwhale', 'mastodon', 'mobilizon', 'misskey', 'gotosocial'])) {
				$versionCounts = self::removeVersionSuffixes($versionCounts);
			}

			if (!in_array($platform, ['other', 'relay', 'mistpark'])) {
				$versionCounts = self::sortVersion($versionCounts);
			} else {
				ksort($versionCounts);
			}

			$gserver['platform']    = $systems[$platform]['name'];
			$gserver['svg']         = ContactSelector::networkToSVG($gserver['network'], null, $platform, DI::userSession()->getLocalUserId());
			$gserver['totallbl']    = DI::l10n()->tt('%2$s total system', '%2$s total systems', $gserver['total'], number_format($gserver['total']));
			$gserver['monthlbl']    = DI::l10n()->tt('%2$s active user last month', '%2$s active users last month', $gserver['month'], number_format($gserver['month']));
			$gserver['halfyearlbl'] = DI::l10n()->tt('%2$s active user last six months', '%2$s active users last six months', $gserver['halfyear'], number_format($gserver['halfyear']));
			$gserver['userslbl']    = DI::l10n()->tt('%2$s registered user', '%2$s registered users', $gserver['users'], number_format($gserver['users']));
			$gserver['postslbl']    = DI::l10n()->tt('%2$s locally created post or comment', '%2$s locally created posts and comments', $gserver['posts'], number_format($gserver['posts']));

			if (($gserver['users'] > 0) && ($gserver['posts'] > 0)) {
				$gserver['postsuserlbl'] = DI::l10n()->tt('%2$s post per user', '%2$s posts per user', $gserver['posts'] / $gserver['users'], number_format($gserver['posts'] / $gserver['users'], 1));
			} else {
				$gserver['postsuserlbl'] = '';
			}
			if (($gserver['users'] > 0) && ($gserver['total'] > 0)) {
				$gserver['userssystemlbl'] = DI::l10n()->tt('%2$s user per system', '%2$s users per system', $gserver['users'] / $gserver['total'], number_format($gserver['users'] / $gserver['total'], 1));
			} else {
				$gserver['userssystemlbl'] = '';
			}

			$counts[$platform] = [$gserver, $versionCounts, str_replace([' ', '%', '.'], '', $platform), $systems[$platform]['color']];
		}

		// some helpful text
		$intro = DI::l10n()->t('This page offers you some numbers to the known part of the federated social network your Friendica node is part of. These numbers are not complete but only reflect the part of the network your node is aware of.');

		DI::page()->registerFooterScript('view/asset/chart.js/dist/Chart.min.js');

		$htpl = Renderer::getMarkupTemplate('admin/federation_head.tpl');
		DI::page()['htmlhead'] .= Renderer::replaceMacros($htpl, [
			'$counts' => $counts,
		]);

		// load the template, replace the macros and return the page content
		$t = Renderer::getMarkupTemplate('admin/federation.tpl');
		return Renderer::replaceMacros($t, [
			'$title'      => DI::l10n()->t('Administration'),
			'$page'       => DI::l10n()->t('Federation Statistics'),
			'$intro'      => $intro,
			'$counts'     => $counts,
			'$legendtext' => DI::l10n()->tt('Currently this node is aware of %2$s node (%3$s active users last month, %4$s active users last six months, %5$s registered users in total) from the following platforms:', 'Currently this node is aware of %2$s nodes (%3$s active users last month, %4$s active users last six months, %5$s registered users in total) from the following platforms:', $total, number_format($total), number_format($month), number_format($halfyear), number_format($users)),
		]);
	}

	/**
	 * early friendica versions have the format x.x.xxxx where xxxx is the
	 * DB version stamp; those should be operated out and versions be combined
	 *
	 * @param array $versionCounts list of version numbers
	 * @return array with cleaned version numbers
	 */
	private static function reformaFriendicaVersions(array $versionCounts): array
	{
		$newV  = [];
		$newVv = [];
		foreach ($versionCounts as $vv) {
			$newVC     = $vv['total'];
			$newVV     = $vv['version'];
			$lastDot   = strrpos((string) $newVV, '.');
			$firstDash = strpos((string) $newVV, '-');
			$len       = strlen((string) $newVV) - 1;
			if (($lastDot == $len - 4) && (!strrpos((string) $newVV, '-rc') == $len - 3) && (!$firstDash == $len - 1)) {
				$newVV = substr((string) $newVV, 0, $lastDot);
			}
			if (isset($newV[$newVV])) {
				$newV[$newVV] += $newVC;
			} else {
				$newV[$newVV] = $newVC;
			}
		}
		foreach ($newV as $key => $value) {
			array_push($newVv, ['total' => $value, 'version' => $key]);
		}
		$versionCounts = $newVv;

		return $versionCounts;
	}

	/**
	 * in the DB the Diaspora versions have the format x.x.x.x-xx the last
	 * part (-xx) should be removed to clean up the versions from the "head
	 * commit" information and combined into a single entry for x.x.x.x
	 *
	 * @param array $versionCounts list of version numbers
	 * @return array with cleaned version numbers
	 */
	private static function reformaDiasporaVersions(array $versionCounts): array
	{
		$newV  = [];
		$newVv = [];
		foreach ($versionCounts as $vv) {
			$newVC   = $vv['total'];
			$newVV   = $vv['version'];
			$posDash = strpos((string) $newVV, '-');
			if ($posDash) {
				$newVV = substr((string) $newVV, 0, $posDash);
			}
			if (isset($newV[$newVV])) {
				$newV[$newVV] += $newVC;
			} else {
				$newV[$newVV] = $newVC;
			}
		}
		foreach ($newV as $key => $value) {
			array_push($newVv, ['total' => $value, 'version' => $key]);
		}
		$versionCounts = $newVv;

		return $versionCounts;
	}

	/**
	 * Clean up Pleroma version numbers
	 *
	 * @param array $versionCounts list of version numbers
	 * @return array with cleaned version numbers
	 */
	private static function reformaPleromaVersions(array $versionCounts): array
	{
		$compacted = [];
		foreach ($versionCounts as $key => $value) {
			$version = $versionCounts[$key]['version'];
			$parts   = explode(' ', trim((string) $version));
			do {
				$part = array_pop($parts);
			} while (!empty($parts) && ((strlen($part) >= 40) || (strlen($part) <= 3)));
			// only take the x.x.x part of the version, not the "release" after the dash
			if (!empty($part) && strpos($part, '-')) {
				$part = explode('-', $part)[0];
			}
			if (!empty($part)) {
				if (empty($compacted[$part])) {
					$compacted[$part] = $versionCounts[$key]['total'];
				} else {
					$compacted[$part] += $versionCounts[$key]['total'];
				}
			}
		}

		$versionCounts = [];
		foreach ($compacted as $version => $pl_total) {
			$versionCounts[] = ['version' => $version, 'total' => $pl_total];
		}

		return $versionCounts;
	}

	/**
	 * Clean up version numbers
	 *
	 * @param array $versionCounts list of version numbers
	 * @return array with cleaned version numbers
	 */
	private static function removeVersionSuffixes(array $versionCounts): array
	{
		$compacted = [];
		foreach ($versionCounts as $key => $value) {
			$version = $versionCounts[$key]['version'];

			foreach ([' ', '+', '-', '#', '_', '~'] as $delimiter) {
				$parts   = explode($delimiter, trim((string) $version));
				$version = array_shift($parts);
			}

			if (empty($compacted[$version])) {
				$compacted[$version] = $versionCounts[$key]['total'];
			} else {
				$compacted[$version] += $versionCounts[$key]['total'];
			}
		}

		$versionCounts = [];
		foreach ($compacted as $version => $pl_total) {
			$versionCounts[] = ['version' => $version, 'total' => $pl_total];
		}

		return $versionCounts;
	}

	/**
	 * Clean up relay version numbers
	 *
	 * @param array $versionCounts list of version numbers
	 * @return array with cleaned version numbers
	 */
	private static function reformatRelayVersions(array $versionCounts): array
	{
		$compacted = [];
		foreach ($versionCounts as $key => $value) {
			$version = $versionCounts[$key]['version'];

			$parts   = explode(' ', trim((string) $version));
			$version = array_shift($parts);

			if (empty($compacted[$version])) {
				$compacted[$version] = $versionCounts[$key]['total'];
			} else {
				$compacted[$version] += $versionCounts[$key]['total'];
			}
		}

		$versionCounts = [];
		foreach ($compacted as $version => $pl_total) {
			$versionCounts[] = ['version' => $version, 'total' => $pl_total];
		}

		return $versionCounts;
	}

	/**
	 * Reformat, sort and compact version numbers
	 *
	 * @param array $versionCounts list of version numbers
	 * @return array with reformatted version numbers
	 */
	private static function sortVersion(array $versionCounts): array
	{
		//
		// clean up version numbers
		//
		// some platforms do not provide version information, add a unknown there
		// to the version string for the displayed list.
		foreach ($versionCounts as $key => $value) {
			if ($versionCounts[$key]['version'] == '') {
				$versionCounts[$key] = ['total' => $versionCounts[$key]['total'], 'version' => DI::l10n()->t('unknown')];
			}
		}

		// Assure that the versions are sorted correctly
		$v2       = [];
		$versions = [];
		foreach ($versionCounts as $vv) {
			$version      = trim(strip_tags((string) $vv["version"]));
			$v2[$version] = $vv;
			$versions[]   = $version;
		}

		usort($versions, version_compare(...));

		$versionCounts = [];
		foreach ($versions as $version) {
			$versionCounts[] = $v2[$version];
		}

		return $versionCounts;
	}
}
