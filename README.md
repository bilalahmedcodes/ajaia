# Ajaia Docs — lightweight collaborative document editor

A small full-stack document editor: create, edit, format, import, and share documents with other users.

**Live demo:** see [`SUBMISSION.md`](SUBMISSION.md) for the URL.
**Stack:** Laravel 12 · Inertia.js · React 19 + TypeScript · Tiptap (ProseMirror) · Tailwind · MySQL (local) / Postgres (deployed) · PHPUnit.

---

## Demo accounts

All seeded users have the password **`password`**.

| Email | Role in the demo |
|---|---|
| `alice@ajaia.test` | Owns "Welcome to Ajaia Docs" (shared with Bob as **editor**, Carol as **viewer**) and a private doc |
| `bob@ajaia.test` | Owns "Bob's meeting notes" (shared with Alice as **viewer**); can edit Alice's welcome doc |
| `carol@ajaia.test` | Owns nothing; sees the welcome doc as **view only** |

You can also register a new account from the login page.

**Quick sharing test:** log in as Alice in one browser and as Bob in a private window. Share a doc from Alice → it appears under **Shared with me** for Bob.

---

## Features

| Area | What works |
|---|---|
| Documents | Create, rename (click the title), delete (owner only), dashboard split into **My documents** / **Shared with me** |
| Editing | Bold, italic, underline, strikethrough, H1–H3, bulleted & numbered lists, quotes, undo/redo, keyboard shortcuts |
| Saving | Autosave ~0.8 s after you stop typing, `Ctrl/Cmd+S` to save now, "Saving… / Saved / Not saved" indicator, warning before leaving with unsaved changes |
| Conflicts | Optimistic locking: if someone else saved since you loaded the doc, your save is rejected and you're asked to reload, so no silent overwrites |
| File import | **`.txt`, `.md`, `.docx` up to 2 MB** → becomes a new editable document. For `.docx`, headings, bold/italic/underline and lists are kept. Images and tables are dropped. |
| Sharing | Owner shares by email as **Can edit** or **Can view**, changes roles, revokes access. Viewers get a read-only editor. Enforced server-side by a policy. |
| Persistence | Documents (as sanitised HTML), sharing and users are stored in the database. Formatting survives reloads. |

Supported import types are also stated in the UI next to the **Import file** button.

---

## Run locally

### Option A — Laravel Herd / native PHP (what I developed with)

Requirements: PHP 8.2+ (tested on 8.5), Composer, Node 20+, MySQL 8.

```bash
cp .env.example .env            # set DB_PASSWORD for your MySQL
composer install
npm install
php artisan key:generate
mysql -u root -p -e "CREATE DATABASE ajaia"
php artisan migrate --seed      # creates tables + demo users/docs
npm run build                   # or: npm run dev (hot reload)
```

Then open the site:
- **Herd:** `herd link ajaia` → http://ajaia.test
- **Otherwise:** `php artisan serve` → http://127.0.0.1:8000

### Option B — Docker (no PHP/Node needed)

```bash
docker compose up -d --build
# open https://ajaia.test  — log in as alice@ajaia.test / password
```

This starts three containers:
- the app
- MySQL 8.4
- a **Caddy** proxy that serves HTTPS on ports 80 and 443

Migrations and seeding run automatically on boot.

One-time setup:
- **Hostname:** add `127.0.0.1 ajaia.test` to your hosts file. `https://ajaia.localhost` works without this step.
- **Trust the local HTTPS certificate:** Caddy creates its own local certificate authority. Export it and trust it once for your user:
  ```powershell
  docker compose cp proxy:/data/caddy/pki/authorities/local/root.crt caddy-root.crt
  Import-Certificate -FilePath caddy-root.crt -CertStoreLocation Cert:\CurrentUser\Root
  ```
  On macOS, use `sudo security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain caddy-root.crt`.
- **Ports 80 and 443** must be free, so stop Laravel Herd (or any other local web server) first.

### Tests

```bash
php artisan test
```

The tests use in-memory SQLite, so they need no database setup. The key suites:
- `tests/Feature/DocumentAccessTest.php`: the full owner/editor/viewer/stranger access matrix, sharing, revoking, stale-version conflict, HTML sanitising, validation
- `tests/Feature/DocumentImportTest.php`: `.md` / `.txt` / `.docx` import, rejected types, oversized and corrupt files

---

## Deployment

**Live demo:** https://ajaia-fab08.containers.snapdeploy.app

- This Dockerfile runs on SnapDeploy's free tier, with the database on Neon's free Postgres. No card is needed for either.
- Required env vars: `APP_KEY`, `APP_URL`, plus `DB_CONNECTION=pgsql` and the `DB_HOST`/`DB_PORT`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` set (or `DB_URL`).
- Free containers sleep after 15 minutes idle. The first request after that takes about 60–90 s.

**Alternative: Cloudflare quick tunnel** (publishes the local Docker Compose stack):

```bash
docker compose --profile tunnel up -d --build
docker compose logs tunnel | grep trycloudflare.com   # prints the public https URL
```

**Any Docker host:** the [`Dockerfile`](Dockerfile) is host-agnostic.
- It needs only two env vars: `APP_KEY` and `DB_URL` (Postgres or MySQL).
- It listens on `$PORT` (default `10000`) and runs as root or non-root.
- On every boot, [`docker/entrypoint.sh`](docker/entrypoint.sh) runs migrations and the idempotent demo seeder.
- [`render.yaml`](render.yaml) is a ready Render Blueprint (app + free Postgres). I didn't use it because Render asks for a payment card.

See [`ARCHITECTURE.md`](ARCHITECTURE.md) for design decisions and [`AI_WORKFLOW.md`](AI_WORKFLOW.md) for how AI was used.
