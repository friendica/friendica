<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * Settings hooks as addons implement them, for testing purpose only
 */

declare(strict_types=1);

function settingstest_addon_panel(array &$data): void
{
	$data = [
		'addon' => 'paneladdon',
		'title' => 'Panel title',
		'html'  => '<p>panel body</p>',
	];
}

function settingstest_addon_buttons(array &$data): void
{
	$data = [
		'addon'  => 'buttonaddon',
		'title'  => 'Button title',
		'submit' => ['first-submit' => 'First', 'second-submit' => 'Second', 'hidden-submit' => null],
	];
}

function settingstest_addon_label(array &$data): void
{
	$data = [
		'addon'  => 'labeladdon',
		'title'  => 'Label title',
		'submit' => 'Own label',
	];
}

function settingstest_addon_link(array &$data): void
{
	$data = [
		'addon' => 'linkaddon',
		'title' => 'Link title',
		'href'  => 'settings/linkaddon',
	];
}

function settingstest_addon_silent(array &$data): void {}

function settingstest_connector(array &$data): void
{
	$data = [
		'connector' => 'testconnector',
		'title'     => 'Connector title',
		'image'     => 'images/testconnector.png',
		'enabled'   => false,
		'html'      => '<p>connector body</p>',
	];
}

function settingstest_connector_silent(array &$data): void {}
