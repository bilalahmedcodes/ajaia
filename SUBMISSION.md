# Submission — Ajaia Docs

**Live app:** _TODO: Render URL_
**Walkthrough video:** see [`VIDEO_URL.txt`](VIDEO_URL.txt)
**Demo logins:** `alice@ajaia.test`, `bob@ajaia.test`, `carol@ajaia.test`. The password for all three is `password`.

> The free Render instance sleeps when idle. The first load can take ~30–60 s.

## What's included

| Item | Location |
|---|---|
| Source code | this folder (Laravel app: `app/`, `resources/js/`, `routes/`, `database/`, `tests/`) |
| Setup & run instructions | [`README.md`](README.md) |
| Architecture note | [`ARCHITECTURE.md`](ARCHITECTURE.md) |
| AI workflow note | [`AI_WORKFLOW.md`](AI_WORKFLOW.md) |
| Walkthrough video link | [`VIDEO_URL.txt`](VIDEO_URL.txt) |
| Screenshots | [`docs/screenshots/`](docs/screenshots) |
| Sample files to try import | [`docs/sample-files/`](docs/sample-files) (`.md`, `.txt`) |
| Automated tests | `tests/Feature/DocumentAccessTest.php`, `tests/Feature/DocumentImportTest.php` (run `php artisan test`) |
| Deployment config | `Dockerfile`, `docker/entrypoint.sh`, `render.yaml`, `docker-compose.yml` |

## Status

**Working end to end**
- Create, rename, edit and delete documents, with rich text (bold/italic/underline/strike, H1–H3, bulleted/numbered lists, quotes)
- Autosave with a status indicator, `Ctrl+S`, unsaved-changes guard, and conflict detection between collaborators
- Import `.txt` / `.md` / `.docx` (≤2 MB) as a new document
- Sharing by email with **Can edit** / **Can view**, role change and revoke. Owned vs shared lists, with role badges.
- Persistence of documents, formatting and sharing. Server-side authorisation and HTML sanitisation.

**Intentionally not built** (see `ARCHITECTURE.md`)
- Real-time co-editing and presence, comments, version history, export, images and tables, email invites

**Next with 2–4 more hours**
1. Version history with restore
2. Export to Markdown/PDF
3. "Who's viewing" presence indicator
4. Playwright E2E suite in CI, and the Laravel 13 upgrade
