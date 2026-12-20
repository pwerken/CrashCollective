# CrashCollective

CrashCollective is a website and API for Elite Dangerous players to manage and share bookmarks from the EDRhinoSpotter EDMC plugin.

The project uses CakePHP 5, Vue 3, TypeScript, and Vite. Design and delivery planning are complete. Implementation is in progress.

## Run from source

Install the PHP and frontend dependencies:

```bash
composer install
npm ci
```

Copy `config/.env.example` to `config/.env` for local development. Set
`DEVELOPMENT_ACCOUNT_EMAIL`, `DEVELOPMENT_COMMANDER_DISPLAY_NAME`, and
`DEVELOPMENT_PLUGIN_KEY` before you start the application. Keep the file outside
source control. The application creates or updates the development account at
startup. Development access is enabled only in debug mode.

Then build the SPA and start CakePHP:

```bash
npm run build
bin/cake server
```

Open `http://localhost:8765`. The browser API smoke endpoint is
`http://localhost:8765/api/v1/smoke`. RhinoSpotter uploads use
`http://localhost:8765/submit`.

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
