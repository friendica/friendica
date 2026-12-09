#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: AGPL-3.0-or-later

"""Write deptrac.yaml for the tier namespace layout: one layer per tier, one per feature area."""
import os, sys
wt = sys.argv[1]
areas = sorted(d for d in os.listdir(os.path.join(wt, 'src', 'Feature')) if os.path.isdir(os.path.join(wt, 'src', 'Feature', d)))
L = []
w = L.append
w("""# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: CC0-1.0

# Dependency direction check for src/.
#
# Code dependencies point the same way as our foreign keys, never back.
# The tiers are described in doc/en/developer/php-architecture.md.
#
#   Delivery  ->  Feature  ->  Domain  ->  Base
#
# The top-level folder of src/ is the tier, the folder below Feature/ is the feature area.
# Feature areas never use each other, neither by import nor by event.
# Today's violations are frozen in deptrac-baseline.yaml, so only new upward or sideways uses fail.

imports:
    - deptrac-baseline.yaml

deptrac:
    paths:
        - ./src

    layers:
        # Composition root: wires every tier together, nothing may use it.
        - name: Bootstrap
          collectors:
              - type: classLike
                value: ^Friendica\\\\(App|Console|Container|DI|DiceContainer)$

        - name: Base
          collectors:
              - type: directory
                value: src/Base/.*

        - name: Domain
          collectors:
              - type: directory
                value: src/Domain/.*
""")
for a in areas:
	w(f"""
        - name: Feature/{a}
          collectors:
              - type: directory
                value: src/Feature/{a}/.*
""")
w("""
        - name: Delivery
          collectors:
              - type: directory
                value: src/Delivery/.*

    ruleset:
        Bootstrap:
            - Delivery
""")
for a in areas:
	w(f"            - Feature/{a}\n")
w("""            - Domain
            - Base

        Base: ~

        Domain:
            - Base
""")
for i, a in enumerate(areas):
	w(f"\n        Feature/{a}: &feature\n            - Domain\n            - Base\n" if i == 0 else f"        Feature/{a}: *feature\n")
w("\n        Delivery:\n")
for a in areas:
	w(f"            - Feature/{a}\n")
w("            - Domain\n            - Base\n")
open(os.path.join(wt, 'deptrac.yaml'), 'w').write(''.join(L).replace('\\\\\\\\', '\\\\'))
print(len(areas), 'feature areas')
