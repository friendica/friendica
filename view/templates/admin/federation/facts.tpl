{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<dl class="federation-facts">
	{{foreach $facts as $label => $value}}
	<div>
		<dt>{{$label}}</dt>
		<dd>{{$value}}</dd>
	</div>
	{{/foreach}}
</dl>
