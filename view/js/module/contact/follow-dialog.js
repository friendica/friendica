// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

// Dialog to follow a feed, a group or a video channel by its address, see follow/dialog.tpl.
// With SPA navigation this script runs again when the user comes back to one of the pages,
// so the handler is removed before it is registered again.

// The dialog stays open with the error message when the contact couldn't be followed.
// After following, the page is reloaded, so that the new contact and the message of the server are shown.
function followByDialog(form) {
	var error  = form.querySelector('.follow-dialog-error');
	var button = form.querySelector('button[type="submit"]');
	var data   = new FormData(form);

	data.append('format', 'json');
	error.textContent = '';
	button.disabled   = true;

	fetch(form.action, {method: 'POST', body: data})
		.then(function (response) {
			if (!response.ok) {
				throw new Error('HTTP status ' + response.status);
			}
			return response.json();
		})
		.then(function (result) {
			if (!result.success) {
				error.textContent = result.message;
				return;
			}

			$.fancybox.close();
			form.reset();
			if (spaEnabled && window.up) {
				up.navigate({url: window.location.href});
			} else {
				window.location.reload();
			}
		})
		.catch(function (exception) {
			console.error('Contact could not be followed', exception);
			error.textContent = form.dataset.error;
		})
		.finally(function () {
			button.disabled = false;
		});
}

if (window.__followDialogHandler) {
	document.removeEventListener('submit', window.__followDialogHandler);
}

window.__followDialogHandler = function (event) {
	if (event.target.matches('.follow-dialog-form')) {
		event.preventDefault();
		followByDialog(event.target);
	}
};

document.addEventListener('submit', window.__followDialogHandler);
