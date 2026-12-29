# Friendica storage backend addon development

Storage backends can be added via addons.
A storage backend is implemented as a class, and the plugin registers the class to make it available to the system.

## The Storage Backend Class

The class must live in `Friendica\Addon\youraddonname` namespace, where `youraddonname` is the folder name of your addon.

There are two different interfaces you need to implement.

### `ICanWriteToStorage`

The class must implement `Friendica\Core\Storage\Capability\ICanWriteToStorage` interface. All methods in the interface must be implemented:

```php
namespace Friendica\Core\Storage\Capability;

interface ICanWriteToStorage
{
	public function get(string $reference): string;
	public function put(string $data, string $reference = ''): string;
	public function delete(string $reference);
	public function __toString(): string;
	public static function getName(): string;
}
```

- `get(string $reference)` returns data pointed by `$reference`
- `put(string $data, string $reference)` saves data in `$data` to position `$reference`, or a new position if `$reference` is empty.
- `delete(string $reference)` delete data pointed by `$reference`

### `ICanConfigureStorage`

Each storage backend can have options the admin can set in admin page.
To make the options possible, you need to implement the `Friendica\Core\Storage\Capability\ICanConfigureStorage` interface.

All methods in the interface must be implemented:

```php
namespace Friendica\Core\Storage\Capability;

interface ICanConfigureStorage
{
	public function getOptions(): array;
	public function saveOptions(array $data): array;
}
```

- `getOptions()` returns an array with details about each option to build the interface.
- `saveOptions(array $data)` get `$data` from admin page, validate it and save it.

The array returned by `getOptions()` is defined as:

	[
		'option1name' => [ ..info.. ],
		'option2name' => [ ..info.. ],
		...
	]

An empty array can be returned if backend doesn't have any options.

The info array for each option is defined as:

	[
		'type',

define the field used in form, and the type of data.
one of 'checkbox', 'combobox', 'custom', 'datetime', 'input', 'intcheckbox', 'password', 'radio', 'richtext', 'select', 'select_raw', 'textarea'

		'label',

Translatable label of the field. This label will be shown in admin page

		value,

Current value of the option

		'help text',

Translatable description for the field. Will be shown in admin page

		extra data

Optional. Depends on which 'type' this option is:

- 'select': array `[ value => label ]` of choices
- 'intcheckbox': value of input element
- 'select_raw': prebuild html string of `<option >` tags

Each label should be translatable

	];


See the doc comments of the `ICanWriteToStorage` and `ICanConfigureStorage` interfaces for details about each method.

## Register a storage backend class

Each backend must be registered in the system when the plugin is installed, to be available.

`DI::storageManager()->register(string $class)` is used to register the backend class.

When the plugin is uninstalled, registered backends must be unregistered using
`DI::storageManager()->unregister(string $class)`.

You have to register a new hook in your addon, listening on `storage_instance`, with a function which takes `array &$data`.
In case `$data['name']` is the value of your `getName()`, you have to create a new instance of your `Friendica\Core\Storage\Capability\ICanReadFromStorage` class.
Set the instance of your class as `$data['storage']` to pass it back to the backend.

Also listen on `storage_config` and set an instance of your `ICanConfigureStorage` class as `$data['storage_config']`.
This is required even if your storage has no options; `getOptions()` then returns an empty array.

The name returned by `getName()` may only contain letters and digits, otherwise the options can't be saved in the admin page.

This is necessary because it isn't always clear, if you need further construction arguments.

## Adding tests

**Currently testing is limited to core Friendica only, this shows theoretically how tests should work in the future**

Each new Storage class should be added to the test-environment at the [integration storage tests](https://github.com/friendica/friendica/tree/develop/tests/Integration/Core/Storage/Type/) or the [unit storage tests](https://github.com/friendica/friendica/tree/develop/tests/Unit/Core/Storage/Type/).

Add a test class named `StorageClassTest` which extends `StorageTestCase` (`tests/StorageTestCase.php`), and implement:

```php
// returns an instance of your newly created storage class
abstract protected function getInstance();
```

If your storage has options, add a second test class which extends `StorageConfigTestCase` (`tests/StorageConfigTestCase.php`), and implement:

```php
use Friendica\Core\Storage\Capability\ICanConfigureStorage;

// returns an instance of your newly created configuration class
abstract protected function getInstance();

// Assertion for the option array you return for your new configuration class
abstract protected function assertOption(ICanConfigureStorage $storage);
```

## Exception handling

There are two intended types of exceptions for storages

### `ReferenceStorageException`

This storage exception should be used in case the caller tries to use an invalid reference.
This could happen in case the caller tries to delete or update an unknown reference.
The implementation of the storage backend must not ignore invalid references.

Avoid throwing the common `StorageException` instead of the `ReferenceStorageException` at this particular situation!

### `StorageException`

This is the common exception in case unexpected errors happen using the storage backend.
If there's a predecessor to this exception (e.g. you caught an exception and are throwing this exception), you should add the predecessor for transparency reasons.

Example:

```php
use Friendica\Core\Storage\Capability\ICanWriteToStorage;

class ExampleStorage implements ICanWriteToStorage
{
	public function get(string $reference) : string
	{
		try {
			throw new Exception('a real bad exception');
		} catch (Exception $exception) {
			throw new \Friendica\Core\Storage\Exception\StorageException(sprintf('The Example Storage throws an exception for reference %s', $reference), 500, $exception);
		}
	}
}
```

## Example

Here is a hypothetical addon which registers a useless storage backend.
Let's call it `samplestorage`.

This backend will discard all data we try to save and will return always the same image when we ask for some data.
The image returned can be set by the administrator in admin page.

First, the backend class.
The file will be `addon/samplestorage/SampleStorageBackend.php`:

```php
<?php
namespace Friendica\Addon\samplestorage;

use Friendica\Core\Storage\Capability\ICanWriteToStorage;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;

class SampleStorageBackend implements ICanWriteToStorage
{
	const NAME = 'SampleStorage';

	/** @var string */
	private $filename;

	/**
	  * SampleStorageBackend constructor.
 	  *
	  * You can add here every dynamic class as dependency you like and add them to a private field
	  * Friendica automatically creates these classes and passes them as argument to the constructor
	  */
	public function __construct(string $filename)
	{
		$this->filename = $filename;
	}

	public function get(string $reference): string
	{
		// we return always the same image data. Which file we load is defined by
		// a config key
		return file_get_contents($this->filename);
	}

	public function put(string $data, string $reference = ''): string
	{
		if ($reference === '') {
			$reference = 'sample';
		}
		// we don't save $data !
		return $reference;
	}

	public function delete(string $reference)
	{
		// we pretend to delete the data
		return true;
	}

	public function __toString(): string
	{
		return self::NAME;
	}

	public static function getName(): string
	{
		return self::NAME;
	}
}
```

```php
<?php
namespace Friendica\Addon\samplestorage;

use Friendica\Core\Storage\Capability\ICanConfigureStorage;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;

class SampleStorageBackendConfig implements ICanConfigureStorage
{
	/** @var \Friendica\Core\Config\Capability\IManageConfigValues */
	private $config;
	/** @var L10n */
	private $l10n;

	/**
	  * SampleStorageBackendConfig constructor.
 	  *
	  * You can add here every dynamic class as dependency you like and add them to a private field
	  * Friendica automatically creates these classes and passes them as argument to the constructor
	  */
	public function __construct(IManageConfigValues $config, L10n $l10n)
	{
		$this->config = $config;
		$this->l10n   = $l10n;
	}

	public function getFileName(): string
	{
		return $this->config->get('storage', 'samplestorage', 'sample.jpg');
	}

	public function getOptions(): array
	{
		$filename = $this->config->get('storage', 'samplestorage', 'sample.jpg');
		return [
			'filename' => [
				'input',	// will use a simple text input
				$this->l10n->t('The file to return'),	// the label
				$filename,	// the current value
				$this->l10n->t('Enter the path to a file'), // the help text
				// no extra data for 'input' type..
			],
		];
	}

	public function saveOptions(array $data): array
	{
		// the keys in $data are the same keys we defined in getOptions()
		$newfilename = trim($data['filename']);

		// this function should always validate the data.
		// in this example we check if file exists
		if (!file_exists($newfilename)) {
			// in case of error we return an array with
			// ['optionname' => 'error message']
			return ['filename' => 'The file doesn\'t exist'];
		}

		$this->config->set('storage', 'samplestorage', $newfilename);

		// no errors, return empty array
		return [];
	}

}
```

Now the plugin main file. Here we register and unregister the backend class.

The file is `addon/samplestorage/samplestorage.php`

```php
<?php
/**
 * Name: Sample Storage Addon
 * Description: A sample addon which implements a very limited storage backend
 * Version: 1.0.0
 * Author: Alice <https://alice.social/~alice>
 */

use Friendica\Addon\samplestorage\SampleStorageBackend;
use Friendica\Addon\samplestorage\SampleStorageBackendConfig;
use Friendica\Core\Hook;
use Friendica\DI;

function samplestorage_install()
{
	Hook::register('storage_instance' , __FILE__, 'samplestorage_storage_instance');
	Hook::register('storage_config' , __FILE__, 'samplestorage_storage_config');
	DI::storageManager()->register(SampleStorageBackend::class);
}

function samplestorage_uninstall()
{
	DI::storageManager()->unregister(SampleStorageBackend::class);
}

function samplestorage_storage_instance(array &$data)
{
	if ($data['name'] == SampleStorageBackend::getName()) {
		$config          = new SampleStorageBackendConfig(DI::config(), DI::l10n());
		$data['storage'] = new SampleStorageBackend($config->getFileName());
	}
}

function samplestorage_storage_config(array &$data)
{
	if ($data['name'] == SampleStorageBackend::getName()) {
		$data['storage_config'] = new SampleStorageBackendConfig(DI::config(), DI::l10n());
	}
}

```

Run `bin/composer.phar dump-autoload` after you added the classes, otherwise Friendica can't find them and the backend isn't registered.

**Theoretically** - until tests for addons are enabled too - create the test classes in `addon/samplestorage/tests/`.

The file `SampleStorageBackendTest.php` tests the backend.
As the sample backend discards all data, some of the inherited tests fail for it; a real backend has to pass all of them.

```php
<?php

use Friendica\Addon\samplestorage\SampleStorageBackend;
use Friendica\Test\StorageTestCase;

class SampleStorageBackendTest extends StorageTestCase
{
	// returns an instance of your newly created storage class
	protected function getInstance()
	{
		// create a new SampleStorageBackend instance with all its dependencies
		// Have a look at tests/Integration/Core/Storage/Type/DatabaseTest.php or
		// tests/Unit/Core/Storage/Type/FilesystemTest.php for further insights
		return new SampleStorageBackend('sample.jpg');
	}
}
```

The file `SampleStorageBackendConfigTest.php` tests the options:

```php
<?php

use Friendica\Addon\samplestorage\SampleStorageBackendConfig;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\Storage\Capability\ICanConfigureStorage;
use Friendica\Test\StorageConfigTestCase;

class SampleStorageBackendConfigTest extends StorageConfigTestCase
{
	// returns an instance of your newly created configuration class
	protected function getInstance()
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn('sample.jpg');
		$l10n = $this->createStub(L10n::class);
		$l10n->method('t')->willReturnArgument(0);

		return new SampleStorageBackendConfig($config, $l10n);
	}

	// Assertion for the option array you return for your new configuration class
	protected function assertOption(ICanConfigureStorage $storage)
	{
		self::assertEquals([
			'filename' => [
				'input',
				'The file to return',
				'sample.jpg',
				'Enter the path to a file',
			],
		], $storage->getOptions());
	}
}
```
