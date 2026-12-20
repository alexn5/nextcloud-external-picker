# Nextcloud External Picker

A small Nextcloud app that lets other websites ask for files from Nextcloud. The website opens
Nextcloud's file picker in a popup and gets a short-lived ticket for each picked file. Its server
then downloads the files with those tickets.

## Setup

```sh
occ app:enable external_picker
occ external-picker:client:add https://site.example.org   # prints the website's secret
occ external-picker:client:list
occ external-picker:client:remove https://site.example.org
```

## Use

See `dev/example/index.html` for an example.

**1. Open a popup** (not an iframe) at

```
https://cloud.example.org/index.php/apps/external_picker/pick?origin=https://site.example.org
```

| Parameter   | Meaning                                                    |
| ----------- | ---------------------------------------------------------- |
| `origin`    | Your website's `window.location.origin`, as registered     |
| `mimetypes` | Optional, comma-separated, wildcards allowed (`image/*`)   |
| `multiple`  | Optional, `1` to allow several files                       |

**2. Listen for a message** from the popup:

```js
{ type: 'external-picker:files', files: [{ ticket, name, size, mimetype }] }
{ type: 'external-picker:cancel' }
{ type: 'external-picker:error' }
```
Ignore any message unless `event.origin` is your Nextcloud's origin and `event.source` is the popup you
opened. Also watch `popup.closed`, because closing the popup doesn't send anything.

**3. Download each file from your server** within 5 minutes:

```sh
curl -X POST --data-urlencode "ticket=$TICKET" --data-urlencode "secret=$SECRET" \
  https://cloud.example.org/index.php/apps/external_picker/download
```

A ticket can be reused until it expires. It is signed but not encrypted, so anyone holding it can read
the Nextcloud user ID and file ID in it.

Downloads don't use the user's login session. Access control rules see your server's request rather
than the user's, per-user encryption keys aren't available (the default master key works), and audit
logs may not name the user.

## Development

```sh
npm ci && npm run build # needs Node 24+
docker compose -f dev/compose.yml up -d # Nextcloud on :8090, example website on :8091
dev/smoke-test.sh
```

The smoke test creates the users `alice` and `bob` (password `smoke-test-password-4821`) and prints
the example website's secret.

## Licence

AGPL-3.0-or-later
