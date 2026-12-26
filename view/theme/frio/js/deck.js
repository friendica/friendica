/**
 * @file view/theme/frio/js/deck.js
 * Deck (/deck): every column is a page embedded as an iframe in the column mode.
 *
 * @license magnet:?xt=urn:btih:0b31508aeb0634b347b8270c7bee4d411b5d4109&dn=agpl-3.0.txt AGPLv3-or-later
 * SPDX-FileCopyrightText: 2010-2026 the Friendica project
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// With SPA navigation the page containers are swapped without a page load, so the
// #deck-host element the columns were built in is replaced by a fresh empty one
// (e.g. when the home link leads to /deck while already on /deck). The deck is
// therefore rebuilt on every "spa:navigate" event, and the listeners of the previous
// instance are removed before, same as when this script runs again after leaving
// and re-entering /deck.
(function () {
	"use strict";

	const STORAGE_KEY = "friendica.deck";

	/**
	 * Builds the deck in the given host element.
	 *
	 * Returns a function that removes the listeners this instance registered
	 * on window and document, so a later instance doesn't run them twice.
	 */
	function buildDeck(host) {
		const config = JSON.parse(host.dataset.config);
		const scroller = document.getElementById("deck-scroller");
		const addMenu = document.getElementById("deck-add-menu");
		const composeModal = document.getElementById("deck-compose-modal");
		const composeFrame = document.getElementById("deck-compose-frame");
		let columns = [];

		host.style.backgroundColor = window.getComputedStyle(document.body).backgroundColor;

		/** Places the host directly below the fixed navigation bars. */
		function placeBelowNavigation() {
			let top = 0;
			["topbar-first", "topbar-second"].forEach(function (id) {
				const bar = document.getElementById(id);
				if (bar) {
					top = Math.max(top, bar.getBoundingClientRect().bottom);
				}
			});

			if (top > 0) {
				host.style.top = top + "px";
			}
		}

		placeBelowNavigation();
		window.addEventListener("resize", placeBelowNavigation);

		/** Returns path and query of a same-origin URL without the column mode parameters, or null. */
		function normalize(path) {
			try {
				const url = new URL(path, baseurl + "/");
				if (url.origin !== window.location.origin) {
					return null;
				}
				url.searchParams.delete("mode");
				url.searchParams.delete("posted");
				return url.pathname + url.search;
			} catch (e) {
				return null;
			}
		}

		function frameUrl(path) {
			const url = new URL(path, window.location.origin);
			url.searchParams.set("mode", "column");
			return url.pathname + url.search;
		}

		function isCompose(path) {
			return /\/compose(\/|$)/.test(path.split("?")[0]);
		}

		function load() {
			try {
				const stored = JSON.parse(window.localStorage.getItem(STORAGE_KEY));
				if (Array.isArray(stored)) {
					return stored.filter(function (column) {
						return column && normalize(column.url) && !isCompose(column.url);
					});
				}
			} catch (e) {
				// Storage is not available or broken, use the defaults.
			}

			return config.defaults.map(function (path) {
				const entry = config.timelines.concat(config.pages).find(function (item) {
					return item.path === path;
				});
				return { url: normalize(path), title: entry ? entry.title : "" };
			});
		}

		function save() {
			try {
				window.localStorage.setItem(STORAGE_KEY, JSON.stringify(columns.filter(function (column) {
					return !column.pending;
				}).map(function (column) {
					return { url: column.url, title: column.title };
				})));
			} catch (e) {
				// Not persisting is acceptable.
			}
		}

		function button(icon, label, onClick) {
			const element = document.createElement("button");
			element.type = "button";
			element.className = "btn btn-link";
			element.title = label;
			element.setAttribute("aria-label", label);
			element.innerHTML = '<i class="' + icon + '" aria-hidden="true"></i>';
			element.addEventListener("click", function () {
				onClick();
				// Don't keep the button highlighted by the focus after the action.
				element.blur();
			});
			return element;
		}

		/** Fills a dropdown menu with all page types a column can show. */
		function fillMenu(menu, onSelect) {
			function item(label, title, onClick) {
				const li = document.createElement("li");
				const link = document.createElement("a");
				link.href = "#";
				link.textContent = label;
				if (title) {
					link.title = title;
				}
				link.addEventListener("click", function (e) {
					e.preventDefault();
					onClick();
				});
				li.appendChild(link);
				menu.appendChild(li);
			}

			function separator() {
				const li = document.createElement("li");
				li.className = "divider";
				li.setAttribute("role", "separator");
				menu.appendChild(li);
			}

			config.timelines.forEach(function (entry) {
				item(entry.title, entry.description, function () { onSelect(entry.path, entry.title); });
			});

			if (config.timelines.length) {
				separator();
			}

			config.pages.forEach(function (entry) {
				item(entry.title, "", function () { onSelect(entry.path, entry.title); });
			});

			[config.circles, config.groups, config.searches].forEach(function (entries) {
				if (entries && entries.length) {
					separator();
					entries.forEach(function (entry) {
						item(entry.title, "", function () { onSelect(entry.path, entry.title); });
					});
				}
			});

			separator();

			item(config.l10n.search.title + "…", "", function () {
				const term = window.prompt(config.l10n.search.prompt);
				if (term) {
					onSelect("search?q=" + encodeURIComponent(term), config.l10n.search.title + ": " + term);
				}
			});

			item(config.l10n.custom.title + "…", "", function () {
				const path = window.prompt(config.l10n.custom.prompt);
				if (path) {
					onSelect(path, "");
				}
			});
		}

		function move(column, offset) {
			const index = columns.indexOf(column);
			const target = index + offset;
			if (target < 0 || target >= columns.length) {
				return;
			}

			columns.splice(index, 1);
			columns.splice(target, 0, column);
			scroller.insertBefore(column.element, scroller.children[target + (offset > 0 ? 1 : 0)] || null);
			save();
		}

		function remove(column) {
			columns.splice(columns.indexOf(column), 1);
			column.element.remove();
			save();
		}

		function reload(column) {
			try {
				column.frame.contentWindow.location.reload();
			} catch (e) {
				column.frame.src = frameUrl(column.url);
			}
		}

		/** Marks the reload button of a column when there are new posts that aren't inserted automatically. */
		function setUnseen(column, unseen) {
			column.reloadButton.classList.toggle("has-new", unseen);
		}

		function scrollToTop(column) {
			try {
				column.frame.contentWindow.scrollTo({ top: 0, behavior: "smooth" });
			} catch (e) {
				// Frame not accessible yet, nothing to scroll.
			}
		}

		/** Shows another page in an existing column. */
		function change(column, path, titleText) {
			const url = normalize(path);
			if (!url) {
				return;
			}

			column.url = url;
			column.title = titleText;
			column.titleElement.textContent = titleText;
			column.frame.title = titleText;
			column.pending = true;
			column.frame.src = frameUrl(url);
		}

		function createColumn(data) {
			const element = document.createElement("section");
			element.className = "friendica-column";

			const header = document.createElement("div");
			header.className = "friendica-column-header";

			const switcher = document.createElement("div");
			switcher.className = "friendica-column-switcher dropdown";

			const toggle = document.createElement("button");
			toggle.type = "button";
			toggle.className = "btn btn-link friendica-column-title dropdown-toggle";
			toggle.title = config.l10n.change;
			toggle.setAttribute("data-toggle", "dropdown");
			toggle.setAttribute("aria-haspopup", "true");
			toggle.setAttribute("aria-expanded", "false");

			const title = document.createElement("span");
			title.textContent = data.title || "";
			toggle.append(title, " ", Object.assign(document.createElement("span"), { className: "caret" }));

			const menu = document.createElement("ul");
			menu.className = "dropdown-menu";
			switcher.append(toggle, menu);

			const frame = document.createElement("iframe");
			frame.src = frameUrl(data.url);
			frame.title = data.title || "";

			// A column is stored after its first load only, so the target of a link without a page of its own isn't replayed.
			const column = { url: data.url, title: data.title || "", element: element, frame: frame, titleElement: title, pending: !!data.pending };

			fillMenu(menu, function (path, titleText) { change(column, path, titleText); });

			column.reloadButton = button("ri-refresh-line", config.l10n.reload, function () { reload(column); });

			header.append(
				switcher,
				button("ri-arrow-up-line", config.l10n.scrollTop, function () { scrollToTop(column); }),
				column.reloadButton,
				button("ri-arrow-left-s-line", config.l10n.moveLeft, function () { move(column, -1); }),
				button("ri-arrow-right-s-line", config.l10n.moveRight, function () { move(column, 1); }),
				button("ri-close-line", config.l10n.remove, function () { remove(column); })
			);
			element.append(header, frame);

			frame.addEventListener("load", function () {
				column.pending = false;
				setUnseen(column, false);
				try {
					// Follow the navigation inside the column so it is restored on the next visit.
					const current = normalize(frame.contentWindow.location.href);
					if (current) {
						column.url = current;
					}
					if (!column.title && frame.contentDocument.title) {
						title.textContent = frame.contentDocument.title;
						frame.title = frame.contentDocument.title;
					}
					save();
				} catch (e) {
					// Not available yet, keep the stored values.
				}
			});

			return column;
		}

		/** Updates the notification counters of the navigation and the columns that show notifications. */
		function refreshNotifications() {
			if (typeof window.NavUpdate === "function") {
				window.NavUpdate();
			}

			columns.forEach(function (column) {
				try {
					const frameWindow = column.frame.contentWindow;
					if (frameWindow.document.getElementById("live-notifications") && typeof frameWindow.triggerLiveUpdates === "function") {
						frameWindow.triggerLiveUpdates(true);
					}
				} catch (e) {
					// Frame not accessible, it is updated with its next load.
				}
			});
		}

		/** Adds a column, directly right of "after" if given, at the end otherwise. */
		function add(path, titleText, after) {
			const url = normalize(path);
			if (!url) {
				return;
			}

			const column = createColumn({ url: url, title: titleText, pending: true });
			if (/\/(notification|notify)\/\d+$/.test(url.split("?")[0])) {
				// Opening the target marks the notification as seen, so show that right away
				column.frame.addEventListener("load", refreshNotifications, { once: true });
			}
			const index = after ? columns.indexOf(after) + 1 : columns.length;
			columns.splice(index, 0, column);
			scroller.insertBefore(column.element, scroller.children[index] || null);
			column.element.scrollIntoView({ behavior: "smooth", inline: "nearest", block: "nearest" });
		}

		// Used by main.js to open the target of a desktop notification in the deck instead of leaving it
		window.deckOpen = add;

		function closeCompose() {
			window.jQuery(composeModal).modal("hide");
			composeFrame.src = "about:blank";
		}

		fillMenu(addMenu, function (path, titleText) { add(path, titleText); });

		document.getElementById("deck-new-post").addEventListener("click", function () {
			composeFrame.src = frameUrl(this.dataset.composeUrl);
			window.jQuery(composeModal).modal("show");
		});

		// The entries of the notification menu in the navigation (which is part of this page, not of a column)
		// keep their /notification/<id> link, since that marks them as seen, but open the target in a new column.
		// The redirect of that module keeps the column mode.
		// Capturing, since the popup menus stop the propagation of clicks (see main.js) and Unpoly would follow the link.
		function onDocumentClick(e) {
			if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
				return;
			}

			const link = e.target.closest ? e.target.closest("#nav-notifications-menu a[href]") : null;
			if (!link) {
				return;
			}

			const url = normalize(link.href);
			if (!url || !/\/(notification|notify)\/\d+$/.test(url.split("?")[0])) {
				return;
			}

			e.preventDefault();
			e.stopPropagation();
			add(url);
			// Close the dropdown, since the click doesn't reach Bootstrap
			const dropdown = link.closest(".dropdown");
			if (dropdown && dropdown.classList.contains("open")) {
				window.jQuery(dropdown).find("[data-toggle=dropdown]").first().dropdown("toggle");
			}
		}
		document.addEventListener("click", onDocumentClick, true);

		function onMessage(e) {
			if (e.origin !== window.location.origin || !e.data || !e.data.friendicaColumns) {
				return;
			}

			const source = columns.find(function (column) {
				return column.frame.contentWindow === e.source;
			});

			if (e.data.action === "open" && source) {
				add(e.data.url, "", source);
			} else if (e.data.action === "unseen" && source) {
				setUnseen(source, true);
			} else if (e.data.action === "seen" && source) {
				setUnseen(source, false);
			} else if (e.data.action === "posted" && e.source === composeFrame.contentWindow) {
				// A new post changes the timelines.
				closeCompose();
				columns.forEach(reload);
			}
		}
		window.addEventListener("message", onMessage);

		columns = load().map(createColumn);
		columns.forEach(function (column) {
			scroller.appendChild(column.element);
		});

		return function () {
			window.removeEventListener("resize", placeBelowNavigation);
			document.removeEventListener("click", onDocumentClick, true);
			window.removeEventListener("message", onMessage);
			delete window.deckOpen;
		};
	}

	/**
	 * Builds the deck in the current #deck-host element, unless it already has one.
	 * A previous instance is torn down first, so its listeners don't run twice.
	 */
	function initDeck() {
		const host = document.getElementById("deck-host");
		if (!host || host.dataset.deckBuilt) {
			return;
		}

		if (typeof window.__deckTeardown === "function") {
			window.__deckTeardown();
		}
		window.__deckTeardown = buildDeck(host);
		host.dataset.deckBuilt = "1";
	}

	// Full page load, or this script freshly loaded by the SPA navigation.
	initDeck();

	// SPA navigation: rebuild the deck in a swapped-in #deck-host element, and
	// tear the listeners down when the navigation left the deck page.
	if (window.__deckSpaNavigate) {
		window.removeEventListener("spa:navigate", window.__deckSpaNavigate);
	}
	window.__deckSpaNavigate = function () {
		if (document.getElementById("deck-host")) {
			initDeck();
		} else if (typeof window.__deckTeardown === "function") {
			window.__deckTeardown();
			window.__deckTeardown = null;
		}
	};
	window.addEventListener("spa:navigate", window.__deckSpaNavigate);
})();
