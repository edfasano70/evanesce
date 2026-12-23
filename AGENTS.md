# AGENTS.md

## Current state

- Implemented and deployed at `https://evanesce.45.79.220.248.sslip.io/` on Linode `root@45.79.220.248` (Apache + PHP 8.3 + MySQL 8 + Let's Encrypt).
- DocRoot `/var/www/evanesce`; vhosts `evanesce.conf` (HTTP) and `evanesce-le-ssl.conf` (certbot, 443); DB `evanesce_db`, MySQL user `evanesce_user`.
- Spec: `Plan y Código Completo - App Evanesce.pdf` (9 pages). Read with:
  `pdftotext -layout "Plan y Código Completo - App Evanesce.pdf" -`
- The PDF's `index.html` section is truncated; the working frontend is the one in this repo. No build step, no lint/test tooling, not a git repo.

## Files

```
schema.sql  db.php  send.php  poll.php  index.html
manifest.json  sw.js  icon.svg  icons/icon-{192,512}.png
vendor/qrious.min.js  vendor/html5-qrcode.min.js  vendor/autoload.php (+ Composer deps)
composer.json  composer.lock
deploy/evanesce.conf  deploy.sh
```

## Core behavior (must preserve)

- Read-once: `send.php` inserts ciphertext with `expires_at = NOW() + 10 min`; `poll.php` selects one message for `room_hash` where `sender_id != current`, deletes it inside the same transaction using `SELECT ... FOR UPDATE`, then commits. Never build message history.
- E2EE client-side only: `room_hash = SHA-256(room code)`; AES-GCM 256 key derived with PBKDF2 (100,000 iterations, salt = `room_hash`); random 12-byte IV per message. Server stores only base64 ciphertext + IV.
- Frontend: polls every 2s (paused while a message is displayed); message blurred until press-and-hold; release, `pointerleave`/`pointercancel`, window `blur`, or `visibilitychange` (hidden) animates burn, clears the content, revokes any blob URL, and removes it from the DOM. `sender_id` is a UUID kept in `sessionStorage`.
- Room persistence: the room code is stored in `localStorage` (`evanesce_room_code`) and auto-entered on load. `SALIR` only opens the confirmation dropdown; the code is removed and the session cleared only after confirming `SÍ, SALIR`. Shared QR links use `?room=<code>`; the app consumes the query param, persists the room, and strips it from the URL.
- Notifications: Web Push for closed-app delivery via `push.php` (GET VAPID public key; POST `subscribe`/`unsubscribe`), `push_send.php` (`minishlink/web-push` in Composer `vendor/`), and SW `push`/`notificationclick`. Payload is generic (`new_message`); no plaintext. `client_id` (localStorage `evanesce_client_id`) identifies the device so `send.php` skips notifying the sender. Permission is requested only from the chat button; confirming `SALIR` unsubscribes and deletes the server row. `push_subscriptions` table stores subscriptions per `room_hash`/`client_id`; the server `db.php` holds VAPID keys (excluded from rsync).
- Login helpers: `GENERAR SALA` creates a random `word-<16 hex>` room and enters it; `ESCANEAR QR` uses `vendor/html5-qrcode.min.js` camera scanning (secure context). `COMPARTIR QR` in the chat header renders the room link with `vendor/qrious.min.js`, shows the QR, and shares the PNG/link via Web Share or copies the link as fallback. Scanner accepts both room URLs and raw codes.
- Text and photos use an encrypted JSON envelope: `{"type":"text","text":"..."}` or `{"type":"image","mime":"image/jpeg","data":"<base64>"}`; legacy non-JSON plaintext is still treated as text on decrypt.
- Photo flow: client resizes to max 1600 px and converts to JPEG (quality 0.8, then 0.7/0.6/0.5 and dimensions 1280/1024) until the base64 ciphertext fits the 5,000,000-char limit; images are encrypted client-side like text and never stored in plaintext.
- `db.php` runs `DELETE FROM ephemeral_messages WHERE expires_at < NOW()` on every connection.

## Gotchas

- Apache's global `Alias /icons/ "/usr/share/apache2/icons/"` shadows a top-level `icons/` directory. Both evanesce vhosts override it with `Alias /icons/ /var/www/evanesce/icons/`; keep that line in `deploy/evanesce.conf` and `evanesce-le-ssl.conf`.
- Server `db.php` holds real `evanesce_user` credentials, is owned `www-data` mode `640`, and is excluded from `deploy.sh` rsync so it is never overwritten. Local `db.php` keeps spec defaults (`root`, empty password). Never echo/store real credentials in the repo or output.
- Vhost denies `db.php`, `*.sql`, `*.md`, `*.txt`, `*.pdf`, dotfiles. Keep those protections if editing vhosts; certbot copied them into `evanesce-le-ssl.conf`.
- Do not re-upload an HTTP-only vhost conf over `evanesce-le-ssl.conf` after certbot; `deploy.sh` excludes `deploy/`. Re-running certbot or editing both configs is fine.
- `crypto.subtle` and Service Workers require HTTPS. Do not switch the site to plain HTTP.
- `sw.js` must never cache `send.php`/`poll.php` (or `db.php`/`schema.sql`); cache only static shell assets. Bump `CACHE_NAME` (`evanesce-shell-vN`) whenever shell assets change.
- Manifest/asset paths are relative (`./`) so the app stays portable even though it is currently served at the vhost root.
- Disk `schema.sql` already includes both `idx_room_expires` and `idx_room_sender`; `ciphertext` is `MEDIUMTEXT` (server migrated via `ALTER TABLE ... MODIFY ciphertext MEDIUMTEXT NOT NULL`).
- `send.php` rejects `ciphertext` over 5,000,000 chars; server PHP has `post_max_size = 8M`, so don't raise it above ~6M without raising `post_max_size` too.
- Current shell cache is `evanesce-shell-v6` (Web Push notifications); bump it whenever `index.html`, `manifest.json`, icons, or shell `vendor/` assets change. `vendor/` holds local QR/scanner scripts plus Composer dependencies for server-side Web Push; `composer.json`/`composer.lock` are excluded from rsync.
- Composer is not global on the server; an isolated copy lives at `/tmp/evanesce-tools/composer` (may vanish on reboot). Server `db.php` additionally holds `$vapidPublicKey`/`$vapidPrivateKey`/`$vapidSubject` (640, excluded from rsync); never print or commit them.
- `icon.svg` is the icon source; `icons/icon-{192,512}.png` are rendered from it and `index.html` uses `icon.svg` as the SVG favicon.

## Deploy / verify

- Deploy: `SSHPASS='...' ./deploy.sh` (or `SSHPASS_FILE=/path`). It rsyncs excluding `db.php`, fixes `www-data` ownership/perms, and reloads Apache.
- Fresh DB import: `mysql < schema.sql`; create app user separately and put credentials in server `db.php` (never commit).
- Smoke test:
  - `curl -sS -X POST https://evanesce.45.79.220.248.sslip.io/send.php -H 'Content-Type: application/json' -d '{"room_hash":"<64 hex>","sender_id":"a","ciphertext":"<b64>","iv":"<b64>"}'`
  - `curl -sS 'https://evanesce.45.79.220.248.sslip.io/poll.php?room_hash=<64 hex>&sender_id=b'`
  - `/db.php` and `/schema.sql` must return 403; `/icons/icon-192.png` must return 200.
  - `GET /push.php` returns `{publicKey:...}`; `POST /push.php` with `action=subscribe|unsubscribe` requires `room_hash` (64 hex) and `client_id`.
- Icon regeneration from `icon.svg`:
  `inkscape icon.svg --export-type=png --export-filename=icons/icon-512.png --export-width=512 --export-height=512 && inkscape icon.svg --export-type=png --export-filename=icons/icon-192.png --export-width=192 --export-height=192`
