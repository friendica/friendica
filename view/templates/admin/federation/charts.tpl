{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="federation-charts">
	{{foreach $charts as $chart}}
	<section>
		<h2>{{$chart.title}}</h2>
		<div class="federation-chart" style="height: {{$chart.height}}px">
			<canvas role="img" aria-label="{{$chart.title}}" data-chart="{{$chart.data}}"></canvas>
		</div>
	</section>
	{{/foreach}}
</div>
