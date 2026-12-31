<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired when the coordinates of a location are looked up, to allow addons to provide the coordinates.
 *
 * @internal
 */
final class MapGetCoordinatesEvent extends AbstractEvent
{
	public const NAME = 'friendica.data.map_get_coordinates';

	/**
	 * @internal
	 *
	 * @param string|int|float|null $lat Latitude, a geocoder addon can provide a numeric value
	 * @param string|int|float|null $lon Longitude, a geocoder addon can provide a numeric value
	 */
	public function __construct(
		private readonly string $location,
		private string|int|float|null $lat = null,
		private string|int|float|null $lon = null,
	) {
		parent::__construct(self::NAME);
	}

	public function getLocation(): string
	{
		return $this->location;
	}

	public function getLatitude(): string|int|float|null
	{
		return $this->lat;
	}

	public function setLatitude(string|int|float|null $lat): void
	{
		$this->lat = $lat;
	}

	public function getLongitude(): string|int|float|null
	{
		return $this->lon;
	}

	public function setLongitude(string|int|float|null $lon): void
	{
		$this->lon = $lon;
	}
}
