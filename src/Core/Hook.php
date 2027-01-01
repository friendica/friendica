<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Core;

use Friendica\Service\Addon\AddonFactory;
use Friendica\DI;
use Friendica\Util\Strings;

/**
 * Some functions to handle hooks
 */
class Hook
{
	/**
	 * Array of registered hooks
	 *
	 * Format:
	 * [
	 *		["<hook name>"] => [
	 *			0 => "<hook file>",
	 *			1 => "<hook function name>"
	 *		],
	 *		...
	 * ]
	 *
	 * @var array
	 */
	private static $hooks = [];

	/**
	 * Load hooks
	 *
	 * @return void
	 */
	public static function loadHooks()
	{
		self::$hooks = [];

		foreach (DI::hookRegistry()->all() as $hook) {
			self::add($hook['hook'], $hook['file'], $hook['function']);
		}
	}

	/**
	 * Adds a new hook to the hooks array.
	 *
	 * This function is meant to be called by modules on each page load as it works after loadHooks has been called.
	 *
	 * @param string $hook
	 * @param string $file
	 * @param string $function
	 * @return void
	 */
	public static function add(string $hook, string $file, string $function)
	{
		if (!array_key_exists($hook, self::$hooks)) {
			self::$hooks[$hook] = [];
		}
		self::$hooks[$hook][] = [$file, $function];
	}

	/**
	 * Registers a hook.
	 *
	 * This function is meant to be called once when an addon is enabled for example as it doesn't add to the current hooks.
	 *
	 * @param string $hook     the name of the hook
	 * @param string $file     the name of the file that hooks into
	 * @param string $function the name of the function that the hook will call
	 * @param int    $priority A priority (defaults to 0)
	 * @return mixed|bool
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function register(string $hook, string $file, string $function, int $priority = 0)
	{
		$file = str_replace(DI::appHelper()->getBasePath() . DIRECTORY_SEPARATOR, '', $file);

		return DI::hookRegistry()->register($hook, $file, $function, $priority);
	}

	/**
	 * Unregisters a hook.
	 *
	 * @param string $hook     the name of the hook
	 * @param string $file     the name of the file that hooks into
	 * @param string $function the name of the function that the hook called
	 * @return boolean
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function unregister(string $hook, string $file, string $function): bool
	{
		$relative_file = str_replace(DI::appHelper()->getBasePath() . DIRECTORY_SEPARATOR, '', $file);

		// This here is only needed for fixing a problem that existed on the develop branch
		DI::hookRegistry()->unregister($hook, $file, $function);

		return DI::hookRegistry()->unregister($hook, $relative_file, $function);
	}

	/**
	 * Returns the list of callbacks for a single hook
	 *
	 * @param  string $name Name of the hook
	 * @return array
	 */
	public static function getByName(string $name): array
	{
		$return = [];

		if (isset(self::$hooks[$name])) {
			$return = self::$hooks[$name];
		}

		return $return;
	}

	/**
	 * Forks a hook.
	 *
	 * Use this function when you want to fork a hook via the worker.
	 *
	 * @param integer $priority of the hook
	 * @param string  $name     of the hook to call
	 * @param mixed   $data     to transmit to the callback handler
	 * @return void
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function fork(int $priority, string $name, $data = null)
	{
		if (array_key_exists($name, self::$hooks)) {
			foreach (self::$hooks[$name] as $hook) {
				// Call a hook to check if this hook call needs to be forked
				if (array_key_exists('hook_fork', self::$hooks)) {
					$hookdata = ['name' => $name, 'data' => $data, 'execute' => true];

					foreach (self::$hooks['hook_fork'] as $fork_hook) {
						if ($hook[0] != $fork_hook[0]) {
							continue;
						}
						self::callSingle('hook_fork', $fork_hook, $hookdata);
					}

					if (!$hookdata['execute']) {
						continue;
					}
				}

				Worker::add($priority, 'ForkHook', $name, $hook, $data);
			}
		}
	}

	/**
	 * Calls a hook.
	 *
	 * Use this function when you want to be able to allow a hook to manipulate
	 * the provided data.
	 *
	 * @param string $name of the hook to call
	 * @param mixed  $data to transmit to the callback handler
	 * @return void
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function callAll(string $name, &$data = null)
	{
		if (array_key_exists($name, self::$hooks)) {
			foreach (self::$hooks[$name] as $hook) {
				self::callSingle($name, $hook, $data);
			}
		}
	}

	/**
	 * Calls a single hook.
	 *
	 * @param string          $name of the hook to call
	 * @param array           $hook Hook data
	 * @param string|array   &$data to transmit to the callback handler
	 * @return void
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function callSingle(string $name, array $hook, &$data = null)
	{
		// Don't run a theme's hook if the user isn't using the theme
		if (str_contains((string) $hook[0], 'view/theme/') && !str_contains((string) $hook[0], 'view/theme/' . DI::appHelper()->getCurrentTheme())) {
			return;
		}

		// A theme with a bootstrap.php listens to events, rows it may have left in the table are stale
		if (preg_match('#^view/theme/([^/]+)/#', (string) $hook[0], $matches) && DI::themeHelper()->isBootstrapTheme($matches[1])) {
			return;
		}

		// The same for an addon
		if (preg_match('#^addon/[^/]+/#', (string) $hook[0], $matches) && is_file($matches[0] . AddonFactory::BOOTSTRAP_FILE)) {
			return;
		}

		$callstack = 'Hook ' . $name . ': ' . $hook[1];

		DI::profiler()->startRecording('hook');
		try {
			@include_once($hook[0]);
			$exists = function_exists($hook[1]);
			if ($exists) {
				$func = $hook[1];
				$func($data);
			}
		} finally {
			DI::profiler()->stopRecording($callstack);
		}

		if (!$exists) {
			// remove orphan hooks
			DI::hookRegistry()->unregister($name, $hook[0], $hook[1]);
		}
	}

	/**
	 * Checks if an app_menu hook exist for the provided addon name.
	 * Return true if the addon is an app
	 *
	 * @param string $name Name of the addon
	 * @return boolean
	 */
	public static function isAddonApp(string $name): bool
	{
		$name = Strings::sanitizeFilePathItem($name);

		if (array_key_exists('app_menu', self::$hooks)) {
			foreach (self::$hooks['app_menu'] as $hook) {
				if ($hook[0] == 'addon/' . $name . '/' . $name . '.php') {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Deletes one or more hook records
	 *
	 * @param array $condition
	 * @return bool
	 * @throws \Exception
	 *
	 * @deprecated 2026.11 Use unregister() to remove a hook
	 */
	public static function delete(array $condition): bool
	{
		return DI::hookRegistry()->delete($condition);
	}
}
