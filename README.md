# Passkey Login for PHP Shops

A small PHP and MariaDB shop with real **WebAuthn passkey login**. Customers can sign in with their fingerprint, face or device PIN, with password login kept as a fallback. The shop is a demo. The passkey module is the point.

> **Status:** prototype. Tested with 77 automated checks and by hand on a real phone. It has not had an independent security audit.

## Why

Passwords can be guessed, reused and phished. A passkey keeps its private key on the customer's device. The server stores only a public key, so there is no password to steal and nothing for a fake site to capture.

## Features

- Passkey registration and login, verified on the server with the `lbuchs/webauthn` library
- Single-use challenges, exact origin check, signature counter check, user verification required
- Password fallback with Argon2id hashing and login rate limiting
- CSRF protection, escaped output, a Content Security Policy and prepared SQL statements
- Demo shop: categories, search, cart, checkout (pay on delivery), orders, account area and passkey management

## Screenshots

<img width="1361" height="517" alt="passkey dashboard" src="https://github.com/user-attachments/assets/c3d8ea82-bfa8-4130-9455-94a605d0e151" />

<img width="1363" height="568" alt="login page with passkey " src="https://github.com/user-attachments/assets/aba31880-cf25-4325-8b60-8e0f4c03a2fa" />


## Stack

PHP 8.4 (tested), MariaDB 11.8, Apache 2.4, plain JavaScript, Composer.

## Run it locally

1. Install PHP with the `pdo_mysql`, `mbstring`, `openssl` and `sodium` extensions, plus Apache, MariaDB and Composer.
2. Install the PHP dependency: `composer install`
3. Create the database and a limited user (use your own password), then load the schema as an admin:

   ```
   sudo mariadb -e "CREATE DATABASE passkey_shop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   sudo mariadb -e "CREATE USER 'passkey_app'@'localhost' IDENTIFIED BY 'your-strong-password'; GRANT SELECT, INSERT, UPDATE, DELETE ON passkey_shop.* TO 'passkey_app'@'localhost'; FLUSH PRIVILEGES;"
   sudo mariadb passkey_shop < database/schema.sql
   sudo mariadb passkey_shop < database/seed.sql
   ```

4. Copy `config/database.example.php` to `config/database.php` and fill in the values. Make it readable by your web server user only.
5. Set the passkey site address: `tools/set-host.sh localhost`
6. Point an Apache virtual host at the `public/` folder on port 8088. Only `public/` should be served.
7. Make `storage/logs/` writable by the web server user.
8. Open `http://localhost:8088`. Passkeys need `localhost` or HTTPS, so always use that address.

## Try passkeys

- **On a desktop:** in Chromium, open DevTools, go to the WebAuthn panel, enable the virtual authenticator environment and add an authenticator (ctap2, internal, resident keys, user verification).
- **On a real phone:** run an HTTPS tunnel (for example `cloudflared tunnel --url http://localhost:8088`), then `tools/set-host.sh https://YOUR-ADDRESS.trycloudflare.com`, and open that address on the phone. A passkey only works on the address it was created on, and the address changes every time the tunnel restarts. Switch back with `tools/set-host.sh localhost` when you are done.

## Tests

`tools/run-tests.sh` runs 77 checks against a running site: SQL injection and script injection attempts, CSRF, access to other users' orders, forged and replayed passkey responses, rate limiting, sessions and exposed files. It creates throw-away test accounts and removes them afterwards. It needs `sudo` to check the database.

## Add passkeys to your own PHP site

The reusable part is small:

- `src/Passkeys.php` and `public/passkey-api.php` (server logic and JSON endpoint)
- `public/assets/js/passkeys.js` (browser side)
- the `webauthn_credentials` table and the `users.webauthn_user_handle` column from `database/schema.sql`
- `composer require lbuchs/webauthn`
- `config/app.php` (site address and name; generate it with `tools/set-host.sh`)

The module expects these helpers from the host app: `db()`, `app_config()`, `current_user()`, `login_user()`, `client_ip()`, `set_flash()`, `record_login_attempt()` and `failed_attempts_for_ip()`. Adapting them to your own code is the main integration work.

## Security notes and limitations

- Prototype only. There has been no independent audit or penetration test.
- The passkey library used is no longer actively developed. Review a maintained alternative before production use.
- There is no email verification, password reset by email or account recovery flow yet.
- Registration reveals whether an email is already registered, and the per-email lockout can be abused to lock someone out for 15 minutes.
- Passkeys are tied to the site address. Serve the site over HTTPS on a real domain for production.
- Tested over plain HTTP on `localhost` and through a temporary tunnel, not on a production deployment.

## Project structure

```
public/        web root: pages and assets
src/           PHP code: sessions, auth, cart, passkeys
config/        configuration (database.php is not committed)
database/      schema.sql and seed.sql
tools/         set-host.sh and run-tests.sh
docs/testing/  test plan and results
```

## License

 MIT, 

## Contact

kagwanum israel, email address: kagwanumisrael@gmail.com . I'm Open to integrating passkey login into existing shops.
