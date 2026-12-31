// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

// This script is only loaded on the feed pages. With SPA navigation it runs again when the user comes back to
// one of these pages, so the document wide handlers are removed before they are registered again.

// Feed posts without a loadable preview picture are shown without the picture.
// The play button of podcasts and videos stays, only its picture is replaced by a placeholder.
function hideFeedPostImage(image) {
	var preview = image.closest('.feed-post-image');
	if (!preview) {
		return;
	}

	if (preview.classList.contains('feed-post-play')) {
		image.remove();
		preview.classList.add('feed-post-no-image');
	} else {
		preview.remove();
	}
}

// With "keepalive" the request is still sent when the followed link leaves the page.
function markFeedPostSeen(post) {
	if (!post) {
		return;
	}

	if (post.classList.contains('unseen')) {
		var data = new FormData();
		data.append('form_security_token', getActionToken());
		fetch('feeds/seen/' + post.dataset.feedPost, {method: 'POST', body: data, keepalive: true})
			.then(function (response) {
				if (!response.ok) {
					console.error('Feed post could not be marked as seen', post.dataset.feedPost, response.status);
				}
			})
			.catch(function (error) {
				console.error('Feed post could not be marked as seen', post.dataset.feedPost, error);
			});
	}

	post.classList.remove('unseen');
}

if (window.__feedsHandlers) {
	document.removeEventListener('error', window.__feedsHandlers.error, true);
	document.removeEventListener('click', window.__feedsHandlers.follow);
	document.removeEventListener('auxclick', window.__feedsHandlers.follow);
	document.removeEventListener('play', window.__feedsHandlers.play, true);
}

window.__feedsHandlers = {
	// The error event doesn't bubble, so it is caught in the capture phase, which also covers content loaded later.
	error: function (event) {
		if (event.target instanceof HTMLImageElement) {
			hideFeedPostImage(event.target);
		}
	},
	follow: function (event) {
		if (event.type === 'auxclick' && event.button !== 1) {
			return;
		}

		var link = event.target.closest('a[href]');
		markFeedPostSeen(link ? link.closest('[data-feed-post]') : null);
	},
	// The play event doesn't bubble, so it is caught in the capture phase
	play: function (event) {
		if (event.target instanceof HTMLMediaElement) {
			markFeedPostSeen(event.target.closest('[data-feed-post]'));
		}
	},
};

document.addEventListener('error', window.__feedsHandlers.error, true);
document.addEventListener('click', window.__feedsHandlers.follow);
document.addEventListener('auxclick', window.__feedsHandlers.follow);
document.addEventListener('play', window.__feedsHandlers.play, true);

// Pictures that failed before this script was loaded in the footer didn't reach the error handler
window.onDocumentReady('.feed-post-list, .group-list', function () {
	document.querySelectorAll('.feed-post-image img').forEach(function (image) {
		if (image.complete && image.naturalWidth === 0) {
			hideFeedPostImage(image);
		}
	});
});
