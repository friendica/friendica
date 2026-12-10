<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Debug;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Domain\Contact\Probe as NetworkProbe;
use Friendica\Base\Network\HTTPException\ForbiddenException;

/**
 * Fetch information (protocol endpoints and user information) about a given uri
 */
class Probe extends BaseModule
{
	protected function content(array $request = []): string
	{
		if (!DI::userSession()->getLocalUserId()) {
			throw new ForbiddenException(DI::l10n()->t('Only logged in users are permitted to perform a probing.'));
		}

		$addr = $_GET['addr'] ?? '';
		$res  = '';

		if (!empty($addr)) {
			$addr = NetworkProbe::cleanURI($addr);
			$res  = NetworkProbe::uri($addr, '', 0);
			$res  = print_r($res, true);
		}

		$tpl = Renderer::getMarkupTemplate('probe.tpl');
		return Renderer::replaceMacros($tpl, [
			'$title'  => DI::l10n()->t('Probe Diagnostic'),
			'$output' => DI::l10n()->t('Output'),
			'$submit' => DI::l10n()->t('Submit'),
			'$addr'   => ['addr',
				DI::l10n()->t('Lookup address'),
				$addr,
				'',
				DI::l10n()->t('Required'),
			],
			'$res' => $res,
		]);
	}
}
