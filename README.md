# dialogs

> **This page is about 0.2, the released version.** The library is being written anew for 0.3: the code in `main` is not
> finished and works in another way. What it will be is in
> [the specification](https://github.com/EugeneErg/dialogs/blob/main/docs/specification.md) (in Russian).

Scripted dialogs with people in messengers, for PHP 8.3+: an order, a survey, a confirmation. You write the script; the
package remembers where everybody has stopped, handles replies to earlier questions, and loses no message. It knows
nothing of any messenger, framework or database.

```shell
composer require eugene-erg/dialogs
```

Until 1.0 a minor version may change what is public.

## A scenario

A dialog stands on a **step**, a question with its data. An answer moves it along a **transition**: `Ask` the next step,
`Finish`, or `SwitchTo` another scenario.

```php
final readonly class PizzaScenario implements ScenarioInterface
{
    public static function steps(): array
    {
        return ['size' => AskSize::class, 'address' => AskAddress::class, 'bye' => Bye::class];
    }

    public function start(Chat $chat, array $context): Transition
    {
        return new Ask(new AskSize());
    }

    public function answer(Turn $turn): Transition
    {
        $text = $turn->message->text ?? '';

        if ($turn->step instanceof AskAddress) {
            return new Finish(['size' => $turn->step->size, 'address' => $text], new Bye());
        }

        return in_array($text, ['30', '40'], true) ? new Ask(new AskAddress($text)) : new Ask(new AskSize());
    }
}
```

A step holds data, not a text: `ChannelInterface` makes a text and buttons out of it, its own for every messenger. The
whole scenario is in [tests/Support/Pizza](https://github.com/EugeneErg/dialogs/tree/v0.2.0/tests/Support/Pizza); a bot that works, with a storage in SQLite and a
channel for Telegram, is in [examples/telegram-sign-in](examples/telegram-sign-in).

## Running it

```php
$scenarios = new Scenarios(['pizza' => new PizzaScenario()]);
$engine = new Engine($scenarios, $storage, $router, $clock);
$outbox = new Outbox($storage, $scenarios, ['telegram' => $telegram], $clock);

// a webhook, once you have checked that it comes from the messenger
$outcome = $engine->receive(new IncomingMessage(new Chat('telegram', $chatId), $messageId, $sentAt, $text, $replyTo));
$outbox->deliver($chat);

if ($outcome->status === OutcomeStatus::Finished) {
    $outcome->dialog->result; // ['size' => '40', 'address' => …]
}

// the application speaks first
$engine->start($chat, new Start('pizza', ['source' => 'site']));

// every minute: sends what a failure has left
$outbox->deliver();
```

## Where a message goes

1. It has come before: nowhere, `Duplicate`.
2. `RouterInterface::command()` starts a scenario for it: "/order". The other dialogs of the chat are cancelled, or wait
   if the `Start` is `parallel`.
3. It replies to a question of an active dialog, or presses its button: to that dialog. `Turn::$isCurrent` is false when
   the question is not the last one.
4. To the last dialog of the chat, unless a day has passed since its question.
5. `RouterInterface::fallback()` starts a scenario for it.
6. Nowhere, `Ignored`.

## What to know

- **`DialogStorageInterface` is where correctness lives.** `atomically()` is a transaction with a lock of the chat; `(chat,
  message id)` is unique; `lease()` gives a message to one worker only.
- **Check your storage.** It is easy to write almost right: `Testing\DialogStoragePromises` holds the tests of what both
  interfaces of the storage promise for PHPUnit, use the trait in a test of your own. What two processes do at the same
  moment it cannot check: try that by yourself.
- **A message may be sent twice, but is never lost**: when the process dies between the sending and the mark of it.
- **`start()` and `answer()` run in the transaction.** What they write to the same database is saved with the dialog. Do
  what cannot be undone after `receive()`, by the result.
- **Names of steps live as long as dialogs on them.** Keep an old step in `steps()` until its dialogs are over.
