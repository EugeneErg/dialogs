# The same failures for three libraries

One talk, "How many? City? Order 2 to Paris? [Yes] Ordered", is written for this library, ChatFlow and Nutgram, each as its
own documentation advises. A fake Telegram fails in the same places for all of them and, like the real one, repeats an
update until the webhook answers 200.

```shell
python3 bench/run.py              # all, about a minute and a half
python3 bench/run.py ours tap     # one library, one case
```

It needs Linux, Docker and Composer, and runs the code of those libraries in a container.

24 December 2026, PHP 8.4: dialogs 0.3.1 with dialogs-telegram 0.1.0, chatflowphp/core 2.1.0 with telegram 2.2.0,
nutgram 5.0.7.

| Case | dialogs | ChatFlow | Nutgram |
|---|---|---|---|
| nothing fails | yes | yes | yes |
| an answer comes twice | yes | no: "2" becomes the city too | no: the same |
| a press comes twice | yes | yes | yes |
| a double tap on "Yes" | 10 of 10 | 10 of 10 | 0 of 10: two orders |
| two messages at once | 10 of 10 | 10 of 10 | 0 of 10: one is lost |
| Telegram answers 502 to a question | yes | no: the question never comes | yes |
| 502 to the last word | yes | no: ordered, but the person does not know | no: two orders |
| the process is killed at a question | 3 of 3 | 0 of 3: "2" becomes the city too | 3 of 3 |
| "Yes" under a question of an old talk | yes | no: confirms the new order | no: the same |

What to keep in mind:

- We chose the cases, and we chose what this library was made for. What the others do better is not here: ready storages,
  many messengers, an album as one event.
- An application may close some of these holes by itself: remember the ids of updates, or put the number of an order into
  the button. The bots here do only what the documentation shows.
- After a failure this library sends again by `Outbox::deliver()`, which works by the clock: the person waits up to a
  minute. Nutgram asks again at once.
- "Two messages at once" are 20 milliseconds apart.
