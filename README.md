# Solid Ground Electric

Website for Solid Ground Electric LLC, residential electrician in Sabattus, Maine.

- `index.html`: the page (static, no build step)
- `img/`: photos, logo and map
- `send.php` + `mail-config.php`: job request form mailer (PHP, runs on Bluehost)
- `.htaccess`, `.user.ini`: https redirect, config protection, upload limits

Production host: Bluehost, domain `solidgroundelectricllc.com`.
The form only sends from the real host. On GitHub Pages or opened as a file it runs in preview mode.

`smtp_pass` in `mail-config.php` stays empty in this repo. Set it only on the server.
