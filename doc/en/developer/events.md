# Events

Friendica uses the PSR-14 EventDispatcher for extensibility. Addons and themes can subscribe to events to modify data or react to application state changes.

> **Note:** All events are currently marked `@internal` and are not part of the public API yet. Only the experimental addons with a `bootstrap.php`, described in [Addon Architecture](addon-architecture), can listen to them. All other addons keep using legacy hooks, which are still called through the `HookEventBridge`.

## Contracts

Some events have an interface of the same name in `Friendica\Contracts\Event`.
Addons and themes that should depend on nothing but `Friendica\Contracts` take the `NAME` from the interface and type their listener with it.
The interfaces are `@internal` for now.

## Migrating from Hooks

Legacy hooks registered via `\Friendica\Core\Hook::register()` are still supported through the `HookEventBridge`. In the future, addons will be able to use PSR-14 events directly.

| Legacy Hook | Event Class |
|-------------|-------------|
| `init_1` | `\Friendica\Event\InitEvent` |
| `home_init` | `\Friendica\Event\HomeInitEvent` |
| `logging_out` | `\Friendica\Event\LoggingOutEvent` |
| `display_item` | `\Friendica\Event\DisplayItemEvent` |
| `post_local` | `\Friendica\Event\InsertPostLocalEvent` |
| `post_local_start` | `\Friendica\Event\InsertPostLocalStartEvent` |
| `post_local_end` | `\Friendica\Event\InsertPostLocalEndEvent` |
| `post_remote` | `\Friendica\Event\InsertPostRemoteEvent` |
| `post_remote_end` | `\Friendica\Event\InsertPostRemoteEndEvent` |
| `prepare_body_init` | `\Friendica\Event\PreparePostStartEvent` |
| `prepare_body_content_filter` | `\Friendica\Event\PreparePostFilterContentEvent` |
| `prepare_body` | `\Friendica\Event\PreparePostEvent` |
| `prepare_body_final` | `\Friendica\Event\PreparePostEndEvent` |
| `put_item_in_cache` | `\Friendica\Event\CacheItemEvent` |
| `check_item_notification` | `\Friendica\Event\CheckItemNotificationEvent` |
| `conversation_start` | `\Friendica\Event\ConversationStartEvent` |
| `avatar_lookup` | `\Friendica\Event\AvatarLookupEvent` |
| `detect_languages` | `\Friendica\Event\DetectLanguagesEvent` |
| `isEnabled` | `\Friendica\Event\FeatureEnabledEvent` |
| `get` | `\Friendica\Event\FeatureGetEvent` |
| `item_by_link` | `\Friendica\Event\FetchItemByLinkEvent` |
| `follow` | `\Friendica\Event\FollowContactEvent` |
| `unfollow` | `\Friendica\Event\UnfollowContactEvent` |
| `revoke_follow` | `\Friendica\Event\RevokeFollowContactEvent` |
| `block` | `\Friendica\Event\BlockContactEvent` |
| `block_player` | `\Friendica\Event\BlockPlayerEvent` |
| `unblock` | `\Friendica\Event\UnblockContactEvent` |
| `tagged` | `\Friendica\Event\ItemTaggedEvent` |
| `item_photo_menu` | `\Friendica\Event\ItemPhotoMenuEvent` |
| `directory_item` | `\Friendica\Event\DirectoryItemEvent` |
| `notifier_end` | `\Friendica\Event\NotifierEndEvent` |
| `notifier_normal` | `\Friendica\Event\NotifierNormalEvent` |
| `cron` | `\Friendica\Event\CronEvent` |
| `expire` | `\Friendica\Event\ExpireEvent` |
| `ocr-detection` | `\Friendica\Event\OcrDetectionEvent` |
| `network_to_name` | `\Friendica\Event\NetworkToNameEvent` |
| `network_content_init` | `\Friendica\Event\NetworkContentStartEvent` |
| `network_tabs` | `\Friendica\Event\NetworkContentTabsEvent` |
| `parse_link` | `\Friendica\Event\ParseLinkEvent` |
| `lockview_content` | `\Friendica\Event\PermissionTooltipContentEvent` |
| `probe_detect` | `\Friendica\Event\ProbeDetectEvent` |
| `probe_url` | `\Friendica\Event\ProbeUrlEvent` |
| `support_follow` | `\Friendica\Event\ProtocolSupportsFollowEvent` |
| `support_probe` | `\Friendica\Event\ProtocolSupportsProbeEvent` |
| `support_revoke_follow` | `\Friendica\Event\ProtocolSupportsRevokeFollowEvent` |
| `render_location` | `\Friendica\Event\RenderLocationEvent` |
| `page_info_data` | `\Friendica\Event\PageInfoEvent` |
| `smilie` | `\Friendica\Event\SmileyListEvent` |
| `template_vars` | `\Friendica\Event\TemplateVarsEvent` |
| `jot_networks` | `\Friendica\Event\JotNetworksEvent` |
| `bbcode` | `\Friendica\Event\BbcodeToHtmlStartEvent` |
| `html2bbcode` | `\Friendica\Event\HtmlToBbcodeEndEvent` |
| `bb2diaspora` | `\Friendica\Event\BbcodeToMarkdownEndEvent` |
| `contact_photo_menu` | `\Friendica\Event\ContactPhotoMenuEvent` |
| `contact_edit` | `\Friendica\Event\EditContactFormEvent` |
| `contact_edit_post` | `\Friendica\Event\EditContactPostEvent` |
| `profile_sidebar` | `\Friendica\Event\ProfileSidebarEvent` |
| `profile_sidebar_enter` | `\Friendica\Event\ProfileSidebarStartEvent` |
| `profile_edit` | `\Friendica\Event\ProfileSettingsFormEvent` |
| `profile_post` | `\Friendica\Event\ProfileSettingsPostEvent` |
| `profile_tabs` | `\Friendica\Event\ProfileTabsEvent` |
| `enotify` | `\Friendica\Event\EnotifyEvent` |
| `enotify_mail` | `\Friendica\Event\EnotifyMailEvent` |
| `enotify_store` | `\Friendica\Event\EnotifyStoreEvent` |
| `photo_post_init` | `\Friendica\Event\PhotoUploadStartEvent` |
| `photo_post_file` | `\Friendica\Event\PhotoUploadEvent` |
| `photo_post_end` | `\Friendica\Event\PhotoUploadEndEvent` |
| `photo_upload_form` | `\Friendica\Event\PhotoUploadFormEvent` |
| `app_menu` | `\Friendica\Event\AppMenuEvent` |
| `nav_info` | `\Friendica\Event\NavInfoEvent` |
| `proc_run` | `\Friendica\Event\AddWorkerTaskEvent` |
| `addon_settings` | `\Friendica\Event\AddonSettingsEvent` |
| `connector_settings` | `\Friendica\Event\ConnectorSettingsEvent` |
| `addon_settings_post` | `\Friendica\Event\AddonSettingsPostEvent` |
| `connector_settings_post` | `\Friendica\Event\ConnectorSettingsPostEvent` |
| `display_settings_post` | `\Friendica\Event\DisplaySettingsPostEvent` |
| `emailer_send` | `\Friendica\Event\EmailerSendEvent` |
| `emailer_send_prepare` | `\Friendica\Event\EmailerSendPrepareEvent` |
| `email_getmessage` | `\Friendica\Event\EmailGetMessageEvent` |
| `email_getmessage_end` | `\Friendica\Event\EmailGetMessageEndEvent` |
| `generate_map` | `\Friendica\Event\GenerateMapEvent` |
| `generate_named_map` | `\Friendica\Event\GenerateNamedMapEvent` |
| `Map::getCoordinates` | `\Friendica\Event\MapGetCoordinatesEvent` |
| `other_encapsulate` | `\Friendica\Event\OtherEncapsulateEvent` |
| `other_unencapsulate` | `\Friendica\Event\OtherUnencapsulateEvent` |
| `event_created` | `\Friendica\Event\EventCreatedEvent` |
| `event_updated` | `\Friendica\Event\EventUpdatedEvent` |
| `head` | `\Friendica\Event\HeadEvent` |
| `footer` | `\Friendica\Event\FooterEvent` |
| `page_header` | `\Friendica\Event\PageHeaderEvent` |
| `page_content_top` | `\Friendica\Event\PageContentTopEvent` |
| `page_end` | `\Friendica\Event\PageEndEvent` |
| `home_content` | `\Friendica\Event\ModHomeContentEvent` |
| `about_hook` | `\Friendica\Event\ModAboutContentEvent` |
| `profile_advanced` | `\Friendica\Event\ModProfileContentEvent` |
| `jot_tool` | `\Friendica\Event\JotToolEvent` |
| `contact_block_end` | `\Friendica\Event\ContactBlockEndEvent` |
| `getsiteinfo` | `\Friendica\Event\GetSiteInfoEvent` |
| `globaldir_update` | `\Friendica\Event\GlobalDirUpdateEvent` |
| `uexport_options` | `\Friendica\Event\UserExportOptionsEvent` |
| `storage_config` | `\Friendica\Event\StorageConfigEvent` |
| `storage_instance` | `\Friendica\Event\StorageInstanceEvent` |
| `dbstructure_definition` | `\Friendica\Event\DbStructureDefinitionEvent` |
| `dbview_definition` | `\Friendica\Event\DbViewDefinitionEvent` |
| `login_hook` | `\Friendica\Event\LoginFormEvent` |
| `logged_in` | `\Friendica\Event\LoggedInEvent` |
| `authenticate` | `\Friendica\Event\AccountAuthenticateEvent` |
| `register_form` | `\Friendica\Event\AccountRegisterFormEvent` |
| `register_post` | `\Friendica\Event\AccountRegisterPostEvent` |
| `register_account` | `\Friendica\Event\AccountRegisterEvent` |
| `remove_user` | `\Friendica\Event\AccountRemoveEvent` |
| `magic_auth_success` | `\Friendica\Event\MagicAuthSuccessEvent` |
| `zrl_init` | `\Friendica\Event\ZrlInitEvent` |
| `acl_lookup_end` | `\Friendica\Event\AclLookupEndEvent` |
| `moderation_users_tabs` | `\Friendica\Event\ModerationUsersTabsEvent` |
| `load_config` | `\Friendica\Event\ConfigLoadedEvent` |
| `route_collection` | `\Friendica\Event\CollectRoutesEvent` |
| `<module>_mod_init` | `\Friendica\Event\ModuleInitEvent` |
| `<module>_mod_post` | `\Friendica\Event\ModulePostEvent` |
| `<Module class>_mod_content` | `\Friendica\Event\ModuleContentEvent` |
| `<module>_post_recipient` | `\Friendica\Event\ModulePostRecipientEvent` |

See the individual event documentation below for the full list.

## Current Events

### `\Friendica\Event\InitEvent`

Fired when Friendica is initialized.

**Contained data:** None (notification-only event).

### `\Friendica\Event\HomeInitEvent`

Fired once the home page is visited.

**Contained data:** None (notification-only event).

### `\Friendica\Event\LoggingOutEvent`

Fired when a user is logging out.

**Contained data:** None (notification-only event).

### `\Friendica\Event\WorkerJobStartEvent`

Fired when the worker is about to execute a queue entry. Long running workers use it to drop per-request caches. There is no legacy hook for this event.

**Contained data:** None (notification-only event).

### `\Friendica\Event\AccountAuthenticateEvent`

Fired when a user attempts to login.

**Contained data:**
- `getUsername(): string` — the supplied username
- `getPassword(): string` — the supplied password
- `isAuthenticated(): bool` — set to true to authenticate the user
- `getUserRecordArray(): ?array` — successful authentication must also return a valid user record

**Modifiable:**
- `setAuthenticated(bool $authenticated): void` — set to true to authenticate
- `setUserRecordArray(?array $userRecord): void` — set the user record on success

### `\Friendica\Event\AccountRegisterFormEvent`

Fired when the registration form is displayed.

**Contained data:**
- `getMarkupTemplate(): string` — the template markup (before macro replacement)

**Modifiable:**
- `setMarkupTemplate(string $template): void` — change the template markup

### `\Friendica\Event\AccountRegisterPostEvent`

Fired when the registration form is submitted.

**Contained data:**
- `getPostArray(): array` — the submitted POST data

**Modifiable:**
- `setPostArray(array $post): void` — change the POST data

### `\Friendica\Event\AccountRegisterEvent`

Fired when a new user account has been registered.

**Contained data:**
- `getUserId(): int` — the user ID

**Modifiable:**
- `setUserId(int $uid): void` — change the user ID

### `\Friendica\Event\AccountRemoveEvent`

Fired when a user account is being removed.

**Contained data:**
- `getUserArray(): array` — the user record array

**Modifiable:**
- `setUserArray(array $user): void` — change the user record

### `\Friendica\Event\AclLookupEndEvent`

Fired after the ACL autocomplete lookup results are collected, to allow addons to add, change or remove the lookup results.

**Contained data:**
- `getTotal(): int` — the total number of results
- `getStart(): int` — the first result returned
- `getCount(): int` — the number of results returned
- `getCircles(): array` — the circle lookup results (read-only)
- `getContacts(): array` — the contact lookup results (read-only)
- `getItems(): array` — the merged lookup results
- `getType(): string` — the type of lookup performed (read-only)
- `getSearch(): string` — the search term (read-only)

**Modifiable:**
- `setTotal(int $total): void` — change the total number of results
- `setStart(int $start): void` — change the first result returned
- `setCount(int $count): void` — change the number of results returned
- `setItems(array $items): void` — change the merged lookup results

### `\Friendica\Event\LoggedInEvent`

Fired when a user has logged in.

**Contained data:**
- `getRecordArray(): array` — the user record array

**Modifiable:**
- `setRecordArray(array $record): void` — change the user record

### `\Friendica\Event\LoginFormEvent`

Fired when the login form is displayed.

**Contained data:**
- `getHtml(): string` — the login form HTML

**Modifiable:**
- `setHtml(string $html): void` — change the login form HTML

### `\Friendica\Event\MagicAuthSuccessEvent`

Fired when a magic-auth (OpenWebAuth) was successful.

**Contained data:**
- `getVisitorArray(): array` — the visitor contact array
- `getUrl(): string` — the query string of the request

**Modifiable:**
- `setVisitorArray(array $visitor): void` — change the visitor array

### `\Friendica\Event\ModerationUsersTabsEvent`

Fired when the user tabs of the moderation panel are about to be rendered, to allow addons to add, change or remove tabs.

**Contained data:**
- `getTabsArray(): array` — the list of user tabs
- `getSelectedTab(): string` — the id of the currently selected tab (read-only)

**Modifiable:**
- `setTabsArray(array $tabs): void` — change the list of user tabs

### `\Friendica\Event\ZrlInitEvent`

Fired when a ZRL init is triggered.

**Contained data:**
- `getZrlUrl(): string` — the ZRL URL
- `getUrl(): string` — the command URL

### `\Friendica\Event\AppMenuEvent`

Fired when the app menu entries are about to be rendered, to allow addons to add menu entries.

**Contained data:**
- `getAppMenuArray(): array` — the list of app menu HTML entries

**Modifiable:**
- `setAppMenuArray(array $appMenu): void` — change the list of app menu HTML entries

### `\Friendica\Event\NavInfoEvent`

Fired when the navigation information for the template is about to be returned, to allow addons to add, change or remove navigation entries.

**Contained data:**
- `getBanner(): string` — the banner HTML
- `getNavArray(): array` — the navigation entries
- `getSitelocation(): string` — the webbie (username@site.com)
- `getUserinfoArray(): ?array` — the user information (name, icon), `null` if not authenticated

**Modifiable:**
- `setBanner(string $banner): void` — change the banner HTML
- `setNavArray(array $nav): void` — change the navigation entries
- `setSitelocation(string $sitelocation): void` — change the webbie
- `setUserinfoArray(?array $userinfo): void` — change the user information

### `\Friendica\Event\AddWorkerTaskEvent`

Fired before a task is added to the worker queue, to allow addons to prevent it from being executed.

**Contained data:**
- `getArgsArray(): array` — the worker task parameters (read-only)
- `isRunCmd(): bool` — whether the worker task should be executed

**Modifiable:**
- `setRunCmd(bool $runCmd): void` — prevent the worker task from being executed

### `\Friendica\Event\AddonSettingsEvent`

Fired when the addon settings page is shown, to collect the sections of the addons.

**Modifiable:**
- `addPanel(string $addon, string $title, string $html = '', string|array|null $submit = null): void` — add a section with a form. `$submit` is the label of the button or a list of button name => label. A button with the label `null` is hidden. `null` shows the default button, `''` none. Saving the form fires the `AddonSettingsPostEvent`.
- `addLink(string $addon, string $title, string $href): void` — add a link to a settings page of the addon

**Contained data:**
- `getSections(): array` — the sections collected so far

### `\Friendica\Event\ConnectorSettingsEvent`

Fired when the connector settings page is shown, to collect the sections of the connectors (social networks).

**Modifiable:**
- `addPanel(string $connector, string $title, string $html = '', string $image = '', bool $enabled = true, string|array|null $submit = null): void` — add a section with a form. `$image` is the path of the icon and `$enabled` tells whether the user has enabled the connector. `$submit` works like in the `AddonSettingsEvent`. Saving the form fires the `ConnectorSettingsPostEvent`.

**Contained data:**
- `getSections(): array` — the sections collected so far

### `\Friendica\Event\AddonSettingsPostEvent`

Fired when addon settings are saved, to notify addons about the submitted request data.

**Contained data:**
- `getRequestArray(): array` — the submitted request data

### `\Friendica\Event\ConnectorSettingsPostEvent`

Fired when connector settings are saved, to notify addons about the submitted request data.

**Contained data:**
- `getRequestArray(): array` — the submitted request data

### `\Friendica\Event\DisplaySettingsPostEvent`

Fired when display settings are saved, to notify addons about the submitted request data.

**Contained data:**
- `getRequestArray(): array` — the submitted request data

### `\Friendica\Event\EmailerSendEvent`

Fired before an email is sent, to allow addons to inspect the email data or report it as sent.

**Contained data:**
- `getToAddress(): string` — the email address of the recipient
- `getSubject(): string` — the subject of the email
- `getBody(): string` — the body of the email
- `getHeaders(): string` — the mail headers
- `getParameters(): ?string` — additional (sendmail) parameters

**Modifiable:**
- `setToAddress(string $to): void`, `setSubject(string $subject): void`, `setBody(string $body): void`, `setHeaders(string $headers): void`, `setParameters(?string $parameters): void` — change the email before it is sent
- `setSent(bool $sent): void` — mark the email as sent so that it is not sent again

### `\Friendica\Event\EmailerSendPrepareEvent`

Fired before an email is sent, to allow addons to prepare or replace the email object.

**Contained data:**
- `getEmail(): ?IEmail` — the email to be sent

**Modifiable:**
- `setEmail(?IEmail $email): void` — replace the email object or set it to `null` to prevent sending

### `\Friendica\Event\EmailGetMessageEvent`

Fired when an email message is fetched from an IMAP mailbox, to allow addons to modify the message data.

**Contained data:**
- `getText(): string` — the plain text part of the message
- `getHtml(): string` — the HTML part of the message
- `getItemArray(): array` — the item data of the message

**Modifiable:**
- `setText(string $text): void` — change the plain text part of the message
- `setHtml(string $html): void` — change the HTML part of the message
- `setItemArray(array $item): void` — change the item data of the message

### `\Friendica\Event\EmailGetMessageEndEvent`

Fired when an email message has been fully fetched, to allow addons to modify the final message data.

**Contained data:**
- `getItemArray(): array` — the item data of the message

**Modifiable:**
- `setItemArray(array $item): void` — change the item data of the message

### `\Friendica\Event\GenerateMapEvent`

Fired when a map is generated from coordinates, to allow addons to provide the map HTML.

**Contained data:**
- `getLatitude(): string` — the latitude of the location
- `getLongitude(): string` — the longitude of the location
- `getMode(): int` — the HTML mode (empty for `0`)
- `getHtml(): string` — the generated map HTML

**Modifiable:**
- `setHtml(string $html): void` — the generated map HTML

### `\Friendica\Event\GenerateNamedMapEvent`

Fired when a map is generated from a location name, to allow addons to provide the map HTML.

**Contained data:**
- `getLocation(): string` — the location name
- `getMode(): int` — the HTML mode
- `getHtml(): string` — the generated map HTML

**Modifiable:**
- `setHtml(string $html): void` — the generated map HTML

### `\Friendica\Event\MapGetCoordinatesEvent`

Fired when the coordinates of a location are looked up, to allow addons to provide the coordinates.

**Contained data:**
- `getLocation(): string` — the location name
- `getLatitude(): ?string` — the latitude of the location
- `getLongitude(): ?string` — the longitude of the location

**Modifiable:**
- `setLatitude(?string $lat): void` — change the latitude of the location
- `setLongitude(?string $lon): void` — change the longitude of the location

### `\Friendica\Event\OtherEncapsulateEvent`

Fired when a message is encapsulated with an unknown algorithm, to allow addons to provide the encapsulated result.

**Contained data:**
- `getData(): string` — the data to be encapsulated
- `getPubkey(): string` — the public key used for encapsulation
- `getAlg(): string` — the algorithm used for encapsulation
- `getResult(): array|string` — the encapsulated result

**Modifiable:**
- `setResult(array|string $result): void` — change the encapsulated result

### `\Friendica\Event\OtherUnencapsulateEvent`

Fired when a message is unencapsulated with an unknown algorithm, to allow addons to provide the unencapsulated result.

**Contained data:**
- `getDataArray(): array` — the data to be unencapsulated
- `getPrivateKey(): string` — the private key used for unencapsulation
- `getAlg(): string` — the algorithm used for unencapsulation
- `getResult(): array|string|false` — the unencapsulated result

**Modifiable:**
- `setResult(array|string|false $result): void` — change the unencapsulated result

### `\Friendica\Event\EventCreatedEvent`

Fired when a new event has been created, to allow addons to react to the new event.

**Contained data:**
- `getEventArray(): array` — the event data

This is a one-way event, so there is no modifiable data.

### `\Friendica\Event\EventUpdatedEvent`

Fired when an event has been updated, to allow addons to react to the update.

**Contained data:**
- `getEventArray(): array` — the event data

This is a one-way event, so there is no modifiable data.

### `\Friendica\Event\HeadEvent`

Fired when the head of a page is rendered, to allow addons to add or change the HTML of the head.

**Contained data:**
- `getHtml(): string` — the HTML of the head

**Modifiable:**
- `setHtml(string $html): void` — change the HTML of the head

### `\Friendica\Event\FooterEvent`

Fired when the footer of a page is rendered, to allow addons to add or change the HTML of the footer.

**Contained data:**
- `getHtml(): string` — the HTML of the footer

**Modifiable:**
- `setHtml(string $html): void` — change the HTML of the footer

### `\Friendica\Event\PageHeaderEvent`

Fired when the page header is rendered, to allow addons to add or change the HTML of the page header.

**Contained data:**
- `getHtml(): string` — the HTML of the page header

**Modifiable:**
- `setHtml(string $html): void` — change the HTML of the page header

### `\Friendica\Event\PageContentTopEvent`

Fired when the content of a page is rendered, to allow addons to add or change the HTML at the top of the content.

**Contained data:**
- `getHtml(): string` — the HTML of the top of the content

**Modifiable:**
- `setHtml(string $html): void` — change the HTML of the top of the content

### `\Friendica\Event\PageEndEvent`

Fired when a page is finished rendering, to allow addons to add or change the HTML at the end of the page.

**Contained data:**
- `getHtml(): string` — the HTML at the end of the page

**Modifiable:**
- `setHtml(string $html): void` — change the HTML at the end of the page

### `\Friendica\Event\ModHomeContentEvent`

Fired when the content of the home page is rendered, to allow addons to add or change the HTML of the home page content.

**Contained data:**
- `getHtml(): string` — the HTML of the home page content

**Modifiable:**
- `setHtml(string $html): void` — change the HTML of the home page content

### `\Friendica\Event\ModAboutContentEvent`

Fired when the content of the about page is rendered, to allow addons to add or change the HTML of the about page content.

**Contained data:**
- `getHtml(): string` — the HTML of the about page content

**Modifiable:**
- `setHtml(string $html): void` — change the HTML of the about page content

### `\Friendica\Event\ModProfileContentEvent`

Fired when the content of a profile page is rendered, to allow addons to add or change the HTML of the profile page content.

**Contained data:**
- `getHtml(): string` — the HTML of the profile page content

**Modifiable:**
- `setHtml(string $html): void` — change the HTML of the profile page content

### `\Friendica\Event\JotToolEvent`

Fired when the composer is rendered, to allow addons to add or change the HTML of the composer tools.

**Contained data:**
- `getHtml(): string` — the HTML of the composer tools

**Modifiable:**
- `setHtml(string $html): void` — change the HTML of the composer tools

### `\Friendica\Event\ContactBlockEndEvent`

Fired when a contact block is rendered, to allow addons to add or change the HTML at the end of the contact block.

**Contained data:**
- `getHtml(): string` — the HTML at the end of the contact block

**Modifiable:**
- `setHtml(string $html): void` — change the HTML at the end of the contact block

### `\Friendica\Event\GetSiteInfoEvent`

Fired after the site information of a URL has been scraped, before it is returned. Addons can add, change or remove parts of the site information.

**Contained data:**
- `getSiteInfoArray(): array` — the scraped site information (e.g. `url`, `type`, `title`, `text`, `images`)

**Modifiable:**
- `setSiteInfoArray(array $siteinfo): void` — change the site information

### `\Friendica\Event\GlobalDirUpdateEvent`

Fired before a profile URL is submitted to the global directory. Addons can change the URL or empty it to suppress the submission.

**Contained data:**
- `getUrl(): string` — the profile URL to submit

**Modifiable:**
- `setUrl(string $url): void` — change the profile URL

### `\Friendica\Event\UserExportOptionsEvent`

Fired when the export options on the "Export personal data" page are collected, to allow addons to add, change or remove options.

**Contained data:**
- `getOptionsArray(): array` — the export options, each as `[link URL, link text, help text]`

**Modifiable:**
- `setOptionsArray(array $options): void` — change the export options

### `\Friendica\Event\StorageConfigEvent`

Fired when the configuration form for a storage backend is requested, to allow addons to provide an `ICanConfigureStorage` instance.

**Contained data:**
- `getBackendName(): string` — the backend name
- `getConfig(): ?ICanConfigureStorage` — `null` by default

**Modifiable:**
- `setConfig(?ICanConfigureStorage $config): void` — provide the backend configuration

### `\Friendica\Event\StorageInstanceEvent`

Fired when a storage backend instance is requested, to allow addons to provide one.

**Contained data:**
- `getBackendName(): string` — the backend name
- `getStorage(): ?ICanReadFromStorage` — `null` by default

**Modifiable:**
- `setStorage(?ICanReadFromStorage $storage): void` — provide the backend instance

### `\Friendica\Event\DbStructureDefinitionEvent`

Fired after the database structure definition has been loaded, to allow addons to add, change or remove tables.

**Contained data:**
- `getDefinitionArray(): array` — the database structure definition (table name → `{comment, fields, indexes}`)

**Modifiable:**
- `setDefinitionArray(array $definition): void` — change the database structure definition

### `\Friendica\Event\DbViewDefinitionEvent`

Fired after the database view definition has been loaded, to allow addons to add, change or remove views.

**Contained data:**
- `getDefinitionArray(): array` — the database view definition (view name → `{fields, query}`)

**Modifiable:**
- `setDefinitionArray(array $definition): void` — change the database view definition

### `\Friendica\Event\InsertPostLocalEvent`

Fired when a local post is being inserted.

**Contained data:**
- `getItemArray(): array` — the item record array
- `getRequestArray(): array` — the submitted form, empty if the post doesn't come from the web interface

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Event\InsertPostLocalStartEvent`

Fired when a local post is being created, before any processing.

**Contained data:**
- `getRequestArray(): array` — the request data

**Modifiable:**
- `setRequestArray(array $request): void` — change the request data

### `\Friendica\Event\InsertPostLocalEndEvent`

Fired after a local post has been inserted.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Event\InsertPostRemoteEvent`

Fired when a remote post is being inserted locally.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Event\InsertPostRemoteEndEvent`

Fired after a remote post has been inserted locally.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Event\PreparePostStartEvent`

Fired before a post is being prepared for display.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Event\PreparePostFilterContentEvent`

Fired before content filtering is applied to a post.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getUserId(): int` — the user ID (read-only)
- `getFilterReasons(): array` — the filter reasons array

**Modifiable:**
- `setFilterReasons(array $filterReasons): void` — change the filter reasons

The legacy hook `prepare_body_content_filter` has the same data. The key `uid` is the ID of the local user, `0` for anonymous visitors. It was previously only set by the Mastodon API status factory and is now set by all callers.

### `\Friendica\Event\PreparePostEvent`

Fired when a post is being prepared for display.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getHtml(): string` — the rendered HTML
- `isPreview(): bool` — whether this is a preview
- `getFilterReasons(): array` — the filter reasons array (read-only)

**Modifiable:**
- `setHtml(string $html): void` — change the rendered HTML

### `\Friendica\Event\PreparePostEndEvent`

Fired after a post has been prepared for display.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getHtml(): string` — the rendered HTML

**Modifiable:**
- `setHtml(string $html): void` — change the rendered HTML

### `\Friendica\Event\DisplayItemEvent`

Fired when formatting a post for display.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getTemplateDataArray(): array` — the template data array

**Modifiable:**
- `setTemplateDataArray(array $output): void` — change the template data

### `\Friendica\Event\CacheItemEvent`

Fired when an item's rendered HTML is being stored in the cache.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getRenderedHtml(): string` — the rendered HTML of the item
- `getRenderedHash(): string` — the hash of the rendered HTML

**Modifiable:**
- `setRenderedHtml(string $renderedHtml): void` — change the cached HTML
- `setRenderedHash(string $renderedHash): void` — change the cached hash

### `\Friendica\Event\CheckItemNotificationEvent`

Fired when checking item notifications for a user.

**Contained data:**
- `getUserId(): int` — the user ID (read-only)
- `getProfilesArray(): array` — the list of profiles to check

**Modifiable:**
- `setProfilesArray(array $profiles): void` — change the list of profiles

### `\Friendica\Event\ConversationStartEvent`

Fired when rendering a conversation timeline starts.

**Contained data:**
- `getItemsArray(): array` — the items of the conversation timeline
- `getMode(): string` — the rendering mode (read-only)
- `isUpdate(): bool` — whether this is an AJAX update (read-only)
- `isPreview(): bool` — whether to render in preview mode (read-only)

**Modifiable:**
- `setItemsArray(array $items): void` — change the items of the conversation timeline

### `\Friendica\Event\DetectLanguagesEvent`

Fired after the language detection, to allow alternative language detection methods to modify the result.

**Contained data:**
- `getText(): string` — the text that is analyzed (read-only)
- `getDetected(): array` — the detected language codes, the array key is the language code, the array value the probability
- `getUriId(): int` — the Uri-Id of the item (read-only)
- `getAuthorId(): int` — the id of the author contact (read-only)

**Modifiable:**
- `setDetected(array $detected): void` — change the detected language codes

### `\Friendica\Event\FetchItemByLinkEvent`

Fired when trying to probe an item from a given URI.

**Contained data:**
- `getUri(): string` — the item URI (read-only)
- `getUserId(): int` — the user to return the item data for (read-only)
- `getItemId(): ?int` — the created item ID if the probe was successful, null otherwise

**Modifiable:**
- `setItemId(?int $itemId): void` — set the fetched item ID

### `\Friendica\Event\FeatureEnabledEvent`

Fired when checking whether a feature is enabled for a user, to allow addons to override the result.

**Contained data:**
- `getUid(): int` — the user ID the feature is checked for (read-only)
- `getFeature(): string` — the feature name (read-only)
- `isEnabled(): bool` — whether the feature is considered enabled

**Modifiable:**
- `setEnabled(bool $enabled): void` — change whether the feature is considered enabled

### `\Friendica\Event\FeatureGetEvent`

Fired when the list of available features for the feature settings is about to be returned.

**Contained data:**
- `getFeatures(): array` — the list of available features

**Modifiable:**
- `setFeatures(array $features): void` — change the list of available features

### `\Friendica\Event\FollowContactEvent`

Fired before adding a new contact for a user, to handle non-native network remote contact (like the AT Protocol).

**Contained data:**
- `getUrl(): string` — the URL of the remote contact (read-only)
- `getUid(): int` — the ID of the local user adding the contact (read-only)
- `getContactArray(): array` — the contact record, filled if the follow was successful
- `isAborted(): bool` — whether an addon aborted the follow process

**Modifiable:**
- `setContactArray(array $contact): void` — set the contact record
- `setAborted(): void` — abort the follow process

### `\Friendica\Event\UnfollowContactEvent`

Fired before unfollowing a remote contact for a user, to handle non-native network remote contact (like the AT Protocol).

**Contained data:**
- `getContactArray(): array` — the target public contact record (uid = 0) (read-only)
- `getUid(): int` — the ID of the source local user (read-only)
- `getResult(): ?bool` — `null` by default, `true` if the unfollow was successful, `false` if not

**Modifiable:**
- `setResult(?bool $result): void` — report whether the unfollow was successful

### `\Friendica\Event\RevokeFollowContactEvent`

Fired before revoking an incoming follow for a user, to handle non-native network remote contact (like the AT Protocol).

**Contained data:**
- `getContactArray(): array` — the target public contact record (uid = 0) (read-only)
- `getUid(): int` — the ID of the source local user (read-only)
- `getResult(): ?bool` — `null` by default, `true` if the revocation was successful, `false` if not

**Modifiable:**
- `setResult(?bool $result): void` — report whether the revocation was successful

### `\Friendica\Event\BlockContactEvent`

Fired before blocking a remote contact for a user, to handle non-native network remote contact (like the AT Protocol).

**Contained data:**
- `getContactArray(): array` — the remote contact record (uid = 0) (read-only)
- `getUid(): int` — the ID of the user issuing the block (read-only)
- `getResult(): ?bool` — `null` by default, `true` if the block was successful, `false` if not

**Modifiable:**
- `setResult(?bool $result): void` — report whether the block was successful

### `\Friendica\Event\UnblockContactEvent`

Fired before unblocking a remote contact for a user, to handle non-native network remote contact (like the AT Protocol).

**Contained data:**
- `getContactArray(): array` — the remote contact record (uid = 0) (read-only)
- `getUid(): int` — the ID of the user revoking the block (read-only)
- `getResult(): ?bool` — `null` by default, `true` if the unblock was successful, `false` if not

**Modifiable:**
- `setResult(?bool $result): void` — report whether the unblock was successful

### `\Friendica\Event\AvatarLookupEvent`

Fired when looking up the avatar for a contact. Can be used by addons to provide an avatar URL (e.g. from a remote service).

**Contained data:**
- `getSize(): int` — the size of the avatar that will be looked up (read-only)
- `getEmail(): string` — the email to look up the avatar for (read-only)
- `getUrl(): string` — the generated URL of the avatar
- `isSuccess(): bool` — whether the lookup succeeded

**Modifiable:**
- `setUrl(string $url): void` — set the generated URL of the avatar
- `setSuccess(bool $success): void` — report whether the lookup succeeded

### `\Friendica\Event\ItemTaggedEvent`

Fired when an item is tagged (e.g. mentioned) by a community owner.

**Contained data:**
- `getItemArray(): array` — the tagged item record (read-only)
- `getUserArray(): array` — the tagging user record (read-only)

### `\Friendica\Event\ItemPhotoMenuEvent`

Fired when building the photo menu of an item.

**Contained data:**
- `getItemArray(): array` — the item record (read-only)
- `getMenuArray(): array` — the menu entries as `label => link`

**Modifiable:**
- `setMenuArray(array $menu): void` — change the menu entries

### `\Friendica\Event\DirectoryItemEvent`

Fired when formatting an item for display on the directory page.

**Contained data:**
- `getContactArray(): array` — the contact record (read-only)
- `getEntryArray(): array` — the directory entry

**Modifiable:**
- `setEntryArray(array $entry): void` — change the directory entry

### `\Friendica\Event\NotifierEndEvent`

Fired after the notifier has processed an item.

**Contained data:**
- `getItemArray(): array` — the processed item record (read-only)

### `\Friendica\Event\NotifierNormalEvent`

Fired when the notifier delivers a normal item. The `HookEventBridge` queues one worker job for each legacy `notifier_normal` hook with the given priority. There is no result to return.

**Contained data:**
- `getItemArray(): array` — the item record (read-only)
- `getPriority(): int` — the worker priority of the running notifier

### `\Friendica\Event\CronEvent`

Fired by the cron worker. The `HookEventBridge` queues one worker job for each legacy `cron` hook. There is no data and no result.

### `\Friendica\Event\ExpireEvent`

Fired by the expire worker after the items have been expired. The `HookEventBridge` queues one worker job for each legacy `expire` hook. There is no result to return.

**Contained data:**
- `getPriority(): int` — the worker priority of the running expiry
- `getCreated(): string` — the creation date of the running worker job

### `\Friendica\Event\OcrDetectionEvent`

Fired when OCR detection is run on an image.

**Contained data:**
- `getImgStr(): string` — the binary image data (read-only)
- `getDescription(): ?string` — the detected image description, `null` if none has been detected yet

**Modifiable:**
- `setDescription(string $description): void` — set the detected image description

### `\Friendica\Event\NetworkToNameEvent`

Fired when the name of a network is being determined.

**Contained data:**
- `getNetworks(): array` — the network names keyed by network name

**Modifiable:**
- `setNetworks(array $networks): void` — change the network names

### `\Friendica\Event\NetworkContentStartEvent`

Fired when the network timeline starts being rendered.

**Contained data:**
- `getQuery(): string` — the query string of the network timeline URL (read-only)

### `\Friendica\Event\NetworkContentTabsEvent`

Fired when the network timeline tabs are being rendered.

**Contained data:**
- `getTabs(): array` — the network tabs as a list of tab arrays

**Modifiable:**
- `setTabs(array $tabs): void` — change the network tabs

### `\Friendica\Event\ParseLinkEvent`

Fired when a link is being parsed.

**Contained data:**
- `getUrl(): string` — the URL to parse (read-only)
- `getFormat(): string` — the requested output format (`json` or `html`) (read-only)
- `getText(): ?string` — the parsed text, `null` if not provided

**Modifiable:**
- `setText(?string $text): void` — provide the parsed text

### `\Friendica\Event\PermissionTooltipContentEvent`

Fired before the permission tooltip HTML content is rendered.

**Contained data:**
- `getModelArray(): array` — the item, photo or event model

**Modifiable:**
- `setModelArray(array $model): void` — change the model

### `\Friendica\Event\BlockPlayerEvent`

Fired before a media with an embeddable player is displayed.
It can be used to block players that can't be used on other sites, or to allow a player that is blocked by default.
Media with a blocked player is displayed with a link to its page.
The event is fired for every media that is displayed, so listeners must be fast and must not perform network requests.

**Contained data:**
- `getUrl(): string` — the URL of the media (read-only)
- `getPlayerUrl(): string` — the URL of the player, empty if there is none (read-only)
- `getEmbedHtml(): string` — the HTML of the player, empty if there is none (read-only)
- `isBlocked(): bool` — whether the player is blocked

**Modifiable:**
- `setBlocked(bool $blocked): void` — block or allow the player

### `\Friendica\Event\ProbeDetectEvent`

Fired before trying to detect the target network of a URI. If the `result` is set, it is returned immediately.

**Contained data:**
- `getUri(): string` — the profile URI (read-only)
- `getNetwork(): string` — the target network, can be empty for auto-detection (read-only)
- `getUid(): int` — the user to return the contact data for, can be empty for public contacts (read-only)
- `getResult(): array|false|null` — `null` by default, set to a contact array if the probe was successful, `false` if not

**Modifiable:**
- `setResult(array|false|null $result): void` — report the probe result

### `\Friendica\Event\ProbeUrlEvent`

Fired before a URL is probed. It can be used to replace the URL of a page with a URL that can be probed, e.g. the URL of a feed that isn't linked on the page.
The event can be fired several times for the same contact, also with a URL that has already been replaced.

**Contained data:**
- `getUrl(): string` — the URL or address that will be probed

**Modifiable:**
- `setUrl(string $url): void` — replace the URL

### `\Friendica\Event\ProtocolSupportsFollowEvent`

Fired to assert whether a connector addon provides follow capabilities.

**Contained data:**
- `getProtocol(): string` — shorthand for the protocol, values are available in `src/Core/Protocol.php` (read-only)
- `getResult(): ?bool` — `null` by default, `true` if the connector provides follow capabilities

**Modifiable:**
- `setResult(?bool $result): void` — report whether the connector provides follow capabilities

### `\Friendica\Event\ProtocolSupportsProbeEvent`

Fired to assert whether a connector addon provides probing for contacts.

**Contained data:**
- `getProtocol(): string` — shorthand for the protocol, values are available in `src/Core/Protocol.php` (read-only)
- `getResult(): ?bool` — `null` by default, `true` if the connector provides probing capabilities

**Modifiable:**
- `setResult(?bool $result): void` — report whether the connector provides probing capabilities

### `\Friendica\Event\ProtocolSupportsRevokeFollowEvent`

Fired to assert whether a connector addon provides revoking of inbound follows.

**Contained data:**
- `getProtocol(): string` — shorthand for the protocol, values are available in `src/Core/Protocol.php` (read-only)
- `getResult(): ?bool` — `null` by default, `true` if the connector provides revoke capabilities

**Modifiable:**
- `setResult(?bool $result): void` — report whether the connector provides revoke capabilities

### `\Friendica\Event\RenderLocationEvent`

Fired when a location is being rendered.

**Contained data:**
- `getLocation(): string` — the location name (read-only)
- `getCoord(): string` — the location coordinates (read-only)
- `getHtml(): string` — the rendered location HTML, empty if not provided

**Modifiable:**
- `setHtml(string $html): void` — set the rendered location HTML

### `\Friendica\Event\PageInfoEvent`

Fired when page info data is being processed.

**Contained data:**
- `getDataArray(): array` — the page info data (e.g. `url`, `type`, `title`, `text`, `images`)

**Modifiable:**
- `setDataArray(array $data): void` — change the page info data

### `\Friendica\Event\SmileyListEvent`

Fired when the smiley list is being built.

**Contained data:**
- `getTexts(): array` — the smiley text codes
- `getIcons(): array` — the smiley HTML icons

**Modifiable:**
- `setTexts(array $texts): void` — change the smiley text codes
- `setIcons(array $icons): void` — change the smiley HTML icons

### `\Friendica\Event\TemplateVarsEvent`

Fired when template variables are being set.

**Contained data:**
- `getTemplate(): string` — the name of the template being rendered (read-only)
- `getVars(): array` — the template variables

**Modifiable:**
- `setVars(array $vars): void` — change the template variables

### `\Friendica\Event\JotNetworksEvent`

Fired when the jot networks are being built.

**Contained data:**
- `getJotnetsFields(): array` — the jot networks fields as a list of field arrays

**Modifiable:**
- `setJotnetsFields(array $jotnets_fields): void` — change the jot networks fields

### `\Friendica\Event\BbcodeToHtmlStartEvent`

Fired before BBCode is converted to HTML.

**Contained data:**
- `getBbcode2html(): string` — the BBCode text to be converted

**Modifiable:**
- `setBbcode2html(string $bbcode2html): void` — change the BBCode text

### `\Friendica\Event\HtmlToBbcodeEndEvent`

Fired after HTML is converted to BBCode.

**Contained data:**
- `getHtml2bbcode(): string` — the BBCode text that was converted

**Modifiable:**
- `setHtml2bbcode(string $html2bbcode): void` — change the BBCode text

### `\Friendica\Event\BbcodeToMarkdownEndEvent`

Fired after BBCode is converted to Markdown.

**Contained data:**
- `getBbcode2markdown(): string` — the Markdown text that was converted

**Modifiable:**
- `setBbcode2markdown(string $bbcode2markdown): void` — change the Markdown text

### `\Friendica\Event\ContactPhotoMenuEvent`

Fired when the contact photo menu is being built.

**Contained data:**
- `getContact(): array` — the contact record (read-only)
- `getMenu(): array` — the menu entries keyed by menu name

**Modifiable:**
- `setMenu(array $menu): void` — change the menu entries

### `\Friendica\Event\EditContactFormEvent`

Fired when the contact edit page is being built.

**Contained data:**
- `getContactArray(): array` — the contact record of the target contact (read-only)
- `getOutput(): string` — the generated HTML of the contact edit page

**Modifiable:**
- `setOutput(string $output): void` — change the generated HTML

### `\Friendica\Event\EditContactPostEvent`

Fired when the contact edit page is being posted.

**Contained data:**
- `getRequestArray(): array` — the contact edit post data

**Modifiable:**
- `setRequestArray(array $request): void` — change the contact edit post data

### `\Friendica\Event\ProfileSidebarEvent`

Fired when generating the sidebar "short" profile for a page.

**Contained data:**
- `getProfileArray(): array` — the profile record (read-only)
- `getEntry(): string` — the generated entry HTML

**Modifiable:**
- `setEntry(string $entry): void` — change the generated entry HTML

### `\Friendica\Event\ProfileSidebarStartEvent`

Fired before the profile sidebar entry is being built.

**Contained data:**
- `getProfileArray(): array` — the profile record

**Modifiable:**
- `setProfileArray(array $profile): void` — change the profile record

### `\Friendica\Event\ProfileTabsEvent`

Fired when the profile page tabs are being built.

**Contained data:**
- `isOwner(): bool` — whether the current visitor is the profile owner (read-only)
- `getNickname(): string` — the profile owner's nickname (read-only)
- `getTab(): string` — the currently active tab (read-only)
- `getTabsArray(): array` — the list of tabs, each an array with the keys `label`, `url`, `sel`, `title`, `id` and `accesskey`

**Modifiable:**
- `setTabsArray(array $tabs): void` — change the list of tabs

### `\Friendica\Event\ProfileSettingsFormEvent`

Fired when the profile settings form is being built.

**Contained data:**
- `getProfileArray(): array` — the profile record from the database (read-only)
- `getEntry(): string` — the generated entry HTML

**Modifiable:**
- `setEntry(string $entry): void` — change the generated entry HTML

### `\Friendica\Event\ProfileSettingsPostEvent`

Fired when the profile settings are being posted.

**Contained data:**
- `getRequestArray(): array` — the profile settings post data

**Modifiable:**
- `setRequestArray(array $request): void` — change the profile settings post data

### `\Friendica\Event\EnotifyEvent`

Fired when a notification is created and an email is sent.

**Contained data:**
- `getDataArray(): array` — the notification data with the keys `params` (the notification parameters), `subject`, `preamble`, `epreamble`, `body`, `sitelink`, `tsitelink`, `hsitelink` and `itemlink`

**Modifiable:**
- `setDataArray(array $data): void` — change the notification data

### `\Friendica\Event\EnotifyStoreEvent`

Fired before a notification entry is stored in the database.

**Contained data:**
- `getDataArray(): array` — the notification database fields (`type`, `name`, `url`, `photo`, `msg`, `uid`, `link`, `iid`, `parent`, `seen`, `verb`, `otype`, `name_cache`, `msg_cache`, `uri-id`, `parent-uri-id`, `date`)

**Modifiable:**
- `setDataArray(array $data): void` — change the notification database fields

### `\Friendica\Event\EnotifyMailEvent`

Fired when a notification email is being sent.

**Contained data:**
- `getDataArray(): array` — the notification email data with the keys `preamble`, `type`, `parent`, `source_name`, `source_link`, `source_photo`, `uid`, `hsitelink`, `tsitelink`, `itemlink`, `title`, `body`, `subject` and `headers`

**Modifiable:**
- `setDataArray(array $data): void` — change the notification email data

### `\Friendica\Event\PhotoUploadStartEvent`

Fired when a photo is about to be uploaded.

**Contained data:**
- `getRequestArray(): array` — the photo upload request data

**Modifiable:**
- `setRequestArray(array $request): void` — change the photo upload request data

### `\Friendica\Event\PhotoUploadEvent`

Fired when a photo upload is being processed.

**Contained data:**
- `getSrc(): string` — the local source path of the uploaded file
- `getFilename(): string` — the filename of the uploaded file
- `getFilesize(): int` — the filesize of the uploaded file in bytes
- `getType(): string` — the MIME type of the uploaded file

**Modifiable:**
- `setSrc(string $src): void` — change the source path
- `setFilename(string $filename): void` — change the filename
- `setFilesize(int $filesize): void` — change the filesize
- `setType(string $type): void` — change the MIME type

### `\Friendica\Event\PhotoUploadEndEvent`

Fired after a photo upload has been processed.

**Contained data:**
- `getId(): string` — the resource ID of the uploaded photo, empty string if the upload failed (read-only)

### `\Friendica\Event\PhotoUploadFormEvent`

Fired when the photo upload form is being built.

**Contained data:**
- `getFormArray(): array` — the form data with the keys `post_url`, `addon_text` and `default_upload`

**Modifiable:**
- `setFormArray(array $form): void` — change the form data

### `\Friendica\Event\ConfigLoadedEvent`

Fired after the configuration files have been loaded.

**Contained data:**
- `getConfig(): ConfigFileManager` — the config file manager (read-only)

### `\Friendica\Event\CollectRoutesEvent`

Fired while the router is built. Addons can add their own routes.

**Contained data:**
- `getRouteCollector(): RouteCollector` — the FastRoute collector to add routes to

**Modifiable:**
- `setRouteCollector(RouteCollector $routeCollector): void` — replace the route collector

### `\Friendica\Event\ModuleInitEvent`

Fired before a module initializes and handles the request. The legacy hook name is `<module>_mod_init`.

**Contained data:**
- `getModuleName(): string` — the short name of the module, e.g. `profile`
- `getModuleClass(): string` — the module class name

### `\Friendica\Event\ModulePostEvent`

Fired before a module handles a POST request. The legacy hook name is `<module>_mod_post`.

**Contained data:**
- `getModuleName(): string` — the short name of the module
- `getModuleClass(): string` — the module class name
- `getPost(): array` — the POST data

**Modifiable:**
- `setPost(array $post): void` — change the POST data the module receives

### `\Friendica\Event\ModuleContentEvent`

Fired before the content of a module is rendered. The content of the event is output in front of the module content. The legacy hook name is `<Module class>_mod_content`, with the fully qualified class name of the module.

**Contained data:**
- `getModuleName(): string` — the short name of the module
- `getModuleClass(): string` — the module class name
- `getContent(): string` — the content added so far

**Modifiable:**
- `setContent(string $content): void` — change the content

### `\Friendica\Event\ModulePostRecipientEvent`

Fired when the recipient selection (ACL) of the post form is rendered. The legacy hook name is `<module>_post_recipient`.

**Contained data:**
- `getModuleName(): string` — the short name of the module
- `getModuleClass(): string` — the module class name
- `getHtml(): string` — the rendered recipient selection

**Modifiable:**
- `setHtml(string $html): void` — change the HTML
