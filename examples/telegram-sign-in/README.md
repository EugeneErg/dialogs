# Sign in on a site by a Telegram bot

[eugene-erg/auths](https://github.com/EugeneErg/auths) proves who has answered, `eugene-erg/dialogs` leads the talk, and
neither knows of the other. The one class that knows both is
[SignInScenario](src/SignIn/SignInScenario.php).

1. The site shows a link to the bot and keeps a secret in a cookie.
2. The bot asks: "Sign in to the site? From: Chrome, 203.0.113.5", with buttons "Yes, it is me" and "No".
3. After "Yes" the browser that has the cookie, and no other, is signed in.

## Run it

Get a token from [@BotFather](https://t.me/BotFather), then in two terminals:

```shell
composer install
TELEGRAM_TOKEN=… php bin/bot.php
TELEGRAM_TOKEN=… TELEGRAM_BOT=your_bot php -S localhost:8000 -t public public/index.php
```

Open http://localhost:8000. `composer check` runs the tests; they need no token.

On a server use HTTPS and a webhook in place of `bin/bot.php`: call `setWebhook` with the address `/telegram` and a
`secret_token`, set the same in `TELEGRAM_WEBHOOK_SECRET`, and call `App::deliver()` every minute.

## What to take from it

- The bot asks before it approves. Without the question, whoever sends a person a link to the bot signs in as them.
- The origin in the question is made of known names only, see [Origin](src/Origin.php): the browser's own words are
  written by the one who may be cheating.
- Groups are ignored: there anybody could press the button.
- [SqliteDialogs](src/SqliteDialogs.php) shows what a storage must do. SQLite has one writer at a time; in PostgreSQL
  lock the chat, `pg_advisory_xact_lock`, and take messages with `FOR UPDATE SKIP LOCKED`.

It is an example: it does not limit how many codes one address asks for, and does not delete old rows.
