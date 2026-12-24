# dialogs

Scripted dialogs with people in messengers, for PHP 8.3+: an order, a survey, a booking, a confirmation. A scenario is a
class whose methods are answers. The package remembers where everybody has stopped, understands which question is
answered, sends in order and again after a failure, and hears silence. It knows nothing of any messenger, framework or
database.

```shell
composer require eugene-erg/dialogs
```

Until 1.0 a minor version may change what is public. 0.3 is written anew and does not read the dialogs of 0.2.

## A scenario

```php
#[Scenario('pizza')]
final readonly class PizzaScenario
{
    public function start(PizzaStart $start): AskSize
    {
        return new AskSize($start->pizza);
    }

    public function size(AskSize $step, Size $size): AskAddress
    {
        return new AskAddress($step->pizza, $size);
    }

    public function address(AskAddress $step, string $address): Ordered|Repeat
    {
        return strlen($address) < 5 ? new Repeat('Is it a real address?') : new Ordered($step->pizza, $address);
    }

    public function silence(AskAddress|AskSize $step, Silence $silence): Abandoned
    {
        return new Abandoned();
    }
}
```

A method takes a **step** and an answer, and gives what comes next: another step, `Repeat`, `Back`, a start of another
scenario, or a **result**, the end. The types are the whole scheme: a method that is missing, an answer nobody waits
for, a step without a way out are found when the application starts, all at once.

A step is a question and all that is known by the time it is asked:

```php
#[Step('pizza.size')]
#[RemindAfter('PT1H')]
final readonly class AskSize implements StepInterface
{
    public function __construct(public int $pizza)
    {
    }

    public function message(): Message
    {
        return Message::text('What size?')->choices(...Size::cases());
    }
}
```

`Size` is an enum with labels. The person may press a button, write its number or its text: the method gets a `Size`.

## Running it

```php
$engine = new Engine(new Scenarios([PizzaScenario::class]), $storage, $clock, $router);
$outbox = new Outbox($engine, $storage, ['telegram' => $telegram], $clock);

// a webhook
foreach ($receiver->read($request) as $message) {
    $outcome = $engine->receive($message);
    $outbox->answer($message);

    if ($outcome->result instanceof Ordered) {
        // …
    }
}

// the application speaks first
$engine->start(new Chat('telegram', $chatId), new PizzaStart(7), $person);

// something has happened: the scenario has a method for OrderPaid
$engine->signal($dialogId, new OrderPaid(7));

// every minute: silence, and what a failure has left
$engine->tick();
$outbox->deliver();
```

The application gives a storage, `StorageInterface` and `OutboxStorageInterface`, and a `ChannelInterface` for each
messenger. The channel only sends: buttons that do not fit become a numbered list, a long text goes in parts.

## Testing it

```php
Talk::with(new PizzaScenario())
    ->start(new PizzaStart(7))
    ->press(Size::Big)
    ->say('Main street, 5')
    ->assertResult(new Ordered(7, 'Main street, 5'));

// presses every button, is silent, does not get messages, and finds dead ends
$found = Explorer::of(new PizzaScenario())
    ->answers(AskAddress::class, 'no', 'Main street, 5')
    ->explore(new PizzaStart(7));
```

`StoragePromises` holds the tests of a storage, with four processes at the same moment. `StepsPromises` fails before you
deploy a version that cannot read the dialogs people have begun.

## What else

- **Texts in the language of the person**: a `Phrase` in place of a string.
- **A model may understand**, "the bigger one" is `Size::Big`, but only the scenario decides. `#[ExactAnswer]` keeps it
  away from a consent, `#[Sensitive]` from a secret.
- **Links that begin a prepared dialog**, a journal of the talk, deletion of the data of a person.

## What to know

- **A message may come twice, but is never lost in silence**: when the process dies between the sending and the mark
  of it.
- **Methods of a scenario run in the transaction.** What they write to the same database is saved with the dialog. Do
  what is slow or cannot be undone after `receive()`, and tell the dialog by `signal()`.
- **Names in `#[Step]` and `#[Result]` live in the database.** A class may be renamed, a name may not.

The scenario is in [tests/Support/Pizza](https://github.com/EugeneErg/dialogs/tree/v0.3.0/tests/Support/Pizza), a little
longer; a bot that works, with a storage in SQLite and a channel for Telegram, is in
[examples/telegram-sign-in](examples/telegram-sign-in). Why it is made so is in
[the specification](https://github.com/EugeneErg/dialogs/blob/main/docs/specification.md) (in Russian).
