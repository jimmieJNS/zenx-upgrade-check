# zenX Upgrade Readiness Check

Before upgrading Zen Cart, see what you have changed. Read only.

## Install
1. Copy the `ZenxUpgradeCheck` folder into `zc_plugins/`.
2. Admin > Modules > Plugin Manager > Install.
3. Admin > Tools > zenX Upgrade Readiness Check.

## What it reports
- Zen Cart files you edited, and whether the new release changes them too
- Template copies whose original changed in the new release
- Installed plugins and whether they list the new version
- Files you added, and Zen Cart files that are missing

It has file lists for Zen Cart 1.5.7d to 2.2.3, made from the Zen Cart GitHub release tags.
It does not test your code or database. Edits inside plugin folders are not checked.
