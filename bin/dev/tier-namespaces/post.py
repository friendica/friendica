#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: AGPL-3.0-or-later

"""Corrections after move.py that the name rewrite can't derive."""
import os, re, subprocess, sys

HERE = os.path.dirname(os.path.abspath(__file__))


def edit(path, old, new, count=0):
	if not os.path.exists(path):
		return
	text = open(path, encoding='utf-8').read()
	open(path, 'w', encoding='utf-8').write(text.replace(old, new) if count == 0 else text.replace(old, new, count))


def git(*args):
	subprocess.run(['git', *args], check=False, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


# Relative paths of files that now sit one folder deeper.
for path in ('src/Base/L10n/L10n.php', 'src/Domain/Server/GServer.php'):
	edit(path, "__DIR__ . \"/../../", "__DIR__ . \"/../../../")
	edit(path, "__DIR__ . '/../../", "__DIR__ . '/../../../")
edit('src/Base/Network/HTTPClient/Factory/HttpClient.php', "'/../../../../static", "'/../../../../../static")

# READMEs of dissolved folders.
for old, new in (('src/Module/README.md', 'src/Delivery/Module/README.md'), ('src/Worker/README.md', 'src/Delivery/Worker/README.md'), ('src/Security/OAuth1/README.md', 'src/Feature/Auth/OAuth1/README.md')):
	if os.path.exists(old):
		git('mv', old, new)
for old in ('src/Core/README.md', 'src/Model/README.md', 'src/Object/README.md', 'src/Factory/README.md'):
	git('rm', '-q', old)
edit('src/Delivery/Module/README.md', '## Friendica\\Module', '## Friendica\\Delivery\\Module')
edit('src/Delivery/Worker/README.md', '## Friendica\\Worker', '## Friendica\\Delivery\\Worker')
for root, dirs, files in os.walk('src', topdown=False):
	if not os.listdir(root):
		os.rmdir(root)

# Namespace imports (use Friendica\Model;) whose relative names were all rewritten.
candidates = []
for top in ('src', 'tests', 'static', 'mod', 'bin', 'view/theme'):
	for root, dirs, files in os.walk(top):
		for f in files:
			p = os.path.join(root, f)
			if f.endswith('.php') and re.search(r'^use Friendica\\[A-Za-z]+( as \w+)?;', open(p, encoding='utf-8', errors='replace').read(), re.M):
				candidates.append(p)
subprocess.run([sys.executable, os.path.join(HERE, 'dropns.py'), *candidates], check=True, stdout=subprocess.DEVNULL)
edit('src/Delivery/Module/Privacy/PermissionTooltip.php', 'use Friendica\\Model;\n', '')

# The legacy hook name contains the module class.
edit('tests/Unit/Core/Hooks/HookEventBridgeTest.php', "'Friendica\\LegacyModule_mod_content'", "'Friendica\\Delivery\\Module\\LegacyModule_mod_content'")

# php-mock function mocks name the namespace of the calling code as a string.
edit('tests/src/Core/InstallerTest.php', "getFunctionMock('Friendica\\Core', ", "getFunctionMock('Friendica\\Delivery\\Maintenance', ")
edit('tests/src/Mod/ItemTest.php', "getFunctionMock('Friendica\\Core', 'header')", "getFunctionMock('Friendica\\Base\\System', 'header')")

# The frozen Object/Factory/Collection buckets are gone, the layout test replaces the freeze.
git('rm', '-qf', 'tests/Unit/Architecture/FrozenNamespaceTest.php')
os.makedirs('tests/Unit/Architecture', exist_ok=True)
open('tests/Unit/Architecture/SourceLayoutTest.php', 'w').write("""<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\\Test\\Unit\\Architecture;

use PHPUnit\\Framework\\TestCase;

/**
 * The top-level folder of a class is its tier, the second level is its area.
 *
 * @see https://github.com/friendica/friendica/issues/15981
 */
class SourceLayoutTest extends TestCase
{
	private const TIERS = ['Base', 'Delivery', 'Domain', 'Feature'];

	/** The composition root, the only classes outside a tier. */
	private const BOOTSTRAP = ['App.php', 'Console.php', 'Container.php', 'DI.php', 'DiceContainer.php'];

	public function testSrcHoldsOnlyTiersAndBootstrap(): void
	{
		$entries = array_values(array_diff(scandir(__DIR__ . '/../../../src'), ['.', '..']));
		sort($entries);
		$expected = array_merge(self::TIERS, self::BOOTSTRAP);
		sort($expected);

		self::assertSame($expected, $entries);
	}

	public function testAreaNamesAreUniqueAcrossTiers(): void
	{
		$seen = [];
		foreach (self::TIERS as $tier) {
			foreach (glob(__DIR__ . '/../../../src/' . $tier . '/*', GLOB_ONLYDIR) as $area) {
				$seen[basename($area)][] = $tier;
			}
		}

		self::assertSame([], array_filter($seen, fn (array $tiers): bool => count($tiers) > 1));
	}
}
""")

# The moved classes stay usable under their old names (static/legacy-class-aliases.php).
OLD = r'(App\\|AppHelper|AppLegacy|Base(Collection|DataTransferObject|Entity|Factory|Module|Repository)|Capabilities|Collection|Console|Contact|Content|Core|Database|Event|Factory|Federation|LegacyModule|Listen|Model|Moderation|Module|Navigation|Network|Object|Post|Privacy|Profile|Protocol|Render|Security|System|User|Util|Worker)'
block = ('        <!-- Moved to the tier namespaces Base, Domain, Feature and Delivery (#15981), the old names are aliased by static/legacy-class-aliases.php. -->\n'
	'        <ignored-regex>#^\\[BC\\] REMOVED\\: (Class|Interface|Trait|Enum) Friendica\\\\' + OLD + '.* has been deleted$#</ignored-regex>\n'
	'        <ignored-regex>#^\\[BC\\] CHANGED\\: .*Friendica\\\\(App|DI)\\b.* changed from Friendica\\\\' + OLD + '.*$#</ignored-regex>\n\n')
edit('.roave-backward-compatibility-check.xml', '    </baseline>\n', block + '    </baseline>\n', 1)
