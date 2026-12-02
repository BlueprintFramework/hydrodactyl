#!/bin/bash
#
# Pull the latest UI translations from Tolgee into resources/lang/<locale>/ui.json.
#
# Configuration (environment variables, falling back to the same keys in .env):
#   TOLGEE_API_KEY         required. A project API key (tgpak_...) or a personal token (tgpat_...).
#   TOLGEE_API_URL         optional. Defaults to https://app.tolgee.io (set it for self-hosted Tolgee).
#   TOLGEE_PROJECT_ID      optional with a project key, required with a personal token.
#   TOLGEE_MESSAGE_FORMAT  optional. Placeholder format to export, e.g. I18NEXT for {{name}} style.
#
# Usage: ./bin/pullTranslations.sh [locale ...]   (no arguments pulls every language)

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LANG_DIR="$ROOT/resources/lang"

env_value() {
    local name="$1"
    if [[ -n "${!name:-}" ]]; then
        printf '%s' "${!name}"
    elif [[ -f "$ROOT/.env" ]]; then
        grep -E "^${name}=" "$ROOT/.env" | tail -n1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/; s/^'"'"'(.*)'"'"'$/\1/' || true
    fi
}

for tool in curl unzip jq; do
    command -v "$tool" > /dev/null || { echo "error: '$tool' is required" >&2; exit 1; }
done

API_KEY="$(env_value TOLGEE_API_KEY)"
API_URL="$(env_value TOLGEE_API_URL)"
API_URL="${API_URL:-https://app.tolgee.io}"
API_URL="${API_URL%/}"
PROJECT_ID="$(env_value TOLGEE_PROJECT_ID)"
MESSAGE_FORMAT="$(env_value TOLGEE_MESSAGE_FORMAT)"

if [[ -z "$API_KEY" ]]; then
    echo "error: TOLGEE_API_KEY is not set (export it or add it to .env)" >&2
    exit 1
fi

if [[ -n "$PROJECT_ID" ]]; then
    ENDPOINT="$API_URL/v2/projects/$PROJECT_ID/export"
elif [[ "$API_KEY" == tgpak_* ]]; then
    ENDPOINT="$API_URL/v2/projects/export"
else
    echo "error: TOLGEE_PROJECT_ID is required when not using a project API key (tgpak_...)" >&2
    exit 1
fi

BODY="$(jq -n \
    --arg messageFormat "$MESSAGE_FORMAT" \
    --args '{
        format: "JSON",
        structureDelimiter: ".",
        zip: true,
        filterState: ["TRANSLATED", "REVIEWED"]
    }
    + (if $messageFormat != "" then { messageFormat: $messageFormat } else {} end)
    + (if ($ARGS.positional | length) > 0 then { languages: $ARGS.positional } else {} end)' \
    -- "$@")"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

echo "Exporting translations from $API_URL..."
HTTP_STATUS="$(curl -sS -o "$WORK/export.zip" -w '%{http_code}' \
    -X POST "$ENDPOINT" \
    -H "X-API-Key: $API_KEY" \
    -H 'Content-Type: application/json' \
    --data "$BODY")"

if [[ "$HTTP_STATUS" != 2* ]]; then
    echo "error: Tolgee export failed with HTTP $HTTP_STATUS" >&2
    head -c 1000 "$WORK/export.zip" >&2 || true
    echo >&2
    exit 1
fi

unzip -q "$WORK/export.zip" -d "$WORK/out"

# Map a Tolgee language tag (e.g. "de-DE", "pt_BR") onto a resources/lang
# folder: exact match, then case-insensitive. The folder name is the locale
# code the panel uses, so it must follow the Tolgee tag. There is deliberately
# no match on the language part alone: that routed "en-US" into a stray "en"
# folder and would merge "pt-PT" into "pt-BR". An unknown tag gets a new folder.
resolve_folder() {
    local tag="${1//_/-}" dir name
    [[ -d "$LANG_DIR/$tag" ]] && { echo "$tag"; return; }
    for dir in "$LANG_DIR"/*/; do
        name="$(basename "$dir")"
        [[ "${name,,}" == "${tag,,}" ]] && { echo "$name"; return; }
    done
    echo "$tag"
}

UPDATED=()
while IFS= read -r -d '' file; do
    tag="$(basename "$file" .json)"
    folder="$(resolve_folder "$tag")"
    target="$LANG_DIR/$folder/ui.json"

    if ! jq empty "$file" 2> /dev/null; then
        echo "warning: skipping $tag, export is not valid JSON" >&2
        continue
    fi

    if [[ ! -d "$LANG_DIR/$folder" ]]; then
        echo "note: new language '$folder', creating $LANG_DIR/$folder"
        mkdir -p "$LANG_DIR/$folder"
    fi

    jq --indent 4 --sort-keys . "$file" > "$WORK/formatted.json"
    if [[ -f "$target" ]] && cmp -s <(jq -S . "$target") <(jq -S . "$WORK/formatted.json"); then
        echo "  $folder: unchanged"
        continue
    fi

    # Keep the existing key order where possible so diffs stay readable:
    # merge the export over the current file, then drop keys Tolgee no longer has.
    if [[ -f "$target" ]]; then
        jq --indent 4 --slurpfile new "$file" '
            def prune($n): if type == "object" and ($n | type) == "object"
                then with_entries(.key as $k | select($n | has($k)) | .value |= prune($n[$k]))
                else . end;
            (. * $new[0]) | prune($new[0])' "$target" > "$WORK/merged.json"
        mv "$WORK/merged.json" "$target"
    else
        mv "$WORK/formatted.json" "$target"
    fi

    echo "  $folder: updated"
    UPDATED+=("$target")
done < <(find "$WORK/out" -type f -name '*.json' -print0 | sort -z)

if [[ ${#UPDATED[@]} -gt 0 ]] && command -v pnpm > /dev/null; then
    (cd "$ROOT" && pnpm exec biome format --write "${UPDATED[@]}" > /dev/null)
fi

echo "Done: ${#UPDATED[@]} file(s) updated."
