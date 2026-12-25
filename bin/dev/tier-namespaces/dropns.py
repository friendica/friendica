#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: AGPL-3.0-or-later

"""Drop `use Friendica\\X;` namespace imports whose alias is no longer used as `X\\...`."""
import re, sys
for p in sys.argv[1:]:
	s = open(p, encoding='utf-8').read()
	out = s
	for m in re.finditer(r'^use (Friendica(?:\\\w+)+)(?: as (\w+))?;\n', s, re.M):
		alias = m.group(2) or m.group(1).rsplit('\\', 1)[1]
		rest = s[:m.start()] + s[m.end():]
		# Still used as a namespace prefix or as a class name?
		if re.search(r'(?<![\w\\$])' + alias + r'(\\|::|\b(?!\\))', rest.split('\nuse ', 1)[0] + rest[rest.rfind('\nuse '):] if False else rest):
			used = re.search(r'(?<![\w\\$>])' + alias + r'\\\w', rest) or re.search(r'(?<![\w\\$>])' + alias + r'\b(?!\\)', rest)
			if used:
				continue
		out = out.replace(m.group(0), '', 1)
	if out != s:
		open(p, 'w', encoding='utf-8').write(out)
		print(p)
