# inventory

What the owner has (sports gear, household appliances, electronics, tools): a
[personal-hub](https://github.com/tkotosz/personal-hub) service built with the
[Turnout](https://turnout.readthedocs.io/) framework. An **item** has its facts (brand, model,
details, serial number, how many, where it is), how it came (bought, a gift), the day it arrived
(a day, a month or only a year), its price, its warranty and return window, and its status: in
use, or gone (returned, sold, given away, thrown out, lost, broken) since a day, with the refund
or the sale's price; what one piece weighs (weighed on the owner's scale, or said by the maker), what the
owner thinks of it in a sentence, which of its links is its official page (with no user name or password in its
address), and which of its photos visitors of the owner's site see. An order is a **purchase** (shop, seller, order number, day, total, link)
with its items and its papers. Each item has a timeline of notes, links and files (receipt,
warranty, manual, photo), and one category from the owner's flat list. Warranties and return windows remind through personal-hub's notifier; every item and every kit is
a search document for personal-hub's search.

A **kit** is a list of what the owner takes along (for bikepacking, for hiking) or of what one bike is
made of: things in groups and, if the owner packs by bag, in bags. Most are items, which are only
pointed to, so a weight is kept once, on the item; others are a few words. A kit can change with
variants (summer, winter), and has a sum of weights for each, carried and worn apart, with how many
things have no weight yet. It is written whole, with the version it was read with (`saveKit`), so
one change never overwrites another. It can have a photo or two of it all packed, with the outline of each
bag (`setKitPhotos`), and it can be shown on the owner's public site ("On the owner's site").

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
- **For visitors of the owner's site**: public GraphQL at `/graphql/public` (`schema/public.graphql`), asked by
  the hub's gateway for visitors, and the only thing here that is reached from outside, `GET /gear/<name>/small`
  and `/large` (WebP). See "On the owner's site".
- **Events** (CloudEvents through the outbox): `inventory.item.*`, `inventory.purchase.*`,
  `inventory.kit.*` (`created`, `updated`, `deleted`),
  `inventory.order.*` (`created`, `updated`, `arrived`, `closed`, `reopened`, `merged`; thin, the
  id), `inventory.orderMail.settled` (a mail its order holds, by its id in the mailbox: a rule can
  archive it; not while the order needs a look), `inventory.notification.requested` (contract/notifications.md), `inventory.searchDocument.*`
  and `inventory.searchReindex.completed` (contract/search.md); it consumes
  `search.reindex.requested`, and `files.file.updated`, `.moved`, `.deleted`, `.restored` and `.purged`
  (contract/files.md): a picture of the owner's site goes with the file it was made of.
- **The worker** sends the outbox and handles events, sends the reminders due every minute
  (a warranty 30 and 7 days before it runs out, a return window 2 days before and on its last day,
  at 09:00), has the waiting mails about orders read (at most 10 a minute) and tells what is due of
  the orders (ready to pick up, the day before it goes back, delivered, late, canceled:
  `OrderAlerts`), tells once when the mails cannot be read (at once without credit or a key that
  works, else after 3 hours: `ReadingStop`), makes the missing pictures of the owner's site (at most 20 a
  minute), and at its start and once a day makes the site's copies anew and purges items deleted more than 30 days ago.
- **Files** are not kept here: the admin app (or Claude, through files' tools) puts them in the
  files service, at `inventory/<item id>/<name>`, `inventory/purchases/<purchase id>/<name>` or
  `inventory/kits/<kit id>/<name>`, or leaves one where it is (the inbox); the service records it with
  its role. A kit's photo has to be in `inventory/`. The service reads only photos of what is on the owner's
  site, and may read only those in `inventory/`: an item's photo left in the inbox never gets a picture there.
- **Tools for Claude** in `mcp-tools/admin.graphql` (`inventory_find`, `inventory_add_purchase`, …);
  `GET /health`, `GET /metrics` (`inventory_outbox_pending`, `inventory_items_in_use`,
  `inventory_order_mails_waiting`: it does not drain when Claude cannot be asked, and the worker's log
  says why; `inventory_kits_on_site`).
- **Settings**: `INVENTORY_TIME_ZONE` (days and reminders, `Europe/Budapest` by default),
  `INVENTORY_CURRENCY` (an amount given without a currency, `HUF` by default).
- **The Anthropic key** comes from personal-hub's connections service (`public/connections.yaml`): the
  owner enters it on the admin app's Connections screen and grants it to inventory. Without it the
  mails wait and everything else works. The model, the instructions and the shape of the answer:
  `src/Infrastructure/Claude/`.
- **Money** is kept in minor units with its ISO 4217 currency, written in the API as a decimal
  string (`"412300.00"`: GraphQL's `Int` stops at 2 147 483 647).

## On the owner's site

Each kit has a switch, off at first: `showKitOnSite` puts it on the owner's public site at `/gear/<slug>`,
`takeKitOffSite` takes it off at once, with its pictures. Anyone can read it there.

- **Visitors get a copy**, named field by field in `KitCopies` and once more in `KitCopiesTest`: the kit's name, text,
  facts, variants, groups and bags with their sums; of a thing its name, brand, model, weight and who says it, how many,
  which part, its bag and variant, whether it is worn, what the owner thinks of it (`about`), its official page and the
  photo the owner chose for visitors; the kit's photos with the outlines of its bags.
- **Never in it:** prices, shops, order and serial numbers, where a thing is, its details, its warranty, notes (also a
  line's), days, categories, files' names, ids of the hub. The kit's name, text and facts are shown as they are written.
- **The photo of a thing is chosen:** `chooseSitePhoto` says which of its photos visitors see (`Item.sitePhoto`), none at
  first. A photo that is added never goes out by itself, and when the chosen one is taken off the item, no other takes
  its place. Another change of the item made at the same moment never brings a photo back that was taken away.
  `Item.picture`, its first photo, is only for the owner.
- **Private lines** are left out with no word of them: no number. What is gone (sold, broken, ...) or in the trash is
  left out the same way, and so is a group, a bag or a variant that has only such things, and a bag that is such an
  item itself. A bag in words is also left out when a private line has its name; an item of its name that is gone
  changes nothing, as the bag may be another one.
- **Each line is private for itself.** The same thing in another line or kit is shown. `privateElsewhere` of a kit names
  the items visitors can see in it though a line somewhere says they are private, so that the owner can be warned;
  nothing is refused. Things in words are not compared.
- **The copy follows at once:** it is made anew in the same transaction as every change of a kit, an item or an item's
  links and photos (`SiteCopies`). All copies are made together, as they name each other: a bike's kit says which kits
  take the bike along, and a line with the bike leads to the bike's kit. The worker makes them anew at its start and once
  a day too: a version before this one changes kits without them, and the next one may have other fields.
- **A kit with nothing left to show** (only private things, or its bike was sold) is not there for visitors until there
  is something again. `site.isShown` says so.
- **Addresses** are made from the name, or given. One a kit had before leads to it (`publicKit` answers with the slug it
  has now), and no other kit gets it, not even when the kit is deleted.
- **Pictures** are WebP of at most 400 and 1600 pixels, without what a camera writes into a photo. The worker makes
  them, usually within a minute, and keeps them in the database. Until then a thing has no picture, and a kit's photo is
  left out. Their names are 32 hexadecimal characters nobody can guess, others each time a kit is put on the site. A
  file that cannot be read is tried again after a day; the worker's log names it. When a file is replaced, moved or
  deleted in the files service, its picture is gone as soon as the worker has the event, and made again from what is
  there now, if it is still in `inventory/`. A file replaced while a version before this one ran was missed: take the kit
  off the site and put it on again.
- **The public API and the pictures** read only the tables `site_kits`, `site_kit_slugs` and `site_kit_pictures`. What can
  be no address of a kit is answered without asking them.
- **Costs at the gateway:** a whole kit is 1,434 of the 5,000 a query may cost (`PublicGraphQLTest`).

What personal-hub has to give it: the label `personal-hub.subgraph.public: http://inventory:8080/graphql/public`, the
five `files.file.*` events above in the label `personal-hub.events.consumes`,
`SITE_BASE_URL` for the server and the worker, and on the site's address a route for the pictures only, with a rate
limit: exactly ``^/gear/[0-9a-f]{32}/(small|large)$``, as `/gear/<slug>` is a page of the site.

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

`tkotosz/personal-hub-inventory:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`, `/graphql/public`, `/mcp-tools/admin.graphql`, `/connections.yaml`, `/health`, `/metrics` on
the hub's network, and `/gear/<name>/<small or large>` on the address of the owner's site. It has vips for the pictures.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` |
| `INVENTORY_TIME_ZONE` | Whose days the reminders follow |
| `INVENTORY_CURRENCY` | The currency of an amount given without one |
| `SERVICE_TOKEN` | Its identity towards the connections and the files service |
| `CONNECTIONS_URL` | The connections service, `http://connections:8080` by default |
| `FILES_URL` | The files service, `http://files:8080` by default |
| `SITE_BASE_URL` | The owner's public site, such as `https://example.org`. Empty: the hub has none, and `showKitOnSite` answers `NO_SITE` |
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
`Views/`, what the pages and lists read), `src/Infrastructure/` (PostgreSQL, in memory, Claude, the hub's files, vips), and the
ways in: `src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`, `worker:run`) and
`src/Presentation/Events/`. The five kinds of tests: `features/` (Behat: the business rules, one
feature per part), `tests/Unit/` (money, partial dates, reminders, an update's fields, finding a mail's order, what visitors of the site get),
`tests/Ports/` (GraphQL and the events' way in), `tests/Contract/` (the stores, in memory and
PostgreSQL, search documents included), `tests/Adapters/` (Claude's reader and the hub's files against stand-ins, pictures with
the real vips), `tests/EndToEnd/` (the contract's endpoints, GraphQL,
the tool file against the schema); the layers and the conventions in
`tests/Architecture/`.
