#!/usr/bin/env bash
# Passkey Shop automated tests (Phase 8).
# Run while Apache and MariaDB are running. Creates throw-away test accounts and removes them at the end.
BASE="${BASE:-http://localhost:8088}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/docs/testing"
REPORT="$OUT/automated-results.txt"
mkdir -p "$OUT"
TMP="$(mktemp -d)"
STAMP="$(date +%s)"
PW='Test1234abc'
NEWPW='NewPass5678xy'
EMAIL_A="autotest${STAMP}a@example.com"
EMAIL_B="autotest${STAMP}b@example.com"
EMAIL_C="autotest${STAMP}c@example.com"
N=0; PASS=0; FAIL=0

DB_NAME="$(php -r 'echo (require $argv[1])["name"];' "$ROOT/config/database.php")"
[ -n "$DB_NAME" ] || { echo "Could not read the database name from config/database.php"; exit 1; }
dbq() { sudo mariadb -N -B "$DB_NAME" -e "$1"; }

sudo -v || { echo "sudo is needed to check the database. Aborting."; exit 1; }
curl -s -o /dev/null -m 10 "$BASE/" || { echo "Cannot reach $BASE. Is Apache running?"; exit 1; }
STOCK_BEFORE="$(dbq "SELECT stock_quantity FROM products WHERE slug='wireless-mouse'")"
if ! [[ "$STOCK_BEFORE" =~ ^[0-9]+$ ]]; then
  echo "Could not read the test product's stock. Did you load database/seed.sql?"; exit 1
fi

cleanup() {
  dbq "DELETE o FROM orders o JOIN users u ON u.id = o.user_id WHERE u.email LIKE 'autotest%@example.com'"
  dbq "DELETE FROM users WHERE email LIKE 'autotest%@example.com'"
  dbq "UPDATE products SET stock_quantity = $STOCK_BEFORE WHERE slug = 'wireless-mouse'"
  dbq "DELETE FROM login_attempts WHERE email LIKE 'autotest%' OR email LIKE 'pwchange:%' OR email = '[passkey]'"
  rm -rf "$TMP"
}
trap cleanup EXIT
dbq "DELETE FROM login_attempts"   # start from a clean rate-limit state

: > "$REPORT"
echo "Passkey Shop automated test run: $(date)" | tee -a "$REPORT"
echo "Target: $BASE" | tee -a "$REPORT"

# ---------- helpers ----------
record() {   # description, exit status (0 = pass)
  N=$((N+1)); local status="PASS"
  if [ "$2" -ne 0 ]; then status="FAIL"; FAIL=$((FAIL+1)); else PASS=$((PASS+1)); fi
  printf 'T%02d  %-66s %s\n' "$N" "$1" "$status" | tee -a "$REPORT"
}
expect_eq() {
  if [ "$2" = "$3" ]; then record "$1" 0; else record "$1" 1; echo "        expected: [$3]  got: [$2]" | tee -a "$REPORT"; fi
}
expect_has() {
  if printf '%s' "$2" | grep -qF -- "$3"; then record "$1" 0; else record "$1" 1; echo "        expected to find: [$3]" | tee -a "$REPORT"; fi
}
expect_lacks() {
  if printf '%s' "$2" | grep -qF -- "$3"; then record "$1" 1; echo "        should not contain: [$3]" | tee -a "$REPORT"; else record "$1" 0; fi
}
section() { echo | tee -a "$REPORT"; echo "== $1 ==" | tee -a "$REPORT"; }
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
token_from() { curl -s -b "$1" -c "$1" "$BASE$2" | grep -o 'name="csrf-token" content="[^"]*"' | head -1 | sed 's/.*content="//; s/"$//'; }
sid_of() { grep jsecure_sid "$1" | awk '{print $NF}'; }
post_body() { local jar=$1 path=$2; shift 2; local t; t=$(token_from "$jar" "$path"); curl -s -b "$jar" -c "$jar" --data-urlencode "csrf_token=$t" "$@" "$BASE$path"; }
post_info() { local jar=$1 path=$2; shift 2; local t; t=$(token_from "$jar" "$path"); curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "$jar" -c "$jar" --data-urlencode "csrf_token=$t" "$@" "$BASE$path"; }
reg() { post_info "$TMP/reg_$RANDOM" /register.php --data-urlencode "full_name=Auto Tester" --data-urlencode "email=$1" --data-urlencode "password=$PW" --data-urlencode "confirm_password=$PW"; }
login_info() { post_info "$1" /login.php --data-urlencode "email=$2" --data-urlencode "password=$3"; }
login_body() { post_body "$1" /login.php --data-urlencode "email=$2" --data-urlencode "password=$3"; }

# ---------- 1. Public pages and input handling ----------
section "Public pages and input handling"
expect_eq "Homepage loads" "$(code "$BASE/")" 200
expect_eq "Homepage shows 16 product cards" "$(curl -s "$BASE/" | grep -o 'class="product-card"' | wc -l | tr -d ' ')" 16
expect_eq "Unknown product returns 404" "$(code "$BASE/product.php?slug=does-not-exist")" 404
expect_eq "Unknown category returns 404" "$(code "$BASE/category.php?slug=does-not-exist")" 404
BODY=$(curl -s -G --data-urlencode 'q=<script>alert(1)</script>' "$BASE/search.php")
expect_has "Search output is HTML-escaped (XSS)" "$BODY" '&lt;script&gt;'
expect_lacks "No raw script tag in search output" "$BODY" '<script>alert(1)'
BODY=$(curl -s -G --data-urlencode "q=' OR '1'='1" "$BASE/search.php")
expect_has "SQL injection text in search is treated as plain text" "$BODY" '(0)'
expect_eq "SQL injection in category slug returns 404" "$(code -G --data-urlencode "slug=' OR 1=1 --" "$BASE/category.php")" 404

# ---------- 2. Headers and exposed files ----------
section "Security headers and exposed files"
HDRS=$(curl -sI "$BASE/")
expect_has "Content-Security-Policy header present" "$HDRS" 'Content-Security-Policy'
expect_has "X-Frame-Options: DENY" "$HDRS" 'X-Frame-Options: DENY'
expect_has "X-Content-Type-Options: nosniff" "$HDRS" 'X-Content-Type-Options: nosniff'
expect_lacks "No X-Powered-By header" "$HDRS" 'X-Powered-By'
expect_lacks "Server header does not reveal the Apache version" "$HDRS" 'Apache/'
for p in vendor/autoload.php config/database.php src/Auth.php database/schema.sql storage/logs/webauthn.log composer.json; do
  expect_eq "Not reachable from the web: /$p" "$(code "$BASE/$p")" 404
done
D=$(code "$BASE/assets/")
if [ "$D" = 403 ] || [ "$D" = 404 ]; then record "Directory listing is disabled (/assets/)" 0; else record "Directory listing is disabled (/assets/)" 1; echo "        got HTTP $D" | tee -a "$REPORT"; fi

# ---------- 3. Logged-out access and CSRF ----------
section "Authorization and CSRF (logged out)"
for p in dashboard.php settings.php security.php cart.php checkout.php orders.php "order.php?id=1"; do
  expect_eq "Logged-out visitor redirected to login: /$p" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE/$p")" "302 $BASE/login.php"
done
expect_eq "POST /login.php without CSRF token is refused" "$(code -X POST -d 'email=a@b.com&password=x' "$BASE/login.php")" 403
expect_eq "POST /register.php without CSRF token is refused" "$(code -X POST -d 'email=a@b.com' "$BASE/register.php")" 403
expect_eq "POST /logout.php without CSRF token is refused" "$(code -X POST "$BASE/logout.php")" 403
expect_eq "Passkey API without CSRF token is refused" "$(code -X POST -H 'Content-Type: application/json' -d '{"action":"login_options"}' "$BASE/passkey-api.php")" 403

# ---------- 4. Registration ----------
section "Registration"
BODY=$(post_body "$TMP/r1" /register.php --data-urlencode "full_name=Auto Tester" --data-urlencode "email=$EMAIL_A" --data-urlencode "password=short" --data-urlencode "confirm_password=short")
expect_has "Weak password is rejected" "$BODY" 'Your password must'
BODY=$(post_body "$TMP/r2" /register.php --data-urlencode "full_name=Auto Tester" --data-urlencode "email=$EMAIL_A" --data-urlencode "password=$PW" --data-urlencode "confirm_password=Different1")
expect_has "Mismatched passwords are rejected" "$BODY" 'do not match'
BODY=$(post_body "$TMP/r3" /register.php --data-urlencode "full_name=<script>alert(1)</script>" --data-urlencode "email=$EMAIL_A" --data-urlencode "password=$PW" --data-urlencode "confirm_password=$PW")
expect_has "Script tag in the name field is rejected" "$BODY" 'Please enter your full name'
expect_eq "Valid registration redirects to login" "$(reg "$EMAIL_A")" "302 $BASE/login.php"
BODY=$(post_body "$TMP/r4" /register.php --data-urlencode "full_name=Auto Tester" --data-urlencode "email=$EMAIL_A" --data-urlencode "password=$PW" --data-urlencode "confirm_password=$PW")
expect_has "Duplicate email is rejected" "$BODY" 'already exists'
reg "$EMAIL_B" >/dev/null
reg "$EMAIL_C" >/dev/null
HASH=$(dbq "SELECT LEFT(password_hash,9) FROM users WHERE email='$EMAIL_A'")
expect_eq "Password is stored as an Argon2id hash, not plain text" "$HASH" '$argon2id'

# ---------- 5. Password login and sessions ----------
section "Password login and sessions"
expect_has "Wrong password gives a generic error" "$(login_body "$TMP/w1" "$EMAIL_A" 'WrongPass1')" 'Invalid email or password.'
expect_has "Unknown email gives the same generic error" "$(login_body "$TMP/w2" "nobody${STAMP}@example.com" "$PW")" 'Invalid email or password.'
expect_has "SQL injection in the login form fails safely" "$(login_body "$TMP/w3" "' OR 1=1 --" "x")" 'Invalid email or password.'
JA="$TMP/ja"
curl -s -o /dev/null -b "$JA" -c "$JA" "$BASE/login.php"
SID_BEFORE=$(sid_of "$JA")
T=$(token_from "$JA" /login.php)
LOGIN_HDRS=$(curl -s -D - -o /dev/null -b "$JA" -c "$JA" --data-urlencode "csrf_token=$T" --data-urlencode "email=$EMAIL_A" --data-urlencode "password=$PW" "$BASE/login.php")
expect_has "Correct login redirects to the dashboard" "$LOGIN_HDRS" 'Location: /dashboard.php'
expect_has "Session cookie is HttpOnly" "$LOGIN_HDRS" 'HttpOnly'
expect_has "Session cookie is SameSite=Lax" "$LOGIN_HDRS" 'SameSite=Lax'
SID_AFTER=$(sid_of "$JA")
if [ -n "$SID_AFTER" ] && [ "$SID_BEFORE" != "$SID_AFTER" ]; then record "Session ID changes at login (session fixation protection)" 0; else record "Session ID changes at login (session fixation protection)" 1; fi
expect_has "Dashboard shows the logged-in user" "$(curl -s -b "$JA" -c "$JA" "$BASE/dashboard.php")" 'Welcome, Auto'

# ---------- 6. Cart, checkout and orders ----------
section "Cart, checkout and orders"
PID=$(curl -s "$BASE/product.php?slug=wireless-mouse" | grep -o 'name="product_id" value="[0-9]*"' | head -1 | grep -o '[0-9]*')
BODY=$(post_body "$JA" /cart.php -L --data-urlencode "action=add" --data-urlencode "product_id=$PID" --data-urlencode "quantity=1" --data-urlencode "price=1")
expect_has "Add to cart works" "$BODY" 'to your cart'
expect_has "Cart uses the database price, not a price sent by the browser" "$BODY" '₦4,500'
BODY=$(post_body "$JA" /cart.php -L --data-urlencode "action=update" --data-urlencode "product_id=$PID" --data-urlencode "quantity=999")
expect_has "Quantity 999 is refused by the server" "$BODY" 'between 1 and 10'
expect_eq "Cart update without CSRF token is refused" "$(code -b "$JA" -X POST -d "action=remove&product_id=$PID" "$BASE/cart.php")" 403
BODY=$(post_body "$JA" /checkout.php --data-urlencode "shipping_address=short")
expect_has "Too-short delivery address is rejected" "$BODY" 'Please enter your delivery address'
INFO=$(post_info "$JA" /checkout.php --data-urlencode "shipping_address=<script>alert(1)</script> 12 Test Street Lagos")
expect_has "Valid checkout redirects to the order page" "$INFO" '/order.php?id='
ORDER_ID="${INFO##*id=}"
OBODY=$(curl -s -b "$JA" -c "$JA" "$BASE/order.php?id=$ORDER_ID")
expect_has "Owner can open the order" "$OBODY" "Order #$ORDER_ID"
expect_has "Delivery address is HTML-escaped (stored XSS)" "$OBODY" '&lt;script&gt;'
expect_lacks "No raw script tag on the order page" "$OBODY" '<script>alert(1)'
expect_has "Cart is empty after checkout" "$(curl -s -b "$JA" -c "$JA" "$BASE/cart.php")" 'Your cart is empty'
expect_eq "Stock was reduced by the quantity ordered" "$(dbq "SELECT stock_quantity FROM products WHERE slug='wireless-mouse'")" "$((STOCK_BEFORE-1))"
expect_eq "Order total in the database matches the real price" "$(dbq "SELECT total_amount FROM orders WHERE id=$ORDER_ID")" '4500.00'

# ---------- 7. Order privacy ----------
section "Order privacy"
JB="$TMP/jb"
expect_eq "Second user can log in" "$(login_info "$JB" "$EMAIL_B" "$PW")" "302 $BASE/dashboard.php"
expect_eq "Second user cannot open the first user's order" "$(code -b "$JB" -c "$JB" "$BASE/order.php?id=$ORDER_ID")" 404
expect_lacks "Second user's order list does not show it" "$(curl -s -b "$JB" -c "$JB" "$BASE/orders.php")" "Order #$ORDER_ID"

# ---------- 8. Password change ----------
section "Password change"
JA2="$TMP/ja2"
expect_eq "Same account can log in on a second device" "$(login_info "$JA2" "$EMAIL_A" "$PW")" "302 $BASE/dashboard.php"
BODY=$(post_body "$JA" /settings.php --data-urlencode "action=change_password" --data-urlencode "current_password=WrongPass1" --data-urlencode "new_password=$NEWPW" --data-urlencode "confirm_password=$NEWPW")
expect_has "Wrong current password is refused" "$BODY" 'current password is incorrect'
expect_eq "Password change succeeds" "$(post_info "$JA" /settings.php --data-urlencode "action=change_password" --data-urlencode "current_password=$PW" --data-urlencode "new_password=$NEWPW" --data-urlencode "confirm_password=$NEWPW")" "302 $BASE/settings.php"
expect_eq "Device that changed the password stays logged in" "$(code -b "$JA" -c "$JA" "$BASE/dashboard.php")" 200
expect_eq "Other device is logged out after the change" "$(code -b "$JA2" -c "$JA2" "$BASE/dashboard.php")" 302
expect_has "Old password no longer works" "$(login_body "$TMP/o1" "$EMAIL_A" "$PW")" 'Invalid email or password.'
expect_eq "New password works" "$(login_info "$TMP/o2" "$EMAIL_A" "$NEWPW")" "302 $BASE/dashboard.php"

# ---------- 9. Rate limiting ----------
section "Login rate limiting"
for i in 1 2 3 4 5; do login_body "$TMP/rl$i" "$EMAIL_C" 'WrongPass1' >/dev/null; done
expect_has "Account is locked after 5 failed attempts (even with the right password)" "$(login_body "$TMP/rl6" "$EMAIL_C" "$PW")" 'Too many failed login attempts'

# ---------- 10. Passkey API ----------
section "Passkey API"
JP="$TMP/pk"
TP=$(token_from "$JP" /login.php)
api() { curl -s -b "$JP" -c "$JP" -X POST -H 'Content-Type: application/json' -H "X-CSRF-Token: $TP" -d "$1" "$BASE/passkey-api.php"; }
O1=$(api '{"action":"login_options"}')
O2=$(api '{"action":"login_options"}')
C1=$(printf '%s' "$O1" | grep -o '"challenge":"[^"]*"')
C2=$(printf '%s' "$O2" | grep -o '"challenge":"[^"]*"')
expect_has "Login options contain a challenge" "$O1" '"challenge"'
expect_has "Login options contain the relying party ID" "$O1" '"rpId"'
expect_has "User verification is required" "$O1" '"userVerification":"required"'
if [ -n "$C1" ] && [ "$C1" != "$C2" ]; then record "Every challenge is different" 0; else record "Every challenge is different" 1; fi
expect_has "Registering a passkey requires login" "$(api '{"action":"register_options"}')" 'Please log in first'
DUMMY='{"action":"login_verify","id":"AAAAAAAAAAAAAAAAAAAAAA","clientDataJSON":"e30","authenticatorData":"AAAA","signature":"AAAA","userHandle":"AAAA"}'
api '{"action":"login_options"}' >/dev/null
expect_has "Forged passkey response is rejected" "$(api "$DUMMY")" '"error"'
expect_has "A challenge cannot be used twice (replay protection)" "$(api "$DUMMY")" 'No passkey request is in progress'

# ---------- 11. Logout ----------
section "Logout"
T=$(token_from "$JA" /)
expect_eq "Logout with a valid token succeeds" "$(code -b "$JA" -c "$JA" -X POST --data-urlencode "csrf_token=$T" "$BASE/logout.php")" 302
expect_eq "Dashboard is protected again after logout" "$(code -b "$JA" -c "$JA" "$BASE/dashboard.php")" 302

echo | tee -a "$REPORT"
echo "------------------------------------------------------------------" | tee -a "$REPORT"
echo "Passed: $PASS   Failed: $FAIL" | tee -a "$REPORT"
echo "Report saved to: $REPORT"
[ "$FAIL" -eq 0 ]
