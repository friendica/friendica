<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Post;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\Mode;
use Friendica\Delivery\Http\Page;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Feature;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Event\HtmlFilterEvent;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Post;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Util\Crypto;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Feature\Tag\Category;
use Friendica\Domain\Post\Media;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

/**
 * Controller to edit a post
 */
class Edit extends BaseModule
{
	/** @var IHandleUserSessions */
	protected $session;
	/** @var SystemMessages */
	protected $sysMessages;
	/** @var Page */
	protected $page;
	/** @var Mode */
	protected $mode;
	/** @var AppHelper */
	protected $appHelper;

	/** @var bool */
	protected $isModal = false;

	public function __construct(
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		IHandleUserSessions $session,
		SystemMessages $sysMessages,
		Page $page,
		Mode $mode,
		AppHelper $appHelper,
		private readonly EventDispatcherInterface $eventDispatcher,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->session     = $session;
		$this->sysMessages = $sysMessages;
		$this->page        = $page;
		$this->mode        = $mode;
		$this->appHelper   = $appHelper;
	}


	protected function content(array $request = []): string
	{
		$requestMode = array_key_exists('mode', $request) ? $request['mode'] : '';

		$this->isModal = $requestMode === 'none';

		if (!$this->session->getLocalUserId()) {
			$this->errorExit($this->t('Permission denied.'), UnauthorizedException::class);
		}

		$postId = $this->parameters['post_id'] ?? 0;
		if (empty($postId)) {
			$this->errorExit($this->t('Post not found.'), BadRequestException::class);
		}

		$fields = [
			'allow_cid', 'allow_gid', 'deny_cid', 'deny_gid', 'gravity', 'sensitive',
			'body', 'title', 'content-warning', 'uri-id', 'wall', 'post-type', 'guid', 'language',
		];

		$item = Post::selectOriginFirst($fields, [
			'id'        => $postId,
			'uid'       => $this->session->getLocalUserId(),
			'author-id' => $this->session->getPublicContactId(),
			'deleted'   => false,
		]);
		if (empty($item)) {
			$this->errorExit($this->t('Post not found.'), BadRequestException::class);
		}

		$user = User::getById($this->session->getLocalUserId());

		$output = Renderer::replaceMacros(Renderer::getMarkupTemplate('section_title.tpl'), [
			'$title' => $this->t('Edit post'),
		]);

		$this->page['htmlhead'] .= Renderer::replaceMacros(Renderer::getMarkupTemplate('jot-header.tpl'), [
			'$ispublic'      => '&nbsp;',
			'$geotag'        => '',
			'$nickname'      => $this->session->getLocalUserNickname(),
			'$postPublished' => $this->t('Post published.'),
			'$goToPost'      => $this->t('Go to post'),
			'$is_mobile'     => $this->mode->isMobile(),
		]);

		if (strlen((string) $item['allow_cid']) || strlen((string) $item['allow_gid']) || strlen((string) $item['deny_cid']) || strlen((string) $item['deny_gid'])) {
			$lockstate = 'lock';
		} else {
			$lockstate = 'unlock';
		}

		$item['body'] = Media::addAttachmentsToBody($item['uri-id'], $item['body']);
		$item         = Media::addHTMLAttachmentToItem($item);

		$languages = $this->l10n->getLanguageSelection();
		$language  = !empty($item['language']) ? array_key_first(json_decode((string) $item['language'], true) ?? []) : null;
		if (!array_key_exists((string) $language, $languages)) {
			$language = L10n::UNDETERMINED_LANGUAGE;
		}

		$jotplugins = $this->eventDispatcher->dispatch(
			new HtmlFilterEvent(HtmlFilterEvent::JOT_TOOL, ''),
		)->getHtml();

		$output .= Renderer::replaceMacros(Renderer::getMarkupTemplate('jot.tpl'), [
			'$is_edit'             => true,
			'$return_path'         => '/display/' . $item['guid'],
			'$action'              => 'item',
			'$share'               => $this->t('Save'),
			'$loading'             => $this->t('Loading...'),
			'$upload'              => $this->t('Upload photo'),
			'$shortupload'         => $this->t('upload photo'),
			'$attach'              => $this->t('Attach file'),
			'$shortattach'         => $this->t('attach file'),
			'$weblink'             => $this->t('Insert web link'),
			'$shortweblink'        => $this->t('web link'),
			'$video'               => $this->t('Insert video link'),
			'$shortvideo'          => $this->t('video link'),
			'$audio'               => $this->t('Insert audio link'),
			'$shortaudio'          => $this->t('audio link'),
			'$setloc'              => $this->t('Set your location'),
			'$shortsetloc'         => $this->t('set location'),
			'$noloc'               => $this->t('Clear browser location'),
			'$shortnoloc'          => $this->t('clear location'),
			'$wait'                => $this->t('Please wait'),
			'$permset'             => $this->t('Permission settings'),
			'$wall'                => $item['wall'],
			'$posttype'            => $item['post-type'],
			'$content'             => $this->undoPostTagging($item['body']),
			'$post_id'             => $postId,
			'$defloc'              => $user['default-location'],
			'$visitor'             => 'none',
			'$pvisit'              => 'none',
			'$emailcc'             => $this->t('CC: email addresses'),
			'$public'              => $this->t('Public post'),
			'$title'               => $item['title'],
			'$placeholdertitle'    => $this->t('Set title'),
			'$summary'             => $item['content-warning'],
			'$placeholdersummary'  => (Feature::isEnabled($this->session->getLocalUserId(), Feature::SUMMARY) ? $this->t('Set summary, abstract or spoiler text') : ''),
			'$category'            => Category::getCSVByURIId($item['uri-id'], $this->session->getLocalUserId(), Category::CATEGORY),
			'$placeholdercategory' => (Feature::isEnabled($this->session->getLocalUserId(), Feature::CATEGORIES) ? $this->t("Categories (comma-separated list)") : ''),
			'$emtitle'             => $this->t('Example: bob@example.com, mary@example.com'),
			'$lockstate'           => $lockstate,
			'$acl'                 => '',
			'$bang'                => ($lockstate === 'lock' ? '!' : ''),
			'$profile_uid'         => $this->session->getLocalUserId(),
			'$preview'             => $this->t('Preview'),
			'$jotplugins'          => $jotplugins,
			'$cancel'              => $this->t('Cancel'),
			'$rand_num'            => Crypto::randomDigits(12),

			// Formatting button labels
			'$edbold'   => $this->t('Bold'),
			'$editalic' => $this->t('Italic'),
			'$eduline'  => $this->t('Underline'),
			'$edquote'  => $this->t('Quote'),
			'$edemojis' => $this->t('Add emojis'),
			'$edcode'   => $this->t('Code'),
			'$edurl'    => $this->t('Web link'),
			'$edattach' => $this->t('Link or Media'),

			//jot nav tab (used in some themes)
			'$message'      => $this->t('Message'),
			'$browser'      => $this->t('Add file'),
			'$shortpermset' => $this->t('Permissions'),

			'$language_label' => $this->t('Language'),
			'$language'       => $language,
			'$languages'      => $languages,

			'$compose_link_title' => $this->t('Open Compose page'),
		]);

		return $output;
	}

	/**
	 * Removes Tags from the item-body
	 *
	 * @param string $body The item body
	 *
	 * @return string the new item body without tagging
	 */
	protected function undoPostTagging(string $body)
	{
		$matches = null;
		$content = preg_match_all('/([!#@])\[url=(.*?)\](.*?)\[\/url\]/ism', $body, $matches, PREG_SET_ORDER);
		if ($content) {
			foreach ($matches as $match) {
				if (in_array($match[1], ['!', '@'])) {
					$contact  = Contact::getByURL($match[2], false, ['addr']);
					$match[3] = empty($contact['addr']) ? $match[2] : $contact['addr'];
				}
				$body = str_replace($match[0], $match[1] . $match[3], $body);
			}
		}
		return $body;
	}

	/**
	 * Exists the current Module because of an error
	 *
	 * @param string $message        The error message
	 * @param string $exceptionClass In case it's a modal, throw an exception instead of an redirect
	 *
	 * @return void
	 */
	protected function errorExit(string $message, string $exceptionClass)
	{
		if ($this->isModal) {
			throw new $exceptionClass($message);
		} else {
			$this->sysMessages->addNotice($message);
			$this->baseUrl->redirect();
		}
	}
}
