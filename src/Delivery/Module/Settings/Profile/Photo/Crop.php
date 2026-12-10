<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Settings\Profile\Photo;

use Friendica\Base\Render\Renderer;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Media\Photo;
use Friendica\Domain\User\Profile;
use Friendica\Delivery\Module\BaseSettings;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\NotFoundException;

class Crop extends BaseSettings
{
	protected function post(array $request = [])
	{
		if (!DI::userSession()->isAuthenticated()) {
			return;
		}

		$photo_prefix = $this->parameters['guid'];
		$resource_id  = $photo_prefix;
		$scale        = 0;
		if (substr((string) $photo_prefix, -2, 1) == '-') {
			[$resource_id, $scale] = explode('-', (string) $photo_prefix);
		}

		$path = 'profile/' . DI::userSession()->getLocalUserNickname();

		if (!empty($request['canceled'])) {
			DI::baseUrl()->redirect($path . '/photos');
		}

		self::checkFormSecurityTokenRedirectOnError('settings/profile/photo/crop/' . $photo_prefix, 'settings_profile_photo_crop');

		// set an already uploaded photo as profile photo
		if (($request['action'] ?? '') === 'select') {
			$this->selectProfilePhoto($resource_id);
			DI::baseUrl()->redirect($path);
		}

		$action = $_POST['action'] ?? 'crop';

		// Image selection origin is top left
		$selectionX = intval($_POST['xstart'] ?? 0);
		$selectionY = intval($_POST['ystart'] ?? 0);
		$selectionW = intval($_POST['width'] ?? 0);
		$selectionH = intval($_POST['height'] ?? 0);

		$base_image = Photo::selectFirst([], ['resource-id' => $resource_id, 'uid' => DI::userSession()->getLocalUserId(), 'scale' => $scale]);
		if (DBA::isResult($base_image)) {
			$Image = Photo::getImageForPhoto($base_image);

			if ($Image->isValid()) {
				// If setting for the default profile, unset the profile photo flag from any other photos I own
				DBA::update('photo', ['profile' => 0], ['uid' => DI::userSession()->getLocalUserId()]);

				// Normalizing expected square crop parameters
				$selectionW = $selectionH = min($selectionW, $selectionH);

				$imageIsSquare        = $Image->getWidth() === $Image->getHeight();
				$selectionIsFullImage = $selectionX === 0 && $selectionY === 0 && $selectionW === $Image->getWidth() && $selectionH === $Image->getHeight();

				// Bypassed UI with a rectangle image, we force a square cropped image
				if (!$imageIsSquare && $action == 'skip') {
					$selectionX = $selectionY = 0;
					$selectionW = $selectionH = min($Image->getWidth(), $Image->getHeight());
					$action     = 'crop';
				}

				// Selective crop if it was asked and the selection isn't the full image
				if ($action == 'crop'
					&& !($imageIsSquare && !$selectionIsFullImage)
				) {
					$Image->crop(300, $selectionX, $selectionY, $selectionW, $selectionH);
					$resource_id = Photo::newResource();
				} else {
					$Image->scaleDown(300);
				}

				$condition = ['resource-id' => $resource_id, 'uid' => DI::userSession()->getLocalUserId(), 'contact-id' => 0];

				$r = Photo::store(
					$Image,
					DI::userSession()->getLocalUserId(),
					0,
					$resource_id,
					$base_image['filename'],
					DI::l10n()->t(Photo::PROFILE_PHOTOS),
					4,
					Photo::USER_AVATAR,
				);
				if ($r === false) {
					DI::sysmsg()->addNotice(DI::l10n()->t('Image size reduction [%s] failed.', '300'));
				} else {
					Photo::update(['profile' => true], array_merge($condition, ['scale' => 4]));
				}

				$Image->scaleDown(80);

				$r = Photo::store(
					$Image,
					DI::userSession()->getLocalUserId(),
					0,
					$resource_id,
					$base_image['filename'],
					DI::l10n()->t(Photo::PROFILE_PHOTOS),
					5,
					Photo::USER_AVATAR,
				);
				if ($r === false) {
					DI::sysmsg()->addNotice(DI::l10n()->t('Image size reduction [%s] failed.', '80'));
				} else {
					Photo::update(['profile' => true], array_merge($condition, ['scale' => 5]));
				}

				$Image->scaleDown(48);

				$r = Photo::store(
					$Image,
					DI::userSession()->getLocalUserId(),
					0,
					$resource_id,
					$base_image['filename'],
					DI::l10n()->t(Photo::PROFILE_PHOTOS),
					6,
					Photo::USER_AVATAR,
				);
				if ($r === false) {
					DI::sysmsg()->addNotice(DI::l10n()->t('Image size reduction [%s] failed.', '48'));
				} else {
					Photo::update(['profile' => true], array_merge($condition, ['scale' => 6]));
				}

				Contact::updateSelfFromUserID(DI::userSession()->getLocalUserId(), true);

				DI::sysmsg()->addInfo(DI::l10n()->t('Shift-reload the page or clear browser cache if the new photo does not display immediately.'));

				// Update global directory in background
				Profile::publishUpdate(DI::userSession()->getLocalUserId());
			} else {
				DI::sysmsg()->addNotice(DI::l10n()->t('Unable to process image'));
			}
		}

		DI::baseUrl()->redirect($path);
	}

	private function selectProfilePhoto(string $resource_id): void
	{
		$condition = ['resource-id' => $resource_id, 'uid' => DI::userSession()->getLocalUserId(), 'photo-type' => Photo::USER_AVATAR, 'scale' => 5];
		if (!Photo::exists($condition)) {
			throw new NotFoundException(DI::l10n()->t('Photo not found.'));
		}

		Photo::update(['profile' => false], ['uid' => DI::userSession()->getLocalUserId()]);

		Photo::update(['profile' => true], ['resource-id' => $resource_id, 'uid' => DI::userSession()->getLocalUserId()]);

		Contact::updateSelfFromUserID(DI::userSession()->getLocalUserId(), true);

		// Update global directory in background
		Profile::publishUpdate(DI::userSession()->getLocalUserId());

		DI::sysmsg()->addInfo(DI::l10n()->t('Profile picture successfully updated.'));
	}

	protected function content(array $request = []): string
	{
		if (!DI::userSession()->isAuthenticated()) {
			throw new ForbiddenException(DI::l10n()->t('Permission denied.'));
		}

		parent::content();

		$resource_id = $this->parameters['guid'];

		$photos = Photo::selectToArray([], ['resource-id' => $resource_id, 'uid' => DI::userSession()->getLocalUserId()], ['order' => ['scale' => false]]);
		if (!DBA::isResult($photos)) {
			throw new NotFoundException(DI::l10n()->t('Photo not found.'));
		}

		$havescale = false;
		$smallest  = 0;
		foreach ($photos as $photo) {
			$smallest  = $photo['scale'] == 1 ? 1 : $smallest;
			$havescale = $havescale || $photo['scale'] == 5;
		}

		// set an already uploaded photo as profile photo
		// if photo is in 'Profile Photos', change it in db
		if ($photos[0]['photo-type'] == Photo::USER_AVATAR && $havescale) {
			return Renderer::replaceMacros(Renderer::getMarkupTemplate('confirm.tpl'), [
				'$l10n' => [
					'message' => DI::l10n()->t('Do you really want to use this photo as your profile picture?'),
					'confirm' => DI::l10n()->t('Use as profile picture'),
					'cancel'  => DI::l10n()->t('Cancel'),
				],
				'$method'        => 'post',
				'$confirm_url'   => 'settings/profile/photo/crop/' . $resource_id . '?action=select',
				'$confirm_name'  => 'form_security_token',
				'$confirm_value' => self::getFormSecurityToken('settings_profile_photo_crop'),
			]);
		}

		$Image = Photo::getImageForPhoto($photos[0]);
		if (!$Image->isValid()) {
			throw new InternalServerErrorException();
		}

		$imagecrop = [
			'resource-id' => $resource_id,
			'scale'       => $smallest,
			'ext'         => $Image->getExt(),
		];

		$isSquare = $Image->getWidth() === $Image->getHeight();

		DI::page()['htmlhead'] .= Renderer::replaceMacros(Renderer::getMarkupTemplate('settings/profile/photo/crop_head.tpl'), []);

		$filename = $imagecrop['resource-id'] . '-' . $imagecrop['scale'] . $imagecrop['ext'];
		$tpl      = Renderer::getMarkupTemplate('settings/profile/photo/crop.tpl');
		$o        = Renderer::replaceMacros($tpl, [
			'$filename'            => $filename,
			'$resource'            => $imagecrop['resource-id'] . '-' . $imagecrop['scale'],
			'$image_url'           => DI::baseUrl() . '/photo/' . $filename,
			'$title'               => DI::l10n()->t('Crop Image'),
			'$desc'                => DI::l10n()->t('Please adjust the image cropping for optimum viewing.'),
			'$form_security_token' => self::getFormSecurityToken('settings_profile_photo_crop'),
			'$skip'                => $isSquare ? DI::l10n()->t('Use Image As Is') : '',
			'$crop'                => DI::l10n()->t('Crop Image'),
		]);

		return $o;
	}
}
