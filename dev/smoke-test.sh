#!/usr/bin/env bash
# Tests the picker page, tickets, downloads and occ commands against dev/compose.yml. Needs curl and python3.
set -euo pipefail
cd "$(dirname "$0")"

NC=http://localhost:8090
APP=$NC/index.php/apps/external_picker
SITE=http://localhost:8091
OTHER_SITE=https://other.example.org
PASSWORD=smoke-test-password-4821

tmp=$(mktemp -d)
occ() { docker compose exec -T -u www-data -e OC_PASS="$PASSWORD" nextcloud php occ "$@"; }
cleanup() {
	rm -rf "$tmp"
	occ config:system:delete auth.bruteforce.protection.enabled >/dev/null || true
}
trap cleanup EXIT

failures=0
check() { # name, expected, actual
	if [ "$2" = "$3" ]; then
		echo "ok    $1"
	else
		echo "FAIL  $1: expected $2, got $3"
		failures=$((failures + 1))
	fi
}

upload() { # user, name, content -> file id
	printf '%s' "$3" >"$tmp/$2"
	curl -sf -u "$1:$PASSWORD" -T "$tmp/$2" "$NC/remote.php/dav/files/$1/$2" >/dev/null
	curl -sf -u "$1:$PASSWORD" -X PROPFIND -H 'Depth: 0' \
		--data '<d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>' \
		"$NC/remote.php/dav/files/$1/$2" | sed -n 's|.*<oc:fileid>\([0-9]*\)</oc:fileid>.*|\1|p'
}

tickets() { # user, origin, file id -> status (body in $tmp/tickets)
	curl -s -o "$tmp/tickets" -w '%{http_code}' -u "$1:$PASSWORD" -H 'OCS-APIRequest: true' \
		-H 'Content-Type: application/json' -d "{\"origin\":\"$2\",\"fileIds\":[$3]}" "$APP/tickets"
}
first_ticket() { python3 -c 'import json,sys; print(json.load(sys.stdin)["files"][0]["ticket"])' <"$tmp/tickets"; }

download() { # ticket, secret -> status (file in $tmp/download, headers in $tmp/headers)
	curl -s -o "$tmp/download" -D "$tmp/headers" -w '%{http_code}' \
		--data-urlencode "ticket=$1" --data-urlencode "secret=$2" "$APP/download"
}

echo "Setting up"
occ app:enable external_picker >/dev/null
occ app:disable firstrunwizard >/dev/null # it would cover the picker
occ config:system:set auth.bruteforce.protection.enabled --type=boolean --value=false >/dev/null
secret=$(occ external-picker:client:add "$SITE" | tail -n 1)
other_secret=$(occ external-picker:client:add "$OTHER_SITE" | tail -n 1)
for user in alice bob; do
	occ user:info "$user" >/dev/null 2>&1 || occ user:add --password-from-env "$user" >/dev/null
done
alice_file=$(upload alice picked.txt 'Hello from Alice')
bob_file=$(upload bob private.txt 'Only for Bob')
shared_file=$(upload bob shared.txt 'Shared with Alice')
view_only_file=$(upload bob view-only.txt 'Alice may look, not download')
share() { # path, attributes (fails harmlessly if already shared)
	curl -s -u "bob:$PASSWORD" -H 'OCS-APIRequest: true' -X POST "$NC/ocs/v2.php/apps/files_sharing/api/v1/shares" \
		--data-urlencode "path=$1" -d shareType=0 -d shareWith=alice -d permissions=1 --data-urlencode "attributes=$2" >/dev/null
}
share /shared.txt '[]'
share /view-only.txt '[{"scope":"permissions","key":"download","value":false}]'

echo "Picker page"
pick_status() { curl -s -o "$tmp/page" -w '%{http_code}' -u "alice:$PASSWORD" -G --data-urlencode "origin=$1" "$APP/pick"; }
check "opens for an allowed website" 200 "$(pick_status "$SITE")"
check "refuses another website" 403 "$(pick_status https://evil.example.org)"
check "says why" yes "$(grep -qF 'This website is not allowed to open the file picker.' "$tmp/page" && echo yes || echo no)"
check "needs the exact origin" 403 "$(pick_status "http://LOCALHOST:8091/")"

echo "Tickets"
check "for alice's own file" 200 "$(tickets alice "$SITE" "$alice_file")"
ticket=$(first_ticket)
check "not for bob's file" 404 "$(tickets alice "$SITE" "$bob_file")"
check "for a file shared with alice" 200 "$(tickets alice "$SITE" "$shared_file")"
shared_ticket=$(first_ticket)
check "not for a view-only share" 404 "$(tickets alice "$SITE" "$view_only_file")"
check "not for a website that isn't allowed" 403 "$(tickets alice https://evil.example.org "$alice_file")"

echo "Downloads"
check "with the website's secret" 200 "$(download "$ticket" "$secret")"
check "the same bytes" yes "$(cmp -s "$tmp/download" "$tmp/picked.txt" && echo yes || echo no)"
check "as an attachment" yes "$(grep -qi '^content-disposition: attachment' "$tmp/headers" && echo yes || echo no)"
check "a shared file" 200 "$(download "$shared_ticket" "$secret")"
check "not with a wrong secret" 404 "$(download "$ticket" wrong-secret)"
check "not with another website's secret" 404 "$(download "$ticket" "$other_secret")"
check "not with a changed ticket" 404 "$(download "${ticket/./x.}" "$secret")"
check "not with no ticket" 404 "$(download '' "$secret")"

echo "Commands"
add_output=$(occ external-picker:client:add http://example.org)
check "warns about http" yes "$(grep -q 'unencrypted origin' <<<"$add_output" && echo yes || echo no)"
occ external-picker:client:remove http://example.org >/dev/null
remove_status=0
remove_output=$(occ external-picker:client:remove not-an-origin) || remove_status=$?
check "remove refuses a non-origin" 1 "$remove_status"
check "and says why" yes "$(grep -q 'Not an origin' <<<"$remove_output" && echo yes || echo no)"

echo "Replacing a secret"
tickets alice "$OTHER_SITE" "$alice_file" >/dev/null
other_ticket=$(first_ticket)
add_output=$(occ external-picker:client:add "$OTHER_SITE")
check "says so" yes "$(grep -q 'Replaced the secret for' <<<"$add_output" && echo yes || echo no)"
old_other_secret=$other_secret
other_secret=$(tail -n 1 <<<"$add_output")
sleep 4 # Nextcloud caches app config for 3 seconds
check "the old secret stops working" 404 "$(download "$other_ticket" "$old_other_secret")"
check "the new secret works" 200 "$(download "$other_ticket" "$other_secret")"

echo "Removing a website"
check "its ticket works first" 200 "$(download "$other_ticket" "$other_secret")"
occ external-picker:client:remove "$OTHER_SITE" >/dev/null
sleep 4 # Nextcloud caches app config for 3 seconds
check "then stops working" 404 "$(download "$other_ticket" "$other_secret")"

echo
if [ "$failures" -gt 0 ]; then
	echo "$failures check(s) failed"
	exit 1
fi
echo "All checks passed. Secret for $SITE: $secret"
