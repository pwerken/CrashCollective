# CrashCollective

<img src="./webroot/branding/crash-collective.svg" alt="CrashCollective logo" width="200">

CrashCollective is a website and API for Elite Dangerous players to manage and share bookmarks from the EDRhinoSpotter EDMC plugin.

The project uses CakePHP 5, Vue 3, TypeScript, and Vite. Design and delivery planning are complete. Implementation is in progress.

## Install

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

## Test

```bash
composer check
```

## Run from source

Start the application without seeding development data:

```bash
composer start
```

This command runs startup migrations, builds the SPA, and starts CakePHP. A
fresh database remains empty. Existing data remains in place because the
regular run command does not reset the database.

Start development with fresh demo data:

```bash
composer start:dev
```

This command performs the regular startup and then forces the
`DevelopmentData` seed before it starts CakePHP. Both commands abort when a
database migration fails.

Open `http://localhost:8765`. The browser API health endpoint is
`http://localhost:8765/api/v1/health`. RhinoSpotter uploads use
`http://localhost:8765/submit`.

Open the local Swagger UI at `http://localhost:8765/api/docs`. The OpenAPI
document is available at `http://localhost:8765/api/openapi.json`.

To refresh the seed without the server:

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

## Project documents

- [Project overview and phases](docs/README.md)
- [Project documentation](docs/README.md)
- [Functional requirements](docs/requirements/README.md)
- [Design documentation](docs/design/README.md)
