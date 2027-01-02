// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

window.onDocumentReady('.federation-chart canvas', function () {
	document.querySelectorAll('.federation-chart canvas').forEach(function (canvas) {
		const chart = JSON.parse(canvas.dataset.chart);
		const horizontal = chart.type === 'horizontalBar';
		const textColor = getComputedStyle(canvas).color;

		const numberAxis = {
			gridLines: {color: 'rgba(128, 128, 128, 0.25)', drawBorder: false, zeroLineColor: 'rgba(128, 128, 128, 0.5)'},
			ticks: {
				beginAtZero: true,
				fontColor: textColor,
				maxTicksLimit: 5,
				callback: function (value) {
					return value % 1 ? '' : value.toLocaleString(chart.locale);
				},
			},
		};
		const labelAxis = {
			gridLines: {display: false},
			ticks: {autoSkip: false, fontColor: textColor},
		};

		new Chart(canvas, {
			type: chart.type,
			data: {
				labels: chart.labels,
				datasets: [{data: chart.values, backgroundColor: '#2a78d6', maxBarThickness: 18}],
			},
			options: {
				animation: {duration: 0},
				legend: {display: false},
				maintainAspectRatio: false,
				scales: {
					xAxes: [horizontal ? numberAxis : labelAxis],
					yAxes: [horizontal ? labelAxis : numberAxis],
				},
				tooltips: {
					callbacks: {
						label: function (item) {
							return chart.values[item.index].toLocaleString(chart.locale);
						},
					},
				},
				onHover: function (event, elements) {
					canvas.style.cursor = elements.length && chart.urls[elements[0]._index] ? 'pointer' : '';
				},
				onClick: function (event, elements) {
					if (elements.length && chart.urls[elements[0]._index]) {
						window.location.href = chart.urls[elements[0]._index];
					}
				},
			},
		});
	});
});
