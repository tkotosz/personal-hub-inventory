# inventory

What the owner has (sports gear, household appliances, electronics, tools): a
[personal-hub](https://github.com/tkotosz/personal-hub) service built with the
[Turnout](https://turnout.readthedocs.io/) framework. An **item** has its facts (brand, model,
details, serial number, how many, where it is), how it came (bought, a gift), the day it arrived
(a day, a month or only a year), its price, its warranty and return window, and its status: in
use, or gone (returned, sold, given away, thrown out, lost, broken) since a day, with the refund
or the sale's price; what one piece weighs (weighed on the owner's scale, or said by the maker), what the
owner thinks of it in a sentence, and which of its links is its official page. An order is a **purchase** (shop, seller, order number, day, total, link)
with its items and its papers. Each item has a timeline of notes, links and files (receipt,
warranty, manual, photo), and one category from the owner's flat list. Warranties and return windows remind through personal-hub's notifier; every item and every kit is
a search document for personal-hub's search.

A **kit** is a list of what the owner takes along (for bikepacking, for hiking) or of what one bike is
made of: things in groups and, if the owner packs by bag, in bags. Most are items, which are only
pointed to, so a weight is kept once, on the item; others are a few words. A kit can change with
variants (summer, winter), and has a sum of weights for each, carried and worn apart, with how many
things have no weight yet. It is written whole, with the version it was read with (`saveKit`), so
one change never overwrites another.

An **order** is something bought online that has not come yet: the shop, its number, the products,
its parcels and the mails that told of it. A rule of the hub gives each new mail to
`readOrderMail`. One that names no order or parcel is not kept (`OrderWords`); the others wait in the
database until the worker had them read by Claude (Anthropic's API, about 1.5 cents a mail), which
says what happened (ordered, shipped, ready to pick up, delivered, canceled, …) and names the shop,
the numbers, days and products. The mail's text is forgotten then; the order keeps its id, sender
and subject. A mail finds its order by the order's number, the parcel's number, or the shop
(`OrderMatching`); a courier's mail that could belong to several orders, or to none, becomes an
order of its own (a stray), which the owner merges. Once it arrived, the owner puts away what
stays: a purchase with its items, and the order is closed. Orders can be added by hand too.

- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`): an item's and a purchase's page,
  items by category, status, location and words, deleted items, purchases, categories, locations,
  warranties ending, spending by category or year (per currency, never converted); creating
  purchases with their items, changing, marking gone, notes, links, files, categories,
  deleting and restoring; the kits; the orders on their way (above).
- **Events** (CloudEvents through the outbox): `inventory.item.*`, `inventory.purchase.*`,
  `inventory.kit.*` (`created`, `updated`, `deleted`),
  `inventory.order.*` (`created`, `updated`, `arrived`, `closed`, `reopened`, `merged`; thin, the
  id), `inventory.orderMail.settled` (a mail its order holds, by its id in the mailbox: a rule can
  archive it; not while the order needs a look), `inventory.notification.requested` (contract/notifications.md), `inventory.searchDocument.*`
  and `inventory.searchReindex.completed` (contract/search.md); it consumes
  `search.reindex.requested`.
- **The worker** sends the outbox and handles events, sends the reminders due every minute
  (a warranty 30 and 7 days before it runs out, a return window 2 days before and on its last day,
  at 09:00), has the waiting mails about orders read (at most 10 a minute) and tells what is due of
  the orders (ready to pick up, the day before it goes back, delivered, late, canceled:
  `OrderAlerts`), tells once when the mails cannot be read (at once without credit or a key that
  works, else after 3 hours: `ReadingStop`), and purges items deleted more than 30 days ago once a day.
- **Files** are not handled here: the admin app (or Claude, through files' tools) puts them in the
  files service, at `inventory/<item id>/<name>` or `inventory/purchases/<purchase id>/<name>`, or
  leaves one where it is (the inbox); the service records it with its role.
- **Tools for Claude** in `mcp-tools/admin.graphql` (`inventory_find`, `inventory_add_purchase`, …);
  `GET /health`, `GET /metrics` (`inventory_outbox_pending`, `inventory_items_in_use`,
  `inventory_order_mails_waiting`: it does not drain when Claude cannot be asked, and the worker's log
  says why).
- **Settings**: `INVENTORY_TIME_ZONE` (days and reminders, `Europe/Budapest` by default),
  `INVENTORY_CURRENCY` (an amount given without a currency, `HUF` by default).
- **The Anthropic key** comes from personal-hub's connections service (`public/connections.yaml`): the
  owner enters it on the admin app's Connections screen and grants it to inventory. Without it the
  mails wait and everything else works. The model, the instructions and the shape of the answer:
  `src/Infrastructure/Claude/`.
- **Money** is kept in minor units with its ISO 4217 currency, written in the API as a decimal
  string (`"412300.00"`: GraphQL's `Int` stops at 2 147 483 647).

## Working on it

```sh
make test      # Behat and PHPUnit, with a PostgreSQL of their own
make lint      # PHPStan (level max, the layers) and PHPCS
make dev-down  # stop their PostgreSQL
```

The standalone checks use the Compose project `personal-hub-inventory-dev` and port
`127.0.0.1:58901`. In personal-hub, `make contract-verify` checks the running service with the
others.

They need only Docker. To run a checkout on a local personal-hub: `make dev service=inventory` there; its
`make contract-verify` checks the service with the others.

## The image

`tkotosz/personal-hub-inventory:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`, `/mcp-tools/admin.graphql`, `/connections.yaml`, `/health`, `/metrics`.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` |
| `INVENTORY_TIME_ZONE` | Whose days the reminders follow |
| `INVENTORY_CURRENCY` | The currency of an amount given without one |
| `SERVICE_TOKEN` | Its identity towards the connections service |
| `CONNECTIONS_URL` | The connections service, `http://connections:8080` by default |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running: sends the events, takes the ones it listens to, runs the scheduled jobs |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `inventory-traces` on the hub.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver, the event handler
or the worker) is kept as a file in `var/traces/`, on the volume `inventory-traces`
(it lasts across versions). Only the
failed runs, without values (requests and data may be personal): what ran, on which rail, how
long, and what threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`); so does its span in
the monitoring (`turnout.run_id`): every run and each of its stages is a span
(`tkotosz/turnout-opentelemetry`), nested in the request's or the event's span. The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from where it runs (personal-hub's
`bin/run-fetch inventory <run id>` does, and prints the folder), then, here, on the host:

```sh
vendor/bin/turnout view --traces <that folder>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces <that folder>   # as text
```

In a running container: `vendor/bin/turnout runs --failed`.

## Made from the starter

Made from `personal-hub-turnout-starter`, the example replaced.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/` (and
`Views/`, what the pages and lists read), `src/Infrastructure/` (PostgreSQL, in memory, Claude), and the
ways in: `src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`, `worker:run`) and
`src/Presentation/Events/`. The five kinds of tests: `features/` (Behat: the business rules, one
feature per part), `tests/Unit/` (money, partial dates, reminders, an update's fields, finding a mail's order),
`tests/Ports/` (GraphQL and the events' way in), `tests/Contract/` (the stores, in memory and
PostgreSQL, search documents included), `tests/Adapters/` (Claude's reader against stand-ins), `tests/EndToEnd/` (the contract's endpoints, GraphQL,
the tool file against the schema); the layers and the conventions in
`tests/Architecture/`.
