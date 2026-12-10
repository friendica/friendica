<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Media\Attach;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Media\Photo;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Util\Strings;
use Friendica\Domain\Post\Entity\PostMedia;

/**
 * @see https://docs.joinmastodon.org/methods/statuses/media/
 */
class Media extends BaseApi
{
	protected function post(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'file'        => $_FILES['file'] ?? [], // The file to be attached, using multipart form data.
			'thumbnail'   => [], // The custom thumbnail of the media to be attached, using multipart form data.
			'description' => '', // A plain-text description of the media, for accessibility purposes.
			'focus'       => '', // Two floating points (x,y), comma-delimited ranging from -1.0 to 1.0
		], $request);

		$this->logger->info('Photo post', ['request' => $request, 'files' => $_FILES]);

		if (empty($request['file'])) {
			$this->logger->notice('Upload is invalid', ['request' => $request]);
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$type = \Friendica\Domain\Post\Media::getType($request['file']['type']);

		if (in_array($type, [PostMedia::TYPE_IMAGE, PostMedia::TYPE_UNKNOWN, PostMedia::TYPE_APPLICATION])) {
			$media = Photo::upload($uid, $request['file'], '', null, null, '', '', $request['description']);

			if (empty($media)) {
				$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity('Error while uploading media.'));
			}

			$this->logger->info('Uploaded photo', ['media' => $media]);
			$this->earlyJsonExit(DI::mstdnAttachment()->createFromPhoto($media['id']));
		}

		$tempFileName = $request['file']['tmp_name'];
		$fileName     = basename((string) $request['file']['name']);
		$fileSize     = intval($request['file']['size']);
		$maxFileSize  = Strings::getBytesFromShorthand(DI::config()->get('system', 'maxfilesize'));

		if ($fileSize <= 0) {
			$this->logger->notice('Filesize is invalid', ['size' => $fileSize, 'request' => $request]);
			@unlink($tempFileName);
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		if ($maxFileSize && $fileSize > $maxFileSize) {
			$this->logger->notice('Filesize is too large', ['size' => $fileSize, 'max' => $maxFileSize, 'request' => $request]);
			@unlink($tempFileName);
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$id = Attach::storeFile($tempFileName, self::getCurrentUserID(), $fileName, $request['file']['type'], '<' . Contact::getPublicIdByUserId(self::getCurrentUserID()) . '>');
		@unlink($tempFileName);
		$this->logger->info('Uploaded media', ['id' => $id]);
		$this->earlyJsonExit(DI::mstdnAttachment()->createFromAttach($id));
	}

	protected function delete(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$id = $this->parameters['id'];

		if (DI::mstdnAttachment()->isAttach($id)) {
			$attachId = (int) substr((string) $id, 7);
			if (!Attach::exists(['id' => $attachId, 'uid' => $uid])) {
				$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
			}

			if (DBA::exists('post-media', ['attach-id' => $attachId])) {
				$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
			}

			Attach::delete(['id' => $attachId, 'uid' => $uid]);
			$this->earlyJsonExit(new \stdClass());
		}

		$photo = Photo::selectFirst(['resource-id'], ['id' => $id, 'uid' => $uid]);
		if (empty($photo['resource-id'])) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		if (Post::exists(['uid' => $uid, 'resource-id' => $photo['resource-id'], 'post-type' => Item::PT_IMAGE, 'origin' => true])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		Photo::delete(['uid' => $uid, 'resource-id' => $photo['resource-id']]);
		Photo::clearAlbumCache($uid);

		$this->earlyJsonExit(new \stdClass());
	}

	public function put(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'file'        => [], // The file to be attached, using multipart form data.
			'thumbnail'   => [], // The custom thumbnail of the media to be attached, using multipart form data.
			'description' => '', // A plain-text description of the media, for accessibility purposes.
			'focus'       => '', // Two floating points (x,y), comma-delimited ranging from -1.0 to 1.0
		], $request);

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		if (DI::mstdnAttachment()->isAttach($this->parameters['id']) && Attach::exists(['id' => substr((string) $this->parameters['id'], 7)])) {
			$this->earlyJsonExit(DI::mstdnAttachment()->createFromAttach((int) substr((string) $this->parameters['id'], 7)));
		}

		$photo = Photo::selectFirst(['resource-id'], ['id' => $this->parameters['id'], 'uid' => $uid]);
		if (empty($photo['resource-id'])) {
			$media = \Friendica\Domain\Post\Media::getById($this->parameters['id']);

			if (empty($media['uri-id'])) {
				$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
			}

			if (!Post::exists(['uri-id' => $media['uri-id'], 'uid' => $uid, 'origin' => true])) {
				$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
			}

			\Friendica\Domain\Post\Media::updateById(['description' => $request['description']], $this->parameters['id']);

			try {
				$attachment = DI::mstdnAttachment()->createFromId((int) ($this->parameters['id'] . '1'));
			} catch (InternalServerErrorException) {
				$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
			}

			$this->earlyJsonExit($attachment);
		}

		Photo::update(['desc' => $request['description']], ['resource-id' => $photo['resource-id']]);

		$this->earlyJsonExit(DI::mstdnAttachment()->createFromPhoto($this->parameters['id']));
	}

	/**
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	protected function get(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$id = $this->parameters['id'];

		if (Photo::exists(['id' => $id, 'uid' => $uid])) {
			$this->earlyJsonExit(DI::mstdnAttachment()->createFromPhoto($id));
		}

		if (DI::mstdnAttachment()->isAttach($id) && Attach::exists(['id' => substr((string) $id, 7)])) {
			$this->earlyJsonExit(DI::mstdnAttachment()->createFromAttach((int) substr((string) $id, 7)));
		}

		$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
	}
}
