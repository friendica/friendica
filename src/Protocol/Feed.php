<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Protocol;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use Friendica\App;
use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Content\PageInfo;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\HTML;
use Friendica\Core\Protocol;
use Friendica\Core\Worker;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Conversation;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Tag;
use Friendica\Model\User;
use Friendica\Network\HTTPException;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Images;
use Friendica\Util\Network;
use Friendica\Util\ParseUrl;
use Friendica\Util\Proxy;
use Friendica\Util\Strings;
use Friendica\Util\XML;
use GuzzleHttp\Exception\TransferException;
use Friendica\Content\Post\Entity\PostMedia;

/**
 * This class contain functions to import feeds (RSS/RDF/Atom)
 */
class Feed
{
	/**
	 * Namespaces of the iTunes podcast extension, its presence marks a feed as a podcast.
	 * The second one is the spelling that is used by some older feeds.
	 */
	private const ITUNES = ['http://www.itunes.com/dtds/podcast-1.0.dtd', 'http://www.itunes.com/DTDs/Podcast-1.0.dtd'];

	/**
	 * Namespaces of the Podcasting 2.0 extension, the second one is the outdated one that is still used by some feeds
	 */
	private const PODCAST = ['https://podcastindex.org/namespace/1.0', 'https://github.com/Podcastindex-org/podcast-namespace/blob/main/docs/1.0.md'];

	/**
	 * Namespace of the YouTube extension, it is used in the video feeds of YouTube channels and playlists
	 */
	private const YOUTUBE = 'http://www.youtube.com/xml/schemas/2015';

	/**
	 * Fields of a stored post that are needed to update it with a newer version of the entry
	 */
	private const ORIGINAL_FIELDS = ['id', 'uri-id', 'uri', 'contact-id', 'author-id', 'network', 'created', 'edited', 'deleted', 'title', 'body'];

	/**
	 * Read a RSS/RDF/Atom feed and create an item entry for it
	 *
	 * @param string $xml      The feed data
	 * @param array  $importer The user record of the importer
	 * @param array  $contact  The contact record of the feed
	 *
	 * @return array Returns the header and the first item in dry run mode
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function import(string $xml, array $importer = [], array $contact = []): array
	{
		return self::importFeed($xml, $importer, $contact, false);
	}

	/**
	 * Import all entries of a feed, regardless of "max_feed_items"
	 *
	 * @param string $xml      The feed data
	 * @param array  $importer The user record of the importer
	 * @param array  $contact  The contact record of the feed
	 *
	 * @return array{header: array, items: array, media-type: int}|array{} Data of the feed, "items" is only filled in a dry run. Empty when the feed can't be read
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function importAll(string $xml, array $importer, array $contact): array
	{
		return self::importFeed($xml, $importer, $contact, true);
	}

	private static function importFeed(string $xml, array $importer, array $contact, bool $allEntries): array
	{
		$dryRun = empty($importer) && empty($contact);

		if ($dryRun) {
			DI::logger()->info("Test Atom/RSS feed");
		} else {
			DI::logger()->info('Import Atom/RSS feed "' . $contact['name'] . '" (Contact ' . $contact['id'] . ') for user ' . $importer['uid']);
		}

		$xml = trim($xml);

		if (empty($xml)) {
			DI::logger()->info('XML is empty.');
			return [];
		}

		$basepath = '';

		if (!empty($contact['poll'])) {
			$basepath = (string) $contact['poll'];
		} elseif (!empty($contact['url'])) {
			$basepath = (string) $contact['url'];
		}

		$doc = new DOMDocument();
		@$doc->loadXML($xml);
		$xpath = new DOMXPath($doc);

		$xpath->registerNamespace('atom', ActivityNamespace::ATOM1);
		$xpath->registerNamespace('atom03', ActivityNamespace::ATOM03);
		$xpath->registerNamespace('dc', 'http://purl.org/dc/elements/1.1/');
		$xpath->registerNamespace('content', 'http://purl.org/rss/1.0/modules/content/');
		$xpath->registerNamespace('rdf', 'http://www.w3.org/1999/02/22-rdf-syntax-ns#');
		$xpath->registerNamespace('rss', 'http://purl.org/rss/1.0/');
		$xpath->registerNamespace('media', 'http://search.yahoo.com/mrss/');
		$xpath->registerNamespace('poco', ActivityNamespace::POCO);
		$xpath->registerNamespace('itunes', self::getNamespace($doc, self::ITUNES) ?? self::ITUNES[0]);
		$xpath->registerNamespace('podcast', self::getNamespace($doc, self::PODCAST) ?? self::PODCAST[0]);
		$xpath->registerNamespace('yt', self::YOUTUBE);

		$author   = [];
		$podcast  = [];
		$atomns   = 'atom';
		$entries  = null;
		$protocol = Conversation::PARCEL_UNKNOWN;

		// Is it RDF?
		if ($xpath->query('/rdf:RDF/rss:channel')->length > 0) {
			$protocol              = Conversation::PARCEL_RDF;
			$author['author-link'] = XML::getFirstNodeValue($xpath, '/rdf:RDF/rss:channel/rss:link/text()');
			$author['author-name'] = XML::getFirstNodeValue($xpath, '/rdf:RDF/rss:channel/rss:title/text()');

			if (empty($author['author-name'])) {
				$author['author-name'] = XML::getFirstNodeValue($xpath, '/rdf:RDF/rss:channel/rss:description/text()');
			}

			$author['author-about'] = HTML::toBBCode(XML::getFirstNodeValue($xpath, '/rdf:RDF/rss:channel/rss:description/text()'), $basepath);

			$entries = $xpath->query('/rdf:RDF/rss:item');
		}

		if ($xpath->query('/opml')->length > 0) {
			$protocol              = Conversation::PARCEL_OPML;
			$author['author-name'] = XML::getFirstNodeValue($xpath, '/opml/head/title/text()');
			$entries               = $xpath->query('/opml/body/outline');
		}

		// Is it Atom?
		if ($xpath->query('/atom:feed')->length > 0) {
			$protocol = Conversation::PARCEL_ATOM;
		} elseif ($xpath->query('/atom03:feed')->length > 0) {
			$protocol = Conversation::PARCEL_ATOM03;
			$atomns   = 'atom03';
		}

		if (in_array($protocol, [Conversation::PARCEL_ATOM, Conversation::PARCEL_ATOM03])) {
			$alternate = XML::getFirstAttributes($xpath, $atomns . ":link[@rel='alternate']");
			if (is_object($alternate)) {
				foreach ($alternate as $attribute) {
					if ($attribute->name == 'href') {
						$author['author-link'] = $attribute->textContent;
					}
				}
			}

			if (empty($author['author-link'])) {
				$self = XML::getFirstAttributes($xpath, $atomns . ":link[@rel='self']");
				if (is_object($self)) {
					foreach ($self as $attribute) {
						if ($attribute->name == 'href') {
							$author['author-link'] = $attribute->textContent;
						}
					}
				}
			}

			if (empty($author['author-link'])) {
				$author['author-link'] = XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':id/text()');
			}
			$author['author-avatar'] = XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':logo/text()');

			$author['author-name'] = XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':title/text()');

			if (empty($author['author-name'])) {
				$author['author-name'] = XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':subtitle/text()');
			}

			if (empty($author['author-name'])) {
				$author['author-name'] = XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':author/' . $atomns . ':name/text()');
			}

			$value = XML::getFirstNodeValue($xpath, '' . $atomns . ':author/poco:displayName/text()');
			if ($value != '') {
				$author['author-name'] = $value;
			}

			$author['author-about'] = HTML::toBBCode(XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':subtitle/text()'), $basepath);

			if ($dryRun) {
				$author['author-id'] = XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':author/' . $atomns . ':id/text()');

				// See https://tools.ietf.org/html/rfc4287#section-3.2.2
				$value = XML::getFirstNodeValue($xpath, $atomns . ':author/' . $atomns . ':uri/text()');
				if ($value != '') {
					$author['author-link'] = $value;
				}

				$value = XML::getFirstNodeValue($xpath, $atomns . ':author/poco:preferredUsername/text()');
				if ($value != '') {
					$author['author-nick'] = $value;
				}

				$value = XML::getFirstNodeValue($xpath, $atomns . ':author/poco:address/poco:formatted/text()');
				if ($value != '') {
					$author['author-location'] = $value;
				}

				$value = XML::getFirstNodeValue($xpath, $atomns . ':author/poco:note/text()');
				if ($value != '') {
					$author['author-about'] = $value;
				}

				$avatar = XML::getFirstAttributes($xpath, $atomns . ":author/' . $atomns . ':link[@rel='avatar']");
				if (is_object($avatar)) {
					foreach ($avatar as $attribute) {
						if ($attribute->name == 'href') {
							$author['author-avatar'] = $attribute->textContent;
						}
					}
				}
			}

			$author['edited'] = $author['created'] = XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':updated/text()');

			$author['app'] = XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ':generator/text()');

			$entries = $xpath->query('/' . $atomns . ':feed/' . $atomns . ':entry');
		}

		// Is it RSS?
		if ($xpath->query('/rss/channel')->length > 0) {
			$protocol              = Conversation::PARCEL_RSS;
			$author['author-link'] = XML::getFirstNodeValue($xpath, '/rss/channel/link/text()');

			$author['author-name'] = XML::getFirstNodeValue($xpath, '/rss/channel/title/text()');

			if (empty($author['author-name'])) {
				$author['author-name'] = XML::getFirstNodeValue($xpath, '/rss/channel/copyright/text()');
			}

			if (empty($author['author-name'])) {
				$author['author-name'] = XML::getFirstNodeValue($xpath, '/rss/channel/description/text()');
			}

			$author['author-avatar'] = XML::getFirstNodeValue($xpath, '/rss/channel/image/url/text()');

			if (empty($author['author-avatar'])) {
				$avatar = XML::getFirstAttributes($xpath, '/rss/channel/itunes:image');
				if (is_object($avatar)) {
					foreach ($avatar as $attribute) {
						if ($attribute->name == 'href') {
							$author['author-avatar'] = $attribute->textContent;
						}
					}
				}
			}

			$author['author-about'] = HTML::toBBCode(XML::getFirstNodeValue($xpath, '/rss/channel/description/text()'), $basepath);

			if (empty($author['author-about'])) {
				$author['author-about'] = XML::getFirstNodeValue($xpath, '/rss/channel/itunes:summary/text()');
			}

			$author['edited'] = $author['created'] = XML::getFirstNodeValue($xpath, '/rss/channel/pubDate/text()');

			$author['app'] = XML::getFirstNodeValue($xpath, '/rss/channel/generator/text()');

			$entries = $xpath->query('/rss/channel/item');

			$podcast = self::getPodcastChannel($doc, $xpath);
		}

		$youtube = $doc->documentElement?->lookupPrefix(self::YOUTUBE) !== null;

		// YouTube feeds don't contain the channel logo and description, they are taken from the channel page when the contact is probed
		if ($dryRun && $youtube && (empty($author['author-avatar']) || empty($author['author-about'])) && !empty($author['author-link'])) {
			$channel = ParseUrl::getSiteinfoCached($author['author-link']);

			// When YouTube blocks the request, a generic page without channel data is returned, its description and image must not be used
			if (($channel['pagetype'] ?? '') === 'profile') {
				$author['author-avatar'] = $author['author-avatar'] ?: ($channel['images'][0]['src'] ?? '');
				$author['author-about']  = $author['author-about'] ?: trim($channel['text'] ?? '');
				DI::logger()->debug('Fetched YouTube channel data', ['url' => $author['author-link'], 'avatar' => $author['author-avatar'], 'about' => $author['author-about']]);
			} else {
				DI::logger()->notice('YouTube channel page contains no channel data', ['url' => $author['author-link'], 'pagetype' => $channel['pagetype'] ?? '', 'title' => $channel['title'] ?? '']);
			}
		}

		// Many feeds contain no image or a broken one, the preview image or the icon of the linked page is used then
		if ($dryRun && !$youtube && Network::isValidHttpUrl($author['author-link'] ?? '') && !self::hasUsableAvatar($author['author-avatar'] ?? '')) {
			$avatar = self::getPageAvatar($author['author-link']);

			DI::logger()->debug('Fetched feed avatar from the linked page', ['url' => $author['author-link'], 'feed-avatar' => $author['author-avatar'] ?? '', 'page-avatar' => $avatar]);
			$author['author-avatar'] = $avatar ?: $author['author-avatar'] ?? '';
		}

		if (!$dryRun) {
			$author['author-link'] = $contact['url'];

			if (empty($author['author-name'])) {
				$author['author-name'] = $contact['name'];
			}

			$author['author-avatar'] = $contact['thumb'];

			$author['owner-link']   = $contact['url'];
			$author['owner-name']   = $contact['name'];
			$author['owner-avatar'] = $contact['thumb'];
		}

		$header = [
			'uid'         => $importer['uid'] ?? 0,
			'network'     => Protocol::FEED,
			'wall'        => 0,
			'origin'      => 0,
			'gravity'     => Item::GRAVITY_PARENT,
			'private'     => Item::PUBLIC,
			'verb'        => Activity::POST,
			'object-type' => Activity\ObjectType::NOTE,
			'post-type'   => Item::PT_ARTICLE,
			'contact-id'  => $contact['id'] ?? 0,
		];

		$datarray['protocol']  = $protocol;
		$datarray['direction'] = Conversation::PULL;

		if (!is_object($entries)) {
			DI::logger()->info("There are no entries in this feed.");
			return [];
		}

		$videoFeed = $youtube || (empty($podcast) && self::hasVideoPlayers($xpath, $entries));
		$mediaType = self::getMediaType($xpath, $entries, $atomns, $podcast, $videoFeed);
		if (!$dryRun && ((int) ($contact['media-type'] ?? Item::PT_ARTICLE) !== $mediaType)) {
			// The media type belongs to the feed, so it is set for the public contact and the contacts of all users
			Contact::update(['media-type' => $mediaType], empty($contact['uri-id']) ? ['id' => $contact['id']] : ['uri-id' => $contact['uri-id']]);
			DI::logger()->info('Media type of the feed changed', ['id' => $contact['id'], 'uri-id' => $contact['uri-id'], 'url' => $contact['url'], 'old' => $contact['media-type'] ?? null, 'new' => $mediaType]);
		}

		// Limit the number of items that are about to be fetched
		$total_items = ($entries->length - 1);
		$max_items   = DI::config()->get('system', 'max_feed_items');
		$last_recent = $total_items;
		if (($max_items > 0) && ($total_items > $max_items)) {
			$last_recent = $max_items;
		}
		if (!$allEntries) {
			$total_items = $last_recent;
		}

		$processed = self::processEntries($entries, $total_items, $last_recent, $header, $author, $contact, $importer, $xpath, $atomns, $basepath, $podcast, $videoFeed, $dryRun);

		$items          = $processed['items'];
		$postings       = $processed['postings'];
		$creation_dates = $processed['creation_dates'];

		if (!empty($postings)) {
			$system_min_posting = DI::config()->get('system', 'minimum_posting_interval');
			$user_min_posting   = DI::pConfig()->get($importer['uid'], 'system', 'minimum_posting_interval', 0, true);
			$min_posting        = max($system_min_posting, $user_min_posting) * 60;
			$total              = count($postings);
			if ($total > 1) {
				// Posts shouldn't be delayed more than a day
				$interval = min(1440, self::getPollInterval($contact));
				$delay    = max(round(($interval * 60) / $total), $min_posting);
				DI::logger()->info('Got posting delay', ['delay' => $delay, 'interval' => $interval, 'items' => $total, 'cid' => $contact['id'], 'url' => $contact['url']]);
			} else {
				$delay = 0;
			}

			$post_delay = 0;

			foreach ($postings as $posting) {
				if ($delay > 0) {
					$publish_time = time() + $post_delay;
					$post_delay += $delay;
				} else {
					$publish_time = time();
				}

				$last_publish = DI::pConfig()->get($posting['item']['uid'], 'system', 'last_publish', 0, true);
				$next_publish = max($last_publish + $min_posting, time());
				if ($publish_time < $next_publish) {
					$publish_time = $next_publish;
				}
				$publish_at = date(DateTimeFormat::MYSQL, $publish_time);

				if (Post\Delayed::add($posting['item']['uri'], $posting['item'], $posting['notify'], Post\Delayed::PREPARED, $publish_at, $posting['taglist'], $posting['attachments'])) {
					DI::pConfig()->set($posting['item']['uid'], 'system', 'last_publish', $publish_time);
				}
			}
		}

		if (!$dryRun && DI::config()->get('system', 'adjust_poll_frequency')) {
			self::adjustPollFrequency($contact, $creation_dates);
		}

		return ['header' => $author, 'items' => $items, 'media-type' => $mediaType];
	}

	/**
	 * Checks if the image of the feed can be fetched and decoded
	 *
	 * @param string $avatar Image URL from the feed
	 * @return bool
	 */
	private static function hasUsableAvatar(string $avatar): bool
	{
		if ($avatar === '') {
			return false;
		}

		// Relative links are completed later by the probing, they can't be checked here
		return !Network::isValidHttpUrl($avatar) || !empty(Images::getInfoFromURLCached($avatar)['blurhash']);
	}

	/**
	 * Fetch the preview image of a page, the icon of the page is the fallback
	 *
	 * @param string $url URL of the page
	 * @return string Image URL or an empty string when there is no usable image
	 */
	private static function getPageAvatar(string $url): string
	{
		try {
			$page = ParseUrl::getSiteinfoCached($url);
		} catch (\Throwable $th) {
			// The avatar is optional, a page that can't be read must not stop the probing
			DI::logger()->notice('Linked page could not be read', ['url' => $url, 'exception' => $th]);
			return '';
		}

		// Only images that can be decoded have got a blurhash
		if (!empty($page['images'][0]['blurhash'])) {
			return $page['images'][0]['src'];
		}

		// Small favicons look bad as an avatar, the limit is the same as for the preview images
		$icon = $page['icon'] ?? '';
		$info = Images::getInfoFromURLCached($icon);

		return !empty($info['blurhash']) && ($info[0] > 50) && ($info[1] > 50) ? $icon : '';
	}

	private static function getTitleFromItemOrEntry(array $item, DOMXPath $xpath, string $atomns, ?DOMNode $entry): string
	{
		$title = (string) ($item['title'] ?? '');

		if (empty($title)) {
			$title = XML::getFirstNodeValue($xpath, $atomns . ':title/text()', $entry);
		}

		if (empty($title)) {
			$title = XML::getFirstNodeValue($xpath, 'title/text()', $entry);
		}

		if (empty($title)) {
			$title = XML::getFirstNodeValue($xpath, 'rss:title/text()', $entry);
		}

		if (empty($title)) {
			$title = XML::getFirstNodeValue($xpath, 'itunes:title/text()', $entry);
		}

		$title = trim(html_entity_decode($title, ENT_QUOTES, 'UTF-8'));

		return $title;
	}

	/**
	 * Set the creation and edit date of an entry
	 *
	 * @param DOMXPath $xpath
	 * @param string   $atomns Prefix of the Atom namespace
	 * @param DOMNode  $entry  Entry of the feed
	 * @param array    $item   Post that is created from the entry
	 * @return array Post
	 */
	private static function setEntryDates(DOMXPath $xpath, string $atomns, DOMNode $entry, array $item): array
	{
		$published = XML::getFirstNodeValue($xpath, $atomns . ':published/text()', $entry);

		if (empty($published)) {
			$published = XML::getFirstNodeValue($xpath, 'pubDate/text()', $entry);
		}

		if (empty($published)) {
			$published = XML::getFirstNodeValue($xpath, 'dc:date/text()', $entry);
		}

		$updated = XML::getFirstNodeValue($xpath, $atomns . ':updated/text()', $entry);

		if (empty($updated) && !empty($published)) {
			$updated = $published;
		}

		if (empty($published) && !empty($updated)) {
			$published = $updated;
		}

		if ($published != '') {
			$item['created'] = trim($published);
		}

		if ($updated != '') {
			$item['edited'] = trim($updated);
		}

		return $item;
	}

	/**
	 * Fetch the date of the oldest entry that still counts as recent
	 *
	 * The dates are compared, since not every feed starts with the newest entry.
	 *
	 * @param DOMXPath    $xpath
	 * @param DOMNodeList $entries     Entries of the feed
	 * @param string      $atomns      Prefix of the Atom namespace
	 * @param int         $total_items Number of the last entry that is fetched
	 * @param int         $last_recent Number of the last entry that is fetched by a regular poll
	 * @return string Date or an empty string when all fetched entries are recent
	 */
	private static function getRecentDate(DOMXPath $xpath, DOMNodeList $entries, string $atomns, int $total_items, int $last_recent): string
	{
		if ($total_items <= $last_recent) {
			return '';
		}

		$dates = [];
		foreach ($entries as $entry) {
			$created = self::setEntryDates($xpath, $atomns, $entry, [])['created'] ?? '';
			if ($created !== '') {
				$dates[] = DateTimeFormat::utc($created);
			}
		}
		rsort($dates);

		return $dates[$last_recent] ?? '';
	}

	/**
	 * Mark entries that are older than the recent ones, so that they are sorted into the timelines by their age and aren't announced as new posts
	 */
	private static function setBackfilled(array $item, bool $dated, string $recent_date): array
	{
		if ($dated && ($recent_date !== '') && (DateTimeFormat::utc($item['created']) < $recent_date)) {
			$item['received'] = $item['created'];
			$item['unseen']   = false;
		}

		return $item;
	}

	/**
	 * Fetch the page from an uri that consists of a page and a counter (e.g. "https://domain.tld/article#1")
	 *
	 * @param string $uri
	 * @return string The page or an empty string when there is no counter
	 */
	private static function getCountedPage(string $uri): string
	{
		return preg_match('~^(https?://.+)#\d+$~i', $uri, $matches) ? $matches[1] : '';
	}

	/**
	 * Fetch the pages that are used by different entries of the feed (e.g. the replies in a topic)
	 *
	 * The versions of a single entry have got the same date, different entries don't.
	 *
	 * @param DOMNodeList $entries
	 * @param DOMXPath    $xpath
	 * @param string      $atomns
	 * @return array List of pages
	 */
	private static function getSharedPages(DOMNodeList $entries, DOMXPath $xpath, string $atomns): array
	{
		$dates = [];
		foreach ($entries as $entry) {
			$uri  = XML::getFirstNodeValue($xpath, $atomns . ':id/text()', $entry) ?: XML::getFirstNodeValue($xpath, 'guid/text()', $entry);
			$page = self::getCountedPage($uri);
			$date = self::setEntryDates($xpath, $atomns, $entry, [])['created'] ?? '';
			if ($page !== '' && $date !== '') {
				$dates[$page][DateTimeFormat::utc($date)] = true;
			}
		}

		return array_keys(array_filter($dates, fn (array $list): bool => count($list) > 1));
	}

	/**
	 * Fetch the post that had been created from an earlier version of the entry with another counter in the guid
	 *
	 * Some feeds (e.g. the BBC) add a counter to the guid that changes over time, while the link to the article stays the same.
	 * The counter is only ignored when the guid is the link of the entry and when the page isn't used by different entries.
	 *
	 * @param array  $item
	 * @param array  $contact
	 * @param bool   $dated       The entry has got a date
	 * @param string $link        Link of the entry as provided by the feed
	 * @param array  $sharedPages Pages from "getSharedPages"
	 * @return array The oldest post of the entry or an empty array
	 */
	private static function getPostWithOtherCounter(array $item, array $contact, bool $dated, string $link, array $sharedPages): array
	{
		if (!self::isUpdatable($contact, $dated)) {
			return [];
		}

		$page = self::getCountedPage($item['uri']);
		if ($page === '' || $item['plink'] === '' || in_array($page, $sharedPages, true)) {
			return [];
		}

		// The link can contain additional tracking parameters
		if (!Strings::compareLink($page, $link) && !Strings::compareLink($page, explode('?', $link)[0])) {
			return [];
		}

		$condition = ['uid' => $item['uid'], 'contact-id' => $item['contact-id'], 'plink' => $item['plink'], 'network' => Protocol::FEED];
		$posts     = Post::selectToArray(self::ORIGINAL_FIELDS, $condition, ['order' => ['received', 'id']]);
		$posts     = array_values(array_filter($posts, fn (array $post): bool => self::getCountedPage($post['uri']) === $page));

		if (count(array_unique(array_column($posts, 'created'))) > 1) {
			DI::logger()->debug('Page is used by different entries', ['uri' => $item['uri'], 'page' => $page]);
			return [];
		}

		return $posts[0] ?? [];
	}

	/**
	 * Fetch the stored post with the uri of the entry
	 *
	 * @param array $item
	 * @return array The post or an empty array
	 */
	private static function getPreviousPost(array $item): array
	{
		$condition = [
			"`uid` = ? AND `uri` = ? AND `network` IN (?, ?)",
			$item['uid'], $item['uri'], Protocol::FEED, Protocol::DFRN,
		];
		$previous = Post::selectFirst(self::ORIGINAL_FIELDS, $condition);

		return DBA::isResult($previous) ? $previous : [];
	}

	/**
	 * Check if the posts of an entry can be updated with a newer version
	 *
	 * @param array $contact
	 * @param bool  $dated   The entry has got a date
	 * @return bool
	 */
	private static function isUpdatable(array $contact, bool $dated): bool
	{
		// Entries without a date get the current time or the date of the feed, so they would be newer on every poll.
		// Mirrored entries are published as posts of the user, so a revised entry would be posted again.
		return $dated && ((int) $contact['remote_self'] !== LocalRelationship::MIRROR_OWN_POST);
	}

	/**
	 * Fetch the post that had been created from an earlier version of the entry with the same uri
	 *
	 * @param array $item
	 * @param array $contact
	 * @param array $previous Post with the uri of the entry or an empty array
	 * @param bool  $dated    The entry has got a date
	 * @return array The post or an empty array when there is none that can be updated
	 */
	private static function getOriginalPost(array $item, array $contact, array $previous, bool $dated): array
	{
		if (empty($previous) || !self::isUpdatable($contact, $dated)) {
			return [];
		}

		return ($previous['network'] === Protocol::FEED) && ($previous['contact-id'] === $item['contact-id']) ? $previous : [];
	}

	/**
	 * Check if the entry is already stored and doesn't provide a newer version
	 *
	 * @param array $item
	 * @param array $stored   Stored post of the entry or an empty array
	 * @param array $original Post that can be updated or an empty array
	 * @return bool
	 */
	private static function isAlreadyStored(array $item, array $stored, array $original): bool
	{
		if (empty($stored) || self::isRevised($item, $original)) {
			return false;
		}

		DI::logger()->info('Item with URI ' . $item['uri'] . ' for user ' . $item['uid'] . ' already existed under id ' . $stored['id']);
		return true;
	}

	private static function isRevised(array $item, array $original): bool
	{
		return !empty($original) && !$original['deleted'] && (DateTimeFormat::utc($item['edited']) > $original['edited']);
	}

	/**
	 * Check if the page information in the body differs from the stored one
	 *
	 * @param int    $uriId
	 * @param string $body
	 * @return bool
	 */
	private static function hasNewPage(int $uriId, string $body): bool
	{
		$page = BBCode::getAttachmentData($body);
		if (empty($page['url'])) {
			return false;
		}

		$media = DBA::selectFirst('post-media', ['name'], ['uri-id' => $uriId, 'url' => Network::sanitizeUrl($page['url'])]);
		if (!DBA::isResult($media)) {
			return true;
		}

		// Pages without a title are stored with a generated name, long titles are truncated
		return ($page['title'] !== '') && (mb_substr($page['title'], 0, 255) !== $media['name']);
	}

	/**
	 * Update a post with the content of a newer version of the entry
	 *
	 * @param array $original    Post that had been created from an earlier version of the entry
	 * @param array $item        Post that is created from the current entry
	 * @param array $taglist
	 * @param array $attachments
	 */
	private static function updateOriginalPost(array $original, array $item, array $taglist, array $attachments): void
	{
		// The content is shared between all posts with this uri, so only the feed that created it is allowed to change it
		$post = Post::selectFirstPost(['author-id'], ['uri-id' => $original['uri-id']]);
		if (!DBA::isResult($post) || ($post['author-id'] !== $original['author-id'])) {
			DI::logger()->info('Post had been created by another feed, skip update', ['uri-id' => $original['uri-id'], 'uri' => $item['uri'], 'author-id' => $original['author-id']]);
			return;
		}

		// The history compares the body with the stored one
		$body = Item::getStoredBody($item['body']);

		$storedMedia = array_column(DBA::selectToArray('post-media', ['url'], ['uri-id' => $original['uri-id']]), 'url');
		$newMedia    = array_diff(array_column($attachments, 'url'), $storedMedia);

		// Some feeds always provide the current time as the date of their entries
		if (empty($newMedia) && !self::hasNewPage($original['uri-id'], $item['body']) && ($item['title'] === $original['title']) && ($body === $original['body'])) {
			DI::logger()->debug('Only the date of the feed entry had been changed', ['uri-id' => $original['uri-id'], 'uri' => $item['uri']]);
			return;
		}

		// A date in the future would block later updates
		$edited = min(DateTimeFormat::utc($item['edited']), DateTimeFormat::utcNow());
		$fields = ['title' => $item['title'], 'body' => $body, 'edited' => $edited, 'changed' => DateTimeFormat::utcNow()];

		DI::logger()->info('Update post with the newer version of the feed entry', ['uri-id' => $original['uri-id'], 'uri' => $item['uri'], 'original' => $original['uri'], 'old' => $original['edited'], 'new' => $edited]);

		Post\History::add($original['uri-id'], $fields);

		Post\Media::deleteByURIId($original['uri-id'], [PostMedia::TYPE_AUDIO, PostMedia::TYPE_VIDEO, PostMedia::TYPE_IMAGE, PostMedia::TYPE_HTML, PostMedia::TYPE_HLS, PostMedia::TYPE_TORRENT, PostMedia::TYPE_DOCUMENT]);
		// Pictures in the body are only stored again when there is no link for them
		DBA::delete('post-link', ['uri-id' => $original['uri-id']]);
		foreach ($attachments as $attachment) {
			Post\Media::insert(['uri-id' => $original['uri-id']] + $attachment);
		}
		// The pictures have to be stored before the page information, since they can be used as its preview as well
		Post\Media::insertFromBody($original['uri-id'], $body);
		Post\Media::insertFromAttachmentData($original['uri-id'], $item['body']);

		// The rendered body can contain the ids of the removed links
		Item::update($fields + ['rendered-hash' => ''], ['uri-id' => $original['uri-id']]);

		Tag::updateFromBody($original['uri-id'], $original['body'], $body);
		foreach ($taglist as $tag) {
			Tag::store($original['uri-id'], Tag::HASHTAG, $tag);
		}
	}

	private static function setPostType(array $item, bool $episode, int $episodeType, bool $video): array
	{
		if ($episode) {
			$item['post-type'] = $episodeType;
		} elseif ($video) {
			$item['post-type'] = Item::PT_DOCUMENT;
		} elseif (empty($item['title'])) {
			$item['post-type'] = Item::PT_NOTE;
		}

		return $item;
	}

	private static function processEntries(DOMNodeList $entries, int $total_items, int $last_recent, array $header, array $author, array $contact, array $importer, DOMXPath $xpath, string $atomns, string $basepath, array $podcast, bool $videoFeed, bool $dryRun): array
	{
		$postings       = [];
		$creation_dates = [];
		$items          = [];

		$feedLink    = self::getFeedLink($xpath, $atomns, $basepath);
		$sharedPages = $dryRun ? [] : self::getSharedPages($entries, $xpath, $atomns);

		$recent_date = self::getRecentDate($xpath, $entries, $atomns, $total_items, $last_recent);

		// Importing older entries first
		for ($i = $total_items; $i >= 0; --$i) {
			$entry = $entries->item($i);

			$item = array_merge($header, $author);
			$body = '';

			$alternate = XML::getFirstAttributes($xpath, $atomns . ":link[@rel='alternate']", $entry);
			if (!is_object($alternate)) {
				$alternate = XML::getFirstAttributes($xpath, $atomns . ':link', $entry);
			}
			if (is_object($alternate)) {
				foreach ($alternate as $attribute) {
					if ($attribute->name == 'href') {
						$item['plink'] = $attribute->textContent;
					}
				}
			}

			if ($entry->nodeName == 'outline') {
				$isrss = false;
				$plink = '';
				$uri   = '';
				foreach ($entry->attributes as $attribute) {
					switch ($attribute->nodeName) {
						case 'title':
							$item['title'] = $attribute->nodeValue;
							break;

						case 'text':
							$body = $attribute->nodeValue;
							break;

						case 'htmlUrl':
							$plink = $attribute->nodeValue;
							break;

						case 'xmlUrl':
							$uri = $attribute->nodeValue;
							break;

						case 'type':
							$isrss = $attribute->nodeValue == 'rss';
							break;
					}
				}
				$item['plink'] = $plink ?: $uri;
				$item['uri']   = $uri ?: $plink;
				if (!$isrss || empty($item['uri'])) {
					continue;
				}
			}

			// MediathekViewWeb links the video file, the page of the broadcaster is provided in its own element
			$websiteUrl = XML::getFirstNodeValue($xpath, 'websiteUrl/text()', $entry);

			if (empty($item['plink'])) {
				$item['plink'] = $websiteUrl;
			}

			if (empty($item['plink'])) {
				$item['plink'] = XML::getFirstNodeValue($xpath, 'link/text()', $entry);
			}

			if (empty($item['plink'])) {
				$item['plink'] = XML::getFirstNodeValue($xpath, 'rss:link/text()', $entry);
			}

			// Add the base path if missing
			$item['plink'] = Network::addBasePath($item['plink'], $basepath);

			if (empty($item['uri'])) {
				$item['uri'] = XML::getFirstNodeValue($xpath, $atomns . ':id/text()', $entry);
			}

			$guid = XML::getFirstNodeValue($xpath, 'guid/text()', $entry);
			$host = self::getHostname($item, $guid, $basepath);
			if (!empty($guid)) {
				if (empty($item['uri'])) {
					$item['uri'] = $guid;
				}

				// Don't use the GUID value directly but instead use it as a basis for the GUID
				$item['guid'] = DI::postUriGenerator()->guidFromUri($guid, $host);
			}

			if (empty($item['uri'])) {
				$item['uri'] = $item['plink'];
			}

			if (!parse_url((string) $item['uri'], PHP_URL_HOST)) {
				$item['uri'] = 'feed::' . $host . ':' . $item['uri'];
			}

			if (self::isFeedLink($item['plink'], $feedLink)) {
				DI::logger()->debug('Entry link is the feed link, no plink is set', ['uri' => $item['uri'], 'link' => $item['plink']]);
				$item['plink'] = '';
			}

			$orig_plink = $item['plink'] ?: $item['uri'];

			$item['title'] = self::getTitleFromItemOrEntry($item, $xpath, $atomns, $entry);

			$item  = self::setEntryDates($xpath, $atomns, $entry, $item);
			$dated = !empty(self::setEntryDates($xpath, $atomns, $entry, [])['created']);

			if (!$dryRun) {
				$previous = self::getPreviousPost($item);
				$original = self::getOriginalPost($item, $contact, $previous, $dated);
				if (self::isAlreadyStored($item, $previous, $original)) {
					// Use the creation date when the post had been stored. It can happen this date changes in the feed.
					$creation_dates[] = $previous['created'];
					continue;
				}

				if (!$dated && ($i > $last_recent)) {
					DI::logger()->info('Entry without a date is not backfilled', ['uid' => $item['uid'], 'uri' => $item['uri']]);
					continue;
				}

				// RDF feeds have got no default for the date
				$item['created'] ??= '';

				if (DI::contentItem()->isTooOld($item['created'], $item['uid'])) {
					DI::logger()->info('Feed is too old', ['created' => $item['created'], 'uid' => $item['uid'], 'uri' => $item['uri']]);
					$creation_dates[] = $original['created'] ?? DateTimeFormat::utc($item['created']);
					continue;
				}

				if (!empty($item['plink'])) {
					try {
						// In comment feeds or live blogs the fragment is the only difference between the entries
						$item['plink'] = Network::keepFragment($item['plink'], DI::httpClient()->finalUrl($item['plink']));
					} catch (TransferException $exception) {
						DI::logger()->notice('Item URL couldn\'t get expanded', ['url' => $item['plink'], 'exception' => $exception]);
					}
				}

				// Posts of entries with another counter are searched by their expanded link
				if (empty($previous)) {
					$original = self::getPostWithOtherCounter($item, $contact, $dated, $orig_plink, $sharedPages);
					if (self::isAlreadyStored($item, $original, $original)) {
						$creation_dates[] = $original['created'];
						continue;
					}
				}
				$creation_dates[] = $original['created'] ?? DateTimeFormat::utc($item['created']);
			}

			$creator = XML::getFirstNodeValue($xpath, 'author/text()', $entry);

			if (empty($creator)) {
				$creator = XML::getFirstNodeValue($xpath, $atomns . ':author/' . $atomns . ':name/text()', $entry);
			}

			if (empty($creator)) {
				$creator = XML::getFirstNodeValue($xpath, 'dc:creator/text()', $entry);
			}

			if ($creator != '') {
				$item['author-name'] = $creator;
			}

			$creator = XML::getFirstNodeValue($xpath, 'dc:creator/text()', $entry);

			if ($creator != '') {
				$item['author-name'] = $creator;
			}

			/// @TODO ?
			// <category>Ausland</category>
			// <media:thumbnail width="152" height="76" url="http://www.taz.de/picture/667875/192/14388767.jpg"/>

			[$attachments, $episode, $episodeType] = self::getEnclosures($xpath, $entry, $atomns, $podcast, $item);

			// Videos from video platforms are embedded with the player of the video page
			$youtube = self::isYouTubeVideo($xpath, $entry);
			$video   = $videoFeed && !empty($item['plink']) && ($youtube || self::getVideoPlayer($xpath, $entry) !== '');
			if ($video) {
				$attachments[] = self::getVideoMedia($xpath, $entry, $item);
				DI::logger()->debug('Video detected', ['uri' => $item['uri'], 'plink' => $item['plink']]);
			}

			$taglist    = [];
			$categories = $xpath->query('category', $entry);
			foreach ($categories as $category) {
				$taglist[] = $category->nodeValue;
			}

			if ($episode) {
				$taglist = self::addEpisodeKeywords($xpath, $entry, $taglist);
				$body    = self::getEpisodeBody($xpath, $entry);
				$summary = '';
				$item    = self::setEpisodeProperties($xpath, $entry, $podcast, $item);
			} elseif ($video && $youtube) {
				// The description of a YouTube video is plain text
				$body    = nl2br(htmlspecialchars(trim(XML::getFirstNodeValue($xpath, 'media:group/media:description', $entry))));
				$summary = '';
			} else {
				if (empty($body)) {
					$body = trim(XML::getFirstNodeValue($xpath, $atomns . ':content/text()', $entry));
				}

				if (empty($body)) {
					$body = trim(XML::getFirstNodeValue($xpath, 'content:encoded', $entry));
				}

				$summary = trim(XML::getFirstNodeValue($xpath, $atomns . ':summary/text()', $entry));

				if (empty($summary)) {
					$summary = trim(XML::getFirstNodeValue($xpath, 'description', $entry));
				}

				if (empty($body)) {
					$body    = $summary;
					$summary = '';
				}

				// remove the content of the title if it is identically to the body
				// This helps with auto generated titles e.g. from tumblr
				if (self::titleIsBody($item['title'], $body)) {
					$item['title'] = '';
				}
			}

			$item['body'] = self::formatBody($body, $basepath);
			$summary      = self::formatBody($summary, $basepath);

			if (($item['body'] == '') && ($item['title'] != '') && !$episode && !$video) {
				$item['body']  = $item['title'];
				$item['title'] = '';
			}

			if ($dryRun) {
				$item['attachments'] = $attachments;
				$items[]             = $item;
				break;
			} elseif (!Item::isValid($item)) {
				DI::logger()->info('Feed item is invalid', ['created' => $item['created'], 'uid' => $item['uid'], 'uri' => $item['uri']]);
				continue;
			}

			$item = self::setBackfilled($item, $dated, $recent_date);

			// The feeds of MediathekViewWeb contain no pictures
			if ($episode && !empty($websiteUrl)) {
				$attachments = self::addPagePreview($attachments, $item['plink']);
			}

			// Podcast episodes and videos carry all information in the feed, so the setting of the contact doesn't apply
			if (!$episode && !$video && !empty($item['plink'])) {
				$fetch_further_information = $contact['fetch_further_information'] ?? LocalRelationship::FFI_NONE;
			} else {
				$fetch_further_information = LocalRelationship::FFI_NONE;
			}

			$preview = '';
			if (in_array($fetch_further_information, [LocalRelationship::FFI_INFORMATION, LocalRelationship::FFI_BOTH])) {
				// Handle enclosures and treat them as preview picture
				foreach ($attachments as $attachment) {
					if (Images::isSupportedMimeType($attachment['mimetype'])) {
						$preview = $attachment['url'];
					}
				}

				// Remove a possible link to the item itself
				$item['body'] = str_replace($item['plink'], '', $item['body']);
				$item['body'] = trim((string) preg_replace('/\[url\=\](\w+.*?)\[\/url\]/i', '', $item['body']));

				$summary = str_replace($item['plink'], '', $summary);
				$summary = trim((string) preg_replace('/\[url\=\](\w+.*?)\[\/url\]/i', '', $summary));

				if (!empty($summary) && self::replaceBodyWithTitle($summary, $item['title'])) {
					$summary = '';
				}

				$saved_body  = $item['body'];
				$saved_title = $item['title'];

				if (self::replaceBodyWithTitle($item['body'], $item['title'])) {
					$item['body'] = $summary ?: $item['title'];
				}

				$data = ParseUrl::getSiteinfoCached($item['plink']);
				if (!empty($data['text']) && !empty($data['title']) && (mb_strlen($item['body']) < mb_strlen((string) $data['text']))) {
					// When the fetched page info text is longer than the body, we do try to enhance the body
					if (!empty($item['body']) && (!str_contains((string) $data['title'], $item['body'])) && (!str_contains((string) $data['text'], $item['body']))) {
						// The body is not part of the fetched page info title or page info text. So we add the text to the body
						$item['body'] .= "\n\n" . $data['text'];
					} else {
						// Else we replace the body with the page info text
						$item['body'] = $data['text'];
					}
				}

				$data = PageInfo::queryUrl(
					$item['plink'],
					'',
					$fetch_further_information == LocalRelationship::FFI_BOTH,
					$contact['ffi_keyword_denylist'] ?? '',
				);

				if (!empty($data)) {
					// Take the data that was provided by the feed if the query is empty
					if (($data['type'] == 'link') && empty($data['title']) && empty($data['text'])) {
						$data['title'] = $saved_title;
						$item['body']  = $saved_body;
					}

					$data_text = strip_tags(trim($data['text'] ?? ''));
					$item_body = strip_tags(trim($item['body'] ?? ''));

					if (!empty($data_text) && (($data_text == $item_body) || strstr($item_body, $data_text))) {
						$data['text'] = '';
					}

					// We always strip the title since it will be added in the page information
					$item['title']       = '';
					$item['body']        = $item['body'] . "\n" . PageInfo::getFooterFromData($data, false);
					$taglist             = $fetch_further_information == LocalRelationship::FFI_BOTH ? PageInfo::getTagsFromUrl($item['plink'], $preview, $contact['ffi_keyword_denylist'] ?? '') : [];
					$item['object-type'] = Activity\ObjectType::BOOKMARK;
					$attachments         = [];
				}
			} else {
				if ($episode) {
					// The categories and keywords of podcast episodes are always kept
					if (!empty($taglist)) {
						$item['body'] .= "\n" . self::tagToString($taglist);
					}
				} elseif ($fetch_further_information == LocalRelationship::FFI_KEYWORD) {
					if (empty($taglist)) {
						$taglist = PageInfo::getTagsFromUrl($item['plink'], $preview, $contact['ffi_keyword_denylist'] ?? '');
					}
					$item['body'] .= "\n" . self::tagToString($taglist);
				} else {
					$taglist = [];
				}

				// Add the link to the original feed entry if not present in feed
				if (($item['plink'] != '') && !str_contains($item['body'], $item['plink']) && !in_array($item['plink'], array_column($attachments, 'url'))) {
					$item['body'] .= '[hr][url]' . $item['plink'] . '[/url]';
				}
			}

			$item = self::setPostType($item, $episode, $episodeType, $video);

			DI::logger()->info('Stored feed', ['item' => $item]);

			$notify       = Item::isRemoteSelf($contact, $item);
			$item['wall'] = (bool) $notify;

			// Distributed items should have a well-formatted URI.
			// Additionally, we have to avoid conflicts with identical URI between imported feeds and these items.
			if ($notify) {
				$item['guid'] = DI::postUriGenerator()->guidFromUri($orig_plink, DI::baseUrl()->getHost());
				$item['uri']  = DI::postUriGenerator()->newURI($item['guid']);
				unset($item['plink']);
				unset($item['thr-parent']);
				unset($item['parent-uri']);

				// Set the delivery priority for "remote self" to "medium"
				$notify = Worker::PRIORITY_MEDIUM;
			}

			if (!empty($original)) {
				self::updateOriginalPost($original, $item, $taglist, $attachments);
				continue;
			}

			$condition = ['uid' => $item['uid'], 'uri' => $item['uri']];
			if (!Post::exists($condition) && !Post\Delayed::exists($item['uri'], $item['uid'])) {
				if (!$notify) {
					Post\Delayed::publish($item, (int) $notify, $taglist, $attachments);
				} else {
					$postings[] = [
						'item'    => $item, 'notify' => $notify,
						'taglist' => $taglist, 'attachments' => $attachments,
					];
				}
			} else {
				DI::logger()->info('Post already created or exists in the delayed posts queue', ['uid' => $item['uid'], 'uri' => $item['uri']]);
			}
		}

		return ['items' => $items, 'postings' => $postings, 'creation_dates' => $creation_dates];
	}

	/**
	 * Fetch the channel data of a podcast
	 *
	 * Podcasts are detected by the namespace of the iTunes podcast extension or the Podcasting 2.0 extension.
	 * The feeds of MediathekViewWeb use neither of them, but their entries have got the same structure.
	 *
	 * @param DOMDocument $doc
	 * @param DOMXPath    $xpath
	 * @return array Channel data or an empty array when the feed isn't a podcast
	 */
	private static function getPodcastChannel(DOMDocument $doc, DOMXPath $xpath): array
	{
		$mediathek = $xpath->query('/rss/channel/item[enclosure]/websiteUrl')->length > 0;

		if (!$mediathek && (self::getNamespace($doc, self::ITUNES) === null) && (self::getNamespace($doc, self::PODCAST) === null)) {
			return [];
		}

		$image = trim(XML::getFirstNodeValue($xpath, '/rss/channel/itunes:image/@href'));
		if (empty($image)) {
			$image = trim(XML::getFirstNodeValue($xpath, '/rss/channel/image/url/text()'));
		}

		// The language is given as "de" or "de-DE", the post media only take the language part
		$language = strtolower(explode('-', trim(XML::getFirstNodeValue($xpath, '/rss/channel/language/text()')))[0]);

		return [
			'image'    => $image,
			'language' => preg_match('/^[a-z]{2,3}$/', $language) ? $language : '',
			'explicit' => self::isExplicit(XML::getFirstNodeValue($xpath, '/rss/channel/itunes:explicit/text()')),
		];
	}

	/**
	 * Fetch the variant of a namespace that is used in the feed
	 *
	 * @param DOMDocument $doc
	 * @param array       $namespaces Variants of the namespace
	 * @return string|null Namespace or null when the feed doesn't use it
	 */
	private static function getNamespace(DOMDocument $doc, array $namespaces): ?string
	{
		foreach ($namespaces as $namespace) {
			if ($doc->documentElement?->lookupPrefix($namespace) !== null) {
				return $namespace;
			}
		}

		return null;
	}

	/**
	 * Fetch a video version of an episode from the alternate enclosures of the Podcasting 2.0 extension
	 *
	 * Only alternate enclosures that contain the same content as the enclosure are taken.
	 * HLS is preferred since it is better suited for streaming. Otherwise the video that is marked as default
	 * is preferred, then the first one.
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry   Item of the episode
	 * @param bool     $hlsOnly Only return a HLS stream, used when the enclosure already is a video file
	 * @return array Media fields of the video or an empty array when there is none
	 * @see https://podcasting2.org/docs/podcast-namespace/tags/alternate-enclosure
	 */
	private static function getAlternateVideo(DOMXPath $xpath, DOMNode $entry, bool $hlsOnly): array
	{
		$video    = [];
		$fallback = [];
		foreach ($xpath->query('podcast:alternateEnclosure', $entry) as $alternate) {
			if (!$alternate instanceof DOMElement || !in_array($alternate->getAttribute('rel'), ['', 'default'])) {
				continue;
			}

			foreach ($xpath->query('podcast:source', $alternate) as $source) {
				if (!$source instanceof DOMElement) {
					continue;
				}

				$url      = trim($source->getAttribute('uri'));
				$mimetype = trim($source->getAttribute('contentType')) ?: trim($alternate->getAttribute('type'));
				$type     = Post\Media::getType($mimetype);
				if (!Network::isValidHttpUrl($url) || !in_array($type, [PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS])) {
					continue;
				}

				$candidate = ['url' => $url, 'mimetype' => $mimetype, 'size' => (int) $alternate->getAttribute('length') ?: null];
				if ($type === PostMedia::TYPE_HLS) {
					return $candidate;
				}

				if (self::isTrue($alternate->getAttribute('default'))) {
					$video = $video ?: $candidate;
				} else {
					$fallback = $fallback ?: $candidate;
				}
				break;
			}
		}

		return $hlsOnly ? [] : ($video ?: $fallback);
	}

	/**
	 * Detects the type of the content that the feed mainly publishes
	 *
	 * News feeds often contain single videos or audio files, so a podcast is only assumed when most entries are episodes.
	 *
	 * @param DOMXPath    $xpath
	 * @param DOMNodeList $entries   Entries of the feed
	 * @param string      $atomns    Prefix of the Atom namespace
	 * @param array       $podcast   Channel data of the podcast, empty when the feed isn't a podcast
	 * @param bool        $videoFeed The feed belongs to a video platform
	 * @return int Post type (Item::PT_ARTICLE, Item::PT_AUDIO, Item::PT_VIDEO or Item::PT_DOCUMENT)
	 */
	private static function getMediaType(DOMXPath $xpath, DOMNodeList $entries, string $atomns, array $podcast, bool $videoFeed): int
	{
		if ($videoFeed) {
			return Item::PT_DOCUMENT;
		}

		if (empty($podcast) || ($entries->length === 0)) {
			return Item::PT_ARTICLE;
		}

		$episodes = [];
		foreach ($entries as $entry) {
			$type = self::getEpisodeType($xpath, $entry, $atomns);
			if ($type !== null) {
				$episodes[$type] = ($episodes[$type] ?? 0) + 1;
			}
		}

		arsort($episodes);
		$type = array_key_first($episodes);

		return (($type !== null) && ($episodes[$type] * 2 > $entries->length)) ? $type : Item::PT_ARTICLE;
	}

	/**
	 * Detects whether an entry of a podcast is an audio or a video episode, in the same way as the import does
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry  Entry of the feed
	 * @param string   $atomns Prefix of the Atom namespace
	 * @return int|null Item::PT_AUDIO or Item::PT_VIDEO, null when the entry isn't an episode
	 */
	private static function getEpisodeType(DOMXPath $xpath, DOMNode $entry, string $atomns): ?int
	{
		foreach ($xpath->query("enclosure|$atomns:link[@rel='enclosure']", $entry) as $enclosure) {
			if (!$enclosure instanceof DOMElement || (($enclosure->getAttribute('url') ?: $enclosure->getAttribute('href')) === '')) {
				continue;
			}

			$mimetype  = $enclosure->getAttribute('type');
			$mediaType = $mimetype !== '' ? Post\Media::getType($mimetype) : PostMedia::TYPE_UNKNOWN;
			if (!in_array($mediaType, [PostMedia::TYPE_AUDIO, PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS])) {
				continue;
			}

			// A video in an alternate enclosure has got precedence over the audio file
			if ($mediaType !== PostMedia::TYPE_HLS) {
				$mimetype = self::getAlternateVideo($xpath, $entry, $mediaType === PostMedia::TYPE_VIDEO)['mimetype'] ?? $mimetype;
			}

			return str_starts_with($mimetype, 'audio/') ? Item::PT_AUDIO : Item::PT_VIDEO;
		}

		return null;
	}

	/**
	 * Fetch the media data of a podcast episode for its audio or video attachment
	 *
	 * The episode picture is used as the preview of the media, the picture of the channel is the fallback.
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry   Item of the episode
	 * @param array    $podcast Channel data of the podcast
	 * @param array    $item    Post that is created from the episode
	 * @return array Media fields
	 */
	private static function getEpisodeMedia(DOMXPath $xpath, DOMNode $entry, array $podcast, array $item): array
	{
		$media = [
			'name'      => $item['title'],
			'preview'   => self::getEpisodeImage($xpath, $entry) ?: $podcast['image'],
			'duration'  => self::getDuration(XML::getFirstNodeValue($xpath, 'itunes:duration/text()|duration/text()', $entry)),
			'language'  => $podcast['language'],
			'published' => !empty($item['created']) ? DateTimeFormat::utc($item['created']) : '',
		];

		return array_filter($media);
	}

	/**
	 * Use the picture of the linked page as the preview of the attachments
	 *
	 * @param array  $attachments
	 * @param string $url Link of the page
	 * @return array Attachments
	 */
	private static function addPagePreview(array $attachments, string $url): array
	{
		$preview = ParseUrl::getSiteinfoCached($url)['images'][0]['src'] ?? '';
		DI::logger()->debug('Fetched preview from the linked page', ['url' => $url, 'preview' => $preview]);

		if ($preview !== '') {
			foreach ($attachments as $key => $attachment) {
				$attachments[$key]['preview'] = $preview;
			}
		}

		return $attachments;
	}

	/**
	 * Fetch the link attachment of a video from a video platform
	 *
	 * The page data and the player are fetched via oEmbed when the attachment is stored.
	 * The data and the player from the feed are used as a fallback.
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry Entry of the video
	 * @param array    $item  Post that is created from the entry
	 * @return array Media fields
	 */
	private static function getVideoMedia(DOMXPath $xpath, DOMNode $entry, array $item): array
	{
		$media = [
			'uri-id'      => -1,
			'type'        => PostMedia::TYPE_HTML,
			'url'         => $item['plink'],
			'mimetype'    => 'text/html',
			'name'        => trim(XML::getFirstNodeValue($xpath, 'media:group/media:title|media:content/media:title', $entry)) ?: $item['title'],
			'description' => trim(XML::getFirstNodeValue($xpath, 'media:group/media:description', $entry)),
			'preview'     => trim(XML::getFirstNodeValue($xpath, 'media:thumbnail/@url|media:content/media:thumbnail/@url|media:group/media:thumbnail/@url', $entry)),
			'duration'    => self::getDuration(XML::getFirstNodeValue($xpath, 'media:content/@duration|media:group/media:content/@duration', $entry)),
			'published'   => !empty($item['created']) ? DateTimeFormat::utc($item['created']) : '',
		];

		$player = self::getVideoPlayer($xpath, $entry);
		if ($player !== '') {
			$media['page-type']  = 'video';
			$media['player-url'] = $player;
			// Vimeo doesn't provide the size of the player, the thumbnail has got the same ratio
			foreach (['width', 'height'] as $size) {
				$media['player-' . $size] = (int) (XML::getFirstNodeValue($xpath, "media:player/@$size|media:content/media:player/@$size", $entry)
					?: XML::getFirstNodeValue($xpath, "media:thumbnail/@$size|media:content/media:thumbnail/@$size", $entry));
			}
		}

		return array_filter($media);
	}

	/**
	 * Fetch the picture of a podcast episode
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry Item of the episode
	 * @return string Picture or an empty string when the episode has got no own picture
	 */
	private static function getEpisodeImage(DOMXPath $xpath, DOMNode $entry): string
	{
		$image = trim(XML::getFirstNodeValue($xpath, 'itunes:image/@href', $entry));
		if (empty($image)) {
			$image = trim(XML::getFirstNodeValue($xpath, 'media:thumbnail/@url|media:content/media:thumbnail/@url|media:group/media:thumbnail/@url', $entry));
		}

		return $image;
	}

	/**
	 * Convert the duration of an episode into seconds
	 *
	 * @param string $duration Duration in seconds or in the format "HH:MM:SS" or "MM:SS"
	 * @return int|null Seconds or null when the duration is missing or invalid
	 */
	private static function getDuration(string $duration): ?int
	{
		$seconds = 0;
		foreach (explode(':', trim($duration)) as $part) {
			if (!preg_match('/^\d+(\.\d+)?$/', $part)) {
				return null;
			}
			$seconds = $seconds * 60 + (float) $part;
		}

		return ($seconds >= 1 && $seconds <= 4294967295) ? (int) $seconds : null;
	}

	/**
	 * Some feeds (e.g. podcasts) use the link of the whole feed in every entry. This isn't a link to the entry.
	 *
	 * @param DOMXPath $xpath
	 * @param string   $atomns   Namespace prefix of Atom
	 * @param string   $basepath Base path of the feed
	 * @return string Link of the whole feed
	 */
	private static function getFeedLink(DOMXPath $xpath, string $atomns, string $basepath): string
	{
		$feedLink = XML::getFirstNodeValue($xpath, '/rss/channel/link/text()') ?: XML::getFirstNodeValue($xpath, '/' . $atomns . ':feed/' . $atomns . ":link[@rel='alternate']/@href");
		return Network::addBasePath(trim($feedLink), $basepath);
	}

	/**
	 * Check if the link of an entry is the link of the whole feed
	 *
	 * @param string $plink    Link of the entry
	 * @param string $feedLink Link of the whole feed
	 * @return bool
	 */
	private static function isFeedLink(string $plink, string $feedLink): bool
	{
		return !empty($plink) && !empty($feedLink) && Strings::compareLink($plink, $feedLink);
	}

	/**
	 * Check if an entry is a YouTube video
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry Entry of the feed
	 * @return bool
	 */
	private static function isYouTubeVideo(DOMXPath $xpath, DOMNode $entry): bool
	{
		return XML::getFirstNodeValue($xpath, 'yt:videoId/text()', $entry) !== '';
	}

	/**
	 * Fetch the video player of an entry that can be embedded, it is provided by video platforms like Vimeo
	 *
	 * Some platforms (e.g. Dailymotion) provide the link to their page instead, these entries are treated like any other link.
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry Entry of the feed
	 * @return string URL of the player or an empty string when there is none
	 */
	private static function getVideoPlayer(DOMXPath $xpath, DOMNode $entry): string
	{
		$player = XML::getFirstNodeValue($xpath, "media:player/@url|media:content[not(@medium) or @medium='video']/media:player/@url", $entry);

		return $player !== XML::getFirstNodeValue($xpath, 'link/text()', $entry) ? $player : '';
	}

	/**
	 * Check if most entries of a feed contain a video player, single videos also appear in news feeds
	 *
	 * @param DOMXPath    $xpath
	 * @param DOMNodeList $entries Entries of the feed
	 * @return bool
	 */
	private static function hasVideoPlayers(DOMXPath $xpath, DOMNodeList $entries): bool
	{
		$videos = 0;
		foreach ($entries as $entry) {
			if (self::getVideoPlayer($xpath, $entry) !== '') {
				$videos++;
			}
		}

		return $videos * 2 > $entries->length;
	}

	/**
	 * Fetch the enclosures of a feed entry. In a podcast, an item with an audio, video or HLS enclosure is an episode.
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry   Entry of the feed
	 * @param string   $atomns  Namespace prefix of Atom
	 * @param array    $podcast Channel data of the podcast, empty when the feed isn't a podcast
	 * @param array    $item    Post that is created from the entry
	 * @return array Attachments, "true" when the entry is an episode and the post type of the episode
	 */
	private static function getEnclosures(DOMXPath $xpath, DOMNode $entry, string $atomns, array $podcast, array $item): array
	{
		$attachments = [];
		$episode     = false;
		$episodeType = Item::PT_AUDIO;

		$enclosures = $xpath->query("enclosure|$atomns:link[@rel='enclosure']", $entry);
		if (!empty($enclosures)) {
			foreach ($enclosures as $enclosure) {
				$href   = '';
				$length = null;
				$type   = null;

				foreach ($enclosure->attributes as $attribute) {
					if (in_array($attribute->name, ['url', 'href'])) {
						$href = $attribute->textContent;
					} elseif ($attribute->name == 'length') {
						$length = (int) $attribute->textContent;
					} elseif ($attribute->name == 'type') {
						$type = $attribute->textContent;
					}
				}

				if (!empty($href)) {
					$attachment = ['uri-id' => -1, 'type' => PostMedia::TYPE_UNKNOWN, 'url' => $href, 'mimetype' => $type, 'size' => $length];

					// In a podcast, an item with an audio, video or HLS enclosure is an episode
					$mediaType = !empty($podcast) && !$episode && !empty($type) ? Post\Media::getType($type) : PostMedia::TYPE_UNKNOWN;
					if (in_array($mediaType, [PostMedia::TYPE_AUDIO, PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS])) {
						// A video in an alternate enclosure has got precedence over the audio file, HLS is preferred over video files
						if ($mediaType !== PostMedia::TYPE_HLS) {
							$attachment = array_merge($attachment, self::getAlternateVideo($xpath, $entry, $mediaType === PostMedia::TYPE_VIDEO));
						}
						$episode     = true;
						$episodeType = str_starts_with((string) $attachment['mimetype'], 'audio/') ? Item::PT_AUDIO : Item::PT_VIDEO;
						$attachment  = array_merge($attachment, self::getEpisodeMedia($xpath, $entry, $podcast, $item));
						DI::logger()->debug('Podcast episode detected', ['uri' => $item['uri'], 'enclosure' => $href, 'media' => $attachment['url'], 'mimetype' => $attachment['mimetype'], 'preview' => $attachment['preview'] ?? '']);
					}

					$attachment = Post\Media::fetchAdditionalData($attachment);

					// By now we separate the visible media types (audio, video, image) from the rest
					// In the future we should try to avoid the DOCUMENT type and only use the real one - but not in the RC phase.
					if (!in_array($attachment['type'], [PostMedia::TYPE_AUDIO, PostMedia::TYPE_IMAGE, PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS])) {
						$attachment['type'] = PostMedia::TYPE_DOCUMENT;
					}
					$attachments[] = $attachment;
				}
			}
		}

		return [$attachments, $episode, $episodeType];
	}

	/**
	 * Add the keywords of a podcast episode to the categories
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry   Item of the episode
	 * @param array    $taglist Categories of the episode
	 * @return array Categories and keywords
	 */
	private static function addEpisodeKeywords(DOMXPath $xpath, DOMNode $entry, array $taglist): array
	{
		foreach (explode(',', XML::getFirstNodeValue($xpath, 'itunes:keywords/text()', $entry)) as $keyword) {
			if (trim($keyword) !== '') {
				$taglist[] = trim($keyword);
			}
		}

		return array_unique($taglist);
	}

	/**
	 * Podcast episodes always keep their title, the show notes are the body
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry Item of the episode
	 * @return string
	 */
	private static function getEpisodeBody(DOMXPath $xpath, DOMNode $entry): string
	{
		$body = trim(XML::getFirstNodeValue($xpath, 'content:encoded', $entry));
		if (empty($body)) {
			$body = trim(XML::getFirstNodeValue($xpath, 'description', $entry));
		}
		if (empty($body)) {
			$body = trim(XML::getFirstNodeValue($xpath, 'itunes:summary', $entry));
		}

		return $body;
	}

	/**
	 * Set the sensitivity and the language of a podcast episode
	 *
	 * @param DOMXPath $xpath
	 * @param DOMNode  $entry   Item of the episode
	 * @param array    $podcast Channel data of the podcast
	 * @param array    $item    Post that is created from the episode
	 * @return array Post
	 */
	private static function setEpisodeProperties(DOMXPath $xpath, DOMNode $entry, array $podcast, array $item): array
	{
		$explicit          = XML::getFirstNodeValue($xpath, 'itunes:explicit/text()', $entry);
		$item['sensitive'] = ($explicit !== '') ? self::isExplicit($explicit) : $podcast['explicit'];

		if (!empty($podcast['language'])) {
			$item['transmitted-languages'] = [$podcast['language']];
		}

		return $item;
	}

	/**
	 * Check the value of the "itunes:explicit" element
	 *
	 * @param string $explicit Element value, e.g. "true", "yes", "false", "no" or "clean"
	 * @return bool
	 */
	private static function isExplicit(string $explicit): bool
	{
		return in_array(strtolower(trim($explicit)), ['true', 'yes', 'explicit']);
	}

	/**
	 * Check a boolean attribute of the Podcasting 2.0 extension
	 *
	 * @param string $value Attribute value
	 * @return bool
	 */
	private static function isTrue(string $value): bool
	{
		return in_array(strtolower(trim($value)), ['true', 'yes', '1']);
	}

	/**
	 * Return the hostname out of a variety of provided URL
	 *
	 * @param array $item
	 * @param string|null $guid
	 * @param string|null $basepath
	 * @return string
	 */
	private static function getHostname(array $item, ?string $guid = null, ?string $basepath = null): string
	{
		$host = parse_url((string) $item['plink'], PHP_URL_HOST);
		if (!empty($host)) {
			return $host;
		}

		$host = parse_url((string) $item['uri'], PHP_URL_HOST);
		if (!empty($host)) {
			return $host;
		}

		$host = parse_url((string) $guid, PHP_URL_HOST);
		if (!empty($host)) {
			return $host;
		}

		$host = parse_url((string) $item['author-link'], PHP_URL_HOST);
		if (!empty($host)) {
			return $host;
		}

		return parse_url((string) $basepath, PHP_URL_HOST);
	}
	/**
	 * Automatically adjust the poll frequency according to the post frequency
	 *
	 * @param array $contact Contact array
	 * @param array $creation_dates
	 * @return void
	 */
	private static function adjustPollFrequency(array $contact, array $creation_dates)
	{
		if ($contact['network'] != Protocol::FEED) {
			DI::logger()->info('Contact is no feed, skip.', ['id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url'], 'network' => $contact['network']]);
			return;
		}

		$interval_priority = 0;

		if (count($creation_dates) === 1) {
			// Some feeds only contain their newest entry, so the entries that had been stored before are added to calculate the post frequency
			$condition = [
				"`uid` = ? AND `contact-id` = ? AND `gravity` = ? AND `created` > ?",
				$contact['uid'], $contact['id'], Item::GRAVITY_PARENT, DateTimeFormat::utc('now - 30 days'),
			];
			$recent = array_column(DBA::selectToArray('post-user', ['created'], $condition, ['order' => ['created' => true]]), 'created');

			// The post frequency is calculated with the entries of the last seven days
			$week   = DateTimeFormat::utc('now - 7 days');
			$stored = array_values(array_filter($recent, fn ($created): bool => $created > $week));

			// Posts that had been published between two polls are missing, so the typical interval between the latest posts is a hint for a higher post frequency.
			// The second shortest interval is used, so that a short interval only counts when it occurs more than once.
			// Two posts that had been published shortly after each other once don't increase the poll frequency for a long time then.
			$interval_priority = self::getIntervalPriority(array_merge($creation_dates, array_slice($recent, 0, 10)), time());

			$creation_dates = array_values(array_unique(array_merge($creation_dates, $stored)));
			DI::logger()->info('Feed contains a single entry, stored entries are added', ['dates' => $creation_dates, 'interval-priority' => $interval_priority, 'id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
		}

		if (!empty($creation_dates)) {
			// Count the post frequency and the earliest and latest post date
			$frequency   = [];
			$oldest      = time();
			$newest      = 0;
			$newest_date = '';

			foreach ($creation_dates as $date) {
				$timestamp = strtotime((string) $date);
				$day       = intdiv($timestamp, 86400);
				$hour      = $timestamp % 86400;

				// Only have a look at values from the last seven days
				if (((time() / 86400) - $day) < 7) {
					if (empty($frequency[$day])) {
						$frequency[$day] = ['count' => 1, 'low' => $hour, 'high' => $hour];
					} else {
						++$frequency[$day]['count'];
						if ($frequency[$day]['low'] > $hour) {
							$frequency[$day]['low'] = $hour;
						}
						if ($frequency[$day]['high'] < $hour) {
							$frequency[$day]['high'] = $hour;
						}
					}
				}
				if ($oldest > $day) {
					$oldest = $day;
				}

				if ($newest < $day) {
					$newest      = $day;
					$newest_date = $date;
				}
			}

			if (count($creation_dates) == 1) {
				// Without other stored entries the age of the entry is the only hint how often the feed is updated
				$age      = time() - strtotime((string) $newest_date);
				$priority = self::getPriorityByInterval($age);
				DI::logger()->info('Feed contains a single entry, priority calculated by its age', ['priority' => $priority, 'age' => $age, 'newest' => $newest_date, 'id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
			}

			if (empty($priority) && (((time() / 86400) - $newest) > 730)) {
				DI::logger()->info('Feed had not posted for two years, switching to monthly polling', ['newest' => $newest_date, 'id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
				$priority = 10; // Poll every month
			}

			if (empty($priority) && (((time() / 86400) - $newest) > 365)) {
				DI::logger()->info('Feed had not posted for a year, switching to weekly polling', ['newest' => $newest_date, 'id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
				$priority = 9; // Poll every week
			}

			if (empty($priority) && empty($frequency)) {
				DI::logger()->info('Feed had not posted for at least a week, switching to daily polling', ['newest' => $newest_date, 'id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
				$priority = 8; // Poll once a day
			}

			if (empty($priority)) {
				// Calculate the highest "posts per day" value
				$max = 0;
				foreach ($frequency as $entry) {
					if (($entry['count'] == 1) || ($entry['high'] == $entry['low'])) {
						continue;
					}

					// We take the earliest and latest post day and interpolate the number of post per day
					// that would had been created with this post frequency

					// Assume at least four hours between oldest and newest post per day - should be okay for news outlets
					$duration = max($entry['high'] - $entry['low'], 14400);
					$ppd      = (86400 / $duration) * $entry['count'];
					if ($ppd > $max) {
						$max = $ppd;
					}
				}
				if ($max > 48) {
					$priority = 1; // Poll every quarter hour
				} elseif ($max > 24) {
					$priority = 2; // Poll half an hour
				} elseif ($max > 12) {
					$priority = 3; // Poll hourly
				} elseif ($max > 8) {
					$priority = 4; // Poll every two hours
				} elseif ($max > 4) {
					$priority = 5; // Poll every three hours
				} elseif ($max > 2) {
					$priority = 6; // Poll every six hours
				} else {
					$priority = 7; // Poll twice a day
				}
				DI::logger()->info('Calculated priority by the posts per day', ['priority' => $priority, 'max' => round($max, 2), 'id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
			}
		} else {
			DI::logger()->info('No posts, switching to daily polling', ['id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
			$priority = 8; // Poll once a day
		}

		// For feeds with a single entry, the second shortest interval between the latest stored posts can only increase the calculated poll frequency
		if (($interval_priority > 0) && ($interval_priority < $priority)) {
			$priority = $interval_priority;
		}

		if ($contact['rating'] != $priority) {
			DI::logger()->notice('Adjusting priority', ['old' => $contact['rating'], 'new' => $priority, 'id' => $contact['id'], 'uid' => $contact['uid'], 'url' => $contact['url']]);
			Contact::update(['rating' => $priority], ['id' => $contact['id']]);
		}
	}

	/**
	 * Get the priority (poll frequency) for a feed according to the second shortest interval between the given dates
	 *
	 * The interval is never shorter than the age of the newest post, so that feeds without recent posts are not polled too frequently.
	 *
	 * @param array $dates Dates in a format that is understood by strtotime()
	 * @param int   $now   Current time as a Unix timestamp
	 * @return int Priority, 0 if there are less than three different dates
	 */
	public static function getIntervalPriority(array $dates, int $now): int
	{
		$interval = self::getSecondShortestInterval($dates);
		if ($interval === 0) {
			return 0;
		}

		$newest = max(array_map(fn ($date): int => (int) strtotime((string) $date), $dates));

		return self::getPriorityByInterval(max($interval, $now - $newest));
	}

	/**
	 * Get the second shortest of the intervals between the given dates
	 *
	 * @param array $dates Dates in a format that is understood by strtotime()
	 * @return int Second shortest interval in seconds, 0 if there are less than three different dates
	 */
	public static function getSecondShortestInterval(array $dates): int
	{
		$timestamps = array_values(array_unique(array_filter(array_map(fn ($date): int => (int) strtotime((string) $date), $dates))));
		sort($timestamps);

		$intervals = [];
		for ($i = 1; $i < count($timestamps); $i++) {
			$intervals[] = $timestamps[$i] - $timestamps[$i - 1];
		}

		if (count($intervals) < 2) {
			return 0;
		}

		sort($intervals);

		return $intervals[1];
	}

	/**
	 * Get the priority (poll frequency) for a feed that posts in the given interval
	 *
	 * @param int $interval Interval in seconds
	 * @return int Priority
	 */
	public static function getPriorityByInterval(int $interval): int
	{
		if ($interval < 3600) {
			return 3; // Poll hourly
		} elseif ($interval < 7200) {
			return 4; // Poll every two hours
		} elseif ($interval < 10800) {
			return 5; // Poll every three hours
		} elseif ($interval < 21600) {
			return 6; // Poll every six hours
		} elseif ($interval < 43200) {
			return 7; // Poll twice a day
		}
		return 8; // Poll once a day
	}

	/**
	 * Get the poll interval for the given contact array
	 *
	 * @param array $contact
	 * @return int Poll interval in minutes
	 */
	public static function getPollInterval(array $contact): int
	{
		if (in_array($contact['network'], [Protocol::MAIL, Protocol::FEED])) {
			$ratings = [0, 3, 7, 8, 9, 10];
			if (DI::config()->get('system', 'adjust_poll_frequency') && ($contact['network'] == Protocol::FEED)) {
				$rating = $contact['rating'];
			} elseif (array_key_exists($contact['priority'], $ratings)) {
				$rating = $ratings[$contact['priority']];
			} else {
				$rating = -1;
			}
		} else {
			// Check once a week per default for all other networks
			$rating = 9;
		}

		// Check archived contacts or contacts with unsupported protocols once a month
		if ($contact['archive'] || in_array($contact['network'], [Protocol::ZOT, Protocol::PHANTOM])) {
			$rating = 10;
		}

		if ($rating < 0) {
			return 0;
		}
		/*
		 * Based on $contact['priority'], should we poll this site now? Or later?
		 */

		$min_poll_interval = max(1, DI::config()->get('system', 'min_poll_interval'));

		$poll_intervals = [$min_poll_interval, 15, 30, 60, 120, 180, 360, 720, 1440, 10080, 43200];

		//$poll_intervals = [$min_poll_interval . ' minute', '15 minute', '30 minute',
		//	'1 hour', '2 hour', '3 hour', '6 hour', '12 hour' ,'1 day', '1 week', '1 month'];

		return $poll_intervals[$rating];
	}

	/**
	 * Convert a tag array to a tag string
	 *
	 * @param array $tags
	 * @return string tag string
	 */
	private static function tagToString(array $tags): string
	{
		$tagstr = '';

		foreach ($tags as $tag) {
			if ($tagstr != '') {
				$tagstr .= ', ';
			}

			$tagstr .= '#[url=' . DI::baseUrl() . '/search?tag=' . urlencode((string) $tag) . ']' . $tag . '[/url]';
		}

		return $tagstr;
	}

	private static function titleIsBody(string $title, string $body): bool
	{
		$title = strip_tags($title);
		$title = trim($title);
		$title = html_entity_decode($title, ENT_QUOTES, 'UTF-8');
		$title = str_replace(["\n", "\r", "\t", " "], ['', '', '', ''], $title);

		$body = strip_tags($body);
		$body = trim($body);
		$body = html_entity_decode($body, ENT_QUOTES, 'UTF-8');
		$body = str_replace(["\n", "\r", "\t", " "], ['', '', '', ''], $body);

		if (strlen($title) < strlen($body)) {
			$body = substr($body, 0, strlen($title));
		}

		if (($title != $body) && (str_ends_with($title, '...'))) {
			$pos = strrpos($title, '...');
			if ($pos > 0) {
				$title = substr($title, 0, $pos);
				$body  = substr($body, 0, $pos);
			}
		}
		return ($title == $body);
	}

	/**
	 * Creates the Atom feed for a given nickname
	 *
	 * Supported filters:
	 * - activity (default): all the public posts
	 * - posts: all the public top-level posts
	 * - comments: all the public replies
	 *
	 * Updates the provided last_update parameter if the result comes from the
	 * cache or it is empty
	 *
	 * @param array   $owner       owner-view record of the feed owner
	 * @param string  $last_update Date of the last update
	 * @param integer $max_items   Number of maximum items to fetch
	 * @param string  $filter      Feed items filter (activity, posts or comments)
	 * @param boolean $nocache     Wether to bypass caching
	 *
	 * @return string Atom feed
	 * @throws HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function atom(array $owner, string $last_update, int $max_items = 300, string $filter = 'activity', bool $nocache = false)
	{
		$stamp = microtime(true);

		// Display events in the user's timezone
		if (strlen((string) $owner['timezone'])) {
			DI::appHelper()->setTimeZone($owner['timezone']);
		}

		$previous_created = $last_update;

		$check_date = empty($last_update) ? '' : DateTimeFormat::utc($last_update);
		$authorid   = Contact::getIdForURL($owner['url']);

		$condition = [
			"`uid` = ? AND `received` > ? AND NOT `deleted`
			AND ((`gravity` IN (?, ?) AND `wall`) OR (`gravity` = ? AND `verb` = ?))
			AND `origin` AND `private` != ? AND `visible` AND `parent-network` IN (?, ?, ?)
			AND `author-id` = ?",
			$owner['uid'], $check_date, Item::GRAVITY_PARENT, Item::GRAVITY_COMMENT,
			Item::GRAVITY_ACTIVITY, Activity::ANNOUNCE,
			Item::PRIVATE, Protocol::ACTIVITYPUB, Protocol::DFRN, Protocol::DIASPORA,
			$authorid,
		];

		if ($filter === 'comments') {
			$condition = DBA::mergeConditions($condition, ['gravity' => Item::GRAVITY_COMMENT]);
		} elseif ($filter === 'posts') {
			$condition = DBA::mergeConditions($condition, ['gravity' => [Item::GRAVITY_PARENT, Item::GRAVITY_ACTIVITY]]);
		}

		$params = ['order' => ['received' => true], 'limit' => $max_items];

		$ret = Post::selectOrigin(Item::DELIVER_FIELDLIST, $condition, $params);

		$items = Post::toArray($ret);

		$reshares = [];
		foreach ($items as $index => $item) {
			if ($item['verb'] == Activity::ANNOUNCE) {
				$reshares[$item['thr-parent-id']] = $index;
			}
		}

		if (!empty($reshares)) {
			$posts = Post::selectToArray(Item::DELIVER_FIELDLIST, ['uri-id' => array_keys($reshares), 'uid' => $owner['uid']]);
			foreach ($posts as $post) {
				$items[$reshares[$post['uri-id']]] = $post;
			}
		}

		$doc = new DOMDocument('1.0', 'utf-8');

		$doc->formatOutput = true;

		$root = self::addHeader($doc, $owner, $filter);

		foreach ($items as $item) {
			$entry = self::noteEntry($doc, $item, $owner);
			$root->appendChild($entry);

			if ($last_update < $item['created']) {
				$last_update = $item['created'];
			}
		}

		$feeddata = trim($doc->saveXML());

		DI::logger()->info('Feed duration', ['seconds' => number_format(microtime(true) - $stamp, 3), 'nick' => $owner['nickname'], 'filter' => $filter, 'created' => $previous_created]);

		return $feeddata;
	}

	/**
	 * Adds the header elements to the XML document
	 *
	 * @param DOMDocument $doc       XML document
	 * @param array       $owner     Contact data of the poster
	 * @param string      $filter    The related feed filter (activity, posts or comments)
	 *
	 * @return DOMElement Header root element
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function addHeader(DOMDocument $doc, array $owner, string $filter): DOMElement
	{
		$root = $doc->createElementNS(ActivityNamespace::ATOM1, 'feed');
		$doc->appendChild($root);
		$root->setAttribute("xmlns:thr", ActivityNamespace::THREAD);

		$title   = '';
		$selfUri = '/feed/' . $owner['nick'] . '/';
		switch ($filter) {
			case 'activity':
				$title = DI::l10n()->t('%s\'s timeline', $owner['name']);
				$selfUri .= $filter;
				break;
			case 'posts':
				$title = DI::l10n()->t('%s\'s posts', $owner['name']);
				break;
			case 'comments':
				$title = DI::l10n()->t('%s\'s comments', $owner['name']);
				$selfUri .= $filter;
				break;
		}

		$attributes = ['uri' => 'https://friendi.ca', 'version' => App::version() . '-' . DB_UPDATE_VERSION];
		XML::addElement($doc, $root, 'generator', App::PLATFORM, $attributes);
		XML::addElement($doc, $root, 'id', DI::baseUrl() . '/profile/' . $owner['nick']);
		XML::addElement($doc, $root, 'title', $title);
		XML::addElement($doc, $root, 'subtitle', sprintf("Updates from %s on %s", $owner['name'], DI::config()->get('config', 'sitename')));
		XML::addElement($doc, $root, 'logo', User::getAvatarUrl($owner, Proxy::SIZE_SMALL));
		XML::addElement($doc, $root, 'updated', DateTimeFormat::utcNow(DateTimeFormat::ATOM));

		$author = self::addAuthor($doc, $owner);
		$root->appendChild($author);

		$attributes = ['href' => $owner['url'], 'rel' => 'alternate', 'type' => 'text/html'];
		XML::addElement($doc, $root, 'link', '', $attributes);

		$attributes = ['href' => DI::baseUrl() . $selfUri, 'rel' => 'self', 'type' => 'application/atom+xml'];
		XML::addElement($doc, $root, 'link', '', $attributes);

		return $root;
	}

	/**
	 * Adds the author element to the XML document
	 *
	 * @param DOMDocument $doc          XML document
	 * @param array       $owner        Contact data of the poster
	 * @return DOMElement author element
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function addAuthor(DOMDocument $doc, array $owner): DOMElement
	{
		$author = $doc->createElement('author');
		XML::addElement($doc, $author, 'uri', $owner['url']);
		XML::addElement($doc, $author, 'name', $owner['nick']);
		XML::addElement($doc, $author, 'email', $owner['addr']);

		return $author;
	}

	/**
	 * Adds a regular entry element
	 *
	 * @param DOMDocument $doc       XML document
	 * @param array       $item      Data of the item that is to be posted
	 * @param array       $owner     Contact data of the poster
	 * @return DOMElement Entry element
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function noteEntry(DOMDocument $doc, array $item, array $owner): DOMElement
	{
		if (($item['gravity'] != Item::GRAVITY_PARENT) && (Strings::normaliseLink($item['author-link']) != Strings::normaliseLink($owner['url']))) {
			DI::logger()->info('Feed entry author does not match feed owner', ['owner' => $owner['url'], 'author' => $item['author-link']]);
		}

		$entry = self::entryHeader($doc, $owner, $item, false);

		self::entryContent($doc, $entry, $item, self::getTitle($item), '', true);

		self::entryFooter($doc, $entry, $item, $owner);

		return $entry;
	}

	/**
	 * Adds elements to the XML document
	 *
	 * @param DOMDocument $doc       XML document
	 * @param \DOMElement $entry     Entry element where the content is added
	 * @param array       $item      Data of the item that is to be posted
	 * @param string      $title     Title for the post
	 * @param string      $verb      The activity verb
	 * @param bool        $complete  Add the "status_net" element?
	 *
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function entryContent(DOMDocument $doc, DOMElement $entry, array $item, $title, string $verb = '', bool $complete = true): void
	{
		if ($verb == '') {
			$verb = self::constructVerb($item);
		}

		XML::addElement($doc, $entry, 'id', $item['uri']);
		XML::addElement($doc, $entry, 'title', html_entity_decode($title, ENT_QUOTES, 'UTF-8'));

		$body = Post\Media::addAttachmentsToBody($item['uri-id'], DI::contentItem()->addSharedPost($item));
		$body = Post\Media::addHTMLLinkToBody($item['uri-id'], $body);

		$body = BBCode::convertForUriId($item['uri-id'], $body, BBCode::ACTIVITYPUB);

		XML::addElement($doc, $entry, 'content', $body, ['type' => 'html']);

		XML::addElement(
			$doc,
			$entry,
			'link',
			'',
			[
				'rel'  => 'alternate', 'type' => 'text/html',
				'href' => DI::baseUrl() . '/display/' . $item['guid'],
			],
		);

		XML::addElement($doc, $entry, 'published', DateTimeFormat::utc($item['created'] . '+00:00', DateTimeFormat::ATOM));
		XML::addElement($doc, $entry, 'updated', DateTimeFormat::utc($item['edited'] . '+00:00', DateTimeFormat::ATOM));
	}

	/**
	 * Adds the elements at the foot of an entry to the XML document
	 *
	 * @param DOMDocument $doc       XML document
	 * @param object      $entry     The entry element where the elements are added
	 * @param array       $item      Data of the item that is to be posted
	 * @param array       $owner     Contact data of the poster
	 *
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function entryFooter(DOMDocument $doc, $entry, array $item, array $owner): void
	{
		$mentioned = [];

		if ($item['gravity'] != Item::GRAVITY_PARENT) {
			$parent = Post::selectFirst(['guid', 'author-link', 'owner-link'], ['id' => $item['parent']]);

			$thrparent = Post::selectFirst(['guid', 'author-link', 'owner-link', 'plink'], ['uid' => $owner['uid'], 'uri' => $item['thr-parent']]);

			if (DBA::isResult($thrparent)) {
				$mentioned[$thrparent['author-link']] = $thrparent['author-link'];
				$mentioned[$thrparent['owner-link']]  = $thrparent['owner-link'];
				$parent_plink                         = $thrparent['plink'];
			} elseif (DBA::isResult($parent)) {
				$mentioned[$parent['author-link']] = $parent['author-link'];
				$mentioned[$parent['owner-link']]  = $parent['owner-link'];
				$parent_plink                      = DI::baseUrl() . '/display/' . $parent['guid'];
			} else {
				DI::logger()->notice('Missing parent and thr-parent for child item', ['item' => $item]);
			}

			if (isset($parent_plink)) {
				$attributes = [
					'ref'  => $item['thr-parent'],
					'href' => $parent_plink,
				];
				XML::addElement($doc, $entry, 'thr:in-reply-to', '', $attributes);

				$attributes = [
					'rel'  => 'related',
					'href' => $parent_plink,
				];
				XML::addElement($doc, $entry, 'link', '', $attributes);
			}
		}

		// uri-id isn't present for follow entry pseudo-items
		$tags = Tag::getByURIId($item['uri-id'] ?? 0);
		foreach ($tags as $tag) {
			$mentioned[$tag['url']] = $tag['url'];
		}

		foreach ($tags as $tag) {
			if ($tag['type'] == Tag::HASHTAG) {
				XML::addElement($doc, $entry, 'category', '', ['term' => $tag['name']]);
			}
		}

		self::getAttachment($doc, $entry, $item);
	}

	/**
	 * Fetch or create title for feed entry
	 *
	 * @param array $item
	 * @return string title
	 */
	private static function getTitle(array $item): string
	{
		if ($item['title'] != '') {
			return BBCode::convertForUriId($item['uri-id'], $item['title'], BBCode::ACTIVITYPUB);
		}

		// Fetch information about the post
		$media = Post\Media::getByURIId($item['uri-id'], [PostMedia::TYPE_HTML]);
		if (!empty($media) && !empty($media[0]['name']) && ($media[0]['name'] != $media[0]['url'])) {
			return $media[0]['name'];
		}

		// If no bookmark is found then take the first line
		// Remove the share element before fetching the first line
		$title = trim((string) preg_replace("/\[share.*?\](.*?)\[\/share\]/ism", "\n$1\n", (string) $item['body']));

		$title   = BBCode::toPlaintext($title) . "\n";
		$pos     = strpos($title, "\n");
		$trailer = '';
		if (($pos == 0) || ($pos > 100)) {
			$pos     = 100;
			$trailer = '...';
		}

		return substr($title, 0, $pos) . $trailer;
	}

	private static function formatBody(string $body, string $basepath): string
	{
		if (!HTML::isHTML($body)) {
			$html = BBCode::convert($body, false, BBCode::EXTERNAL);
			if ($body != $html) {
				DI::logger()->debug('Body contained no HTML', ['original' => $body, 'converted' => $html]);
				$body = $html;
			}
		}

		$body = HTML::toBBCode($body, $basepath);

		// Remove tracking pixels
		return preg_replace("/\[img=1x1\]([^\[\]]*)\[\/img\]/Usi", '', $body);
	}

	private static function replaceBodyWithTitle(string $body, string $title): bool
	{
		// Replace the content when the title is longer than the body
		$replace = (strlen($title) > strlen($body));

		// Replace it, when there is an image in the body
		if (strstr($body, '[/img]')) {
			$replace = true;
		}

		// Replace it, when there is a link in the body
		if (strstr($body, '[/url]')) {
			$replace = true;
		}
		return $replace;
	}

	/**
	 * Adds attachment data to the XML document
	 *
	 * @param DOMDocument $doc  XML document
	 * @param DOMElement  $root XML root element where the hub links are added
	 * @param array       $item Data of the item that is to be posted
	 * @return void
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function getAttachment(DOMDocument $doc, DOMElement $root, array $item)
	{
		foreach (Post\Media::getByURIId($item['uri-id'], [PostMedia::TYPE_AUDIO, PostMedia::TYPE_IMAGE, PostMedia::TYPE_VIDEO, PostMedia::TYPE_DOCUMENT, PostMedia::TYPE_TORRENT]) as $attachment) {
			$attributes = ['rel' => 'enclosure',
				'href'              => $attachment['url'],
				'type'              => $attachment['mimetype']];

			if (!empty($attachment['size'])) {
				$attributes['length'] = intval($attachment['size']);
			}
			if (!empty($attachment['description'])) {
				$attributes['title'] = $attachment['description'];
			}

			XML::addElement($doc, $root, 'link', '', $attributes);
		}
	}

	/**
	 * @TODO Picture attachments should look like this:
	 *	<a href="https://status.pirati.ca/attachment/572819" title="https://status.pirati.ca/file/heluecht-20151202T222602-rd3u49p.gif"
	 *	class="attachment thumbnail" id="attachment-572819" rel="nofollow external">https://status.pirati.ca/attachment/572819</a>
	 */

	/**
	 * Returns the given activity if present - otherwise returns the "post" activity
	 *
	 * @param array $item Data of the item that is to be posted
	 * @return string activity
	 */
	private static function constructVerb(array $item): string
	{
		if (!empty($item['verb'])) {
			return $item['verb'];
		}

		return Activity::POST;
	}

	/**
	 * Adds a header element to the XML document
	 *
	 * @param DOMDocument $doc      XML document
	 * @param array       $owner    Contact data of the poster
	 * @param array       $item
	 * @param bool        $toplevel Is it for en entry element (false) or a feed entry (true)?
	 * @return DOMElement The entry element where the elements are added
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function entryHeader(DOMDocument $doc, array $owner, array $item, bool $toplevel): DOMElement
	{
		if (!$toplevel) {
			$entry = $doc->createElement('entry');

			if ($owner['contact-type'] == Contact::TYPE_COMMUNITY) {
				$entry->setAttribute('xmlns:activity', ActivityNamespace::ACTIVITY);

				$contact = Contact::getByURL($item['author-link']) ?: $owner;
				$contact['nickname'] ??= $contact['nick'];
				$author = self::addAuthor($doc, $contact);
				$entry->appendChild($author);
			}
		} else {
			$entry = $doc->createElementNS(ActivityNamespace::ATOM1, 'entry');

			$entry->setAttribute('xmlns:thr', ActivityNamespace::THREAD);
			$entry->setAttribute('xmlns:poco', ActivityNamespace::POCO);

			$author = self::addAuthor($doc, $owner);
			$entry->appendChild($author);
		}

		return $entry;
	}
}
