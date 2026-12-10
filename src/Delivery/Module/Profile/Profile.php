<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Profile;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Content\Feature;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Delivery\Content\Text\HTML;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\Base\Event\HtmlFilterEvent;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\Profile as ProfileModel;
use Friendica\Domain\Post\Tag;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\BaseProfile;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Feature\Profile\ProfileField\Repository\ProfileField;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Base\Util\HTTPSignature;
use Friendica\Base\Util\Network;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Temporal;
use GuzzleHttp\Psr7\Uri;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;

class Profile extends BaseProfile
{
	public function __construct(
		private readonly ProfileField $profileField,
		private Page $page,
		private readonly IManageConfigValues $config,
		private readonly IManagePersonalConfigValues $pconfig,
		private readonly IHandleUserSessions $session,
		private readonly AppHelper $appHelper,
		private readonly Database $database,
		private readonly EventDispatcherInterface $eventDispatcher,
		private readonly GroupManager $groupManager,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		if (ActivityPub::isRequest()) {
			$user = $this->database->selectFirst('user', ['uid'], ['nickname' => $this->parameters['nickname'] ?? '', 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false]);
			if ($user) {
				// @see https://github.com/friendica/friendica/issues/15873
				// The tag relay at tags.pub takes a 200 answer to its profile request as
				// permission to redistribute this user's public posts. When the tag relay
				// is disabled for the node or the user opted out of relaying, check the
				// signature and deny the request so the relay stops re-sharing.
				if (!$this->config->get('system', 'relay_auto_subscribe_tags') || $this->pconfig->get($user['uid'], 'system', 'prevent-relay', false)) {
					$signer = HTTPSignature::getSigner('', $_SERVER);
					if (is_string($signer) && parse_url($signer, PHP_URL_HOST) === 'tags.pub') {
						$this->logger->debug('Denying tag relay profile request', ['uid' => $user['uid'], 'signer' => $signer]);
						$this->earlyJsonError(403, ['error' => 'Forbidden']);
					}
				}

				try {
					$data = Transmitter::getProfile($user['uid'], ActivityPub::isAcceptedRequester($user['uid']));
					header('Access-Control-Allow-Origin: *');
					header('Cache-Control: max-age=23200, stale-while-revalidate=23200');
					$this->earlyJsonExit($data, 'application/activity+json');
				} catch (NotFoundException) {
					$this->earlyJsonError(404, ['error' => 'Record not found']);
				}
			}

			if ($this->database->exists('userd', ['username' => $this->parameters['nickname']])) {
				// Known deleted user
				$data = Transmitter::getDeletedUser($this->parameters['nickname']);

				$this->earlyJsonError(410, $data);
			} else {
				// Any other case (unknown, blocked, nverified, expired, no profile, no self contact)
				$this->earlyJsonError(404, []);
			}
		}
	}

	protected function content(array $request = []): string
	{
		$owner = User::getByNickname($this->parameters['nickname'] ?? '', ['uid']);
		if (!$owner) {
			throw new NotFoundException($this->t('Profile not found.'));
		}

		$is_owner              = $this->session->getLocalUserId() == $owner['uid'];
		$view_as_contacts      = [];
		$view_as_contact_id    = 0;
		$view_as_contact_alert = '';
		if ($is_owner) {
			$view_as_contact_id = intval($request['viewas'] ?? 0);

			$view_as_contacts = Contact::selectToArray(['id', 'name'], [
				'uid'     => $this->session->getLocalUserId(),
				'rel'     => [Contact::FOLLOWER, Contact::SHARING, Contact::FRIEND],
				'network' => Protocol::DFRN,
				'blocked' => false,
			]);

			$view_as_contact_ids = array_column($view_as_contacts, 'id');

			// User manually provided a contact ID they aren't privy to, silently defaulting to their own view
			if (!in_array($view_as_contact_id, $view_as_contact_ids)) {
				$view_as_contact_id = 0;
			}

			if (($key = array_search($view_as_contact_id, $view_as_contact_ids)) !== false) {
				$view_as_contact_alert = $this->t(
					'You\'re currently viewing your profile as <b>%s</b> <a href="%s" class="btn btn-sm pull-right">Cancel</a>',
					htmlentities((string) $view_as_contacts[$key]['name'], ENT_COMPAT, 'UTF-8'),
					'profile/' . $this->parameters['nickname'] . '/profile',
				);
			}
		}

		$profile = ProfileModel::load($this->appHelper, $this->parameters['nickname'], true, $view_as_contact_id);
		if (!$profile) {
			throw new NotFoundException($this->t('Profile not found.'));
		}

		$remote_contact_id = $this->session->getRemoteContactID($profile['uid']);

		if ($this->config->get('system', 'block_public') && !$this->session->isAuthenticated()) {
			return Login::form();
		}

		if (!empty($profile['hidewall']) && !$this->session->isAuthenticated()) {
			$this->baseUrl->redirect('profile/' . $profile['nickname'] . '/restricted');
		}

		if (!empty($profile['page-flags']) && in_array($profile['page-flags'], [User::PAGE_FLAGS_COMMUNITY, User::PAGE_FLAGS_COMM_MAN])) {
			$this->page['htmlhead'] .= '<meta name="friendica.community" content="true" />' . "\n";
		}

		$this->page['htmlhead'] .= $this->buildHtmlHead($profile, $this->parameters['nickname']);

		Nav::setSelected('home');

		$o = self::getTabsHTML('profile', $is_owner, $profile['nickname'], $profile['hide-friends']);

		$basic_fields = [];

		$basic_fields += self::buildField('fullname', $this->t('Display name:'), $this->cleanInput($profile['uri-id'], $profile['name']));

		if (!empty($profile['dob']) && $profile['dob'] > DBA::NULL_DATE) {
			$short_bd_format = $this->t('d MMMM');
			$dob             = intval($profile['dob'])
					? $this->l10n->longDate($profile['dob'] . ' 00:00 +00:00')
					: $this->l10n->formatDateTimeByPattern('2001-' . substr((string) $profile['dob'], 5) . ' 00:00 +00:00', $short_bd_format);

			$basic_fields += self::buildField('dob', $this->t('Birthday:'), $dob);

			if ($age = Temporal::getAgeByTimezone($profile['dob'], $profile['timezone'])) {
				$basic_fields += self::buildField('age', $this->t('Age: '), $this->tt('%d year old', '%d years old', $age));
			}
		}

		if ($profile['pub_keywords']) {
			$tags = [];
			// Separator is defined in Module\Settings\Profile\Index::cleanKeywords
			foreach (explode(', ', (string) $profile['pub_keywords']) as $tag_label) {
				$tags[] = [
					'url'   => '/search?tag=' . urlencode($tag_label),
					'label' => Tag::TAG_CHARACTER[Tag::HASHTAG] . $tag_label,
				];
			}

			$basic_fields += self::buildField('pub_keywords', $this->t('Tags:'), $tags);
		}

		$custom_fields = [];

		// Defaults to the current logged in user self contact id to show self-only fields
		$contact_id = $view_as_contact_id ?: $remote_contact_id ?: 0;

		if ($is_owner && $contact_id === 0) {
			$profile_fields = $this->profileField->selectByUserId($profile['uid']);
		} else {
			$profile_fields = $this->profileField->selectByContactId($contact_id, $profile['uid']);
		}

		foreach ($profile_fields as $profile_field) {
			$custom_fields += self::buildField(
				'custom_' . $profile_field->order,
				$profile_field->label,
				$this->tryRelMe($profile_field->value) ?: BBCode::convertForUriId($profile['uri-id'], $profile_field->value),
				'aprofile custom',
			);
		}

		//show subscribed group if it is enabled in the usersettings
		if (Feature::isEnabled($profile['uid'], Feature::GROUPS)) {
			$custom_fields += self::buildField(
				'group_list',
				$this->t('Groups:'),
				$this->groupManager->profileAdvanced($profile['uid']),
			);
		}

		$publicCircleLinks = [];
		$publicCircles     = DBA::selectToArray('group', ['id', 'name'], ['uid' => $profile['uid'], 'deleted' => false, 'public' => true], ['order' => ['name']]);
		foreach ($publicCircles as $publicCircle) {
			$publicCircleLinks[] = sprintf(
				'<a href="%s/profile/%s/circles/%d/download" download>%s</a>',
				$this->baseUrl,
				urlencode((string) $profile['nickname']),
				(int) $publicCircle['id'],
				htmlentities((string) $publicCircle['name'], ENT_COMPAT, 'UTF-8', true),
			);
		}

		if (!empty($publicCircleLinks)) {
			$custom_fields += self::buildField(
				'public_circle_downloads',
				$this->t('Public circles (CSV):'),
				implode('<br>', $publicCircleLinks),
				'aprofile custom',
			);
		}

		$tpl = Renderer::getMarkupTemplate('profile/profile.tpl');
		$o .= Renderer::replaceMacros($tpl, [
			'$title'                 => $this->t('Profile'),
			'$yourself'              => $this->t('Yourself'),
			'$view_as_contacts'      => $view_as_contacts,
			'$view_as_contact_id'    => $view_as_contact_id,
			'$view_as_contact_alert' => $view_as_contact_alert,
			'$view_as'               => $this->t('View profile as:'),
			'$submit'                => $this->t('View as selected profile'),
			'$basic'                 => $this->t('Basic'),
			'$advanced'              => $this->t('Advanced'),
			'$is_owner'              => $profile['uid'] == $this->session->getLocalUserId(),
			'$query_string'          => $this->args->getQueryString(),
			'$basic_fields'          => $basic_fields,
			'$custom_fields'         => $custom_fields,
			'$profile'               => $profile,
			'$homepage_verified'     => $this->l10n->t('This website has been verified to belong to the same person.'),
			'$viewas_link'           => [
				'url'   => $this->args->getQueryString() . '#viewas',
				'label' => $this->t('View as'),
			],
		]);

		$o = $this->eventDispatcher->dispatch(
			new HTmlFilterEvent(HtmlFilterEvent::MOD_PROFILE_CONTENT, $o),
		)->getHtml();

		return $o;
	}

	/**
	 * Creates a profile field structure to be used in the profile template
	 *
	 * @param string $name  Arbitrary name of the field
	 * @param string $label Display label of the field
	 * @param mixed  $value Display value of the field
	 * @param string $class Optional CSS class to apply to the field
	 * @return array
	 */
	private static function buildField(string $name, string $label, $value, string $class = 'aprofile'): array
	{
		return [$name => [
			'id'    => 'aprofile-' . $name,
			'class' => $class,
			'label' => $label,
			'value' => $value,
		]];
	}

	private function buildHtmlHead(array $profile, string $nickname): string
	{
		$htmlhead = "\n";

		if (!empty($profile['page-flags']) && in_array($profile['page-flags'], [User::PAGE_FLAGS_COMMUNITY, User::PAGE_FLAGS_COMM_MAN])) {
			$htmlhead .= '<meta name="friendica.community" content="true" />' . "\n";
		}

		if (!empty($profile['openidserver'])) {
			$htmlhead .= '<link rel="openid.server" href="' . $profile['openidserver'] . '" />' . "\n";
		}

		if (!empty($profile['openid'])) {
			$delegate = strstr((string) $profile['openid'], '://') ? $profile['openid'] : 'https://' . $profile['openid'];
			$htmlhead .= '<link rel="openid.delegate" href="' . $delegate . '" />' . "\n";
		}

		// site block
		$blocked   = !$this->session->isAuthenticated() && $this->config->get('system', 'block_public');
		$userblock = !$this->session->isAuthenticated() && $profile['hidewall'];
		if (!$blocked && !$userblock) {
			$keywords = str_replace(['#', ',', ' ', ',,'], ['', ' ', ',', ','], $profile['pub_keywords'] ?? '');
			if (strlen($keywords)) {
				$htmlhead .= '<meta name="keywords" content="' . $keywords . '" />' . "\n";
			}
		}

		$htmlhead .= '<meta name="dfrn-global-visibility" content="' . ($profile['net-publish'] ? 'true' : 'false') . '" />' . "\n";

		if (!$profile['net-publish']) {
			$htmlhead .= '<meta content="noindex, noarchive" name="robots" />' . "\n";
		}

		$htmlhead .= '<link rel="alternate" type="application/atom+xml" href="' . $this->baseUrl . '/feed/' . $nickname . '/" title="' . $this->t('%s\'s posts', htmlspecialchars((string) $profile['name'], ENT_COMPAT, 'UTF-8', true)) . '"/>' . "\n";
		$htmlhead .= '<link rel="alternate" type="application/atom+xml" href="' . $this->baseUrl . '/feed/' . $nickname . '/comments" title="' . $this->t('%s\'s comments', htmlspecialchars((string) $profile['name'], ENT_COMPAT, 'UTF-8', true)) . '"/>' . "\n";
		$htmlhead .= '<link rel="alternate" type="application/atom+xml" href="' . $this->baseUrl . '/feed/' . $nickname . '/activity" title="' . $this->t('%s\'s timeline', htmlspecialchars((string) $profile['name'], ENT_COMPAT, 'UTF-8', true)) . '"/>' . "\n";
		$uri = urlencode('acct:' . $profile['nickname'] . '@' . $this->baseUrl->getHost() . ($this->baseUrl->getPath() ? '/' . $this->baseUrl->getPath() : ''));
		$htmlhead .= '<link rel="lrdd" type="application/xrd+xml" href="' . $this->baseUrl . '/xrd/?uri=' . $uri . '" />' . "\n";
		header('Link: <' . $this->baseUrl . '/xrd/?uri=' . $uri . '>; rel="lrdd"; type="application/xrd+xml"', false);

		$dfrn_pages = ['notify', 'poll'];
		foreach ($dfrn_pages as $dfrn) {
			$htmlhead .= '<link rel="dfrn-' . $dfrn . '" href="' . $this->baseUrl . '/dfrn_' . $dfrn . '/' . $nickname . '" />' . "\n";
		}

		return $htmlhead;
	}

	/**
	 * Check if the input is an HTTP(S) link and returns a rel="me" link if yes, empty string if not
	 *
	 * @param string $input
	 * @return string
	 */
	private function tryRelMe(string $input): string
	{
		$input = trim($input);
		if (Network::isValidHttpUrl($input)) {
			try {
				$input = (string) Uri::fromParts(parse_url($input));
				return '<a href="' . $input . '" target="_blank" rel="noopener noreferrer me">' . $input . '</a>';
			} catch (\Throwable) {
				return '';
			}
		}

		return '';
	}

	/**
	 * Clean the provided input to prevent XSS problems
	 * @param int $uri_id
	 * @param string $input
	 * @return string
	 * @throws InternalServerErrorException
	 */
	private function cleanInput(int $uri_id, string $input): string
	{
		return BBCode::convertForUriId($uri_id, HTML::toBBCode($input));
	}
}
