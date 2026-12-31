<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol;

use Friendica\DI;
use Friendica\Protocol\Feed;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

/**
 * Feeds without a usable image get the preview image or the icon of the linked page as their avatar
 */
class FeedAvatarTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const PREVIEW = '<meta property="og:image" content="%s/preview.png">';
	private const ICON    = '<link rel="icon" sizes="96x96" href="%s/icon.png">';

	/** @var string Base of all URLs, it differs in every test since the results of the requests are cached */
	private string $base;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		// The remote server is an IP literal from TEST-NET-2, it needs no DNS entry
		DI::config()->set('system', 'block_private_addresses', false);

		$this->base = 'https://198.51.100.1/' . uniqid();
	}

	protected function tearDown(): void
	{
		$this->tearDownHandler();

		parent::tearDown();
	}

	private static function png(int $size): string
	{
		ob_start();
		imagepng(imagecreatetruecolor($size, $size));

		return (string) ob_get_clean();
	}

	/**
	 * The size can be read from the header of an ICO file, but the image can't be decoded
	 */
	private static function ico(): string
	{
		return pack('vvvCCCCvvVV', 0, 1, 1, 64, 64, 0, 0, 1, 32, 4, 22) . 'test';
	}

	/**
	 * @param string $head  Header of the linked page
	 * @param array  $files Content of the images, keyed by their path
	 */
	private function serve(string $head, array $files): void
	{
		$this->httpRequestHandler->setHandler(function (RequestInterface $request) use ($head, $files): PromiseInterface {
			$path = substr((string) $request->getUri(), strlen($this->base));
			if ($path === '/page') {
				$html = '<!DOCTYPE html><html><head><title>Page</title>' . str_replace('%s', $this->base, $head) . '</head><body><p>Page</p></body></html>';

				return Create::promiseFor(new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html));
			}

			return Create::promiseFor(isset($files[$path]) ? new Response(200, ['Content-Type' => 'image/png'], $files[$path]) : new Response(404));
		});
	}

	private function importAvatar(string $image): string
	{
		$xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Feed</title><link>' . $this->base . '/page</link>'
			. ($image !== '' ? '<image><url>' . $image . '</url></image>' : '')
			. '<item><title>Entry</title><link>' . $this->base . '/entry</link></item></channel></rss>';

		return Feed::import($xml)['header']['author-avatar'];
	}

	public static function dataAvatar(): array
	{
		$png = self::png(100);

		return [
			'feed without image'           => ['', self::PREVIEW, ['/preview.png' => $png], '/preview.png'],
			'feed with valid image'        => ['/logo.png', self::PREVIEW, ['/logo.png' => $png, '/preview.png' => $png], '/logo.png'],
			'feed with broken image'       => ['/logo.png', self::PREVIEW, ['/preview.png' => $png], '/preview.png'],
			'feed with undecodable image'  => ['/logo.png', self::PREVIEW, ['/logo.png' => self::ico(), '/preview.png' => $png], '/preview.png'],
			'page with icon'               => ['', self::ICON, ['/icon.png' => $png], '/icon.png'],
			'page with broken preview'     => ['', self::PREVIEW . self::ICON, ['/icon.png' => $png], '/icon.png'],
			'page with undecodable images' => ['', self::PREVIEW . self::ICON, ['/preview.png' => self::ico(), '/icon.png' => self::ico()], ''],
			'page with undecodable image'  => ['', self::PREVIEW . self::ICON, ['/preview.png' => self::ico(), '/icon.png' => $png], '/icon.png'],
			'page with small icon'         => ['', self::ICON, ['/icon.png' => self::png(32)], ''],
			'page without image'           => ['', '', [], ''],
			'broken image, page without'   => ['/logo.png', '', [], '/logo.png'],
		];
	}

	#[DataProvider('dataAvatar')]
	public function testAvatar(string $image, string $head, array $files, string $expected): void
	{
		$this->serve($head, $files);

		$avatar = $this->importAvatar($image !== '' ? $this->base . $image : '');

		self::assertSame($expected !== '' ? $this->base . $expected : '', $avatar);
	}

	public function testRelativeImageIsKept(): void
	{
		$this->serve(self::PREVIEW, ['/preview.png' => self::png(100)]);

		self::assertSame('/logo.png', $this->importAvatar('/logo.png'));
	}

	public function testUnreadablePageDoesNotStopTheImport(): void
	{
		$this->httpRequestHandler->setHandler(fn (): PromiseInterface => throw new \Error('Page can not be read'));

		self::assertSame('', $this->importAvatar(''));
	}
}
