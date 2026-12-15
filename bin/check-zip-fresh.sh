#!/usr/bin/env bash
#
# Verify a built plugin zip matches committed HEAD. Fails if any tracked PHP,
# JS or CSS file in the zip differs from HEAD.
#
# Usage:
#   bin/check-zip-fresh.sh [zip]              run inside a repo
#   bin/check-zip-fresh.sh <repo-dir> [zip]   run against any repo

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [[ -d "${1:-}" && -d "${1:-}/.git" ]]; then
	REPO="$(cd "$1" && pwd)"
	shift
else
	REPO="$(cd "${SCRIPT_DIR}/.." && pwd)"
fi

SLUG="$(basename "${REPO}")"
ZIP="${1:-${HOME}/Downloads/${SLUG}.zip}"

if [[ ! -f "${ZIP}" ]]; then
	echo "FAIL ${SLUG}: zip not found at ${ZIP}" >&2
	exit 1
fi

TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"' EXIT

unzip -q "${ZIP}" -d "${TMP}"

TOP="$(find "${TMP}" -mindepth 1 -maxdepth 1 -type d | head -n 1)"
if [[ -z "${TOP}" ]]; then
	echo "FAIL ${SLUG}: zip has no top-level folder" >&2
	exit 1
fi

CHECKED=0
GENERATED=0
FAILED=0

while IFS= read -r -d '' FILE; do
	REL="${FILE#${TOP}/}"
	CHECKED=$((CHECKED + 1))
	if git -C "${REPO}" cat-file -e "HEAD:${REL}" 2>/dev/null; then
		git -C "${REPO}" show "HEAD:${REL}" > "${TMP}/expected"
		if ! cmp -s "${FILE}" "${TMP}/expected"; then
			echo "DIFF ${SLUG}: ${REL} differs from HEAD" >&2
			FAILED=$((FAILED + 1))
		fi
	else
		# Generated dependency files are not tracked; build-zip.sh rebuilds them
		# without dev packages, so they cannot be compared with HEAD.
		GENERATED=$((GENERATED + 1))
	fi
done < <(find "${TOP}" -type f \( -name '*.php' -o -name '*.js' -o -name '*.css' \) -print0 | sort -z)

if [[ "${FAILED}" -gt 0 ]]; then
	echo "FAIL ${SLUG}: ${FAILED} tracked files differ from HEAD (${GENERATED} generated files skipped)"
	exit 1
fi

echo "PASS ${SLUG}: ${CHECKED} PHP/JS/CSS files checked, $((${CHECKED} - ${GENERATED})) tracked files match HEAD (${GENERATED} generated files skipped) [$(basename "${ZIP}")]"
