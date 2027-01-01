<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module;

use Friendica\BaseModule;
use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Model\Attach as MAttach;
use GuzzleHttp\Psr7\LimitStream;
use GuzzleHttp\Psr7\Response as PsrResponse;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;

/**
 * Attach Module
 */
class Attach extends BaseModule
{
	private const STATUS_PARTIAL_CONTENT       = 206;
	private const STATUS_RANGE_NOT_SATISFIABLE = 416;

	/**
	 * Return to user an attached file given the id
	 */
	protected function rawContent(array $request = [])
	{
		if (empty($this->parameters['item'])) {
			throw new \Friendica\Network\HTTPException\BadRequestException();
		}

		$item_id = intval($this->parameters['item']);

		// Check for existence
		$item = MAttach::exists(['id' => $item_id]);
		if ($item === false) {
			throw new \Friendica\Network\HTTPException\NotFoundException(DI::l10n()->t('Item was not found.'));
		}

		// Now we'll fetch the item, if we have enough permission
		$item = MAttach::getByIdWithPermission($item_id);
		if ($item === false) {
			throw new \Friendica\Network\HTTPException\ForbiddenException(DI::l10n()->t('Permission denied.'));
		}

		$data = MAttach::getData($item);
		if (is_null($data)) {
			$this->logger->notice('NULL data for attachment with id ' . $item['id']);
			throw new \Friendica\Network\HTTPException\NotFoundException(DI::l10n()->t('Item was not found.'));
		}

		throw new EarlyExitException($this->createResponse($item, $data));
	}

	private function createResponse(array $item, string $data): ResponseInterface
	{
		$size  = strlen($data);
		$range = $this->getRequestedRange($size);

		if ($range !== null && $range['start'] > $range['end']) {
			return new PsrResponse(self::STATUS_RANGE_NOT_SATISFIABLE, ['Content-Range' => 'bytes */' . $size]);
		}

		$start  = $range['start'] ?? 0;
		$end    = $range['end']   ?? $size - 1;
		$length = $end - $start + 1;

		$headers = [
			'Content-Type'   => (string) $item['filetype'],
			'Content-Length' => (string) $length,
			'Accept-Ranges'  => 'bytes',
			// Use quotes around the filename to prevent a "multiple Content-Disposition"
			// error in Chrome for filenames with commas in them
			'Content-Disposition' => 'attachment; filename="' . preg_replace('/[\x00-\x1F\x7F]/', '', (string) $item['filename']) . '"',
		];

		if ($range !== null) {
			$headers['Content-Range'] = 'bytes ' . $start . '-' . $end . '/' . $size;
		}

		return new PsrResponse(
			$range === null ? 200 : self::STATUS_PARTIAL_CONTENT,
			$headers,
			new LimitStream(Utils::streamFor($data), $length, $start),
		);
	}

	/**
	 * Get the part of the file that the client asks for, media players use it to jump to a position.
	 *
	 * @return array{start: int, end: int}|null First and last byte, null for the whole file. The start is behind the end when the file has no such part.
	 */
	private function getRequestedRange(int $size): ?array
	{
		// Several ranges at once are optional in HTTP, the client gets the whole file then
		if (!preg_match('/^bytes=(\d*)-(\d*)$/D', (string) ($this->server['HTTP_RANGE'] ?? ''), $matches)) {
			return null;
		}

		[, $first, $last] = $matches;

		if ($first === '') {
			// "-500" means the last 500 bytes
			return $last === '' ? null : ['start' => max(0, $size - (int) $last), 'end' => $size - 1];
		}

		if ($last !== '' && (int) $last < (int) $first) {
			return null;
		}

		return ['start' => (int) $first, 'end' => $last === '' ? $size - 1 : min((int) $last, $size - 1)];
	}
}
