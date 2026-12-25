<?php
/**
 * SPDX-FileCopyrightText: 2010-2026 the Friendica project
 *
 * SPDX-License-Identifier: CC0-1.0
 */

declare(strict_types=1);

return \Rector\Config\RectorConfig::configure()
	->withPaths([
		__DIR__ . '/config',
		__DIR__ . '/mod',
		__DIR__ . '/src',
		__DIR__ . '/static',
		__DIR__ . '/tests',
		__DIR__ . '/view/php',
		__DIR__ . '/view/theme',
	])
	// Rector switches to an in-memory cache on CI, keep the file cache so CI can persist it.
	->withCache(
		cacheDirectory: sys_get_temp_dir() . '/rector_cached_files',
		cacheClass: \Rector\Caching\ValueObject\Storage\FileCacheStorage::class,
	)
	// Slow or heavily loaded machines hit the default 120s child timeout.
	->withParallel(timeoutSeconds: 600, maxNumberOfProcess: 4, jobSize: 10)
	->withIndent("\t", 4)
	->withPhpVersion(80200)
	->withTypeCoverageLevel(6)
	// ->withDeadCodeLevel(0)
	// ->withCodeQualityLevel(0)
	->withPhpSets()
	// Generated, see bin/dev/tier-namespaces/aliases.py.
	->withSkip([__DIR__ . '/static/legacy-class-aliases.php', __DIR__ . '/static/legacy-class-map.php'])
	->withSets([
		\Rector\PHPUnit\Set\PHPUnitSetList::COMPOSER_BASED,
		\Rector\PHPUnit\Set\PHPUnitSetList::ANNOTATIONS_TO_ATTRIBUTES,
	])
;
