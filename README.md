# CrashCollective

CrashCollective is a website and API for Elite Dangerous players to manage and share bookmarks from the EDRhinoSpotter EDMC plugin.

The project uses CakePHP 5, Vue 3, TypeScript, and Vite. Design and delivery planning are complete. Implementation is in progress.

## Run from source

Install the PHP and frontend dependencies:

```bash
composer install
npm ci
```

Copy `config/app_local.example.php` to `config/app_local.php` for local development, or set the required environment variables. Then build the SPA and start CakePHP:

```bash
npm run build
bin/cake server
```

Open `http://localhost:8765`. The browser API smoke endpoint is `http://localhost:8765/api/v1/smoke`.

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
