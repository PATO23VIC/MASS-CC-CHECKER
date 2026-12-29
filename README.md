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

1. Copy `.env.example` to `.env` and set `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, and `APP_PUBLIC_URL`, or export those variables in the PHP process environment.
2. Serve the project over HTTPS.
3. Register the webhook with Telegram:

```sh
curl -X POST "https://api.telegram.org/bot${TELEGRAM_BOT_TOKEN}/setWebhook" \
  -H "Content-Type: application/json" \
  -d "{\"url\":\"https://your-domain.example/webhook.php\",\"secret_token\":\"${TELEGRAM_WEBHOOK_SECRET}\"}"
```

Available commands:

- `/start` and `/help` show the command menu.
- `/status` shows the pattern, tempo, volume, and web link.
- `/random` generates a random pattern.
- `/clear` clears all steps.
- `/tempo 110` sets the tempo to a value between 70 and 160 BPM.
- `/set kick 1,5,9,13` enables steps for an instrument.
- `/export` returns the current state as JSON.

Open the web link returned by `/status` to edit the same chat-specific pattern in the browser. State is stored under `data/sequencer/`; keep that directory writable and excluded from public backups.
