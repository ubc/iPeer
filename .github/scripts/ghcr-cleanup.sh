#!/usr/bin/env bash
# Deletes old images of this repository's container package on ghcr.io.
#
# An image is an index (a package version) plus the untagged versions it lists
# (the platform image and its attestation); they are deleted together.
#
# - An image built from a commit on the main branch is deleted after MAIN_DAYS,
#   except the images of its newest KEEP_RECENT_MAIN commits (deployed ones).
# - Any other tagged image (pull requests, branches) after BRANCH_DAYS.
# - An untagged image (an index whose tags moved to a rebuild) after
#   UNTAGGED_DAYS, if no tagged image was built within PART_WINDOW of it.
#   Untagged versions that are not an index are left alone.
# - Never deleted: images tagged master, latest or a version number, and
#   tagged images without a sha-<commit> tag.
# - At most MAX_IMAGES images per run, oldest first: tagged images, then
#   untagged ones.
#
# On purpose, the rules are conservative: an image is deleted only when its
# tags follow the build's current convention (sha-<commit>, from main.yml).
# If the build ever tags images differently, this job keeps them (and counts
# them as unrecognized) rather than guessing and deleting deployed images.
#
# Needs: gh (logged in, or GH_TOKEN), jq, curl, and a git checkout with the
# full history of origin/$MAIN_BRANCH. Deletes only with DRY_RUN=false.
set -euo pipefail

: "${OWNER:?set OWNER, such as ubc}"
: "${PACKAGE:?set PACKAGE, such as ipeer}"
DRY_RUN=${DRY_RUN:-true}
MAIN_BRANCH=${MAIN_BRANCH:-master}
MAIN_DAYS=${MAIN_DAYS:-365}
BRANCH_DAYS=${BRANCH_DAYS:-90}
UNTAGGED_DAYS=${UNTAGGED_DAYS:-90}
KEEP_RECENT_MAIN=${KEEP_RECENT_MAIN:-20}
MAX_IMAGES=${MAX_IMAGES:-20}
# A build pushes an image's parts within seconds of the image.
PART_WINDOW=600
API="/orgs/$OWNER/packages/container/$PACKAGE/versions"

echo "Package: ghcr.io/$OWNER/$PACKAGE"
echo "Rules: $MAIN_BRANCH images after $MAIN_DAYS days (the newest $KEEP_RECENT_MAIN $MAIN_BRANCH commits always kept), other images after $BRANCH_DAYS days, untagged images after $UNTAGGED_DAYS days, at most $MAX_IMAGES images per run"
echo "Dry run: $([ "$DRY_RUN" = "false" ] && echo no || echo yes)"

# Without the history of the main branch every image would look like a branch image.
if ! git rev-parse --verify --quiet "origin/$MAIN_BRANCH^{commit}" >/dev/null \
    || [ "$(git rev-parse --is-shallow-repository)" != "false" ]; then
    echo "::error::Needs the full history of origin/$MAIN_BRANCH (checkout with fetch-depth: 0)." >&2
    exit 1
fi
recent=$(git rev-list --max-count="$KEEP_RECENT_MAIN" "origin/$MAIN_BRANCH")

# The commit in an image's sha-<hex> tag, as tagged; empty when it has none.
sha_tag_of() {
    local tag
    for tag in ${1//,/ }; do
        if [[ $tag =~ ^sha-([0-9a-f]{7,40})$ ]]; then
            echo "${BASH_REMATCH[1]}"
            return
        fi
    done
}

registry_token=""
manifest() {
    if [ -z "$registry_token" ]; then
        registry_token=$(curl -fsS -u "x:${GH_TOKEN:-$(gh auth token)}" \
            "https://ghcr.io/token?scope=repository:$OWNER/$PACKAGE:pull" | jq -r '.token')
    fi
    curl -fsS -H "Authorization: Bearer $registry_token" \
        -H 'Accept: application/vnd.oci.image.index.v1+json, application/vnd.docker.distribution.manifest.list.v2+json, application/vnd.oci.image.manifest.v1+json, application/vnd.docker.distribution.manifest.v2+json' \
        "https://ghcr.io/v2/$OWNER/$PACKAGE/manifests/$1"
}

now=$(date -u +%s)
# id, created (epoch), digest, tags; oldest first
versions=$(gh api --paginate "$API?per_page=100" \
    --jq '.[] | [.id, (.created_at | sub("\\.[0-9]+Z$"; "Z") | fromdateiso8601), .name, (.metadata.container.tags | join(","))] | @tsv' \
    | sort -t $'\t' -k 2,2n)
found=$(printf '%s\n' "$versions" | grep -c . || true)
tagged=$(printf '%s\n' "$versions" | awk -F '\t' 'NF >= 4 && $4 != ""' | grep -c . || true)
echo "Found: $found versions, $tagged of them tagged images"

images=0 parts=0 failed=0 missing_parts=0

# Deletes (or lists) an index and the parts it lists.
# Args: index id, description.
delete_image() {
    local id=$1 description=$2 digest digests d child
    digest=$(printf '%s\n' "$versions" | awk -F '\t' -v i="$id" '$1 == i { print $3 }')
    if ! digests=$(manifest "$digest" | jq -r '.manifests[]?.digest'); then
        echo "::warning::Skipped version $id ($description): could not read its manifest"
        failed=$((failed + 1))
        return
    fi
    local child_ids=()
    for d in $digests; do
        child=$(printf '%s\n' "$versions" | awk -F '\t' -v d="$d" '$3 == d { print $1 }')
        if [ -n "$child" ]; then
            child_ids+=("$child")
        else
            missing_parts=$((missing_parts + 1))
        fi
    done

    echo "Delete image $id: $description, ${#child_ids[@]} untagged parts"
    if [ "$DRY_RUN" = "false" ]; then
        if ! gh api -X DELETE "$API/$id" --silent; then
            echo "::warning::Could not delete version $id; its parts are kept too"
            failed=$((failed + 1))
            return
        fi
        for child in ${child_ids[@]+"${child_ids[@]}"}; do
            gh api -X DELETE "$API/$child" --silent \
                || { echo "::warning::Could not delete part $child of version $id"; failed=$((failed + 1)); }
        done
    fi
    images=$((images + 1))
    parts=$((parts + ${#child_ids[@]}))
}

# 1. Tagged images
analyzed=0 not_analyzed=0 too_new=0 recent_main=0 protected=0 unrecognized=0
while IFS=$'\t' read -r id created digest tags; do
    [ -n "$id" ] && [ -n "$tags" ] || continue
    if [ "$images" -ge "$MAX_IMAGES" ]; then
        not_analyzed=$((not_analyzed + 1))
        continue
    fi
    analyzed=$((analyzed + 1))

    if printf ',%s,' "$tags" | grep -qE ",($MAIN_BRANCH|latest|v?[0-9]+(\.[0-9]+){0,2}),"; then
        protected=$((protected + 1))
        continue
    fi

    # Only images with a sha-<commit> tag are deleted; see the top of the file.
    sha=$(sha_tag_of "$tags")
    if [ -z "$sha" ]; then
        unrecognized=$((unrecognized + 1))
        continue
    fi
    # A commit that is not in the history is not on the main branch, whose
    # full history is checked out.
    commit=$(git rev-parse --verify --quiet "$sha^{commit}" 2>/dev/null || true)
    if [ -n "$commit" ] && git merge-base --is-ancestor "$commit" "origin/$MAIN_BRANCH"; then
        if grep -qx "$commit" <<< "$recent"; then
            recent_main=$((recent_main + 1))
            continue
        fi
        kind=$MAIN_BRANCH limit=$MAIN_DAYS
    else
        kind=branch limit=$BRANCH_DAYS
    fi
    age=$(( (now - created) / 86400 ))
    if [ "$age" -lt "$limit" ]; then
        too_new=$((too_new + 1))
        continue
    fi
    delete_image "$id" "$kind image, $age days old, tags $tags"
done <<< "$versions"

# 2. Untagged images: an old untagged version with no tagged version built
# within PART_WINDOW is left over from a rebuild. If it is an index, delete it
# with its parts. (Leftovers right next to a tagged build are not found.)
candidates=$(printf '%s\n' "$versions" | awk -F '\t' -v w="$PART_WINDOW" -v now="$now" -v days="$UNTAGGED_DAYS" '
    $1 != "" { id[NR] = $1; t[NR] = $2; tag[NR] = $4; n = NR }
    END {
        for (i = 1; i <= n; i++) {
            if (tag[i] != "" || (now - t[i]) / 86400 < days) continue
            alone = 1
            for (j = 1; j <= n; j++)
                if (tag[j] != "" && t[j] - t[i] <= w && t[i] - t[j] <= w) { alone = 0; break }
            if (alone) print id[i] "\t" t[i]
        }
    }')
untagged_images=0 lone_parts=0 untagged_not_analyzed=0
while IFS=$'\t' read -r id created; do
    [ -n "$id" ] || continue
    if [ "$images" -ge "$MAX_IMAGES" ]; then
        untagged_not_analyzed=$((untagged_not_analyzed + 1))
        continue
    fi
    digest=$(printf '%s\n' "$versions" | awk -F '\t' -v i="$id" '$1 == i { print $3 }')
    if ! kind=$(manifest "$digest" | jq -r 'if .manifests then "index" else "part" end'); then
        echo "::warning::Skipped untagged version $id: could not read its manifest"
        failed=$((failed + 1))
        continue
    fi
    if [ "$kind" != "index" ]; then
        # a part of an untagged index, deleted with it, or a lone leftover
        lone_parts=$((lone_parts + 1))
        continue
    fi
    untagged_images=$((untagged_images + 1))
    delete_image "$id" "untagged image, $(( (now - created) / 86400 )) days old"
done <<< "$candidates"

verb=$([ "$DRY_RUN" = "false" ] && echo "Deleted" || echo "Would delete")
echo "---"
echo "Found: $found versions, $tagged tagged images."
echo "Tagged images analyzed: $analyzed. Not analyzed (cap of $MAX_IMAGES reached, next run): $not_analyzed."
echo "Untagged images (older than $UNTAGGED_DAYS days, no tagged build nearby): $untagged_images. Not analyzed (cap reached): $untagged_not_analyzed. Untagged versions skipped because they are not an index (parts, deleted with their index if it goes): $lone_parts."
echo "$verb: $images images with $parts untagged parts."
echo "Kept: $protected protected tags, $recent_main of the newest $KEEP_RECENT_MAIN $MAIN_BRANCH commits, $too_new too new, $unrecognized with no sha-<commit> tag (unrecognized)."
[ "$unrecognized" -eq 0 ] || echo "::notice::$unrecognized tagged images have no sha-<commit> tag and were kept; check whether the build's tags changed."
[ "$missing_parts" -eq 0 ] || echo "Parts listed by a deleted image but not in the package: $missing_parts."
if [ "$failed" -gt 0 ]; then
    echo "::error::$failed deletions failed or were skipped; see the warnings above."
    exit 1
fi
