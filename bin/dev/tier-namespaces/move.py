#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: AGPL-3.0-or-later

"""Move files to the tier namespaces after rewrite.php.

Usage: move.py <worktree>
1. git mv every class file, fix its namespace line and a changed short name.
2. Rewrite leftover old names in strings, comments and config files.
"""
import json, os, re, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
wt = os.path.abspath(sys.argv[1])
os.chdir(wt)
sys.argv = [sys.argv[0], wt]
mapping = json.load(open(os.environ.get('TIERNS_MAP', os.path.join(tempfile.gettempdir(), 'friendica-tier-ns-map.json'))))

# Rules for namespaces (same as map.py).
rules = []
for line in open(os.path.join(HERE, 'rules.txt')):
	line = line.split('#', 1)[0].strip()
	if line:
		old, new = line.split()
		rules.append((old, old if new == '=' else new))
rules.sort(key=lambda r: -len(r[0].split('\\')))
NEW_ROOTS = {'Base', 'Domain', 'Feature', 'Delivery', 'Test'}
KEEP_EXACT = {'Console', 'Container', 'DiceContainer', 'App', 'DI'}

def remap(rel):
	parts = rel.split('\\')
	if parts[0] in NEW_ROOTS or rel in KEEP_EXACT:
		return None
	for old, new in rules:
		op = old.split('\\')
		if parts[:len(op)] == op:
			return '\\'.join(new.split('\\') + parts[len(op):])
	return None

def path_of(fq):
	return 'src/' + fq[len('Friendica\\'):].replace('\\', '/') + '.php'

# 1. Move class files.
moves = {}
# Root targets last: src/Console/ must be empty before Console.php lands there.
for old, new in sorted(mapping.items(), key=lambda kv: kv[1].count("\\") == 1):
	src, dst = path_of(old), path_of(new)
	moves[src] = dst
	if not os.path.exists(src):
		continue
	os.makedirs(os.path.dirname(dst), exist_ok=True)
	if os.path.isdir(dst[:-4]) and not os.listdir(dst[:-4]):
		os.rmdir(dst[:-4])
	subprocess.run(['git', 'mv', src, dst], check=True)
	code = open(dst, encoding='utf-8').read()
	old_ns, old_short = old.rsplit('\\', 1)
	new_ns, new_short = new.rsplit('\\', 1)
	code = re.sub(r'^namespace\s+' + re.escape(old_ns) + r';', lambda m: 'namespace ' + new_ns + ';', code, count=1, flags=re.M)
	if old_short != new_short:
		code = re.sub(r'^(\s*(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|trait|enum)\s+)' + old_short + r'\b',
			lambda m: m.group(1) + new_short, code, count=1, flags=re.M)
	open(dst, 'w', encoding='utf-8').write(code)

# Drop empty old folders.
for root, dirs, files in os.walk('src', topdown=False):
	if not os.listdir(root):
		os.rmdir(root)

# 2. Leftover names (strings, comments, configs) and file paths.
fq_re = re.compile(r'(?<!\w)(?<!\w\\)(?<!\w\\\\)Friendica((?:\\{1,2}[A-Za-z_]\w*)+)')
def fix_names(text):
	def repl(m):
		sep = '\\\\' if '\\\\' in m.group(1) else '\\'
		rel = m.group(1).replace('\\\\', '\\').lstrip('\\')
		new = remap(rel)
		if new is None:
			return m.group(0)
		return 'Friendica' + sep + new.replace('\\', sep)
	return fq_re.sub(repl, text)

path_re = re.compile('|'.join(re.escape(p) for p in sorted(moves, key=len, reverse=True)))
def fix_paths(text):
	return path_re.sub(lambda m: moves[m.group(0)], text)

changed = []
exts = ('.php', '.neon', '.yaml', '.yml', '.xml', '.json', '.dist', '.tpl', '.md')
roots = ['src', 'tests', 'static', 'mod', 'bin',  'config', 'view/theme', 'view/php', 'view/templates', 'doc', '.docker', '.devcontainer', 'mods', '.github', '.']
for top in roots:
	for root, dirs, files in os.walk(top):
		if top == '.':
			dirs[:] = []
		dirs[:] = [d for d in dirs if d not in ('vendor', 'node_modules', 'frameworks') and os.path.join(root, d) != 'bin/dev']
		for f in files:
			if not f.endswith(exts) or f in ('composer.lock', 'package-lock.json', 'package.json') or (f.endswith('.md') and (top in ('.', 'src') or f.startswith('upgrade-'))):
				continue
			p = os.path.join(root, f)
			try:
				text = open(p, encoding='utf-8').read()
			except UnicodeDecodeError:
				continue
			new = fix_paths(fix_names(text))
			if new != text:
				open(p, 'w', encoding='utf-8').write(new)
				changed.append(p)
print(f'moved {len(moves)} files, rewrote leftovers in {len(changed)} files')
for p in changed:
	print(' ', p)
