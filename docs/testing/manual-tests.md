# Passkey Shop: manual test plan

Fill in the "Actual result" and "Pass/Fail" columns as you test. Use screenshots as evidence in your report.

| ID | Test | Steps | Expected result | Actual result | Pass/Fail |
|----|------|-------|-----------------|---------------|-----------|
| M01 | Passkey registration (virtual authenticator) | Chromium: DevTools, WebAuthn panel, enable the environment, add an authenticator (ctap2, internal, resident keys, user verification). Log in with your password, open Security, click Add a passkey | Green "Passkey added successfully." and the passkey appears in the list | | |
| M02 | Passkey login | Log out, click "Log in with a passkey", choose "this device" | You reach the dashboard without typing a password | | |
| M03 | Passkey registration on a real phone | Start the tunnel, run tools/set-host.sh with the tunnel address, open it on the phone, log in, add a passkey with fingerprint or face | Passkey added after the biometric prompt | | |
| M04 | Passkey login on a real phone | Log out on the phone, log in with the passkey | Logged in after the biometric prompt | | |
| M05 | Cancelled prompt | Start a passkey login and press Cancel on the dialog | Friendly "cancelled or timed out" message, no crash | | |
| M06 | Removed passkey | Remove the passkey on the Security page, log out, try the passkey login | Login refused with a clear message | | |
| M07 | Password fallback | After registering a passkey, log out and log in with email and password | Login succeeds | | |
| M08 | Only-passkey safeguard | With exactly one passkey, click Remove without ticking the confirmation box | Refused until the box is ticked | | |
| M09 | Rename a passkey | Rename with a valid name, then with the name <b>x</b> | Valid name saved, invalid name refused | | |
| M10 | Passkey bound to the site address | Register a passkey on the tunnel address, then try the passkey login on localhost | Fails. This is expected: passkeys only work on the address they were created on | | |
| M11 | Session cookie protection | While logged in, open the DevTools console and type document.cookie | The session cookie jsecure_sid is not listed (HttpOnly) | | |
| M12 | Back button after logout | Log in, open the dashboard, log out, press the browser Back button | The account page is not shown | | |
| M13 | CSRF on the cart | DevTools: delete the hidden csrf_token input from the cart Update form, then submit | "Invalid request." | | |
| M14 | Order history | Place an order, open Orders | The order is listed with its total and status | | |
| M15 | Responsive: homepage | Phone or DevTools device toolbar | Header stacks, two products per row, no sideways scrolling | | |
| M16 | Responsive: cart and checkout | Same, on the cart and checkout pages | Usable, nothing cut off | | |
| M17 | Responsive: account area | Same, on the dashboard and Security pages | Tabs scroll sideways, buttons usable | | |
