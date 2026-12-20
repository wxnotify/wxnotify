<p align="center">
  <img src="public/images/logo.png" width="120" alt="">
</p>

<h1 align="center">WxNotify</h1>

<p align="center"><strong>Self-hosted severe weather alerts</strong></p>

<p align="center">WxNotify turns National Weather Service feeds into alerts that reach people: warnings, watches, forecasts and lightning for the places you choose, delivered through the channels you use.</p>

<p align="center">
  <a href="LICENSE"><img alt="License: GPL-3.0-or-later" src="https://img.shields.io/badge/license-GPL--3.0--or--later-blue.svg"></a>
  <a href="https://github.com/wxnotify/wxnotify/releases/latest"><img alt="Latest release" src="https://img.shields.io/github/v/release/wxnotify/wxnotify?sort=semver"></a>
  <a href="https://hub.docker.com/r/wxnotify/wxnotify"><img alt="Docker pulls" src="https://img.shields.io/docker/pulls/wxnotify/wxnotify"></a>
  <a href="https://discord.gg/sZfMtXKfTt"><img alt="Discord" src="https://img.shields.io/badge/Discord-join-5865F2?logo=discord&logoColor=white"></a>
</p>

<p align="center">
  <a href="deploy/README.md"><strong>Install</strong></a> ·
  <a href="https://github.com/wxnotify/wxnotify/releases"><strong>Releases</strong></a> ·
  <a href="https://discord.gg/sZfMtXKfTt"><strong>Discord</strong></a>
</p>

![The subscriber dashboard with charts of delivered alerts and a list of recent ones](docs/screenshots/dashboard.png)

> [!NOTE]
> WxNotify is in early development. Versions are 0.0.x and things can change between releases, so read the
> [release notes](https://github.com/wxnotify/wxnotify/releases) before upgrading, and
> [report problems](https://github.com/wxnotify/wxnotify/issues) when you find them.
> Do not rely on it as your only source of severe weather warnings.

## What it does

- **Feeds.** Separate containers for NWWS-OI, EMWIN (ByteBlaster and HTTP) and GLM post products to an ingestion API, which stores them and queues the matching work.
- **Alert rules and places.** Subscribers choose products, areas and places; matching and delivery run on database-backed queue workers.
- **Channels.** Email, SMS and voice (Twilio, BulkVS, HTTP SMS), web push and mobile push, Slack, Discord, Microsoft Teams, Telegram, Matrix, Mattermost, Rocket.Chat, Google Chat, Bluesky, ntfy, Pushover, PagerDuty, IFTTT and webhooks. See `app/Support/ChannelTypes` for the full list and what each needs configured.
- **Dashboard and admin.** Filament panels for subscribers (`/dashboard`) and owners (`/admin`), including a live products page streamed over WebSockets (Laravel Reverb), a map, and pipeline and storage tools.
- **API.** A versioned JSON API under `/api/v1` for the mobile app.

The stack is Laravel and Filament on PHP 8.4, PostgreSQL with PostGIS, Laravel Reverb, and Python feed clients, all run with Docker Compose.

## Quick start

WxNotify runs from published Docker images with a ready-made Compose file, so you do not need to clone this repository. The deploy guide covers it step by step:

- [One server](deploy/README.md#quick-start-one-server), the right choice for almost everyone, including the [hardware you need](deploy/README.md#what-hardware-you-need)
- [Four servers](deploy/README.md#running-on-four-servers)
- [Putting it behind HTTPS](deploy/README.md#putting-it-behind-https)
- [Upgrading](deploy/README.md#upgrading)

## Screenshots

### Live map

![The live map with warning areas over Oklahoma and two saved places](docs/screenshots/live-map.jpg)

### Alert rules

![Editing a weather alert, choosing products and how each one matches](docs/screenshots/alert-rule.png)

### Owner dashboard

![The admin dashboard with counts of rules, subscribers, places and deliveries](docs/screenshots/admin.png)

## Help

Ask questions on [Discord](https://discord.gg/sZfMtXKfTt). Report bugs and suggest features in [Issues](https://github.com/wxnotify/wxnotify/issues).

## Security

Please report security problems privately, as described in the [security policy](SECURITY.md), not in Issues or Discord.

## License

WxNotify is free software, licensed under the GNU General Public License, version 3 or (at your option) any later version (GPL-3.0-or-later). See [LICENSE](LICENSE).

## Develop locally

The development stack is the `compose.yaml` in this folder. It bind-mounts the checkout into the containers, so there is nothing to build for the PHP code itself.

```bash
cp .env.example .env
docker compose up -d
docker compose exec front-end composer install
docker compose exec front-end php artisan key:generate
docker compose exec front-end php artisan migrate --seed
docker compose exec front-end npm install
docker compose exec front-end npm run dev
```

Composer and npm are always run inside the `front-end` container. Run the tests with:

```bash
docker compose exec front-end php artisan test --compact
```

The test suite uses Pest. `CLAUDE.md` and the rules under `.ai/rules` describe the coding conventions this project follows.

## Documentation

- [deploy/README.md](deploy/README.md): self-hosting from the published images.
- [docs/multi-server-deployment.md](docs/multi-server-deployment.md): the four-server layout, firewall, sizing and operations.
- [docs/superpowers/specs](docs/superpowers/specs) and [docs/superpowers/plans](docs/superpowers/plans): design specifications and implementation plans.
