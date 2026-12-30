// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

// With SPA navigation this script runs again when the user comes back to the page,
// so the handlers are removed before they are registered again.
window.onDocumentReady('#profile-theme-options', function () {
	$('body')
		.off('click.profile-theme')
		.on('click.profile-theme', '.theme-image-select', function () {
			Dialog.doImageBrowser('profiletheme', this.dataset.field);
		})
		.off('fbrowser.photo.profiletheme')
		.on('fbrowser.photo.profiletheme', function (e, filename, embedcode, id, img) {
			// The browser returns a preview, the scale 0 is the original size
			$('#id_' + id).val(img.replace(/-\d+(\.\w+)?$/, '-0$1'));
			if ($.colorbox) {
				$.colorbox.close();
			}
		});
});
