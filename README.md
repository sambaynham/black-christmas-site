# Black Christmas site

Start the sibling `black-christmas-environment` Compose project and install the site's Composer dependencies before running the commands below. Run them from the site checkout.

## User accounts

Apply migrations and then provision the first administrator from an interactive terminal.

```sh
docker compose --file ../black-christmas-environment/docker-compose.yml exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose --file ../black-christmas-environment/docker-compose.yml exec app php bin/console app:user:create admin@example.com role_admin
```

The command prompts privately for a password and confirmation. Use at least 15 characters. Each account has one role: `role_user`, `role_contributor`, or `role_admin`. If you omit the role, the account is a regular user. Sign in at `/login` and sign out from `/account`.

For deployment under `/blackchristmas/`, serve the public site over HTTPS and configure Symfony to trust the nginx proxy and its forwarded protocol and prefix headers as described in the environment repo. Supply your production `APP_SECRET` through the environment and run with `APP_ENV=prod`.

## Import an Exportify playlist

Use the slug shown beside an existing playlist in **Manage playlists**, such as `black-christmas`. Numeric IDs still work. For an all-numeric slug, pass `--slug`.

```sh
docker compose --file ../black-christmas-environment/docker-compose.yml exec -T app \
  php bin/console app:playlist:import black-christmas - < ~/Downloads/black_christmas.csv
```

Use `-` to read a local file through standard input, or pass a CSV path that exists inside the application container. If you use Podman, add `--context podman` after `docker`.

The command checks the required Exportify headers before writing anything. It reports invalid CSV records by record number and continues. Existing catalogue values and playlist entries take precedence. The optional `ISRC` column fills missing recording codes without replacing stored ones. New playlist entries are appended in CSV order, including any repeated appearances the playlist does not already have. The command never removes entries.

Artist credits are matched by Spotify URI, with a name fallback for records that can be matched unambiguously. The first credit is linked to the track under the current single-artist model. Additional artists are imported into the catalogue. Album release dates retain year, month, or day precision.

## Backfill past playlists

On the deployed server, pass the source playlist slug and an earlier year:

```sh
php8.4 bin/console app:playlist:backfill 2026 2025 --env=prod --no-debug
```

This creates **Black Christmas 2025**, with slug `2025`. It reuses tracks added before 1 January 2026 at midnight UTC and keeps them in source playlist order. Tracks with no added date are omitted. The command leaves the source playlist and any playlist already using the target slug untouched. Run it once for each year you want to recreate.

## Playlist theme and asset build

The latest playlist is served at `/`. Every playlist has its own link at `/playlists/{slug}`. Its accordion uses native HTML and Bootstrap styles, and the admin table sorts through Symfony.

Edit the Bootstrap variables in `assets/styles/_theme.scss` and the playlist styles in `assets/styles/playlist.scss`. From this checkout, build the stylesheet into `public/build/playlist.css` using Rollup:

```sh
docker run --rm -v "$PWD:/app" -w /app node:24-bookworm-slim sh -c 'npm ci && npm run build'
```

Build the asset before deploying. With dependencies installed, `npm run watch` rebuilds when the Sass files change. Add `--context podman` after `docker` if you use that context.

## Contributor invitations and track suggestions

Visitors can request an invitation at `/request-invitation`. Open **Contributor invitations** from **Manage playlists** to review pending requests. Approving a request generates a code to send with the registration link. Denying it adds the address to the blocked list and prevents future requests, code issuance, and registration with any outstanding code for that address.

Admins can also generate codes manually from the same page. Codes expire after seven days and can be revoked before they are used.

Invitees register at `/register` with the invited email address, invitation code, and a password. Signed-in contributors and admins can use **Suggest a track** on public playlist pages.

## Sharing and CSV downloads

The public playlist pages share the permanent playlist URL, including when opened from the homepage. The CSV download contains the current ordered playlist entries and their stored track, artist, and album metadata.

After applying database migrations, keep the `playlist-csv-worker` service running in the environment. It generates the download for existing playlists and refreshes it after playlist or catalogue changes. To process the queue once from the application container, run `php bin/console app:playlist:generate-csv`.

For a direct Linux deployment using the `black-christmas-csv-worker.service` systemd unit, run this from the site checkout after deploying code and applying migrations:

```sh
composer restart-workers
```

Run it as your deploy user with permission to restart the service through `sudo`.

## Apple Music track links

Spotify and Apple Music URIs are stored as track sources. The playlist uses the Spotify source for its track player. A separate lookup checks ISRCs in the UK Apple Music storefront and displays matching links in the accordion. It checks newly imported ISRCs automatically when the worker runs and refreshes previous results after seven days.

Apply the database migrations and use an Apple Music API developer token in `.env.local` (or the worker's environment):

```dotenv
APPLE_MUSIC_DEVELOPER_TOKEN='YOUR_DEVELOPER_TOKEN'
```

From the site checkout on the server, clear the production cache after deployment to register the new command, then process the tracks currently due for a check:

```sh
php8.4 bin/console cache:clear --env=prod --no-debug
sudo -u www-data /usr/bin/php8.4 bin/console app:track:refresh-apple-music --env=prod --no-debug
```

For continuous operation, create `/etc/systemd/system/black-christmas-apple-music.service`:

```ini
[Unit]
Description=Black Christmas Apple Music lookup worker
After=postgresql.service

[Service]
User=www-data
WorkingDirectory=/var/www/black-christmas-site
ExecStart=/usr/bin/php8.4 bin/console app:track:refresh-apple-music --watch --env=prod --no-debug
Restart=on-failure
RestartSec=10

[Install]
WantedBy=multi-user.target
```

Run `sudo systemctl daemon-reload`, then `sudo systemctl enable --now black-christmas-apple-music.service`. If you use `composer dump-env prod`, refresh it after changing the token. Restart the worker after a deployment or token rotation.
