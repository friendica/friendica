<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\Core\L10n;

/**
 * Renders a parsed Tumblr theme.
 *
 * The HTML of the theme is not sanitized, it can contain any script.
 * The page that delivers the result has to isolate it from the session of the visitor.
 *
 * @phpstan-import-type Node from TumblrTheme
 * @phpstan-import-type Scope from TumblrScopeBuilder
 */
final readonly class TumblrThemeRenderer
{
	/**
	 * Limits the size of the output and the time to create it, the limit is reached after about a second.
	 * Every character costs 1, the other costs correspond to the measured time.
	 */
	private const MAX_COST  = 10_000_000;
	private const NODE_COST = 40;
	private const DATE_COST = 8000;

	private const EMPTY_IMAGE = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

	public function __construct(private L10n $l10n) {}

	/**
	 * @param Scope                 $scope
	 * @param array<string, string> $values Values of the user for the theme options, the key is "type:name" in lower case
	 *
	 * @throws \OverflowException if nested blocks multiply the output beyond the limit
	 */
	public function render(TumblrTheme $theme, array $scope, array $values = []): string
	{
		$options = [];
		foreach ($theme->options as $key => $option) {
			$options[$key] = $this->resolveOption($option['type'], $values[$key] ?? $option['default'], $scope);
		}

		$scope['blocks'] += $this->buildConditions($options);

		$cost = 0;

		return $this->renderNodes($theme->nodes, [$scope], $options, [], $cost);
	}

	/**
	 * @param list<Node>            $nodes
	 * @param list<Scope>           $scopes  The innermost scope is the last one
	 * @param array<string, string> $options
	 * @param list<string>          $loops   Names of the lists that are currently rendered
	 */
	private function renderNodes(array $nodes, array $scopes, array $options, array $loops, int &$cost): string
	{
		$html = '';
		foreach ($nodes as $node) {
			if (is_array($node) && $node['type'] === 'block') {
				$html .= $this->renderBlock($node, $scopes, $options, $loops, $cost);
			} else {
				$text = is_string($node) ? $node : $this->renderTag($node, $scopes, $options, $cost);
				$cost += strlen($text);
				$html .= $text;
			}

			$cost += self::NODE_COST;
			if ($cost > self::MAX_COST) {
				throw new \OverflowException('The output of the theme is too large.');
			}
		}

		return $html;
	}

	/**
	 * @param array{type: string, name: string, length?: int, nodes: list<Node>} $block
	 * @param list<Scope>                                                         $scopes
	 * @param array<string, string>                                               $options
	 * @param list<string>                                                        $loops
	 */
	private function renderBlock(array $block, array $scopes, array $options, array $loops, int &$cost): string
	{
		$name    = $block['name'];
		$content = $this->find('blocks', $name, $scopes);

		// "IfNotShowTags" is the opposite of "IfShowTags"
		$content ??= str_starts_with($name, 'ifnot') && !$this->find('blocks', 'if' . substr($name, 5), $scopes);

		if (is_bool($content)) {
			return $content ? $this->renderNodes($block['nodes'], $scopes, $options, $loops, $cost) : '';
		}

		// A list inside of itself would multiply the output
		if (in_array($name, $loops, true)) {
			return '';
		}

		if ($name === 'jumppagination') {
			$content = $this->limitPages($content, $block['length'] ?? 5);
		}

		$html = '';
		foreach ($content as $scope) {
			$cost += self::NODE_COST;
			$html .= $this->renderNodes($block['nodes'], [...$scopes, $scope], $options, [...$loops, $name], $cost);
		}

		return $html;
	}

	/**
	 * @param list<Scope> $pages
	 *
	 * @return list<Scope> At most the given number of pages, the current page is in the middle
	 */
	private function limitPages(array $pages, int $length): array
	{
		$current = (int) array_search(true, array_map(fn (array $page): bool => $page['blocks']['currentpage'], $pages), true);
		$start   = max(0, min($current - intdiv($length, 2), count($pages) - $length));

		return array_slice($pages, $start, $length);
	}

	/**
	 * Creates blocks like "IfShowTags" for an option named "Show tags"
	 *
	 * @param array<string, string> $options
	 *
	 * @return array<string, bool>
	 */
	private function buildConditions(array $options): array
	{
		$conditions = [];
		foreach ($options as $key => $value) {
			[$type, $option] = explode(':', $key, 2);

			$name  = 'if' . strtolower(preg_replace('/[^a-z0-9]/i', '', $option));
			$isSet = $type === 'if' ? $value === '1' : !in_array($value, ['', self::EMPTY_IMAGE], true);

			$conditions[$name] = ($conditions[$name] ?? false) || $isSet;
		}

		return $conditions;
	}

	/**
	 * @param array{type: string, name: string, prefix?: string, text?: string} $tag
	 * @param list<Scope>                                        $scopes
	 * @param array<string, string>                              $options
	 */
	private function renderTag(array $tag, array $scopes, array $options, int &$cost): string
	{
		return match ($tag['type']) {
			'option' => $this->transform($tag['prefix'], $options[$tag['name']], $cost),
			'date'   => $this->renderDate($tag['name'], $scopes, $cost),
			'lang'   => $this->renderLanguageString($tag['name'], $scopes, $cost),
			default  => $this->renderVariable($tag['name'], $scopes, $cost) ?? $tag['text'] ?? '',
		};
	}

	/**
	 * @param list<Scope> $scopes
	 */
	private function renderVariable(string $name, array $scopes, int &$cost): ?string
	{
		$value = $this->findVariable($name, $scopes);
		if ($value === null && preg_match('/^(JSPlaintext|Plaintext|JS|URLEncoded|RGB)(.+)$/', $name, $matches)) {
			return $this->transform($matches[1], $this->findVariable($matches[2], $scopes) ?? '', $cost);
		}

		return $value;
	}

	/**
	 * @param list<Scope> $scopes
	 */
	private function renderDate(string $skeleton, array $scopes, int &$cost): string
	{
		$cost += self::DATE_COST;

		foreach (array_reverse($scopes) as $scope) {
			if (isset($scope['date'])) {
				return htmlspecialchars($this->l10n->formatDateTimeBySkeleton($scope['date'], $skeleton), ENT_QUOTES);
			}
		}

		return '';
	}

	/**
	 * Uses existing translations for common strings, unknown ones are displayed as they are.
	 * They can contain variables, for example "Posted by PostAuthorName".
	 *
	 * @param list<Scope> $scopes
	 */
	private function renderLanguageString(string $text, array $scopes, int &$cost): string
	{
		$cost += strlen($text);

		// The previous post or page is the newer one, but the previous day is the older one
		return match ($text) {
			'Newer',
			'Newer post',
			'Newer posts',
			'Previous post',
			'Previous page',
			'Next day' => $this->l10n->t('newer'),
			'Older',
			'Older post',
			'Older posts',
			'Next post',
			'Next page',
			'Previous day'     => $this->l10n->t('older'),
			'Back'             => $this->l10n->t('Back'),
			'Next'             => $this->l10n->t('Next'),
			'Navigate'         => $this->l10n->t('Navigation'),
			'No results found' => $this->l10n->t('No results.'),
			'Pages'            => $this->l10n->t('Pages'),
			'Search'           => $this->l10n->t('Search'),
			'Source'           => $this->l10n->t('Source'),
			'Tags'             => $this->l10n->t('Tags'),
			'Via'              => $this->l10n->t('via'),
			'Posts tagged Tag',
			'Showing posts tagged Tag',
			'TagResultCount posts tagged Tag',
			'Showing TagResultCount posts tagged Tag' => '#' . $this->findVariable('Tag', $scopes),
			'Viewing everything posted on Month DayOfMonth Year',
			'Posted on DayOfMonth Month Year' => $this->renderDate('yMMMMd', $scopes, $cost),
			'Posted on DayOfWeek Month DayOfMonth Year',
			'Posted on DayOfWeek DayOfMonth Month Year' => $this->renderDate('yMMMMEEEEd', $scopes, $cost),
			default                                     => preg_replace_callback(
				'/\b[A-Z][a-z]+[A-Z]\w*/',
				fn (array $matches): string => $this->findVariable($matches[0], $scopes) ?? $matches[0],
				$text,
			),
		};
	}

	/**
	 * Variables like "PhotoURL-500" fall back to "PhotoURL" when there is no value for the size
	 *
	 * @param list<Scope> $scopes
	 */
	private function findVariable(string $name, array $scopes): ?string
	{
		$name = strtolower($name);

		return $this->find('variables', $name, $scopes) ?? $this->find('variables', explode('-', $name)[0], $scopes);
	}

	/**
	 * @param list<Scope> $scopes
	 */
	private function find(string $kind, string $name, array $scopes): mixed
	{
		foreach (array_reverse($scopes) as $scope) {
			if (isset($scope[$kind][$name])) {
				return $scope[$kind][$name];
			}
		}

		return null;
	}

	/**
	 * @param Scope $scope
	 */
	private function resolveOption(string $type, string $value, array $scope): string
	{
		// The default can be a variable, for example "{TitleColor}"
		if (preg_match('/^\{([A-Za-z]+)\}$/', $value, $matches)) {
			$value = $this->findVariable($matches[1], [$scope]) ?? '';
		} elseif (in_array($type, ['text', 'image'], true)) {
			$value = htmlspecialchars($value, ENT_QUOTES);
		}

		return $type === 'image' && $value === '' ? self::EMPTY_IMAGE : $value;
	}

	private function transform(string $prefix, string $value, int &$cost): string
	{
		// The result can be much shorter than the processed text
		$cost += strlen($value);

		return match (strtolower($prefix)) {
			'plaintext'   => $this->toPlaintext($value),
			'js'          => $this->toJavaScript($value),
			'jsplaintext' => $this->toJavaScript($this->toPlaintext($value)),
			'urlencoded'  => rawurlencode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
			'rgb'         => $this->toRgb($value),
			default       => $value,
		};
	}

	private function toPlaintext(string $html): string
	{
		return htmlspecialchars(trim(strip_tags($html)), ENT_QUOTES, 'UTF-8', false);
	}

	private function toJavaScript(string $value): string
	{
		return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
	}

	private function toRgb(string $color): string
	{
		$hex = ltrim($color, '#');
		if (strlen($hex) === 3) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		return strlen($hex) === 6 && ctype_xdigit($hex) ? implode(',', array_map(hexdec(...), str_split($hex, 2))) : $color;
	}
}
