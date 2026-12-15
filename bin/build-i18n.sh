#!/usr/bin/env bash
#
# Rebuild languages/cokama-import-core.pot from the library's Strings::get()
# and Strings::format() calls. This file is for reference; consuming plugins
# merge these strings into their own text domain.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT}"
mkdir -p languages
POT="languages/cokama-import-core.pot"
TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"' EXIT

mkdir -p "${TMP}/extract"
cp -R src "${TMP}/extract/src"
python3 - "${TMP}/extract" <<'COREPY'
import pathlib, sys
base = pathlib.Path(sys.argv[1])
for path in base.rglob('*.php'):
    text = path.read_text()
    text = text.replace('Strings::get(', '__(').replace('Strings::format(', '__(')
    path.write_text(text)
COREPY

(cd "${TMP}/extract" && find src -name '*.php' | sort > files.txt && \
	xgettext --language=PHP --from-code=UTF-8 --keyword=__:1 --add-comments=translators \
		--omit-header --force-po -o "${TMP}/raw.pot" -f files.txt)

python3 - "${TMP}/raw.pot" "${POT}" <<'COREPY2'
import sys
from pathlib import Path
raw = Path(sys.argv[1]).read_text()
header = (
	'# Cokama Import Core translation template.\n'
	'msgid ""\n'
	'msgstr ""\n'
	'"Project-Id-Version: Cokama Import Core 1.2.22\\n"\n'
	'"Report-Msgid-Bugs-To: https://cokama.com/\\n"\n'
	'"Last-Translator: FULL NAME <EMAIL@ADDRESS>\\n"\n'
	'"Language-Team: LANGUAGE <LL@li.org>\\n"\n'
	'"MIME-Version: 1.0\\n"\n'
	'"Content-Type: text/plain; charset=UTF-8\\n"\n'
	'"Content-Transfer-Encoding: 8bit\\n"\n'
	'"POT-Creation-Date: 2026-12-15T00:00:00+00:00\\n"\n'
	'"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n"\n'
	'"X-Generator: Cokama draft\\n"\n'
	'"X-Domain: cokama-import-core\\n"\n'
	'\n'
)
Path(sys.argv[2]).write_text(header + raw)
COREPY2
