<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FriendicaAddons\NewKind;

function request(): int
{
	filter_input(INPUT_GET, 'a');
	filter_input_array(INPUT_POST);

	return \FRIENDICA_TEST_CONSTANT + strlen(PHP_EOL);
}
