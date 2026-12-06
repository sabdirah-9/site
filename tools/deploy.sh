#!/bin/bash
# Build the site and upload new-site/ to Netlify (masjidbeta1).
# Reads NETLIFY_AUTH_TOKEN from .env. Usage: bash tools/deploy.sh
set -e
cd "$(dirname "$0")/.."
set -a; . ./.env; set +a
SITE_ID="${NETLIFY_SITE_ID:-bcf58d03-4d99-4857-b6b2-fe84204db55c}"
python3 tools/build.py >/dev/null
ZIP="$(mktemp -t masjid-deploy).zip"
(cd new-site && zip -qr -X "$ZIP" . -x '.DS_Store' '*/.DS_Store')
curl -s -o /dev/null -w 'upload: HTTP %{http_code}\n' \
  -H "Authorization: Bearer $NETLIFY_AUTH_TOKEN" -H "Content-Type: application/zip" \
  --data-binary @"$ZIP" "https://api.netlify.com/api/v1/sites/$SITE_ID/deploys"
for i in 1 2 3 4 5 6 7 8 9 10; do
  STATE=$(curl -s -H "Authorization: Bearer $NETLIFY_AUTH_TOKEN" \
    "https://api.netlify.com/api/v1/sites/$SITE_ID/deploys?per_page=1" |
    python3 -c "import json,sys; print(json.load(sys.stdin)[0]['state'])")
  [ "$STATE" = "ready" ] && break
  sleep 3
done
echo "deploy: $STATE"
rm -f "$ZIP"
