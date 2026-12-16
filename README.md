# inventory

What the owner has (sports gear, household appliances, electronics, tools): a
[personal-hub](https://github.com/tkotosz/personal-hub) service built with the
[Turnout](https://turnout.readthedocs.io/) framework. An **item** has its facts (brand, model,
details, serial number, how many, where it is), how it came (bought, a gift), the day it arrived
(a day, a month or only a year), its price, its warranty and return window, and its status: in
use, or gone (returned, sold, given away, thrown out, lost, broken) since a day, with the refund
or the sale's price. An order is a **purchase** (shop, seller, order number, day, total, link)
with its items and its papers. Each item has a timeline of notes, links and files (receipt,
warranty, manual, photo), one category from the owner's flat list, and links to matters in
`matters`. Warranties and return windows remind through personal-hub's notifier; every item is
a search document for personal-hub's search.

- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`): an item's and a purchase's page,
  items by category, status, location and words, deleted items, purchases, categories, locations,
  warranties ending, spending by category or year (per currency, never converted); creating
  purchases with their items, changing, marking gone, notes, links, files, links to matters,
  categories, deleting and restoring. It also adds `inventoryItems` to matters' `Matter` entity
  (matters' own `items` is its timeline): the gateway answers
  `matter { title inventoryItems { name } }` from both services.
- **Events** (CloudEvents through the outbox): `inventory.item.*`, `inventory.purchase.*`,
  `inventory.notification.requested` (contract/notifications.md), `inventory.searchDocument.*`
  and `inventory.searchReindex.completed` (contract/search.md); it consumes
  `search.reindex.requested`.
- **The worker** sends the outbox and handles events, sends the reminders due every minute
  (a warranty 30 and 7 days before it runs out, a return window 2 days before and on its last day,
  at 09:00), and purges items deleted more than 30 days ago once a day.
- **Files** are not handled here: the admin app (or Claude, through files' tools) puts them in the
  files service, at `inventory/<item id>/<name>` or `inventory/purchases/<purchase id>/<name>`, or
  leaves one where it is (the inbox); the service records it with its role.
- **Tools for Claude** in `mcp-tools/admin.graphql` (`inventory_find`, `inventory_add_purchase`, …);
  `GET /health`, `GET /metrics` (`inventory_outbox_pending`, `inventory_items_in_use`).
- **Settings**: `INVENTORY_TIME_ZONE` (days and reminders, `Europe/Budapest` by default),
  `INVENTORY_CURRENCY` (an amount given without a currency, `HUF` by default).
- **Money** is kept in minor units with its ISO 4217 currency, written in the API as a decimal
  string (`"412300.00"`: GraphQL's `Int` stops at 2 147 483 647).

## Running it

```sh
make test      # Behat and PHPUnit in a container, against a PostgreSQL of its own (no platform needed)
make lint      # PHPStan (level max, the layers) and PHPCS
make dev-down  # stop that PostgreSQL

make up        # beside personal-hub (../personal-hub, `make up` there): .env.docker with its database
               # and broker user (bin/add-service), build, start, compose the gateways' schemas
make down
```

The standalone checks use the Compose project `personal-hub-inventory-dev` and port
`127.0.0.1:58901`. In personal-hub, `make contract-verify` checks the running service with the
others.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver, the event handler
or the worker) is kept as a file in `var/traces/`, on the volume `inventory-traces`
(`compose.yaml`; it lasts across deploys, in `/opt/services/inventory` on the server too). Only the
failed runs, without values (requests and data may be personal): what ran, on which rail, how
long, and what threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`); so does its span in
the monitoring (`turnout.run_id`): every run and each of its stages is a span
(`tkotosz/turnout-opentelemetry`), nested in the request's or the event's span. The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch <service> <run id>` copies them into its `var/runs/<service>/`), then, here, on
the host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/inventory   # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/inventory   # as text
```

Locally (`make up`) the runs stay in the local volume: `docker compose --env-file .env.docker exec
inventory vendor/bin/turnout runs --failed`.

## Deploying

`make deploy` deploys the latest commit on GitHub's `main` to the server, as activities does: it
waits for that commit's image on Docker Hub (GitHub Actions builds `tkotosz/personal-hub-inventory:<commit>`
on every push to main, and the deploy starts the build when the commit has none, as after a
Dependabot auto-merge), creates the service's database, broker user and service token on the
first deploy (`bin/add-service`), copies `compose.yaml` to `/opt/services/inventory/`, starts it on the
platform's network and composes the gateways' schemas. It reads the server's address and the
deploy key from personal-hub's `.env.production` (`PLATFORM_DIR`, default `../personal-hub`) and
needs `gh` logged in. `DRY_RUN=1 bin/deploy` prints what would run on the server instead.
Before anything changes on the server, personal-hub's `bin/schema-check` has the schema registry
check the commit's `schema/` and `mcp-tools/` files against the live APIs, and a refusal (a breaking
change, or one that breaks a tool or a public operation) stops the deploy; `ACCEPT_BREAKING=1 make
deploy` lets breaking changes through on purpose.

The settings are in `/opt/services/inventory/.env` on the server: `DATABASE_URL`,
`MESSAGE_BROKER_URL` and `SERVICE_TOKEN`, written by the platform's `bin/add-service`.

## Made from the starter

Made from `personal-hub-turnout-starter` (`bin/rename inventory`), the example replaced.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/` (and
`Views/`, what the pages and lists read), `src/Infrastructure/` (PostgreSQL, in memory), and the
ways in: `src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`, `worker:run`) and
`src/Presentation/Events/`. The five kinds of tests: `features/` (Behat: the business rules, one
feature per part), `tests/Unit/` (money, partial dates, reminders, an update's fields),
`tests/Ports/` (GraphQL and the events' way in), `tests/Contract/` (the store, in memory and
PostgreSQL, search documents included), `tests/EndToEnd/` (the contract's endpoints, GraphQL,
matters' entity, the tool file against the schema); the layers and the conventions in
`tests/Architecture/`.
