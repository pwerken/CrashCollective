# CrashCollective

CrashCollective is a website and API for Elite Dangerous players to manage and share bookmarks from the EDRhinoSpotter EDMC plugin.

The project uses CakePHP 5, Vue 3, TypeScript, and Vite. Design and delivery planning are complete. Implementation is in progress.

## Run from source

Use PHP 8.4.1 or newer, Node.js 20.19+ or 22.12+, and a PHP installation
with PDO SQLite.

Install the PHP and frontend dependencies:

```bash
composer install
```

The Composer install hook runs `npm ci` when development dependencies are
enabled. Production installs that use `composer install --no-dev` skip the
frontend dependency install.

Copy `config/.env.example` to `config/.env` for local development. Keep the file
outside source control. Configure the Frontier client ID, callback origin, and
security salt before you start the application.

Start local development with fresh demo data:

```bash
make run
```

This command runs startup migrations, forces the `DevelopmentData` seed, builds
the SPA, and starts CakePHP. The startup command aborts when a database
migration fails.

Open `http://localhost:8765`. The browser API smoke endpoint is
`http://localhost:8765/api/v1/smoke`. RhinoSpotter uploads use
`http://localhost:8765/submit`.

Open the local Swagger UI at `http://localhost:8765/api/docs`. The OpenAPI
document is available at `http://localhost:8765/api/openapi.json`.

To run the seed without the server:

```bash
bin/cake migrations migrate
bin/cake seeds run DevelopmentData --yes --force
```

The seed creates these development accounts:

- `development-owner`
- `development-moderator`
- `development-member`
- `development-outsider`

The seed does not delete unrelated accounts or bookmarks. When a
local non-development account already exists, the seed makes that account the
owner of the owner-focused demo crashes and assigns it the seeded personal
bookmarks. Sign in with your regular Frontier account to use that data.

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
