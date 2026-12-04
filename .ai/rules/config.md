---
paths:
  - config/filament-feature-showcase.php
---

# Config

## Release process: when the owner asks for a tag
1. Draft the changelog entry from the commits since the previous tag: admin-facing language, upgrade steps noted (new migration, new .env value). A fixes-only release still gets a "Fixes" entry.
2. Get the owner's approval of the entry.
3. Commit `current` (no leading "v") together with the entry. Literal values only: scripts/release-notes.php reads this file with plain PHP.
4. Then tag vX.Y.Z (push only with the owner's say). The release workflow fails if the tag differs from `current` or has no entry, and writes the GitHub Release from it.
