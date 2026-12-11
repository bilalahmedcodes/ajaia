# AI workflow note

## Tools used

- **Claude Code** (Claude Opus, in VS Code) was the primary pair-programmer. I used it for planning, scaffolding, writing code and tests, running commands, and driving a browser.
- **Playwright (through Claude Code's browser tool)** for end-to-end checks in a real browser and for the screenshots in `docs/screenshots/`.
- Laravel Herd and the standard toolchain (Composer, npm, PHPUnit, `tsc`, Pint).

## Where AI materially sped things up

- **Planning under a timebox:** turning the brief into a scoped plan with time-boxed slices and an explicit "won't build" list, before any code.
- **Boilerplate:** migrations, policy, controllers, form requests, React pages and the share dialog, all built on the starter kit's existing components.
- **The `.docx` importer:** reading WordprocessingML (`w:pStyle`, `w:numPr`, `numbering.xml`) is fiddly, and AI produced a working first draft plus a test that builds a real `.docx` in memory.
- **Test coverage:** a data-provider access matrix (owner/editor/viewer/stranger × view/edit/share/delete) that would have been tedious to write by hand.
- **Deployment plumbing:** Dockerfile, entrypoint (port binding, key normalisation, DB retry) and a Render Blueprint.
- **The walkthrough video:** recorded by an AI-written Playwright script. The script drives a real browser through the live deployment (create, format, autosave, reload, share, import, viewer read-only, 403) and adds on-screen captions. Every step in it is a real interaction with the deployed app, nothing is mocked. I checked the recording frame by frame before submitting.

## What I changed or rejected

| AI output / suggestion | What I did instead |
|---|---|
| Proposed **Next.js + Vercel** as the stack | Chose **Laravel + React (Inertia)**, which matches my strengths and still deploys for free |
| Proposed an external **MySQL host (Aiven)** for production | Rejected one more account for reviewers to depend on. I asked about running the DB inside the container, but that was rejected too: Render's free disk is wiped on restart, so data would be lost. Went with a **Blueprint that provisions free Render Postgres**, with zero manual secrets. |
| Used **Laravel 12** because the starter kit pinned it | I questioned this. Kept 12 for the timebox and documented the upgrade as a follow-up. |
| Initially planned to use **PHPWord** for `.docx` | Replaced with a small custom parser: PHPWord's HTML output is style-heavy and its list/heading mapping is unreliable |
| Seeder re-wrote demo docs on every run | Made it idempotent, because the entrypoint seeds on each deploy and would have wiped reviewers' edits |
| `===` comparisons on DB ids | Cast to `int`, because some PDO drivers return numeric strings and the ownership check would silently fail |

## Bugs caught by verification (not by the AI that wrote the code)

- **Spurious autosave on page load.** Browser testing showed that just *opening* a document sent a save request. Tiptap's `setEditable()` emits an `update` event. For viewers the save hit a 403, and for owners it bumped the version, which would cause false "someone else changed this" conflicts for collaborators. I fixed it by passing `emitUpdate=false` and only treating `transaction.docChanged` as an edit. I then re-verified: opening sends 0 saves, one edit sends 1, and a viewer sends 0.
- **Text import kept raw newlines** next to `<br>`. A failing test caught it.
- **No card-free host worked.** Render and Hugging Face Docker Spaces wanted a payment card, Railway's trial had expired, and Back4App only gave a 60-minute URL. Its Kaniko builder also skips `/var/run`, which broke the build; I fixed that by moving Apache's run/lock dirs to `/tmp`. I ended up on SnapDeploy's free tier. To fit it, I cut the Dockerfile to 2 stages and under 3 KB. Its proxy doesn't send `X-Forwarded-Proto`, so redirects went to `http://` and the secure session cookie was lost; I fixed that by forcing `https` URLs whenever `APP_URL` is `https`. I smoke-tested the live URL (logins, assets, share permissions). A Cloudflare quick tunnel remains as a documented fallback.
- **Docker build broke on PHP 8.5.** OPcache is built into PHP 8.5, so `docker-php-ext-install opcache` fails. I caught it by building the image locally before deploying, removed it, and enabled OPcache via ini. I then verified the image against MySQL (compose) and against Postgres with a Render-style random `APP_KEY`.
- **PHP 8.5 deprecation** in the stock `config/database.php` (`PDO::MYSQL_ATTR_SSL_CA`). Fixed so both 8.4 and 8.5 work.

## How I verified correctness, UX and reliability

- **Automated:** 44 PHPUnit tests (171 assertions), including the access matrix, sharing, the stale-version conflict, sanitisation, all three import formats and the import error paths. `tsc --noEmit` is clean.
- **Real browser (Playwright):**
  - log in → create → format → autosave → reload, then assert the stored HTML
  - share with an unknown email (error shown) and with real users
  - the viewer gets a read-only editor and a 403 on a private doc
  - `.md` import
  - network requests counted to prove there were no spurious saves
- **Manual review** of every diff, with a focus on authorisation (every controller path goes through `DocumentPolicy`) and on what HTML can reach the database.
- **Server smoke tests** with `curl` (login → dashboard props) after local setup.
