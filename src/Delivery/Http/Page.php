<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Http;

use ArrayAccess;
use DOMDocument;
use DOMXPath;
use Friendica\App;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Text\HTML;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\Delivery\Theme\Theme;
use Friendica\Delivery\Theme\ThemeHelper;
use Friendica\DI;
use Friendica\Base\Event\FooterEvent;
use Friendica\Base\Event\HeadEvent;
use Friendica\Base\Event\PageContentTopEvent;
use Friendica\Base\Event\PageEndEvent;
use Friendica\Base\Util\Images;
use Friendica\Base\Util\Network;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Strings;
use GuzzleHttp\Psr7\Utils;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\MethodNotAllowedException;
use Friendica\Base\App\Mode;
use Friendica\Base\Network\HTTPException\ServiceUnavailableException;

/**
 * Contains the page specific environment variables for the current Page
 * - Contains all stylesheets
 * - Contains all footer-scripts
 * - Contains all page specific content (header, footer, content, ...)
 *
 * The run() method is the single point where the page will get printed to the screen
 */
class Page implements ArrayAccess
{
	/**
	 * @var string[] Fonts a user can select in the accessibility settings, each backed by view/fonts/accessibility/<name>.css
	 */
	public const ACCESSIBILITY_FONTS = ['opendyslexic', 'atkinson-hyperlegible', 'lexend', 'luciole', 'andika'];

	/**
	 * @var string[] Text spacings a user can select in the accessibility settings, each backed by view/accessibility/text-spacing-<name>.css
	 */
	public const ACCESSIBILITY_TEXT_SPACINGS = ['increased', 'large'];

	public const ACCESSIBILITY_ATTACHMENT_ICONS = ['monochrome', 'none'];

	/**
	 * @var array Contains all stylesheets, which should get loaded during page
	 */
	private $stylesheets = [];
	/**
	 * @var array Contains all scripts, which are added to the footer at last
	 */
	private $footerScripts = [];
	/**
	 * @var array The page content, which are showed directly
	 */
	private $page = [
		'aside'       => '',
		'bottom'      => '',
		'content'     => '',
		'footer'      => '',
		'htmlhead'    => '',
		'nav'         => '',
		'page_title'  => '',
		'right_aside' => '',
		'template'    => '',
		'title'       => '',
		'section'     => '',
		'module'      => '',
	];

	private $timestamp = 0;
	private $method    = '';
	private $module    = '';
	private $command   = '';

	/**
	 * @param string $basePath The Page basepath
	 */
	public function __construct(
		private readonly string $basePath,
		private readonly EventDispatcherInterface $eventDispatcher,
		private readonly ThemeHelper $themeHelper,
	) {
		$this->timestamp = microtime(true);
	}

	public function setLogging(string $method, string $module, string $command)
	{
		$this->method  = $method;
		$this->module  = $module;
		$this->command = $command;
	}

	public function logRuntime(IManageConfigValues $config, string $origin = '')
	{
		$ignore = $config->get('system', 'runtime_ignore');
		if (in_array($this->module, $ignore) || in_array($this->command, $ignore)) {
			return;
		}

		$signature = !empty($_SERVER['HTTP_SIGNATURE']);
		$load      = number_format(System::currentLoad(), 2);
		$runtime   = number_format(microtime(true) - $this->timestamp, 3);
		if ($runtime > $config->get('system', 'runtime_loglimit')) {
			DI::logger()->debug('Runtime', ['method' => $this->method, 'module' => $this->module, 'runtime' => $runtime, 'load' => $load, 'origin' => $origin, 'signature' => $signature, 'request' => $_SERVER['REQUEST_URI'] ?? '']);
		}
	}

	// ArrayAccess interface

	/**
	 * @inheritDoc
	 */
	#[\ReturnTypeWillChange]
	public function offsetExists($offset): bool
	{
		return isset($this->page[$offset]);
	}

	/**
	 * @inheritDoc
	 */
	#[\ReturnTypeWillChange]
	public function offsetGet($offset)
	{
		return $this->page[$offset] ?? null;
	}

	/**
	 * @inheritDoc
	 */
	#[\ReturnTypeWillChange]
	public function offsetSet($offset, $value): void
	{
		$this->page[$offset] = $value;
	}

	/**
	 * @inheritDoc
	 */
	#[\ReturnTypeWillChange]
	public function offsetUnset($offset): void
	{
		if (isset($this->page[$offset])) {
			unset($this->page[$offset]);
		}
	}

	/**
	 * Register a stylesheet file path to be included in the <head> tag of every page.
	 * Inclusion is done in App->initHead().
	 * The path can be absolute or relative to the Friendica installation base folder.
	 *
	 * @param string $path
	 * @param string $media
	 * @see Page::initHead()
	 */
	public function registerStylesheet(string $path, string $media = 'screen')
	{
		$path = Network::appendQueryParam($path, ['v' => App::version()]);

		if (mb_strpos($path, $this->basePath . DIRECTORY_SEPARATOR) === 0) {
			$path = mb_substr($path, mb_strlen($this->basePath . DIRECTORY_SEPARATOR));
		}

		$this->stylesheets[trim($path, '/')] = $media;
	}

	/**
	 * Initializes Page->page['htmlhead'].
	 *
	 * Includes:
	 * - Page title
	 * - Favicons
	 * - Registered stylesheets (through App->registerStylesheet())
	 * - Infinite scroll data
	 * - head.tpl template
	 *
	 * @param Arguments                   $args      The Friendica App Arguments
	 * @param L10n                        $l10n      The l10n language instance
	 * @param IManageConfigValues         $config    The Friendica configuration
	 * @param IManagePersonalConfigValues $pConfig   The Friendica personal configuration (for user)
	 * @param int                         $localUID  The local user id
	 *
	 * @throws InternalServerErrorException
	 */
	private function initHead(
		AppHelper $appHelper,
		Arguments $args,
		L10n $l10n,
		IManageConfigValues $config,
		IManagePersonalConfigValues $pConfig,
		int $localUID,
	) {
		// Default title: current module called
		if (empty($this->page['title']) && $args->getModuleName()) {
			$this->page['title'] = $l10n->t(ucfirst($args->getModuleName()));
		}

		// Append the sitename to the page title
		$this->page['title'] = (!empty($this->page['title']) ? $this->page['title'] . ' | ' : '') . $config->get('config', 'sitename', '');

		if (!empty(Renderer::$theme['stylesheet'])) {
			$stylesheet = Renderer::$theme['stylesheet'];
		} else {
			$stylesheet = $appHelper->getCurrentThemeStylesheetPath();
		}

		$this->registerStylesheet($stylesheet);

		$shortcut_icon = $config->get('system', 'shortcut_icon');
		if ($shortcut_icon == '') {
			$shortcut_icon = 'images/friendica.svg';
		}

		$touch_icon = $config->get('system', 'touch_icon');
		if ($touch_icon == '') {
			$touch_icon = 'images/friendica-192.png';
		}

		$this->page['htmlhead'] = $this->eventDispatcher->dispatch(new HeadEvent($this->page['htmlhead']))->getHtml();

		$tpl = Renderer::getMarkupTemplate('head.tpl');
		/* put the head template at the beginning of page['htmlhead']
		 * since the code added by the modules frequently depends on it
		 * being first
		 */
		$this->page['htmlhead'] = Renderer::replaceMacros($tpl, [
			'$l10n' => [
				'delitem'          => $l10n->t('Delete this item?'),
				'blockAuthor'      => $l10n->t("Block this author? They won't be able to follow you nor see your public posts, and you won't be able to see their posts and their notifications."),
				'ignoreAuthor'     => $l10n->t("Ignore this author? You won't be able to see their posts and their notifications."),
				'collapseAuthor'   => $l10n->t("Collapse this author's posts?"),
				'ignoreServer'     => $l10n->t("Ignore this author's server?"),
				'ignoreServerDesc' => $l10n->t("You won't see any content from this server including reshares in your Network page, the community pages and individual conversations."),
				'unfollowContact'  => $l10n->t('Do you really want to unfollow this contact?'),

				'likeError'     => $l10n->t('Like not successful'),
				'dislikeError'  => $l10n->t('Dislike not successful'),
				'announceError' => $l10n->t('Sharing not successful'),
				'attendError'   => $l10n->t('Attendance unsuccessful'),
				'srvError'      => $l10n->t('Backend error'),
				'netError'      => $l10n->t('Network error'),

				// Dropzone
				'dictDefaultMessage'           => $l10n->t('Drop files here to upload'),
				'dictFallbackMessage'          => $l10n->t("Your browser does not support drag and drop file uploads."),
				'dictFallbackText'             => $l10n->t('Please use the fallback form below to upload your files like in the olden days.'),
				'dictFileTooBig'               => $l10n->t('File is too big ({{filesize}}MiB). Max filesize: {{maxFilesize}}MiB.'),
				'dictInvalidFileType'          => $l10n->t("You can't upload files of this type."),
				'dictResponseError'            => $l10n->t('Server responded with {{statusCode}} code.'),
				'dictCancelUpload'             => $l10n->t('Cancel upload'),
				'dictUploadCanceled'           => $l10n->t('Upload canceled.'),
				'dictCancelUploadConfirmation' => $l10n->t('Are you sure you want to cancel this upload?'),
				'dictRemoveFile'               => $l10n->t('Remove file'),
				'dictMaxFilesExceeded'         => $l10n->t("You can't upload any more files."),
			],

			'$local_user'     => $localUID,
			'$action_token'   => BaseModule::getFormSecurityToken('action'),
			'$generator'      => 'Friendica' . ' ' . App::version(),
			'$update_content' => (int) $pConfig->get($localUID, 'system', 'update_content'),
			'$seen_delay'     => (int) $pConfig->get($localUID, 'system', 'seen_delay', 5),
			'$spa_mode'       => ($_GET['mode'] ?? '') === 'column' ? 0 : (int) $pConfig->get($localUID, 'system', 'enable_spa'),
			'$spa_router_ts'  => $this->getSpaModuleTimestamp(),
			'$emoji_l10n'     => json_encode([
				'search'        => $l10n->t('Search'),
				'skintone'      => $l10n->t('Skin tone'),
				'Frequent'      => $l10n->t('Frequently used'),
				'Smileys'       => $l10n->t('Smileys & Emotion'),
				'People'        => $l10n->t('People & Body'),
				'Nature'        => $l10n->t('Animals & Nature'),
				'Food-dring'    => $l10n->t('Food & Drink'),
				'Activity'      => $l10n->t('Activities'),
				'Travel-places' => $l10n->t('Travel & Places'),
				'Objects'       => $l10n->t('Objects'),
				'Symbols'       => $l10n->t('Symbols'),
				'Flags'         => $l10n->t('Flags'),
			], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
			'$shortcut_icon' => $shortcut_icon,
			'$touch_icon'    => $touch_icon,
			'$block_public'  => intval($config->get('system', 'block_public')),
			'$stylesheets'   => $this->stylesheets,
			'$loading'       => [
				'fetching'            => $l10n->t('Fetching...'),
				'receiving'           => $l10n->t('Receiving data...'),
				'processing'          => $l10n->t('Processing...'),
				'posting'             => $l10n->t('Posting...'),
				'delay_messages_json' => json_encode($l10n->getDelayMessages(), JSON_UNESCAPED_UNICODE),
			],

			'$spaErrors' => [
				'timeout'         => $l10n->t('Timeout'),
				'timeout_message' => $l10n->t('The request took too long. Please try again.'),
				'delay_title'     => $l10n->t('Please wait'),
			],

			// Dropzone
			'$max_imagesize' => round(Images::getMaxUploadBytes() / 1000000, 0),

		]) . $this->page['htmlhead'];

		$font = $pConfig->get($localUID, 'accessibility', 'font');
		if (in_array($font, self::ACCESSIBILITY_FONTS, true)) {
			$this->page['htmlhead'] .= '<link rel="stylesheet" href="view/fonts/accessibility/' . $font . '.css?v=' . App::version() . '" type="text/css" media="all" />' . "\n";
		}
		$text_spacing = $pConfig->get($localUID, 'accessibility', 'text_spacing');
		if (in_array($text_spacing, self::ACCESSIBILITY_TEXT_SPACINGS, true)) {
			$this->page['htmlhead'] .= '<link rel="stylesheet" href="view/accessibility/text-spacing-' . $text_spacing . '.css?v=' . App::version() . '" type="text/css" media="all" />' . "\n";
		}
		if ($pConfig->get($localUID, 'accessibility', 'hide_empty_descriptions')) {
			$this->page['htmlhead'] .= "<style>a[data-alt='']{display:none;} a:has(.empty-description){display:none;} .empty-description {display: none;}</style>\n";
		}
		$attachment_icons = $pConfig->get($localUID, 'accessibility', 'attachment_icons');
		if (in_array($attachment_icons, self::ACCESSIBILITY_ATTACHMENT_ICONS, true)) {
			$this->page['htmlhead'] .= '<link rel="stylesheet" href="view/accessibility/attachment-icons-' . $attachment_icons . '.css?v=' . App::version() . '" type="text/css" media="all" />' . "\n";
		}
		if ($pConfig->get($localUID, 'accessibility', 'hide_custom_emojis')) {
			$this->page['htmlhead'] .= "<style>span.emoji.mastodon img {display: none;}</style>\n";
		}
	}

	/**
	 * Returns the complete URL of the current page, e.g.: http(s)://something.com/network
	 *
	 * Taken from http://webcheatsheet.com/php/get_current_page_url.php
	 */
	private function curPageURL(): string
	{
		$pageURL = 'http';
		if (!empty($_SERVER["HTTPS"]) && ($_SERVER["HTTPS"] == "on")) {
			$pageURL .= "s";
		}

		$pageURL .= "://";

		if ($_SERVER["SERVER_PORT"] != "80" && $_SERVER["SERVER_PORT"] != "443") {
			$pageURL .= $_SERVER["SERVER_NAME"] . ":" . $_SERVER["SERVER_PORT"] . $_SERVER["REQUEST_URI"];
		} else {
			$pageURL .= $_SERVER["SERVER_NAME"] . $_SERVER["REQUEST_URI"];
		}
		return $pageURL;
	}

	/**
	 * Initializes Page->page['footer'].
	 *
	 * Includes:
	 * - JavaScript homebase
	 * - Mobile toggle link
	 * - Registered footer scripts (through App->registerFooterScript())
	 * - footer.tpl template
	 *
	 * @param Mode $mode The Friendica runtime mode
	 * @param L10n $l10n The l10n instance
	 *
	 * @throws InternalServerErrorException
	 */
	private function initFooter(IHandleUserSessions $session, Mode $mode, L10n $l10n)
	{
		// If you're just visiting, let javascript take you home
		if (!empty($_SESSION['visitor_home'])) {
			$homebase = $_SESSION['visitor_home'];
		} elseif (!empty($session->getLocalUserNickname())) {
			$homebase = 'profile/' . $session->getLocalUserNickname();
		}

		if (isset($homebase)) {
			$this->page['footer'] .= '<script>var homebase="' . $homebase . '";</script>' . "\n";
		}

		/*
		 * Add a "toggle mobile" link if we're using a mobile device
		 */
		if ($mode->isMobile() || $mode->isTablet()) {
			if (isset($_SESSION['show-mobile']) && !$_SESSION['show-mobile']) {
				$link = 'toggle_mobile?address=' . urlencode($this->curPageURL());
			} else {
				$link = 'toggle_mobile?off=1&address=' . urlencode($this->curPageURL());
			}
			$this->page['footer'] .= Renderer::replaceMacros(Renderer::getMarkupTemplate("toggle_mobile_footer.tpl"), [
				'$toggle_link' => $link,
				'$toggle_text' => $l10n->t('toggle mobile'),
			]);
		}

		$this->page['footer'] = $this->eventDispatcher->dispatch(new FooterEvent($this->page['footer']))->getHtml();

		$tpl                  = Renderer::getMarkupTemplate('footer.tpl');
		$this->page['footer'] = Renderer::replaceMacros($tpl, [
			'$footerScripts' => array_unique($this->footerScripts),
			'$close'         => $l10n->t('Close'),
		]) . $this->page['footer'];
	}

	/**
	 * Initializes Page->page['content'].
	 *
	 * Includes:
	 * - module content
	 * - hooks for content
	 *
	 * @param ResponseInterface  $response The Module response class
	 * @param Mode               $mode     The Friendica execution mode
	 *
	 * @throws InternalServerErrorException
	 */
	private function initContent(ResponseInterface $response, Mode $mode)
	{
		// initialise content region
		if ($mode->isNormal()) {
			$this->page['content'] = $this->eventDispatcher->dispatch(
				new PageContentTopEvent($this->page['content']),
			)->getHtml();
		}

		$this->page['content'] .= (string) $response->getBody();
	}

	/**
	 * Register a javascript file path to be included in the <footer> tag of every page.
	 * Inclusion is done in App->initFooter().
	 * The path can be absolute or relative to the Friendica installation base folder.
	 *
	 * @param string $path
	 *
	 * @see Page::initFooter()
	 *
	 */
	public function registerFooterScript($path)
	{
		$path = Network::appendQueryParam($path, ['v' => App::version()]);

		$url = str_replace($this->basePath . DIRECTORY_SEPARATOR, '', $path);

		$this->footerScripts[] = trim($url, '/');
	}

	/**
	 * Get the directory modification timestamp combined with the application version.
	 * This ensures that changes to any SPA module file (which affects directory timestamp)
	 * or version changes trigger a reload.
	 *
	 * @return string
	 */
	private function getSpaModuleTimestamp(): string
	{
		return (filemtime($this->basePath . '/view/js/spa') ?: 0) . '-' . App::version();
	}

	/**
	 * Executes the creation of the current page and prints it to the screen
	 *
	 * @param BaseURL                     $baseURL   The Friendica Base URL
	 * @param Arguments                   $args      The Friendica App arguments
	 * @param Mode                        $mode      The current node mode
	 * @param ResponseInterface           $response  The Response of the module class, including type, content & headers
	 * @param L10n                        $l10n      The l10n language class
	 * @param Profiler                    $profiler
	 * @param IManageConfigValues         $config    The Configuration of this node
	 * @param IManagePersonalConfigValues $pconfig   The personal/user configuration
	 * @param Nav                         $nav
	 * @param int                         $localUID
	 * @throws MethodNotAllowedException
	 * @throws InternalServerErrorException
	 * @throws ServiceUnavailableException
	 */
	public function run(
		AppHelper $appHelper,
		IHandleUserSessions $session,
		BaseURL $baseURL,
		Arguments $args,
		Mode $mode,
		ResponseInterface $response,
		L10n $l10n,
		Profiler $profiler,
		IManageConfigValues $config,
		IManagePersonalConfigValues $pconfig,
		Nav $nav,
		int $localUID,
	) {
		$moduleName = $args->getModuleName();

		$this->command = $moduleName;
		$this->method  = $args->getMethod();

		/* Create the page content.
		 * Calls all hooks which are including content operations
		 *
		 * Sets the $Page->page['content'] variable
		 */
		$timestamp = microtime(true);
		$this->initContent($response, $mode);

		// Load current theme info after module has been initialized as theme could have been set in module
		$currentTheme = $appHelper->getCurrentTheme();

		// A theme with a bootstrap.php is driven by events, all others still use the functions of their theme.php
		if (!$this->themeHelper->startTheme($currentTheme)) {
			$theme_info_file = 'view/theme/' . $currentTheme . '/theme.php';
			if (file_exists($theme_info_file)) {
				require_once $theme_info_file;
			}

			if (function_exists(str_replace('-', '_', $currentTheme) . '_init')) {
				$func = str_replace('-', '_', $currentTheme) . '_init';
				$func($appHelper, $pconfig, $session, $this, $mode);
			}
		}

		/* Create the page head after setting the language
		 * and getting any auth credentials.
		 *
		 * Moved initHead() and initFooter() to after
		 * all the module functions have executed so that all
		 * theme choices made by the modules can take effect.
		 */
		$this->initHead($appHelper, $args, $l10n, $config, $pconfig, $localUID);

		/* Build the page ending -- this is stuff that goes right before
		 * the closing </body> tag
		 */
		$this->initFooter($session, $mode, $l10n);

		$profiler->set(microtime(true) - $timestamp, 'aftermath');

		if (!$mode->isAjax()) {
			$this->page['content'] = $this->eventDispatcher->dispatch(new PageEndEvent($this->page['content']))->getHtml();
		}

		// Add the navigation (menu) template
		if ($moduleName != 'install' && $moduleName != 'maintenance') {
			$this->page['htmlhead'] .= Renderer::replaceMacros(Renderer::getMarkupTemplate('nav_head.tpl'), []);
			$this->page['nav'] = $nav->getHtml();
		}

		// Build the page - now that we have all the components
		if (isset($_GET["mode"]) && (($_GET["mode"] == "raw") || ($_GET["mode"] == "minimal"))) {
			$doc = new DOMDocument();

			$target = new DOMDocument();
			$target->loadXML("<root></root>");

			$content = HTML::toNumericEntities($this->page["content"]);

			if ($content !== '') {
				/// @TODO one day, kill those error-suppressing @ stuff, or PHP should ban it
				@$doc->loadHTML($content);
			}

			$xpath = new DOMXPath($doc);

			$list = $xpath->query("//*[contains(@id,'tread-wrapper-')]");  /* */

			foreach ($list as $item) {
				$item = $target->importNode($item, true);

				// And then append it to the target
				$target->documentElement->appendChild($item);
			}

			if ($_GET["mode"] == "raw") {
				$response->withBody(Utils::streamFor($target->saveHTML()));
				System::echoResponse($response);
				System::exit();
			}
		}

		$page = $this->page;

		// add and escape some common but crucial content for direct "echo" in HTML (security)
		$page['title']   = htmlspecialchars($page['title'] ?? '');
		$page['section'] = htmlspecialchars($args->get(0) ?? 'generic');
		$page['module']  = htmlspecialchars($args->getModuleName());

		header("X-Friendica-Version: " . App::version());
		header("Content-type: text/html; charset=utf-8");

		if ($config->get('system', 'hsts') && ($baseURL->getScheme() === 'https')) {
			header("Strict-Transport-Security: max-age=31536000");
		}

		// Some security stuff
		header('X-Content-Type-Options: nosniff');
		header('X-XSS-Protection: 1; mode=block');
		header('X-Permitted-Cross-Domain-Policies: none');
		header('X-Frame-Options: sameorigin');

		// Things like embedded OSM maps don't work, when this is enabled
		// header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; connect-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' https: data:; media-src 'self' https:; child-src 'self' https:; object-src 'none'");

		/* We use $_GET["mode"] for special page templates. So we will check if we have
		 * to load another page template than the default one.
		 * The page templates are located in /view/php/ or in the theme directory.
		 */
		if (isset($_GET['mode'])) {
			$template = Theme::getPathForFile('php/' . Strings::sanitizeFilePathItem($_GET['mode']) . '.php');
		}

		// If there is no page template use the default page template
		if (empty($template)) {
			$template = Theme::getPathForFile('php/default.php');
		}

		// Theme templates expect $a as an App instance
		$a = $appHelper;

		// Used as is in view/php/default.php
		$lang = $l10n->getCurrentLang();

		ob_start();
		require_once $template;
		$body = ob_get_clean();

		return $response->withBody(Utils::streamFor($body));
	}
}
