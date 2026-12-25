<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use DOMDocument;
use DOMElement;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Util\BasePath;
use Friendica\Base\Util\Network;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\XML;
use Psr\Log\LoggerInterface;

/**
 * Prints the opensearch description document
 * @see https://github.com/dewitt/opensearch/blob/master/opensearch-1-1-draft-6.md#opensearch-description-document
 */
class OpenSearch extends BaseModule
{
	/** @var string */
	private $basePath;

	public function __construct(BasePath $basePath, private readonly IManageConfigValues $config, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
		$this->basePath = $basePath->getPath();
	}

	/**
	 * @throws \Exception
	 */
	protected function rawContent(array $request = [])
	{
		XML::fromArray(
			[
				'OpenSearchDescription' => [
					'@attributes' => [
						'xmlns' => 'http://a9.com/-/spec/opensearch/1.1/',
					],
					'ShortName'      => $this->baseUrl->getHost(),
					'Description'    => $this->l10n->t('Search in Friendica %s', $this->baseUrl->getHost()),
					'Contact'        => 'https://github.com/friendica/friendica/issues',
					'InputEncoding'  => 'UTF-8',
					'OutputEncoding' => 'UTF-8',
					'Developer'      => 'Friendica Developer Team',
				],
			],
			/** @var DOMDocument $xml */
			$xml,
		);

		/** @var DOMElement $parent */
		$parent = $xml->getElementsByTagName('OpenSearchDescription')[0];

		if (file_exists($this->basePath . '/favicon.ico')) {
			$shortcut_icon = '/favicon.ico';
		} else {
			$shortcut_icon = $this->config->get('system', 'shortcut_icon');
		}

		if (!empty($shortcut_icon)) {
			$shortcut_icon = Network::addBasePath($shortcut_icon, $this->baseUrl);
			$imagedata     = getimagesize($shortcut_icon);
		}

		if (!empty($imagedata)) {
			XML::addElement($xml, $parent, 'Image', $shortcut_icon, [
				'width'  => $imagedata[0],
				'height' => $imagedata[1],
				'type'   => $imagedata['mime'],
			]);
		} else {
			XML::addElement(
				$xml,
				$parent,
				'Image',
				$this->baseUrl . '/images/friendica-16.png',
				[
					'height' => 16,
					'width'  => 16,
					'type'   => 'image/png',
				],
			);
		}

		XML::addElement($xml, $parent, 'Url', '', [
			'type'     => 'text/html',
			'method'   => 'get',
			'template' => $this->baseUrl . '/search?q={searchTerms}',
		]);

		XML::addElement($xml, $parent, 'Url', '', [
			'type'     => 'application/opensearchdescription+xml',
			'rel'      => 'self',
			'template' => $this->baseUrl . '/opensearch',
		]);

		$this->earlyHttpExit($xml->saveXML(), Response::TYPE_XML, 'application/opensearchdescription+xml');
	}
}
