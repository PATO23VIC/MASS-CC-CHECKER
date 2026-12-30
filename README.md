# Little Rhythm

A small, browser-based drum machine. Build a loop on the 16-step grid and play it with synthesized drum sounds.

The page also includes a safe synthetic card test validator. It accepts only a small allowlist of public
payment test numbers and never processes or checks real cards.

## Features

- Four synthesized sounds: kick, snare, closed hi-hat, and clap
- Play, pause, and stop controls with a moving playhead
- Adjustable tempo (70–160 BPM) and master volume
- Clear the pattern or generate a random beat
- Responsive layout for desktop and mobile
- Audio is generated in your browser using the Web Audio API

## Run locally

Serve the project directory with PHP:

```sh
php -S localhost:8000
```

Then open <http://localhost:8000> in a modern browser. Audio starts after pressing Play, in keeping with browser audio policies.

## Telegram bot

The project also exposes a Telegram webhook and a small shared sequencer state API.

For Railway deployment:

1. Create a Railway project from this GitHub repository. It uses the included Dockerfile to run PHP and Apache.
2. In the service's **Settings → Networking**, generate a public domain. In **Variables**, set `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, and `APP_PUBLIC_URL` (the generated HTTPS domain, without a trailing slash).
3. Add a Railway volume mounted at `/data` and set `SEQUENCER_DATA_DIR=/data` so chat patterns and sync tokens persist across deploys. The app keeps this data outside the public web root.
4. Link the local repository to the Railway project, then register the webhook and commands from the repository directory:

```sh
railway run php scripts/register_telegram.php
```

For local development, copy `.env.example` to `.env`, fill in the bot token and webhook secret, and serve the project over HTTPS before registering the webhook.

Available commands:

- `/start` and `/help` show the command menu.
- `/status` shows the pattern, tempo, volume, and web link.
- `/random` generates a random pattern.
- `/clear` clears all steps.
- `/tempo 110` sets the tempo to a value between 70 and 160 BPM.
- `/volume 75` sets the volume to a value between 0 and 100%.
- `/set kick 1,5,9,13` enables steps for an instrument.
- `/toggle kick 5` flips one step between enabled and disabled.
- `/export` returns the current state as JSON.

Open the web link returned by `/status` to edit the same chat-specific pattern in the browser. State is stored in `SEQUENCER_DATA_DIR` when configured; otherwise it is saved outside the project web root under `../data/sequencer/`.
