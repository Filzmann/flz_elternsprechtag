#!/usr/bin/env bash
# Verhaltenscheck der öffentlichen REST-Routen (flz/v1) gegen die lokale
# DDEV-Laufzeit. Oeffentliche Read-only-Routen: Allow als 200/404 mit
# WP_Error-Körper, Deny bei fehlenden/ungueltigen Parametern als 400.
set -euo pipefail

DDEV_PROJECT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../../tagore-local" && pwd)"
BASE="http://localhost/wp-json/flz/v1/elternsprechtag"

code_body() {
	(cd "$DDEV_PROJECT" && ddev exec --raw curl -s -w '|%{http_code}' "$1")
}

fail=0
check() { # name expected_code url [grep_pattern]
	local name="$1" expected="$2" url="$3" pattern="${4:-}"
	local out code body
	out="$(code_body "$url")"
	code="${out##*|}"
	body="${out%|*}"
	if [[ "$code" != "$expected" ]]; then
		echo "FEHLER: $name: erwartet HTTP $expected, erhalten $code" >&2
		fail=1
		return
	fi
	if [[ -n "$pattern" ]] && ! printf '%s' "$body" | grep -q "$pattern"; then
		echo "FEHLER: $name: HTTP $code, aber Body ohne '$pattern': $body" >&2
		fail=1
		return
	fi
	echo "OK: $name (HTTP $code)"
}

# Allow: öffentliche Lehrerliste liefert 200 + JSON-Array.
check 'GET teachers' 200 "$BASE/teachers" '^\['
# Deny: fehlender Pflichtparameter -> 400 rest_missing_callback_param/rest_invalid_param.
check 'GET availability ohne teacher_id' 400 "$BASE/availability" 'rest_'
# Deny: ungueltiger Parameter (validate_callback) -> 400.
check 'GET availability teacher_id=-5' 400 "$BASE/availability?teacher_id=-5" 'rest_'
# Allow/Deny-Grenze: unbekannte Lehrkraft -> 404 mit WP_Error-Code.
check 'GET availability teacher_id=999999' 404 "$BASE/availability?teacher_id=999999" 'flzest_teacher_not_found'

if [[ "$fail" -ne 0 ]]; then
	echo "REST-Verhaltenstest: FEHLER" >&2
	exit 1
fi
echo "OK: REST-Verhaltenstests bestanden."
