#!/bin/bash
# Checks that the Playwright image in docker-compose.yml has the same
# version as @playwright/test (package.json) and the installed Playwright
# packages (package-lock.json). The image has the browsers for exactly one
# Playwright version; with any other, the tests fail at browser launch.
# Upgrade them together, e.g. by adding the image change to a Dependabot PR.
set -euo pipefail

cd "$(dirname "$0")/../.." # repo root

image=$(sed -n 's#^ *image: *mcr\.microsoft\.com/playwright:v\([0-9][0-9.]*\)-.*#\1#p' docker-compose.yml)
package=$(sed -n 's#^ *"@playwright/test": *"\([^"]*\)".*#\1#p' e2e/package.json)
# the line after each package's entry in the lockfile is its version
locked=$(awk '/"node_modules\/(@playwright\/test|playwright|playwright-core)": \{/ { getline; print }' e2e/package-lock.json \
    | sed -n 's#^ *"version": *"\([^"]*\)".*#\1#p' | sort -u)

status=0
if [ -z "$image" ] || [ -z "$package" ] || [ -z "$locked" ]; then
    echo "Could not read the Playwright versions (image: '$image', package.json: '$package', lockfile: '$locked')"
    exit 1
fi
if [ "$package" != "$image" ]; then
    echo "@playwright/test $package in e2e/package.json does not match the Playwright image v$image in docker-compose.yml"
    status=1
fi
if [ "$locked" != "$image" ]; then
    echo "Playwright packages in e2e/package-lock.json ($(echo $locked)) do not match the Playwright image v$image"
    status=1
fi
[ $status -eq 0 ] && echo "Playwright $image: image, package.json and lockfile match"
exit $status
