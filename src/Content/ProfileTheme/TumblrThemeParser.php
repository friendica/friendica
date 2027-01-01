<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

/**
 * Parses the HTML of a Tumblr theme.
 *
 * @see https://www.tumblr.com/docs/en/custom_themes
 *
 * @phpstan-import-type Node from TumblrTheme
 * @phpstan-import-type Option from TumblrTheme
 */
final readonly class TumblrThemeParser
{
	private const TAG_PATTERN = '~\{(?:'
		. '(?<close>/?)block:(?<block>[a-z0-9]+)(?<attributes>\s[^{}]*)?'
		. '|(?<prefix>JSPlaintext|Plaintext|JS|URLEncoded|RGB)?(?<option>(?:color|font|text|image|select):[^{}]+)'
		. '|lang:(?<lang>[^{}]+)'
		. '|date:(?<date>[a-z]+)'
		. '|(?<variable>[a-z0-9]+(?:-[a-z0-9]+)?)(?:\s+[a-z]+="[^{}]*)?\s*'
		. ')\}~i';

	// The values can contain HTML, but no other meta tag. This stops the search at quotes that are never closed.
	private const META_PATTERN      = '~<meta\b(?:"(?:[^"<]++|<(?!meta\b))*+"|\'(?:[^\'<]++|<(?!meta\b))*+\'|[^\'"<>]++)*+>~i';
	private const ATTRIBUTE_PATTERN = '~([a-z]+)\s*=\s*(?|"([^"]*)"|\'([^\']*)\')~i';

	// Links to pages that Friendica doesn't have, search fields and frames. An entry of a list is removed together with its content.
	private const UNSUPPORTED_PATTERN = '~<li\b[^<>]*>\s*('
		. '<a\b[^<>]*\shref\s*=\s*["\'](?:(?:/|\{BlogURL\}/?)(?:ask|submit|archive|random|likes)/?|(?:https?:)?//(?:www\.)?tumblr\.com/follow/[^"\'<>]*)["\'][^<>]*+>[^<]*+(?:<(?!/?a\b)[^<]*+)*+</a\s*>'
		. '|<form\b[^<>]*\saction\s*=\s*["\'](?:/|\{BlogURL\}/?)search\b[^<>]*+>[^<]*+(?:<(?!/?form\b)[^<]*+)*+</form\s*>'
		. '|<iframe\b[^<>]*+>[^<]*+(?:<(?!/?iframe\b)[^<]*+)*+</iframe\s*>'
		. ')\s*</li\s*>|(?1)~i';

	// Tumblr blogs have a host of their own, on Friendica these links would leave the blog
	private const LINK_PATTERN = '~(\bhref\s*=\s*["\'])/(?:(?<path>(?:post|tagged|day)/[^"\']*)|(?<feed>rss)|(?<image>image/[^"\']*)|(?:archive|random|mobile|search)?)/?(?=["\'])~i';

	// Several parts of a date next to each other, but not inside of an HTML tag where they are part of a URL or an attribute
	private const DATE_PATTERN = '~<[^<>]*+>(*SKIP)(*FAIL)|\{(?:DATE)\}(?:(?:[\s,.:/-]|&nbsp;|\b(?:at|on|of)\b)++\{(?:DATE)\}|\{(?:DayOfMonthSuffix|AmPm|CapitalAmPm)\})++~i';

	// Symbols of ICU, "j" is the hour in the format of the locale
	private const DATE_SYMBOLS = [
		'dayofmonth'          => 'd',
		'dayofmonthwithzero'  => 'd',
		'dayofweek'           => 'EEEE',
		'shortdayofweek'      => 'EEE',
		'month'               => 'MMMM',
		'shortmonth'          => 'MMM',
		'monthnumber'         => 'M',
		'monthnumberwithzero' => 'MM',
		'year'                => 'y',
		'shortyear'           => 'yy',
		'12hour'              => 'j',
		'12hourwithzero'      => 'j',
		'24hour'              => 'j',
		'24hourwithzero'      => 'j',
		'minutes'             => 'm',
		'seconds'             => 's',
	];

	public function parse(string $html): TumblrTheme
	{
		$html = preg_replace_callback(
			self::LINK_PATTERN,
			fn (array $match): string => $match[1] . match (true) {
				$match['feed'] !== null  => '{RSS}',
				$match['image'] !== null => '{PhotoURL-HighRes}',
				default                  => rtrim('{BlogURL}/' . $match['path'], '/'),
			},
			preg_replace(self::UNSUPPORTED_PATTERN, '', $html),
			flags: PREG_UNMATCHED_AS_NULL,
		);

		$html = preg_replace_callback(
			str_replace('DATE', implode('|', array_keys(self::DATE_SYMBOLS)), self::DATE_PATTERN),
			fn (array $match): string => $this->combineDate($match[0]),
			$html,
		);

		$options = $this->parseOptions($html);

		return new TumblrTheme($this->parseNodes($html, $options), $options);
	}

	/**
	 * Themes write dates in the English order. A single tag for the whole date allows to use the format of the visitor's language.
	 *
	 * @param string $html Parts of a date, for example "{Month} {DayOfMonth}, {Year}"
	 */
	private function combineDate(string $html): string
	{
		preg_match_all('/\{(\w+)\}/', $html, $matches);

		$symbols = [];
		foreach ($matches[1] as $name) {
			$symbol = self::DATE_SYMBOLS[strtolower($name)] ?? null;
			if ($symbol === null) {
				continue;
			}

			// These are different dates or the same one in different formats
			if (isset($symbols[$symbol[0]])) {
				return $html;
			}
			$symbols[$symbol[0]] = $symbol;
		}

		return count($symbols) > 1 ? '{date:' . implode('', $symbols) . '}' : $html;
	}

	/**
	 * @param array<string, Option> $options
	 *
	 * @return list<Node>
	 */
	private function parseNodes(string $html, array $options): array
	{
		preg_match_all(self::TAG_PATTERN, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

		$nodes    = [];
		$opened   = [];
		$position = 0;

		foreach ($matches as $match) {
			[$tag, $offset] = $match[0];

			// CSS like "a{color:red}" looks the same as an option
			if ($match['option'][0] !== null && !isset($options[$this->getOptionKey($match['option'][0])])) {
				continue;
			}

			if ($offset > $position) {
				$nodes[] = substr($html, $position, $offset - $position);
			}
			$position = $offset + strlen($tag);

			if ($match['block'][0] === null) {
				$nodes[] = $this->parseTag($tag, $match['prefix'][0] ?? '', $match['option'][0], $match['lang'][0], $match['date'][0], $match['variable'][0]);
				continue;
			}

			$name = strtolower($match['block'][0]);
			if ($match['close'][0] === '') {
				$opened[$name][] = [count($nodes), $match['attributes'][0] ?? ''];
				$nodes[]         = ['type' => 'open', 'name' => $name];
				continue;
			}

			// Closing tags without an open block are ignored
			while (!empty($opened[$name])) {
				[$start, $attributes] = array_pop($opened[$name]);
				// The marker is gone when a surrounding block had been closed before
				if (($nodes[$start] ?? null) === ['type' => 'open', 'name' => $name]) {
					// array_splice() would copy the whole list for each block
					$content = [];
					while (count($nodes) > $start + 1) {
						$content[] = array_pop($nodes);
					}
					array_pop($nodes);
					$node = ['type' => 'block', 'name' => $name, 'nodes' => $this->removeOpenMarkers(array_reverse($content))];
					if (preg_match('/\blength="(\d{1,3})"/i', $attributes, $length)) {
						$node['length'] = (int) $length[1];
					}
					$nodes[] = $node;
					break;
				}
			}
		}

		if ($position < strlen($html)) {
			$nodes[] = substr($html, $position);
		}

		return $this->removeOpenMarkers($nodes);
	}

	/**
	 * @return Node
	 */
	private function parseTag(string $tag, string $prefix, ?string $option, ?string $lang, ?string $date, ?string $variable): string|array
	{
		if ($option !== null) {
			return ['type' => 'option', 'name' => $this->getOptionKey($option), 'prefix' => $prefix];
		}

		if ($lang !== null) {
			// Tumblr numbers the variants of a text, for example "By PostAuthorName 2"
			return ['type' => 'lang', 'name' => preg_replace('/\s+\d+$/', '', trim($lang))];
		}

		if ($date !== null) {
			return ['type' => 'date', 'name' => $date];
		}

		if (preg_match('/^(?:[A-Z]|(?:12|24)Hour)/', (string) $variable)) {
			return ['type' => 'variable', 'name' => $variable];
		}

		// Some themes use names like "{description}", but it can also be CSS or JavaScript. This is kept if there is no such variable.
		return preg_match('/^[a-z]/', (string) $variable) ? ['type' => 'variable', 'name' => $variable, 'text' => $tag] : $tag;
	}

	/**
	 * Many themes contain blocks that are never closed. Their content is kept as if there was no block.
	 *
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	private function removeOpenMarkers(array $nodes): array
	{
		return array_values(array_filter($nodes, fn (string|array $node): bool => is_string($node) || $node['type'] !== 'open'));
	}

	/**
	 * @return array<string, Option>
	 */
	private function parseOptions(string $html): array
	{
		$options = [];

		preg_match_all(self::META_PATTERN, $html, $metas);
		foreach ($metas[0] as $meta) {
			preg_match_all(self::ATTRIBUTE_PATTERN, $meta, $matches);
			$attributes = array_map(
				fn (string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
				array_combine(array_map(strtolower(...), $matches[1]), $matches[2]),
			);

			if (!preg_match('/^(color|font|if|text|image|select):(.+)$/is', $attributes['name'] ?? '', $name)) {
				continue;
			}

			$type    = strtolower($name[1]);
			$key     = $this->getOptionKey($name[0]);
			$content = $attributes['content'] ?? '';

			// The first entry of a list is the default value
			$options[$key] ??= ['type' => $type, 'name' => trim($name[2]), 'default' => $content, 'choices' => []];
			if ($type === 'select') {
				$options[$key]['choices'][$content] = $attributes['title'] ?? $content;
			}
		}

		return $options;
	}

	/**
	 * Names are not case-sensitive, many themes declare "text:link url" and use "{text:Link URL}"
	 */
	private function getOptionKey(string $option): string
	{
		[$type, $name] = explode(':', $option, 2);

		return strtolower($type . ':' . trim($name));
	}
}
