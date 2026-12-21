# CrashCollective

CrashCollective is a website and API for Elite Dangerous players to manage and share bookmarks from the EDRhinoSpotter EDMC plugin.

The project uses CakePHP 5, Vue 3, TypeScript, and Vite. Design and delivery planning are complete. Implementation is in progress.

## Run from source

Use PHP 8.4.1 or newer, Node.js 20.19+ or 22.12+, and a PHP installation
with PDO SQLite.

Install the PHP and frontend dependencies:

```bash
composer install
npm ci
```

Copy `config/.env.example` to `config/.env` for local development. Set
`DEVELOPMENT_ACCOUNT_EMAIL`, `DEVELOPMENT_COMMANDER_DISPLAY_NAME`, and
`DEVELOPMENT_PLUGIN_KEY` before you start the application. Keep the file outside
source control. The startup command creates or updates the development account.
Development access is enabled only in debug mode.

For a machine-local seed, copy
`config/Seeds/DevelopmentAccountSeed.php.example` to
`config/Seeds/DevelopmentAccountSeed.php` and set the account values. The local
seed is ignored by Git. When the seed creates the only development account,
the browser uses it automatically in debug mode. Run it with:

```bash
bin/cake seeds run DevelopmentAccountSeed
```

Prepare persistent state once, build the SPA, and start CakePHP:

```bash
bin/cake startup
npm run build
bin/cake server
```

Run `bin/cake startup` from the startup process before starting any web
workers. Do not run it in each web worker. The command aborts when a database
migration fails.

Open `http://localhost:8765`. The browser API smoke endpoint is
`http://localhost:8765/api/v1/smoke`. RhinoSpotter uploads use
`http://localhost:8765/submit`.

Open the local Swagger UI at `http://localhost:8765/api/docs`. The OpenAPI
document is available at `http://localhost:8765/api/openapi.json`.

## Test

```bash
composer test
npm run check
npm run build
```

## Project documents

- [Project overview and phases](docs/project-overview.md)
- [Functional requirements](docs/requirements.md)
- [Design documentation](docs/design.md)
