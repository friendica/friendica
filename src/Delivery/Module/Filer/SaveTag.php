<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Filer;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\XML;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Feature\Tag\Category;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Domain\Post\Post;

/**
 * Shows a dialog for adding tags to a file
 */
class SaveTag extends BaseModule
{
	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		if (!DI::userSession()->getLocalUserId()) {
			DI::sysmsg()->addNotice($this->t('You must be logged in to use this module'));
			$baseUrl->redirect();
		}
	}

	protected function post(array $request = [])
	{
		self::checkFormSecurityTokenForbiddenOnError('action');

		$term = XML::unescape(trim($request['term'] ?? ''));

		$item_id = $this->parameters['id'] ?? 0;

		$this->logger->info('filer', ['tag' => $term, 'item' => $item_id]);

		if ($item_id && strlen($term)) {
			$item = Post::selectFirst(['uri-id'], ['id' => $item_id]);
			if (!DBA::isResult($item)) {
				throw new NotFoundException();
			}
			Category::storeFileByURIId($item['uri-id'], DI::userSession()->getLocalUserId(), Category::FILE, $term);
		}
	}

	protected function rawContent(array $request = []): never
	{
		// return filer dialog
		$filetags = Category::getArray(DI::userSession()->getLocalUserId(), Category::FILE);

		$tpl = Renderer::getMarkupTemplate("filer_dialog.tpl");
		echo Renderer::replaceMacros($tpl, [
			'$field'  => ['term', $this->t("Folder:"), '', '', $filetags, $this->t('- select -')],
			'$submit' => $this->t('Save'),
		]);

		exit;
	}
}
