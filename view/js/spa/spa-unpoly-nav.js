// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

// @license magnet:?xt=urn:btih:0b31508aeb0634b347b8270c7bee4d411b5d4109&dn=agpl-3.0.txt AGPLv3-or-later

// @type {module}

/**
 * SPA navigation for Friendica, built on Unpoly's fragment updates.
 *
 * Unpoly handles link interception, history (push/pop) and DOM swapping
 * natively. This module only configures Unpoly to match Friendica's page
 * structure and wires the small pieces of Friendica-specific behavior that
 * have no Unpoly equivalent (auth redirects, the deploy-version safety net,
 * the loading indicator, and re-triggering existing lifecycle events so
 * `main.js` and theme code do not need to change).
 *
 * Plain links keep working without any of this: Unpoly only upgrades
 * navigation for browsers that load this module. GET forms (search/filter)
 * are submitted via SPA too, same as a link click. POST forms are not
 * auto-intercepted - see the submitSelectors comment in configureUnpoly().
 */

import { showTimeoutModal, cleanupTooltips } from './spa-ui-helpers.js';

const MAIN_TARGETS = [
  'nav#topbar-first',
  'div#topbar-second',
  'main',
  '#content-section',
  '#aside-section',
  '#right-aside-section',
];

// Every target normally must exist or Unpoly falls back to a full page load.
// nav#topbar-first is left as the one required target on purpose: a response
// without it isn't a normal page (error page, redirect, minimal layout), so a
// full load is the right fallback. The theme-specific ones are marked ":maybe"
// so a container missing on the current theme doesn't block swapping the ones
// that do exist.
const NAVIGATE_TARGET =
  'nav#topbar-first, div#topbar-second:maybe, main:maybe, ' +
  '#content-section:maybe, #aside-section:maybe, #right-aside-section:maybe';

const SNAPSHOT_LIMIT = 3;
const SNAPSHOT_MAX_AGE = 30 * 60 * 1000;

const pendingScriptSyncs = new Map();
let backButtonUsed = false;
let lastScriptSync = Promise.resolve();

/**
 * Configure Unpoly's link matching and fragment targets to match the
 * containers Friendica's SPA mode has always swapped.
 */
function configureUnpoly() {
  // mainTargets is a fallback list (Unpoly swaps only the first match it
  // finds), used e.g. by up.reload(). NAVIGATE_TARGET below is what actually
  // makes plain navigation update all matching containers at once.
  up.layer.config.any.mainTargets = MAIN_TARGETS;
  up.layer.config.root.mainTargets = MAIN_TARGETS;
  up.fragment.config.navigateOptions.target = NAVIGATE_TARGET;

  // Back/forward restores ['body'] by default, which replaces <body> itself.
  // Listeners bound once to document.body (emoji picker, frio's modal.js)
  // then sit on a detached element and stop working.
  // Restore the same containers as a normal navigation, 'body' stays the fallback.
  up.history.config.restoreTargets = [NAVIGATE_TARGET, 'body'];

  up.fragment.config.navigateOptions.cache = false;
  up.fragment.config.navigateOptions.scroll = 'top';

  // Don't let Unpoly manage its own progress bar. loading-indicator.js drives
  // the same up.ProgressBar for every request via the up:request:load hook in
  // bindLoadingIndicatorHooks() (plus non-Unpoly actions like comment reloads),
  // so leaving this on would stack a second bar on SPA navigations.
  up.network.config.progressBar = false;

  // Scripts inside the swapped fragments would run as soon as they are
  // inserted, before the page-specific scripts they depend on are loaded by
  // syncOutOfBandScripts() (e.g. the tagsinput plugin for the message
  // recipient). Unpoly only marks them as blocked here, they are run by
  // runBlockedFragmentScripts() once the out-of-band scripts are ready.
  up.script.config.scriptElementPolicy = 'block';

  // Download links (CSV/JSON exports etc.) return a non-HTML content type.
  // Checking event.response.isHTML() in an up:fragment:loaded listener and
  // calling event.skip() is not enough to stop Unpoly's default
  // renderableResponse() from throwing up.CannotParse - it runs right after
  // that event regardless of skip(). skipResponse runs *before* that check,
  // so it avoids the throw entirely and hands off to a plain browser
  // navigation instead, same as a non-SPA link.
  const defaultSkipResponse = up.fragment.config.skipResponse;
  up.fragment.config.skipResponse = function (props) {
    if (!props.response.isHTML()) {
      console.warn(
        '[spa-unpoly-nav] Non-HTML response for a SPA-followed link - add the `download` attribute to the link that requested',
        props.response.url,
        'to avoid this extra round-trip.'
      );
      window.location.href = props.response.url;
      return true;
    }
    return defaultSkipResponse(props);
  };

  up.link.config.followSelectors.push('a[href]');
  up.form.config.submitSelectors.push('form[method="get" i]');

  // Links Unpoly must not intercept. Fancybox, modal, onclick and POST links carry their
  // own behavior; anything else needing an exception uses up-follow="false"
  // on the link itself (e.g. the delegation links in Nav.php's templates).
  up.link.config.noFollowSelectors.push(
    '.modal-open',
    '.add-to-modal',
    '[data-fancybox]',
    '[onclick]',
    '.post-action'
  );
}

/**
 * React to the raw response before Unpoly renders it: auth redirects,
 * timeouts, and a deploy-version safety net.
 */
function bindResponseHooks() {
  up.on('up:fragment:loaded', function (event) {
    if (event.renderOptions.navigate === false) {
      return;
    }

    const response = event.response;

    if (response.status === 401) {
      event.skip();
      window.location.href = (window.baseurl || '') + '/login?return_path=' + encodeURIComponent(response.url);
      return;
    }

    if (response.status === 504) {
      event.skip();
      showTimeoutModal();
      return;
    }

    const newDoc = new DOMParser().parseFromString(response.text, 'text/html');

    const serverVersion = newDoc.querySelector('[data-spa-version]')?.getAttribute('data-spa-version');
    if (serverVersion && window.__spa_router_version && serverVersion !== window.__spa_router_version) {
      event.skip();
      window.location.href = response.url;
      return;
    }

    syncHeadState(newDoc);
    syncStylesheets(newDoc);
    syncBodyClasses(newDoc);

    // Superseded navigations never get consumed in bindNavigationCompleted(),
    // so drop stale entries before they accumulate.
    if (pendingScriptSyncs.size > 8) {
      pendingScriptSyncs.clear();
    }
    lastScriptSync = syncOutOfBandScripts(newDoc);
    pendingScriptSyncs.set(response.url, lastScriptSync);

    if (typeof showProcessing === 'function') {
      showProcessing();
    }
  });
}

function resolveUrl(url) {
  return new URL(url, document.baseURI).toString();
}

/**
 * Adds elements the new page has that the document doesn't yet, and removes
 * ones the document has that the new page no longer needs, matching by the
 * resolved absolute URL in `urlAttr` ('href' or 'src'). Shared by
 * syncStylesheets and syncOutOfBandScripts, which both sync external
 * resources living outside Unpoly's swapped fragments and so have to manage
 * them by hand.
 *
 * `currentElements` is the full set to match against, so a URL already
 * present anywhere isn't added a second time. `removableElements` (defaults
 * to `currentElements`) is the subset this call may delete - callers pass a
 * narrower list to keep it away from elements Unpoly manages inside its
 * swapped containers. `addClone(newElement)` is called for each URL missing
 * from the document; its return value is collected and returned, letting
 * callers await any load promises it produces.
 */
function syncExternalResources(currentElements, urlAttr, newElements, addClone, removableElements) {
  removableElements = removableElements || currentElements;

  const currentUrls = new Set(
    currentElements
      .filter((el) => el.getAttribute(urlAttr))
      .map((el) => resolveUrl(el.getAttribute(urlAttr)))
  );

  const newUrls = new Set();
  const addResults = [];

  newElements.forEach((el) => {
    const url = el.getAttribute(urlAttr);
    if (!url) {
      return;
    }

    const absoluteUrl = resolveUrl(url);
    newUrls.add(absoluteUrl);

    if (!currentUrls.has(absoluteUrl)) {
      addResults.push(addClone(el));
    }
  });

  removableElements.forEach((el) => {
    const url = el.getAttribute(urlAttr);
    if (!url || el.hasAttribute('data-spa-persistent')) {
      return;
    }
    if (!newUrls.has(resolveUrl(url))) {
      el.remove();
    }
  });

  return addResults;
}

/**
 * Page-specific stylesheets registered via App\Page::registerStylesheet()
 * (e.g. fullcalendar.min.css for the calendar) render as <link> tags in
 * <head>, same as *_head.tpl scripts - Unpoly never touches <head>, so a
 * page navigated to via SPA is missing its stylesheet until this runs.
 * Stylesheets the new page no longer needs (e.g. leaving /calendar) are
 * removed so they don't accumulate for the rest of the session.
 *
 * Added stylesheets keep the position they have in the new page: between
 * rules of equal specificity the last one wins, so appending them would let
 * them override the theme's style.pcss.
 */
function syncStylesheets(newDoc) {
  if (!newDoc.head) {
    return;
  }

  const newLinks = Array.from(newDoc.head.querySelectorAll('link[rel="stylesheet"]'));
  const currentLinks = Array.from(document.querySelectorAll('link[rel="stylesheet"]'));

  const headLinksByUrl = new Map(
    currentLinks
      .filter((link) => link.parentNode === document.head && link.getAttribute('href'))
      .map((link) => [resolveUrl(link.getAttribute('href')), link])
  );

  syncExternalResources(currentLinks, 'href', newLinks, (link) => {
    const clone = document.createElement('link');
    Array.from(link.attributes).forEach((attr) => clone.setAttribute(attr.name, attr.value));

    const successor = newLinks
      .slice(newLinks.indexOf(link) + 1)
      .map((next) => headLinksByUrl.get(resolveUrl(next.getAttribute('href') || '')))
      .find(Boolean);
    document.head.insertBefore(clone, successor || null);
  });
}

/**
 * Unpoly only swaps the three body containers (nav#topbar-first,
 * div#topbar-second, main) and never touches <head> or content outside
 * them. Friendica loads page-specific scripts in both places: *_head.tpl
 * includes render into <head> (e.g. photos_head.tpl's mod_photos.js), and
 * App\Page::registerFooterScript() renders into the end of <body>, in
 * footer.tpl (e.g. Calendar/Show.php's fullcalendar.js/moment.js). Neither
 * ever loads when navigating to that page via SPA for the first time in a
 * session. Load any external <script src> found outside the swapped
 * containers that isn't already present, then re-run inline scripts;
 * scripts no longer needed by the new page are removed. Scripts inside the
 * swapped containers are left alone - runBlockedFragmentScripts() runs
 * those afterwards.
 */
function syncOutOfBandScripts(newDoc) {
  if (!newDoc.head && !newDoc.body) {
    return Promise.resolve();
  }

  const headScripts = newDoc.head ? Array.from(newDoc.head.querySelectorAll('script')) : [];
  const bodyScripts = newDoc.body
    ? Array.from(newDoc.body.querySelectorAll('script')).filter(
        (script) => !script.closest(MAIN_TARGETS.join(', '))
      )
    : [];

  const externalScripts = [];
  const inlineScripts = [];

  [...headScripts, ...bodyScripts].forEach(function (script) {
    if (script.getAttribute('src')) {
      externalScripts.push(script);
      return;
    }

    const content = script.textContent.trim();
    if (content) {
      inlineScripts.push(content);
    }
  });

  const currentScripts = Array.from(document.querySelectorAll('script[src]'));
  const outOfBandScripts = currentScripts.filter(
    (script) => !script.closest(MAIN_TARGETS.join(', '))
  );

  const externalLoadPromises = syncExternalResources(currentScripts, 'src', externalScripts, (script) => {
    const clone = document.createElement('script');
    Array.from(script.attributes).forEach((attr) => clone.setAttribute(attr.name, attr.value));
    clone.async = false;
    const loadPromise = new Promise((resolve) => {
      clone.addEventListener('load', resolve);
      clone.addEventListener('error', () => {
        console.warn('[spa-unpoly-nav] Failed to load an out-of-band script:', clone.src);
        resolve();
      });
    });
    document.head.appendChild(clone);
    return loadPromise;
  }, outOfBandScripts);

  // One <script> element per source block. A SyntaxError is a parse error of
  // the whole element, so concatenating would let one malformed block stop
  // every other one from running, with nothing logged. The `try` wrapper also
  // gives each block its own scope, so a top-level `let`/`const`/`class` does
  // not clash with the same declaration from an earlier navigation (`var` and
  // function declarations hoist out and stay safe to repeat).
  const runInlineScripts = () => {
    inlineScripts.forEach((content) => {
      const scriptEl = document.createElement('script');
      scriptEl.textContent = `try {\n${content}\n} catch (e) { console.error('Error executing out-of-band script:', e); }`;
      document.head.appendChild(scriptEl);
      document.head.removeChild(scriptEl);
    });
  };

  return Promise.all(externalLoadPromises).then(runInlineScripts);
}

/**
 * `updateContent`, `seenDelay` and `localUser` are only rendered into <head>, which
 * Unpoly does not touch on navigation, but their values can differ per page
 * (e.g. whether polling is active). The synced marker element in head.tpl
 * carries them as data attributes; read those so code relying on
 * `window.updateContent`/`window.localUser` keeps seeing the right ones
 * after a navigation.
 */
function syncHeadState(newDoc) {
  const marker = newDoc.querySelector('[data-spa-version]');
  if (!marker) {
    return;
  }

  const updateContent = marker.getAttribute('data-update-content');
  if (updateContent !== null) {
    window.updateContent = JSON.parse(updateContent);
  }

  const seenDelay = marker.getAttribute('data-seen-delay');
  if (seenDelay !== null) {
    window.seenDelay = JSON.parse(seenDelay);
  }

  const localUser = marker.getAttribute('data-local-user');
  if (localUser !== null) {
    window.localUser = JSON.parse(localUser);
  }
}

/**
 * <body class="mod-{module} ..."> is set per request by the theme's page
 * template (frio's php/default.php, the core theme's php/default.php) and
 * carries layout-relevant state such as which module is active. Unpoly only
 * swaps fragments inside <body> and never touches <body> itself, so this
 * class list goes stale after a SPA navigation - CSS rules keyed off it
 * (e.g. the Advanced Composer's wide layout, keyed off .mod-compose) keep
 * matching whatever module was active before the navigation.
 */
function syncBodyClasses(newDoc) {
  if (!newDoc.body) {
    return;
  }

  document.body.className = newDoc.body.className;
}

/**
 * Runs the fragment scripts that Unpoly blocked on insertion (see the
 * scriptElementPolicy setting in configureUnpoly()), in document order, same
 * as a full page load would after the scripts in <head>.
 */
function runBlockedFragmentScripts() {
  document.querySelectorAll('script[type="up-blocked-script"]').forEach((script) => {
    const clone = document.createElement('script');
    Array.from(script.attributes).forEach((attr) => clone.setAttribute(attr.name, attr.value));
    clone.removeAttribute('type');
    clone.async = false;
    clone.textContent = script.textContent;
    script.replaceWith(clone);
  });
}

function focusContentAfterNavigation() {
  const contentElement = document.getElementById('content') || document.getElementById('content-section');

  if (contentElement) {
    up.focus(contentElement, { force: true, preventScroll: true });
  }
}

/**
 * Everything that has to happen once the new page content is in place and its
 * out-of-band scripts are ready. Also used when a page is restored from a
 * snapshot, see bindListSnapshots().
 */
function completeNavigation(path, scriptSyncPromise, restored = false) {
  Promise.resolve(scriptSyncPromise).then(() => {
    runBlockedFragmentScripts();

    cleanupTooltips();

    focusContentAfterNavigation();

    // A restored page was initialised before, running the theme and module
    // initialisation again would duplicate parts of it
    window.dispatchEvent(new CustomEvent(restored ? 'spa:restore' : 'spa:navigate', { detail: { path } }));
    window.dispatchEvent(new CustomEvent('spa:initInfiniteScroll'));

    if (typeof initInfiniteScroll === 'function') {
      initInfiniteScroll();
    }
    if (typeof NavUpdate === 'function') {
      NavUpdate();
    }
    if (typeof hideLoading === 'function') {
      hideLoading();
    }
  });
}

/**
 * Fires once per completed navigation (including browser back/forward), by
 * dispatching spa:navigate and friends so main.js's onDocumentReady/
 * onWindowLoad helpers and theme.js's spa:navigate listener keep working.
 *
 * Hooks up:fragment:inserted rather than up:location:changed, which fires
 * *before* Unpoly inserts the new fragments. up:fragment:inserted fires
 * once per swapped fragment (three per navigation), so it is debounced via
 * a microtask to run once per navigation.
 */
function bindNavigationCompleted() {
  let microtaskScheduled = false;
  let isFirstBurst = true;

  up.on('up:fragment:inserted', function () {
    if (microtaskScheduled) {
      return;
    }
    microtaskScheduled = true;
    const path = window.location.pathname;
    const url = window.location.href;

    queueMicrotask(() => {
      microtaskScheduled = false;

      if (isFirstBurst) {
        isFirstBurst = false;
        return;
      }

      const scriptSyncPromise = pendingScriptSyncs.get(url) || lastScriptSync;
      pendingScriptSyncs.delete(url);

      completeNavigation(path, scriptSyncPromise);
    });
  });
}

/**
 * Bootstrap modals (#modal, used e.g. for calendar events and contacts, and
 * #jot-modal for composing) live outside the containers Unpoly swaps. A
 * plain link inside one of them - "View related post" on a calendar event,
 * for instance - still gets followed via SPA navigation, which updates the
 * main content but never fires the modal's hidden.bs.modal cleanup, so it
 * stays open over the new page. Close it first, same as a full page load
 * would.
 * Browser back/forward keeps <body> (see restoreTargets), so an open modal
 * would survive it as well.
 */
function bindModalCleanup() {
  up.on('up:link:follow', function (event) {
    const modal = event.target.closest('.modal');
    if (modal && typeof jQuery === 'function') {
      jQuery(modal).modal('hide');
    }
  });

  // vier loads no Bootstrap, so jQuery has no modal() there
  up.on('up:location:restore', function () {
    if (typeof jQuery === 'function' && typeof jQuery.fn.modal === 'function') {
      jQuery('.modal.in').modal('hide');
    }
  });
}

/**
 * Elements with [data-spa-back] go back in the browser history when the
 * previous entry belongs to this SPA session, links fall back to their href
 * otherwise. With data-spa-back="hide" the element is only shown when there
 * is a way back. The depth is kept in history.state, so it survives reloads
 * and back/forward navigation.
 */
function bindBackButton() {
  let depth = history.state?.friendicaDepth || 0;

  const updateVisibility = (element) => {
    element.hidden = depth === 0;
  };

  up.on('up:location:changed', function (event) {
    if (event.reason === 'push') {
      depth++;
    } else if (event.reason === 'pop') {
      depth = history.state?.friendicaDepth || 0;
    }
    if (event.reason === 'push' || event.reason === 'replace') {
      history.replaceState({ ...history.state, friendicaDepth: depth }, '');
    }
    document.querySelectorAll('[data-spa-back="hide"]').forEach(updateVisibility);
  });

  up.compiler('[data-spa-back="hide"]', updateVisibility);

  const goBack = function (event) {
    if (depth > 0) {
      event.preventDefault();
      backButtonUsed = true;
      // The flag only belongs to this one history step
      setTimeout(() => { backButtonUsed = false; }, 1000);
      history.back();
    }
  };

  // Links are followed by Unpoly before a click listener would run
  up.on('up:link:follow', 'a[data-spa-back]', goBack);
  up.on('click', 'button[data-spa-back]', goBack);
}

/**
 * When the back button ([data-spa-back]) leads from a display page back to a
 * list of posts (timeline, channel, search ...), bring that list back exactly
 * as it was left: with all posts loaded by infinite scroll and at the same
 * scroll position, without a new request.
 *
 * Unpoly's own cache can't do this, it only holds the HTML of the first
 * response. So when a link from such a list to a display page is followed, the
 * swapped containers are kept as live DOM nodes together with the scroll
 * position. Unpoly detaches them when it swaps in the display page, which
 * leaves them intact. The browser's own back button and every other
 * navigation keep working as before and load the page fresh.
 */
function bindListSnapshots() {
  const snapshots = new Map();
  let pending = null;
  let nextId = 1;

  const isDisplayUrl = (url) => /\/display\//.test(new URL(url, document.baseURI).pathname);

  const captureSnapshot = () => {
    const elements = MAIN_TARGETS
      .map((selector) => ({ selector, element: document.querySelector(selector) }))
      .filter((entry) => entry.element);

    return {
      id: 'snap' + nextId++,
      time: Date.now(),
      scrollY: window.scrollY,
      title: document.title,
      bodyClass: document.body.className,
      updateContent: window.updateContent,
      localUser: window.localUser,
      infiniteScroll: window.infinite_scroll,
      // A container inside another one comes back with its parent
      elements: elements.filter((entry) => !elements.some((other) => other !== entry && other.element.contains(entry.element))),
    };
  };

  const prepareSnapshot = (url) => {
    if (isDisplayUrl(location.href) || !isDisplayUrl(url) || !document.getElementById('conversation-end')) {
      pending = null;
      return;
    }

    pending = captureSnapshot();
    history.replaceState({ ...history.state, friendicaSnapshot: pending.id }, '');
  };

  up.on('up:link:follow', 'a[href]', function (event, link) {
    if (event.defaultPrevented || link.hasAttribute('data-spa-back')) {
      return;
    }
    prepareSnapshot(link.href);
  });

  // Navigations started by script via up.visit() (click on a post's text) don't
  // emit up:link:follow, so they announce themselves with this event.
  window.addEventListener('spa:before-visit', function (event) {
    prepareSnapshot(event.detail.url);
  });

  // Only a navigation that really happened turns the capture into a snapshot
  up.on('up:location:changed', function (event) {
    if (event.reason !== 'push' || !pending) {
      return;
    }
    snapshots.set(pending.id, pending);
    pending = null;

    while (snapshots.size > SNAPSHOT_LIMIT) {
      snapshots.delete(snapshots.keys().next().value);
    }
  });

  up.on('up:location:restore', function (event) {
    const id = history.state?.friendicaSnapshot;
    const snapshot = id && backButtonUsed ? snapshots.get(id) : null;
    if (!snapshot) {
      return;
    }

    snapshots.delete(id);
    backButtonUsed = false;

    if (Date.now() - snapshot.time > SNAPSHOT_MAX_AGE || !snapshot.elements.every(({ selector }) => document.querySelector(selector))) {
      return;
    }

    event.preventDefault();

    document.title = snapshot.title;
    document.body.className = snapshot.bodyClass;
    window.updateContent = snapshot.updateContent;
    window.localUser = snapshot.localUser;
    window.infinite_scroll = snapshot.infiniteScroll;

    snapshot.elements.forEach(({ selector, element }) => {
      // up.fragment.markAsDestroying() marked it when Unpoly swapped it out
      element.classList.remove('up-destroying');
      element.removeAttribute('inert');
      const current = document.querySelector(selector);
      // Unpoly doesn't know about this replacement, so run the destructors
      up.script.clean(current);
      current.replaceWith(element);
      // The restored page completes below, not through up:fragment:inserted
      up.hello(element, { insertedEvent: false });
    });

    window.scrollTo(0, snapshot.scrollY);
    completeNavigation(window.location.pathname, Promise.resolve(), true);
  });
}

function bindLoadingIndicatorHooks() {
  up.on('up:request:load', function () {
    if (typeof showFetching === 'function') {
      showFetching();
    }
  });

  up.on('up:request:aborted', function () {
    if (typeof hideLoading === 'function') {
      hideLoading();
    }
  });

  up.on('up:request:offline', function (event) {
    if (typeof hideLoading === 'function') {
      hideLoading();
    }

    if (event.request.method === 'GET') {
      console.warn('[spa-unpoly-nav] Network error for a SPA navigation - falling back to a full page load:', event.request.url);
      window.location.href = event.request.url;
    }
  });
}

/**
 * spa:document:ready/spa:window:load previously fired once on initial page
 * load via jQuery's ready/load handlers. Keep emitting them so lifecycle
 * consumers registered through window.onDocumentReady/onWindowLoad
 * (view/js/main.js) do not need to change.
 */
function bindInitialLifecycleEvents() {
  const fireDocumentReady = () => window.dispatchEvent(new CustomEvent('spa:document:ready'));

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fireDocumentReady);
  } else {
    fireDocumentReady();
  }

  window.addEventListener('load', () => window.dispatchEvent(new CustomEvent('spa:window:load')));
}

function initSPANavigation() {
  if (window.__friendica_unpoly_nav_initialized) {
    return;
  }

  if (!window.up || typeof up.link !== 'object') {
    console.warn('[spa-unpoly-nav] Unpoly is not loaded - SPA navigation is disabled.');
    return;
  }
  window.__friendica_unpoly_nav_initialized = true;

  configureUnpoly();
  bindResponseHooks();
  bindNavigationCompleted();
  bindModalCleanup();
  bindBackButton();
  bindListSnapshots();
  bindLoadingIndicatorHooks();
  bindInitialLifecycleEvents();
}

initSPANavigation();
