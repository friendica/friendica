#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: AGPL-3.0-or-later

"""Build the old->new class map.

Usage: map.py <worktree>
Writes the map to $TIERNS_MAP (old FQCN -> new FQCN) and prints problems.
"""
import json, os, re, sys, tempfile
from collections import defaultdict

HERE = os.path.dirname(os.path.abspath(__file__))
wt = sys.argv[1]
if os.path.isdir(os.path.join(wt, 'src', 'Base', 'App')):
	sys.exit('src/ is already moved; run on a clean tree')

rules = []
for line in open(os.path.join(HERE, 'rules.txt')):
	line = line.split('#', 1)[0].strip()
	if not line:
		continue
	old, new = line.split()
	rules.append((old, old if new == '=' else new))
rules.sort(key=lambda r: -len(r[0].split('\\')))

def remap(rel):
	parts = rel.split('\\')
	for old, new in rules:
		op = old.split('\\')
		if parts[:len(op)] == op:
			return '\\'.join(new.split('\\') + parts[len(op):]), old
	return None, None

decl = re.compile(r'^\s*(?:final\s+|abstract\s+|readonly\s+)*(class|interface|trait|enum)\s+(\w+)', re.M)
ns_re = re.compile(r'^namespace\s+([\w\\]+);', re.M)

mapping, used, problems = {}, defaultdict(int), []
for root, _, files in os.walk(os.path.join(wt, 'src')):
	for f in files:
		if not f.endswith('.php'):
			continue
		path = os.path.join(root, f)
		src = open(path, encoding='utf-8').read()
		ns = ns_re.search(src)
		m = decl.search(src)
		if not ns or not m:
			problems.append(f'no class/namespace: {path}')
			continue
		fq = ns.group(1) + '\\' + m.group(2)
		rel = fq[len('Friendica\\'):]
		expect = os.path.relpath(path, os.path.join(wt, 'src'))[:-4].replace('/', '\\')
		if rel != expect:
			problems.append(f'PSR-4 mismatch: {fq} in {path}')
		new, rule = remap(rel)
		if new is None:
			problems.append(f'unmapped: {fq}')
			continue
		used[rule] += 1
		mapping[fq] = 'Friendica\\' + new

for old, _ in rules:
	if not used[old]:
		problems.append(f'rule unused: {old}')

seen = defaultdict(list)
for o, n in mapping.items():
	seen[n.lower()].append(o)
for n, olds in seen.items():
	if len(olds) > 1:
		problems.append(f'collision: {olds} -> {mapping[olds[0]]}')

# Each area name (src/<Tier>/<Area>/) occurs in one tier only.
folders = defaultdict(set)
for n in mapping.values():
	parts = n.split('\\')[1:-1]
	if len(parts) >= 2 and parts[0] in ('Base', 'Domain', 'Feature', 'Delivery'):
		folders[parts[1]].add(parts[0])
for name, paths in sorted(folders.items()):
	if len(paths) > 1:
		problems.append(f'folder twice: {name}: {sorted(paths)}')

json.dump({o: n for o, n in sorted(mapping.items()) if o != n}, open(os.environ.get('TIERNS_MAP', os.path.join(tempfile.gettempdir(), 'friendica-tier-ns-map.json')), 'w'), indent=1)
print(f'{len(mapping)} classes, {sum(o != n for o, n in mapping.items())} renamed')
for p in problems:
	print(p)
