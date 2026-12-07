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

The command checks the required Exportify headers before writing anything. It reports invalid CSV records by record number and continues. Existing catalogue values and playlist entries take precedence. New playlist entries are appended in CSV order, including any repeated appearances the playlist does not already have. The command never removes entries.

Artist credits are matched by Spotify URI, with a name fallback for records that can be matched unambiguously. The first credit is linked to the track under the current single-artist model. Additional artists are imported into the catalogue. Album release dates retain year, month, or day precision.

## Playlist theme and asset build

The latest playlist is served at `/`. Every playlist has its own link at `/playlists/{slug}`. Its accordion uses native HTML and Bootstrap styles, and the admin table sorts through Symfony.

Edit the Bootstrap variables in `assets/styles/_theme.scss` and the playlist styles in `assets/styles/playlist.scss`. From this checkout, build the stylesheet into `public/build/playlist.css` using Rollup:

```sh
docker run --rm -v "$PWD:/app" -w /app node:24-bookworm-slim sh -c 'npm ci && npm run build'
```

Build the asset before deploying. With dependencies installed, `npm run watch` rebuilds when the Sass files change. Add `--context podman` after `docker` if you use that context.

## Public track suggestions

Register a Google reCAPTCHA v2 **I'm not a robot** checkbox for the hostname where the site runs. Set `RECAPTCHA_SITE_KEY` and `RECAPTCHA_SECRET_KEY` in the site's ignored `.env.local` or supply them to the PHP application environment. The form accepts suggestions only when Google verifies the visitor's response. Leave Google's domain validation enabled and keep the secret server-side.

## Sharing and CSV downloads

The public playlist pages share the permanent playlist URL, including when opened from the homepage. The CSV download contains the current ordered playlist entries and their stored track, artist, and album metadata.

After applying database migrations, keep the `playlist-csv-worker` service running in the environment. It generates the download for existing playlists and refreshes it after playlist or catalogue changes. To process the queue once from the application container, run `php bin/console app:playlist:generate-csv`.
