# Submission — Ajaia Docs

**Live app:** https://ajaia-fab08.containers.snapdeploy.app
**Walkthrough video (3 min):** https://drive.google.com/file/d/16I8-VXQn5NQ2w5NrgtsBENhDJT46Md_Y/view?usp=sharing
**Drive folder:** https://drive.google.com/drive/folders/1OaHFaUNM-a_2iygYJ1mVK634sQ-4rlkb?usp=sharing
**Source code:** https://github.com/bilalahmedcodes/ajaia
**Demo logins:** `alice@ajaia.test`, `bob@ajaia.test`, `carol@ajaia.test`. The password for all three is `password`.

> **Hosting:** the production Docker image runs on SnapDeploy's free tier, with the database on Neon's free Postgres.
> - The container sleeps after 15 minutes idle. **The first visit after that can take 60–90 s to wake up.** Please wait, or refresh once.
> - You can also run the whole stack locally in one command: `docker compose up -d --build` (see README → Docker).

## What's included

**In the Google Drive folder:**
- `Ajaia_source.zip`: the full source code, including `docs/screenshots/` and `docs/sample-files/`
- `README.md`: local setup and run instructions
- `ARCHITECTURE.md`: architecture note
- `AI_WORKFLOW.md`: AI workflow note
- `SUBMISSION.md`: this file
- `VIDEO_URL.txt`: the walkthrough video URL
- `Ajaia_walkthrough.mp4`: the walkthrough video (3 min)

**Inside the source code:**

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
| Deployment config | `Dockerfile`, `docker/entrypoint.sh`, `docker-compose.yml` (incl. the `tunnel` profile), `render.yaml` (Render Blueprint, unused: Render requires a card) |
| CI pipeline | `.github/workflows/ci.yml`: tests, type-check, build, then Docker image build plus a Postgres smoke test |

> **Note on CI:** GitHub Actions runs on this repo currently show as failed. The jobs were **never started** because of a billing lock on my GitHub account, so this is not a code failure. In the meantime, I ran the same checks locally:
> - `php artisan test` passes (44 tests).
> - The production Docker image builds and passes a smoke test (login, autosave, conflict detection, import, permissions) against MySQL (`docker compose`) and against Postgres (Neon), as root and as a non-root user.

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
4. Playwright E2E suite in CI
