#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: CC0-1.0
"""Fill translations that Transifex no longer has, but the repository had.

Usage, at the root of a friendica or friendica-addons checkout: restore_translations.py <old-rev> [<old-rev> ...]
An entry is restored if it is untranslated in the working copy, translated in one
of the revisions and its source string still exists in the lang/C/messages.po next to it.
The first revision that has a translation wins.
"""
import ast
import os
import re
import subprocess
import sys


def parse(block):
    """Return (key, translated) of one PO block, key is None for the header and comments."""
    fields, name = {}, None
    for line in block.split('\n'):
        if not line or line.startswith('#'):
            continue
        if line.startswith('"'):
            fields[name] += ast.literal_eval(line)
        else:
            name, value = line.split(' ', 1)
            fields[name] = ast.literal_eval(value)
    if not fields.get('msgid'):
        return None, False
    key = (fields.get('msgctxt', ''), fields['msgid'])
    return key, any(v for k, v in fields.items() if k.startswith('msgstr'))


def blocks(text):
    return re.split(r'\n\n', text)


def msgstr_part(block):
    return block[re.search(r'^msgstr', block, re.M).start():].rstrip('\n')


def show(rev, path):
    result = subprocess.run(['git', 'show', f'{rev}:{path}'], capture_output=True, text=True)
    return result.stdout if result.returncode == 0 else ''


tracked = subprocess.run(['git', 'ls-files', '*lang/*/messages.po'], capture_output=True, text=True, check=True)
sources = {}

for path in tracked.stdout.splitlines():
    source_path = os.path.join(os.path.dirname(os.path.dirname(path)), 'C', 'messages.po')
    if path == source_path or not os.path.exists(source_path):
        continue
    if source_path not in sources:
        with open(source_path, encoding='utf-8') as handle:
            sources[source_path] = {parse(b)[0] for b in blocks(handle.read())}
    source = sources[source_path]
    old = {}
    for rev in sys.argv[1:]:
        for block in blocks(show(rev, path)):
            key, translated = parse(block)
            if translated:
                old.setdefault(key, msgstr_part(block))
    with open(path, encoding='utf-8') as handle:
        new = blocks(handle.read())
    restored = 0
    for index, block in enumerate(new):
        key, translated = parse(block)
        if key and not translated and key in source and key in old:
            end = '\n' if block.endswith('\n') else ''
            new[index] = block[:re.search(r'^msgstr', block, re.M).start()] + old[key] + end
            restored += 1
    if restored:
        with open(path, 'w', encoding='utf-8') as handle:
            handle.write('\n\n'.join(new))
        print(f'{path}: {restored} wiederhergestellt')
