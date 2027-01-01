# Addon Architecture

* [Developer Intro](index)
* [Addon development](addon-development)
* [PHP Architecture Guidelines](php-architecture)
* [Events](events)

This document describes how addons will be built in the future.

> **Draft:** Friendica can load such addons, but they are experimental.
> Much is still missing, and every interface is `@internal`.
> Use [Addon development](addon-development) for any addon you publish today.
> This document is the target that the core and the official addons are converging on, and it changes while we learn from converting them.

Each section names its status:

| Status        | Meaning                                                   |
|---------------|-----------------------------------------------------------|
| **Available** | Part of the core                                          |
| **Planned**   | Agreed and tried out in a proof of concept, not yet built |
| **Proposed**  | A direction, details are still likely to change           |

## Goals

* An addon depends on a small, explicit set of interfaces, not on the internals of Friendica.
* The core can be refactored without breaking addons.
* An addon gets everything it reads and hands back everything it writes through these interfaces, not through global state.
* Existing addons keep working while addons are converted one by one.

## The rules

An addon of the new kind

1. has a `bootstrap.php`,
2. uses nothing from Friendica but `Friendica\Contracts\`,
   and of the third-party code of Friendica only the [released interfaces](#third-party-interfaces),
3. asks for its services instead of fetching them (no `DI`, no static calls into the core),
4. does not use PHP superglobals (`$_GET`, `$_POST`, `$_REQUEST`, `$_SERVER`, `$_SESSION`, `$_COOKIE`, `$_FILES`, `$_ENV`, `$GLOBALS`) or `global`,
5. does not call `header()`, `header_remove()`, `http_response_code()`, `setcookie()`, `setrawcookie()`, the `session_*()` functions or `exit`.

Rule 2 rules out `DBA`, `Hook`, `Renderer`, model classes and helper classes alike.
If an addon needs something that no contract offers, the contract is missing: it is added to the core first.

## Contracts

**Status:** available. A contract exists once an addon needs it.

| Namespace                      | The addon …        | A new method …      |
|--------------------------------|--------------------|---------------------|
| `Friendica\Contracts\Addon`    | implements them    | breaks every addon  |
| `Friendica\Contracts\Event`    | receives them      | breaks nothing      |
| `Friendica\Contracts\Service`  | calls them         | breaks nothing      |

All contracts are `@internal` until the official addons have proven them.
There is no promise of backward compatibility before that.

<a name="third-party-interfaces" id="third-party-interfaces"></a>

## Third-party interfaces

**Status:** available for the packages marked as such.

Some contracts use interfaces of other projects, and an addon may use them too.
Which ones is an explicit list, there is no general exception for PSR or any other vendor:

| Package                   | Used for                            | Status                        |
|---------------------------|-------------------------------------|-------------------------------|
| `psr/log`                 | Logging                             | Available                     |
| `psr/container`           | The container of `AddonStartEvent`  | Available                     |
| `psr/clock`               | The current time                    | Available                     |
| `psr/http-message`        | Requests and responses              | Proposed, with addon pages    |
| `psr/http-factory`        | Building responses                  | Proposed, with addon pages    |
| `psr/http-server-handler` | Handling a request                  | Proposed, with addon pages    |

Every package on the list is a direct requirement in the `composer.json` of Friendica, which defines its version.
A package that Friendica only installs because another one needs it is not released.

The interfaces of these packages can change, for example when Friendica updates to a new major version of `psr/log`.
Such an update has to be communicated to addon developers.
How we do that is still open.

## Structure of an addon

**Status:** available.

```
addon/startpage/
├── bootstrap.php   # metadata comment, returns the AddonBootstrap object
├── src/            # classes in the namespace of the addon
├── templates/
└── lang/
```

`bootstrap.php` carries the [metadata comment](addon-development), loads the classes and returns the entry point.
There is no `<addon>.php`, and Friendica does not autoload the classes of addons.
An addon with its own Composer packages may load its `vendor/autoload.php` from `bootstrap.php`.

The classes of an addon live in `<Vendor>\<AddonName>`.
The vendor namespace `FriendicaAddons` belongs to the official addons of the Friendica project.
Everyone else chooses their own vendor namespace and must not use `FriendicaAddons`.

```php
<?php

/**
 * Name: Start Page
 * Description: Set a preferred page to load on login from home page
 * Version: 2.0
 * Author: Jane Doe
 */

require_once __DIR__ . '/src/StartPage.php';

return new \FriendicaAddons\StartPage\StartPage();
```

The entry point implements `Friendica\Contracts\Addon\AddonBootstrap`:

```php
class StartPage implements AddonBootstrap
{
	private UserSession $session;
	private PersonalConfig $pConfig;
	private BaseUrl $baseUrl;

	public function getRequiredDependencies(): array
	{
		return [UserSession::class, PersonalConfig::class, BaseUrl::class];
	}

	public function getSubscribedEvents(): array
	{
		return [HomeInitEvent::NAME => 'onHomeInit'];
	}

	public function initAddon(AddonStartEvent $event): void
	{
		$container = $event->getContainer();

		$this->session = $container->get(UserSession::class);
		$this->pConfig = $container->get(PersonalConfig::class);
		$this->baseUrl = $container->get(BaseUrl::class);
	}

	public function onHomeInit(HomeInitEvent $event): void
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			return;
		}

		$page = $this->pConfig->get($uid, 'startpage', 'startpage');
		if ($page) {
			$this->baseUrl->redirect($page);
		}
	}
}
```

## Lifecycle

**Status:** available.

* The constructor does no work.
* `initAddon()` is called once, before the first listener, job or installation step of the addon.
* If it fails, the failure is logged and not retried in the same request. A broken addon is skipped, the others keep running.
* While `initAddon()` runs, the addon gets no events. An event that `initAddon()` causes itself, for example through a service, is not handed to its listener.
* An addon that has something to do when it is enabled or disabled also implements `InstallableAddon`. An update disables and enables the addon again, so `uninstall()` must not delete data that has to survive it.
* If `install()` fails, the addon stays disabled.
* Friendica notices an update of an addon by the modification time of its `bootstrap.php`. A release that needs `install()` to run again has to change that file, for example its `Version:` line.
* An addon that replaces an enabled addon of the old kind listens as soon as `bootstrap.php` is there. The next reload of the addons runs its `uninstall()` and then its `install()`, the `<addon>_uninstall()` of the old version is not called. Neither a listener nor `uninstall()` must rely on an earlier `install()`.
* Enabling a `bootstrap.php` addon removes the legacy hooks registered for it, for example by its predecessor.
* An addon declares no minimum version of Friendica. The branches of the addon repository match the releases of the core.

## Services

**Status:** available.

An addon names the services it needs in `getRequiredDependencies()` and reads them from the container of the `AddonStartEvent`.
The core only hands out what is on its list:

| Contract                        | Purpose                                  |
|---------------------------------|------------------------------------------|
| `Psr\Log\LoggerInterface`       | Logging                                  |
| `Psr\Clock\ClockInterface`      | The current time                         |
| `Service\Config`                | Configuration of the node                |
| `Service\PersonalConfig`        | Configuration of a user                  |
| `Service\UserSession`           | Who is logged in                         |
| `Service\L10n`                  | Translations                             |
| `Service\BaseUrl`               | URL of the node, redirects               |
| `Service\HttpClient`            | Requests to other servers                |
| `Service\ContentItem`           | Work with posts                          |
| `Service\Templates`             | Render the templates of the addon        |
| `Service\BackgroundJobs`        | Queue jobs of the addon (planned)        |

New services are added when an addon needs them.
A contract contains what addons use, not everything the class behind it can do.

## Events

**Status:** available for the events with a contract.

An addon takes the name of an event from its interface and types the listener with that interface.
Listeners run with the default priority.

The addons of the old kind keep getting these events as hooks.
An existing event is therefore not changed in a way that would break them.
If a new interface does not fit an existing event, a second event is added next to it, and the code that triggers it dispatches both as needed.

## Reading the request and answering it

**Status:** proposed.

The data comes with the call.
There is no service that returns the current request.

* An event that reacts to a form carries the submitted values, like `AddonSettingsPostEvent::getRequestArray()`.
* A redirect is `BaseUrl::redirect()`. It ends the request by throwing an exception, so a listener must not catch it with `catch (\Exception)` or `catch (\Throwable)`.

For its own pages an addon implements `PageProvider` and returns a [PSR-15](https://www.php-fig.org/psr/psr-15/) request handler.
The handler receives a PSR-7 `ServerRequestInterface` and returns a `ResponseInterface`, which it builds with the PSR-17 factories.
A service `PageRenderer` wraps HTML into the theme of the node.

## Background jobs

**Status:** planned.

An addon that works in the background implements `JobProvider` and names its jobs and the methods that do them.
It queues a job with `Service\BackgroundJobs`. The arguments must be encodable as JSON.

## Checks

**Status:** available.

The PHPStan rule `Friendica\Test\PHPStan\AddonContractsRule` reports in an addon with a `bootstrap.php`:

* classes of Friendica outside of `Friendica\Contracts\`,
* third-party classes of Friendica that are not released,
* functions and constants of Friendica and its libraries,
* superglobals, `global`, the forbidden functions of rule 5 and `filter_input()` and `getallheaders()`, which read the request.

Libraries an addon brings itself are not affected.
An addon repository registers the rule in `.tests/.phpstan.neon`, then `composer run addons:phpstan` runs it.
It reads the code only: templates and calls by a name in a string are not checked.
A class of Friendica is reported once per file, at its first use.

## Open points

These are not designed yet:

* How changes of the released third-party interfaces are communicated to addon developers
* Values an addon keeps in the session, for example the `state` of an OAuth login
* CSRF protection for the forms on pages of an addon
* Messages to the user
* Reading the request before a page is chosen, for example to block a user agent
* Cookies of an addon
* Redirecting to another server from a listener
* Exceptions thrown by a listener, without stopping the redirect
* A step for updates of an addon, apart from `install()` and `uninstall()`
* Own database tables and queries
* Stylesheets and scripts
* Storage backends
* Cache and lock
* Default values in the `config/` folder of an addon
* Own Composer packages that Friendica ships in another version
* Who may open a page of an addon, and with which HTTP method
* Admin settings of an addon
* Long-running processes: they do not start an addon that is enabled later, keep sending events to a disabled one and run the old code after an update
* Templates of an addon that include templates of the core
* Restricting an addon to its own configuration
* Posts: converting BBCode to Markdown, visibility and type of a post, attachments, the user's own contact
* The submitted form of a new post in `InsertPostLocalEvent`
