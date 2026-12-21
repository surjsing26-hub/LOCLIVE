# LocLive

<p align="center">
  <img src="lib/imgs/loclive-logo.svg" alt="LocLive logo" width="200">
</p>

LocLive is a Linux CLI utility for authorized testing of page-load telemetry. Its launchers can process visitor IP addresses and browser geolocation records, print received data in the terminal, and save records locally in `saved.ip.txt` and `saved_locations/`. Browser geolocation requires the participant's browser permission; a page request can still reveal an IP address. Clearly disclose collection and obtain explicit consent before use. Treat saved records as sensitive and remove them when no longer needed.

The classic launcher, `loclive-classic.sh`, displays an authorized-use and consent reminder in its terminal banner. This is informational only; it does not enforce consent or restrict access to published pages.

## Credits

All credit: [surjsing26-hub](https://github.com/surjsing26-hub)

## UI preview

<p align="center">
  <img src="lib/imgs/loclive-ui-preview.svg" alt="LocLive UI preview" width="800">
</p>

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/surjsing26-hub/LOCLIVE.git
```

### 2. Enter the project directory

```bash
cd LOCLIVE
```

### 3. Start LOCLIVE

```bash
chmod +x loclive.sh
./loclive.sh
```

### Automatic setup

When `loclive.sh` starts, it checks for PHP CLI, curl, `ss`, and Cloudflare Tunnel, installing anything missing. On Debian/Kali/Ubuntu, setup installs PHP CLI, curl, CA certificates, `iproute2`, and Cloudflare Tunnel. It may ask for your `sudo` password and add Cloudflare's apt package source.

LOCLIVE then starts the local PHP server, publishes it through Cloudflare Tunnel, displays the public HTTPS URL, and opens the terminal dashboard. There is no separate install command or Cloudflare menu option. Press `Ctrl+C` to stop publishing and the dashboard.

The public URL is accessible to anyone who has it. Only publish content intended for public access. On non-Debian-based distributions, install PHP CLI, curl, `ss` (usually provided by `iproute2`), and `cloudflared` manually before running `loclive.sh`.

## Optional web dashboard

Set a password for the protected dashboard and start PHP's local server from the project root:

```bash
export PAGE_TRACKER_PASSWORD='use-a-long-unique-password'
php -S 127.0.0.1:8000 -t .
```

Open `http://127.0.0.1:8000/loclive/live.php` and sign in with username `owner` and the password you set. Do not expose the dashboard publicly without an access-control layer.

## Publishing options

Normal startup publishes the site automatically. To run only the website and tunnel without the terminal dashboard, use:

```bash
./loclive.sh publish
```

Set `LOCLIVE_PORT` to choose a different local port, for example `LOCLIVE_PORT=8081 ./loclive.sh`. Press `Ctrl+C` to stop publishing.

The tunnel does not add authentication to the site. Keep the protected dashboard behind its access-control layer.

Pages that should contribute to the aggregate counter must include `loclive/tracker.php` and call `recordPageView()` after an explicit page load. The example `loclive/index.php` expects an optional `cams.php` file in the project root.

For the video player, the project-root `cams.php` file must return a configuration array with an HTTPS `video_url`:

```php
<?php
return array(
    'video_url' => 'https://video.example.com/embed/your-video-id',
);
```

Only valid HTTPS URLs are accepted. Use a provider's embeddable player URL; a regular watch-page URL may not allow embedding.

## Proposed consent-based sharing flow

The following is a design sketch, not an implemented LocLive feature. Location and screen sharing must start only after the participant explicitly chooses to share and grants the browser's permission. A Cloudflare Tunnel only exposes the local web server; it does not grant access to a participant's device.

```text
LOCLIVE TOOL
     |
Local PHP Server
     |
Cloudflare Tunnel
     |
Public URL
     |
Participant Browser
     |
  +--+------------------+
  |                     |
Location Sharing    Screen Sharing
GPS Permission      Screen Permission
  |                     |
  +----------+----------+
             |
      LOCLIVE Dashboard
```

The web dashboard shows page-load totals and timestamps; the terminal launchers separately process IP and location records. This proposed flow is not implemented, and the current dashboard does not display location or screen data.

## Project layout

```text
LOCLIVE/
├── lib/
│   ├── auto_publish.sh
│   ├── publish.sh
│   └── imgs/
│       ├── loclive-logo.svg
│       └── loclive-ui-preview.svg
├── loclive/
│   ├── index.php
│   ├── live.php
│   ├── loclive-cli.php
│   └── tracker.php
├── install.sh
├── loclive.sh
└── README.md
```
