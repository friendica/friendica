// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

// This script is only loaded on the video pages. With SPA navigation it runs again when the user comes back to
// one of these pages, so the document wide handler is removed before it is registered again.

// The page of a video marks it as seen on its own, but the popup player doesn't open this page.
function markVideoSeen(video) {
	if (!video || !video.classList.contains('unseen')) {
		return;
	}

	var data = new FormData();
	data.append('uri-ids', video.dataset.video);
	data.append('form_security_token', getActionToken());
	fetch('item/seen', {method: 'POST', body: data, keepalive: true})
		.then(function (response) {
			if (!response.ok) {
				console.error('Video could not be marked as seen', video.dataset.video, response.status);
			}
		})
		.catch(function (error) {
			console.error('Video could not be marked as seen', video.dataset.video, error);
		});

	// The video can be shown as new video and as latest video of its channel
	document.querySelectorAll('[data-video="' + video.dataset.video + '"]').forEach(function (entry) {
		entry.classList.remove('unseen');
		entry.querySelectorAll('.video-grid-new').forEach(function (label) {
			label.remove();
		});
	});
}

if (window.__videosPlayHandler) {
	document.removeEventListener('click', window.__videosPlayHandler);
}

window.__videosPlayHandler = function (event) {
	var link = event.target.closest('[data-video] a[data-fancybox]');
	markVideoSeen(link ? link.closest('[data-video]') : null);
};

document.addEventListener('click', window.__videosPlayHandler);
