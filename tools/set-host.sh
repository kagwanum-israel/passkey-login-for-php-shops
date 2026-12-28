#!/usr/bin/env bash
# Sets the website address that passkeys are tied to.
# Usage:  tools/set-host.sh localhost
#         tools/set-host.sh https://something.trycloudflare.com
set -euo pipefail

CONF="$(cd "$(dirname "$0")/.." && pwd)/config/app.php"
ARG="${1:-localhost}"

if [ "$ARG" = "localhost" ]; then
  RP_ID="localhost"
  ORIGIN="http://localhost:8088"
  PROXY="false"
else
  HOST="${ARG#https://}"
  HOST="${HOST%%/*}"
  if ! [[ "$HOST" =~ ^[a-z0-9-]+(\.[a-z0-9-]+)*\.trycloudflare\.com$ ]]; then
    echo "Expected 'localhost' or an https://....trycloudflare.com address" >&2
    exit 1
  fi
  RP_ID="$HOST"
  ORIGIN="https://$HOST"
  PROXY="true"
fi

cat > "$CONF" <<CONFEOF
<?php
// Written by tools/set-host.sh. Passkeys only work on the address set here.
return [
    'rp_name'     => 'Passkey Shop',
    'rp_id'       => '$RP_ID',
    'origin'      => '$ORIGIN',
    'trust_proxy' => $PROXY,
];
CONFEOF

echo "Passkey address set to: $ORIGIN"
