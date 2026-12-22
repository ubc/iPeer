#!/usr/bin/env bash
# Deletes old versions of this repository's container image on ghcr.io.
#
# - An image built from a commit on the main branch is deleted after MAIN_DAYS.
# - Any other tagged image (pull requests, branches) after BRANCH_DAYS.
# - Never deleted: versions tagged master, latest or a version number, and
#   untagged versions (they can be parts of a tagged image).
# - At most MAX_DELETIONS per run, oldest first.
#
# Needs: gh (logged in, or GH_TOKEN), jq, and a git checkout with the history
# of origin/$MAIN_BRANCH. DRY_RUN=true (the default) only lists what it would do.
set -euo pipefail

: "${OWNER:?set OWNER, such as ubc}"
: "${PACKAGE:?set PACKAGE, such as ipeer}"
DRY_RUN=${DRY_RUN:-true}
MAIN_BRANCH=${MAIN_BRANCH:-master}
MAIN_DAYS=${MAIN_DAYS:-365}
BRANCH_DAYS=${BRANCH_DAYS:-90}
MAX_DELETIONS=${MAX_DELETIONS:-20}

echo "Package: ghcr.io/$OWNER/$PACKAGE"
echo "Rules: $MAIN_BRANCH images after $MAIN_DAYS days, other images after $BRANCH_DAYS days, at most $MAX_DELETIONS deletions"
echo "Dry run: $DRY_RUN"

now=$(date -u +%s)
# id, age in days, tags; oldest first
versions=$(gh api --paginate "/orgs/$OWNER/packages/container/$PACKAGE/versions?per_page=100" \
    --jq '.[] | [.id, .created_at, (.metadata.container.tags | join(","))] | @tsv' \
    | sort -t $'\t' -k 2,2)
total=$(printf '%s\n' "$versions" | grep -c . || true)
echo "Versions found: $total"

deleted=0
kept=0
untagged=0
protected=0
while IFS=$'\t' read -r id created tags; do
    [ -n "$id" ] || continue
    if [ -z "$tags" ]; then
        untagged=$((untagged + 1))
        continue
    fi
    if printf ',%s,' "$tags" | grep -qE ',(master|latest|v?[0-9]+(\.[0-9]+){0,2}),'; then
        protected=$((protected + 1))
        continue
    fi

    sha=$(printf ',%s,' "$tags" | grep -oE ',sha-[0-9a-f]{40},' | head -n 1 | tr -d ',' || true)
    sha=${sha#sha-}
    if [ -n "$sha" ] && git merge-base --is-ancestor "$sha" "origin/$MAIN_BRANCH" 2>/dev/null; then
        kind=$MAIN_BRANCH
        limit=$MAIN_DAYS
    else
        kind=branch
        limit=$BRANCH_DAYS
    fi

    created_s=$(jq -rn --arg t "$created" '$t | sub("\\.[0-9]+Z$"; "Z") | fromdateiso8601')
    age=$(( (now - created_s) / 86400 ))
    if [ "$age" -lt "$limit" ]; then
        kept=$((kept + 1))
        continue
    fi

    if [ "$deleted" -ge "$MAX_DELETIONS" ]; then
        echo "Reached $MAX_DELETIONS deletions; the rest waits for the next run."
        break
    fi
    echo "Delete version $id: $kind image, $age days old, tags $tags"
    if [ "$DRY_RUN" != "true" ]; then
        gh api -X DELETE "/orgs/$OWNER/packages/container/$PACKAGE/versions/$id" --silent
    fi
    deleted=$((deleted + 1))
done <<< "$versions"

verb=$([ "$DRY_RUN" = "true" ] && echo "Would delete" || echo "Deleted")
echo "$verb: $deleted. Kept (too new): $kept. Kept (protected tags): $protected. Untagged, left alone: $untagged."
