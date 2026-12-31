<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Contact;

use Friendica\App;
use Friendica\BaseModule;
use Friendica\Contact\Introduction\Exception\IntroductionNotFoundException;
use Friendica\Contact\Introduction\Repository\Introduction as IntroductionRepository;
use Friendica\Content\Contact\FollowTarget;
use Friendica\Content\Contact\FollowTargetCheck;
use Friendica\Content\Widget\VCard;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\APContact;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\User;
use Friendica\Module\Response;
use Friendica\Navigation\SystemMessages;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\Probe;
use Friendica\Security\OpenWebAuth;
use Friendica\Util\Profiler;
use Friendica\Util\Strings;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use Psr\Log\LoggerInterface;

class Follow extends BaseModule
{
	/** @var IHandleUserSessions */
	protected $session;
	/** @var SystemMessages */
	protected $sysMessages;
	/** @var IManageConfigValues */
	protected $config;
	/** @var App\Page */
	protected $page;
	/** @var IntroductionRepository */
	protected $introductionRepo;

	public function __construct(L10n $l10n, App\BaseURL $baseUrl, App\Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, IHandleUserSessions $session, SystemMessages $sysMessages, IManageConfigValues $config, App\Page $page, IntroductionRepository $introductionRepo, private readonly FollowTargetCheck $targetCheck, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->session          = $session;
		$this->sysMessages      = $sysMessages;
		$this->config           = $config;
		$this->page             = $page;
		$this->introductionRepo = $introductionRepo;
	}

	protected function post(array $request = [])
	{
		if (!$this->session->getLocalUserId()) {
			throw new ForbiddenException($this->t('Access denied.'));
		}

		if (!empty($request['follow-url'])) {
			// Dialogs on other pages, like the feed overview, follow right away and show the result themselves
			if (($request['format'] ?? '') === 'json') {
				self::checkFormSecurityTokenForbiddenOnError('contact_follow');
				$this->earlyJsonExit($this->follow((string) $request['follow-url'], FollowTarget::tryFrom((string) ($request['target'] ?? ''))));
			}

			// Without JavaScript these forms are sent directly, the user is sent back to their page
			$returnPath = $this->getReturnPath($request);
			if ($returnPath !== '') {
				self::checkFormSecurityTokenRedirectOnError($returnPath, 'contact_follow');
				$this->process(Probe::cleanURI((string) $request['follow-url']), 0, $returnPath);
			}

			$this->baseUrl->redirect('contact/follow?binurl=' . bin2hex($request['follow-url']));
		}

		$url = $this->getUrl($request);

		if (isset($request['cancel']) || empty($url)) {
			$this->baseUrl->redirect('contact');
		}

		$this->process($url, (int) ($request['intro_id'] ?? 0));
	}

	protected function content(array $request = []): string
	{
		$returnPath = 'contact';

		if (!$this->session->getLocalUserId()) {
			$this->sysMessages->addNotice($this->t('Permission denied.'));
			$this->baseUrl->redirect($returnPath);
		}

		$uid = $this->session->getLocalUserId();

		$url = $this->getUrl($request);

		// Issue 6874: Allow remote following from Peertube
		if (str_starts_with($url, 'acct:')) {
			$url = str_replace('acct:', '', $url);
		}

		if (empty($url)) {
			$this->baseUrl->redirect($returnPath);
		}

		$submit = $this->t('Submit Request');

		// Don't try to add a pending contact
		$userContact = Contact::selectFirst(['pending'], [
			"`uid` = ? AND ((`rel` != ?) OR (`network` = ?)) AND (`nurl` = ? OR `alias` = ? OR `alias` = ?)",
			$uid, Contact::FOLLOWER, Protocol::DFRN,
			Strings::normaliseLink($url),
			Strings::normaliseLink($url), $url]);

		if (!empty($userContact['pending'])) {
			$this->sysMessages->addNotice($this->t('You already added this contact.'));
			$submit = '';
		}

		if (empty(Contact::getByURL($url, false)) && empty(APContact::getByURL($url))) {
			$this->followRemoteItem($url);
		}

		$contact = Contact::getByURL($url, true);

		// Possibly it is a mail contact
		if (empty($contact)) {
			$contact = Probe::uri($url, Protocol::MAIL, $uid);
		}

		if (empty($contact) || ($contact['network'] == Protocol::PHANTOM)) {
			// Possibly it is a remote item and not an account
			$this->followRemoteItem($url);

			$this->sysMessages->addNotice($this->t('The network type couldn\'t be detected. Contact can\'t be added.'));
			$submit  = '';
			$contact = ['url' => $url, 'network' => Protocol::PHANTOM, 'name' => $url, 'alias' => '', 'keywords' => ''];
		}

		$protocol = Contact::getProtocol($contact['url'], $contact['network']);

		if (($protocol == Protocol::DIASPORA) && !$this->config->get('system', 'diaspora_enabled')) {
			$this->sysMessages->addNotice($this->t('Diaspora support isn\'t enabled. Contact can\'t be added.'));
			$submit = '';
		}

		if ($protocol == Protocol::MAIL) {
			$contact['url'] = $contact['addr'];
		}

		if (!empty($request['auto'])) {
			$this->process($contact['url'], 0, $this->getReturnPath($request));
		}

		$requestUrl = $this->baseUrl . '/contact/follow';
		$tpl        = Renderer::getMarkupTemplate('auto_request.tpl');

		$owner = User::getOwnerDataById($uid);
		if (empty($owner)) {
			$this->sysMessages->addNotice($this->t('Permission denied.'));
			$this->baseUrl->redirect($returnPath);
		}

		$myaddr = $owner['url'];

		$output = Renderer::replaceMacros($tpl, [
			'$header'         => $this->t('Connect/Follow'),
			'$pls_answer'     => $this->t('Please answer the following:'),
			'$your_address'   => $this->t('Your Identity Address:'),
			'$url_label'      => $this->t('Profile URL'),
			'$keywords_label' => $this->t('Tags:'),
			'$submit'         => $submit,
			'$cancel'         => $this->t('Cancel'),

			'$action'      => $requestUrl,
			'$name'        => $contact['name'],
			'$url'         => Contact::getProfileLink($contact),
			'$contact_url' => $contact['url'],
			'$zrl'         => OpenWebAuth::getZrlUrl(Contact::getProfileLink($contact)),
			'$myaddr'      => $myaddr,
			'$keywords'    => $contact['keywords'],

			'$does_know_you' => ['knowyou', $this->t('%s knows you', $contact['name'])],
			'$addnote_field' => ['dfrn-request-message', $this->t('Add a personal note:')],
		]);

		$this->page['aside'] = '';

		if (!in_array($protocol, [Protocol::PHANTOM, Protocol::MAIL])) {
			$this->page['aside'] = VCard::getHTML($contact, false, true);

			$output .= Renderer::replaceMacros(
				Renderer::getMarkupTemplate('section_title.tpl'),
				['$title' => $this->t('Posts and Replies')],
			);

			// Show last public posts
			$output .= Contact::getPostsFromUrl($contact['url'], $this->session->getLocalUserId(), false, $request);
		}

		return $output;
	}

	/**
	 * @param string $url        Profile URL of the contact
	 * @param int    $introId    Id of the suggestion that is removed after following
	 * @param string $returnPath Page the user is sent to after following, the page of the contact when it is empty
	 */
	protected function process(string $url, int $introId = 0, string $returnPath = '')
	{
		$formPath = 'contact/follow?binurl=' . bin2hex($url);

		$result = Contact::createFromProbeForUser($this->session->getLocalUserId(), $url);

		if (!$result['success']) {
			// Possibly it is a remote item and not an account
			$this->followRemoteItem($url);

			if (!empty($result['message'])) {
				$this->sysMessages->addNotice($result['message']);
			}

			$this->baseUrl->redirect($formPath);
		} elseif (!empty($result['cid'])) {
			$this->removeSuggestion($introId);

			if ($returnPath !== '') {
				$this->sysMessages->addInfo($this->getAddedMessage((int) $result['cid']));
				$this->baseUrl->redirect($returnPath);
			}

			$this->baseUrl->redirect('contact/' . Contact::getPublicContactId($result['cid'], $this->session->getLocalUserId()));
		}

		$this->sysMessages->addNotice($this->t('The contact could not be added.'));
		$this->baseUrl->redirect($formPath);
	}

	/**
	 * Follows the contact without redirecting, the message of a success is shown on the next page
	 *
	 * @param string            $url    Address that the user entered
	 * @param FollowTarget|null $target Kind of contact that the page lets the user follow, any contact when it is null
	 *
	 * @return array{success: bool, message: string} The message describes the error
	 */
	private function follow(string $url, ?FollowTarget $target): array
	{
		try {
			$url = Probe::cleanURI($url);
		} catch (MalformedUriException) {
			return ['success' => false, 'message' => $target !== null ? $this->targetCheck->getNotFoundMessage($target) : $this->t('The contact could not be added.')];
		}

		if ($target !== null) {
			$error = $this->targetCheck->check($url, $this->session->getLocalUserId(), $target);
			if ($error !== '') {
				return ['success' => false, 'message' => $error];
			}
		}

		$result = Contact::createFromProbeForUser($this->session->getLocalUserId(), $url, $target?->getNetwork() ?? '');
		if (empty($result['success']) || empty($result['cid'])) {
			// The messages are separated by HTML line breaks, the dialog shows them as text
			$message = trim(strip_tags(str_replace('<br />', "\n", $result['message'])));
			return ['success' => false, 'message' => $message ?: $this->t('The contact could not be added.')];
		}

		$this->sysMessages->addInfo($this->getAddedMessage((int) $result['cid']));

		return ['success' => true, 'message' => ''];
	}

	/**
	 * Contacts that approve their followers manually, like some groups, only get a request
	 *
	 * @param int $cid User contact id
	 */
	private function getAddedMessage(int $cid): string
	{
		if (Contact::exists(['id' => $cid, 'pending' => true])) {
			return $this->t('The request has been sent. It has to be approved by the contact.');
		}

		return $this->t('The contact has been added.');
	}

	protected function followRemoteItem(string $url)
	{
		try {
			$uri = new Uri($url);
			if (!$uri->getScheme()) {
				return;
			}

			$itemId = Item::fetchByLink($url, $this->session->getLocalUserId());
			if (!$itemId) {
				// If the user-specific search failed, we search and probe a public post
				$itemId = Item::fetchByLink($url);
			}

			if (!empty($itemId)) {
				$item = Post::selectFirst(['guid'], ['id' => $itemId]);
				if (!empty($item['guid'])) {
					$this->baseUrl->redirect('display/' . $item['guid']);
				}
			}
		} catch (\InvalidArgumentException) {
			return;
		}
	}

	/**
	 * Removes an accepted friend suggestion, so it doesn't stay in the introductions
	 */
	private function removeSuggestion(int $introId): void
	{
		if (!$introId) {
			return;
		}

		try {
			$intro = $this->introductionRepo->selectOneById($introId, $this->session->getLocalUserId());
			if ($intro->sid) {
				$this->introductionRepo->delete($intro);
			}
		} catch (IntroductionNotFoundException $e) {
			$this->logger->info('Suggestion not removed', ['intro' => $introId, 'error' => $e->getMessage()]);
		}
	}

	private function getUrl(array $request): string
	{
		if (!empty($request['binurl']) && Strings::isHex($request['binurl'])) {
			$url = hex2bin((string) $request['binurl']);
		} else {
			// uri is used by the /authorize_interaction Mastodon route
			$url = $request['uri'] ?? $request['url'] ?? '';
		}
		return Probe::cleanURI($url);
	}
}
