<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Settings\Profile;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Page;
use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Content\ProfileTheme\ThemeOptions;
use Friendica\Content\ProfileTheme\ThemeUrls;
use Friendica\Content\ProfileTheme\TumblrThemeParser;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\Photo;
use Friendica\Model\User;
use Friendica\Module\BaseSettings;
use Friendica\Module\Response;
use Friendica\Navigation\SystemMessages;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Security\FormSecurityToken;
use Friendica\Util\Profiler;
use Friendica\Util\Strings;
use Psr\Log\LoggerInterface;

/**
 * Selection, upload and options of the theme for https://domain.tld/~username
 *
 * @phpstan-import-type Option from \Friendica\Content\ProfileTheme\TumblrTheme
 */
class Theme extends BaseSettings
{
	private const PATH       = 'settings/profile/theme';
	private const FORM_TOKEN = 'settings_profile_theme';
	private const MAX_SIZE   = 512 * 1024;

	public function __construct(
		private readonly Themes $themes,
		private readonly ThemeOptions $themeOptions,
		private readonly TumblrThemeParser $parser,
		private readonly ThemeUrls $urls,
		private readonly FormSecurityToken $formSecurityToken,
		private readonly SystemMessages $systemMessages,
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
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		if (!$this->formSecurityToken->isRequestValid($request, $this->server, self::FORM_TOKEN)) {
			$this->systemMessages->addNotice($this->formSecurityToken->getErrorMessage());
			$this->baseUrl->redirect(self::PATH);
		}

		if (isset($request['options_theme'])) {
			$this->saveOptions($uid, $request);
			$this->baseUrl->redirect(self::PATH);
		}

		$upload = $_FILES['themefile'] ?? ['error' => UPLOAD_ERR_NO_FILE];
		if ($upload['error'] !== UPLOAD_ERR_NO_FILE) {
			$this->upload($uid, $upload);
			$this->baseUrl->redirect(self::PATH);
		}

		if ($this->getRequestValue($request, 'delete_own', false)) {
			$this->themes->deleteOwn($uid);
		}

		// The deleted theme doesn't exist anymore, selecting it switches the theme off
		$this->themes->select($uid, $this->getRequestValue($request, 'theme', ''));
		$this->systemMessages->addInfo($this->t('Settings updated.'));
		$this->baseUrl->redirect(self::PATH);
	}

	protected function content(array $request = []): string
	{
		parent::content();

		$uid    = $this->session->getLocalUserId();
		$hasOwn = $this->themes->hasOwn($uid);
		$theme  = $this->themes->getSelected($uid);

		$options = ['' => $this->t('No theme, show the regular profile')];
		foreach ($this->themes->getProvided() as $name) {
			$options[$name] = ucfirst(strtr($name, '-_', '  '));
		}
		if ($hasOwn) {
			$options[Themes::OWN] = $this->t('My uploaded theme');
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('settings/profile/theme.tpl'), [
			'$form_security_token' => $this->formSecurityToken->create(self::FORM_TOKEN),
			'$title'               => $this->t('Blog Theme'),
			'$description'         => $this->t('A theme displays your public posts as a blog. Your regular profile page doesn\'t change.'),
			'$url'                 => $this->urls->getHome($this->session->getLocalUserNickname()),
			'$theme'               => ['theme', $this->t('Theme'), $theme, '', $options],
			'$upload_label'        => $this->t('Upload your own theme'),
			'$upload_help'         => $this->t('HTML file of a Tumblr theme, up to %s. It replaces your previously uploaded theme and is used immediately. Scripts and forms in the theme don\'t work.', Strings::formatBytes(self::MAX_SIZE)),
			'$delete_own'          => $hasOwn ? ['delete_own', $this->t('Delete my uploaded theme'), false, ''] : [],
			'$submit'              => $this->t('Save Settings'),
			'$options_title'       => $this->t('Options of the theme'),
			'$options_help'        => $this->t('The theme defines these options and their names.'),
			'$options_theme'       => $theme,
			'$photos'              => $this->t('Photos'),
			'$photos_help'         => $this->t('select a photo from your photo albums'),
			'$image_help'          => $this->t('Images that you upload here become public when you save the options, otherwise your visitors could not see them.'),
			'$groups'              => $theme !== '' ? $this->getOptionGroups($uid) : [],
			'$reset'               => ['reset', $this->t('Reset all options to the values of the theme'), false, ''],
		]);
	}

	/**
	 * @return list<array{title: string, options: list<array>}>
	 */
	private function getOptionGroups(int $uid): array
	{
		$theme  = $this->parser->parse($this->themes->getHtml($uid));
		$values = $this->themeOptions->getChanged($theme, $this->themes->getOptions($uid));

		$groups = [
			'text'   => ['title' => $this->t('Texts and links'), 'options' => []],
			'image'  => ['title' => $this->t('Images'), 'options' => []],
			'color'  => ['title' => $this->t('Colors'), 'options' => []],
			'layout' => ['title' => $this->t('Layout'), 'options' => []],
		];

		foreach ($this->themeOptions->getEditable($theme) as $key => $option) {
			$group = isset($groups[$option['type']]) ? $option['type'] : 'layout';
			$value = $this->themeOptions->normalize($option, $values[$key] ?? $option['default']);

			$groups[$group]['options'][] = [
				'type'  => $option['type'],
				'input' => preg_match('/^#[0-9a-f]{6}$/D', $value) && $option['type'] === 'color' ? 'color' : 'text',
				'field' => [$this->getFieldName($key), $option['name'], $value, '', $option['type'] === 'select' ? $option['choices'] : ''],
			];
		}

		return array_values(array_filter($groups, fn (array $group): bool => $group['options'] !== []));
	}

	/**
	 * The names of the options can contain any character
	 */
	private function getFieldName(string $key): string
	{
		return 'option_' . md5($key);
	}

	private function saveOptions(int $uid, array $request): void
	{
		$selected = $this->themes->getSelected($uid);
		if ($selected === '' || $request['options_theme'] !== $selected) {
			$this->systemMessages->addNotice($this->t('The theme has been changed in the meantime. The options were not saved.'));
			return;
		}

		if ($this->getRequestValue($request, 'reset', false)) {
			$this->themes->saveOptions($uid, $selected, []);
			$this->systemMessages->addInfo($this->t('Settings updated.'));
			return;
		}

		$theme  = $this->parser->parse($this->themes->getHtml($uid));
		$values = $this->themes->getOptions($uid);
		foreach ($this->themeOptions->getEditable($theme) as $key => $option) {
			$value = $request[$this->getFieldName($key)] ?? null;
			if (!is_string($value)) {
				continue;
			}

			// The values of a list have to match exactly
			if ($option['type'] !== 'select') {
				$value = str_replace("\r\n", "\n", trim($value));
			}

			if ($this->themeOptions->isValid($option, $value)) {
				$values[$key] = $value;
				if ($option['type'] === 'image' && $value !== '') {
					$this->publishPhoto($uid, $value, $option['name']);
				}
			} else {
				$this->systemMessages->addNotice($this->t('The value for "%s" is invalid and was not saved.', $option['name']));
			}
		}

		$this->themes->saveOptions($uid, $selected, $this->themeOptions->getChanged($theme, $values));
		$this->systemMessages->addInfo($this->t('Settings updated.'));
	}

	/**
	 * Uploaded photos are only visible for their owner until they are used in a post. For the blog they have to be public.
	 */
	private function publishPhoto(int $uid, string $url, string $optionName): void
	{
		$photo = ['resource-id' => Photo::ridFromURI($url), 'uid' => $uid];
		if ($photo['resource-id'] === '' || !Photo::exists($photo)) {
			return;
		}

		$public = ['allow_cid' => '', 'allow_gid' => '', 'deny_cid' => '', 'deny_gid' => ''];
		if (Photo::exists($photo + $public)) {
			return;
		}

		$onlyOwner = ['allow_cid' => '<' . User::getOwnerDataById($uid)['id'] . '>'] + $public;
		if (Photo::exists($photo + $onlyOwner)) {
			Photo::setPermissionForResource($photo['resource-id'], $uid, '', '', '', '');
			return;
		}

		// Photos that had been shared with selected contacts keep their permissions
		$this->systemMessages->addNotice($this->t('The photo for "%s" is not public, your visitors can\'t see it.', $optionName));
	}

	/**
	 * @param array $upload Entry of $_FILES
	 */
	private function upload(int $uid, array $upload): void
	{
		if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $upload['size'] > self::MAX_SIZE) {
			$this->systemMessages->addNotice($this->t('File exceeds size limit of %s', Strings::formatBytes(self::MAX_SIZE)));
			return;
		}

		if ($upload['error'] !== UPLOAD_ERR_OK) {
			$this->logger->notice('Theme upload failed', ['uid' => $uid, 'error' => $upload['error']]);
			$this->systemMessages->addNotice($this->t('File upload failed.'));
			return;
		}

		$html = (string) file_get_contents($upload['tmp_name']);
		if (!mb_check_encoding($html, 'UTF-8') || stripos($html, '{block:Posts') === false) {
			$this->systemMessages->addNotice($this->t('The file is not a Tumblr theme.'));
			return;
		}

		$this->themes->saveOwn($uid, $html);
		$this->themes->select($uid, Themes::OWN);
		$this->systemMessages->addInfo($this->t('Your theme has been uploaded.'));
	}
}
