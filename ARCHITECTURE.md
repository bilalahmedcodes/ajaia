# Architecture note

## What I prioritised, and why

The brief asks for breadth: editor, upload, sharing, persistence, deployment and docs, all in about 4–6 hours. I chose **correctness of the core loop** over feature count. That loop is: write → save → reopen → share → the other person sees the right thing.

1. **Editing that feels trustworthy.** Autosave, a visible save status, and no lost work. I also made sure two people can't silently overwrite each other (optimistic locking).
2. **Access control that can't be bypassed from the browser.** Every read and write goes through one Laravel policy, and the UI only reflects what the server allows.
3. **A useful upload flow.** Importing `.docx` / `.md` / `.txt` into a new editable doc is what a docs product would actually do with an upload. Attachments would just be a file list.
4. **Reviewer experience.** Seeded users, one-click deploy, and one-command Docker run.

## Shape of the system

```
Browser (React + Tiptap)                 Laravel 12
─────────────────────────                ────────────────────────────────────────
pages/documents/index.tsx  ──Inertia──▶  DocumentController@index   (owned + shared lists)
pages/documents/edit.tsx   ──Inertia──▶  DocumentController@show    (doc + access flags + shares)
   autosave (fetch PATCH, JSON) ───────▶  DocumentController@update  (validate → sanitise → CAS on version)
share-dialog.tsx           ──Inertia──▶  DocumentShareController    (owner only)
import button (multipart)  ──Inertia──▶  DocumentImportController → DocumentImporter → HtmlSanitizer
                                          DocumentPolicy  ◀── every action authorises here
                                          MySQL / Postgres: users, documents, document_shares
```

- **Inertia + React** gives one codebase with server-side routing, auth and validation, and React only where interactivity matters. There's no separate API to version or secure.
- **Autosave uses plain `fetch` + JSON** rather than an Inertia visit, so typing never triggers a page reload or prop refresh.

## Data model

| Table | Key columns | Notes |
|---|---|---|
| `documents` | `owner_id`, `title`, `content` (longText HTML), `version` | `version` is the optimistic-lock counter |
| `document_shares` | `document_id`, `user_id`, `role` (`viewer`/`editor`) | unique `(document_id, user_id)`; re-sharing updates the role |

Ownership is a column, not a share row, so "owned vs shared" is a trivial and unambiguous query.

## Key decisions and trade-offs

| Decision | Why | Trade-off |
|---|---|---|
| **Store HTML**, not ProseMirror JSON | Importers produce HTML, Tiptap loads HTML natively, and HTML is portable for export later | Must sanitise. `HtmlSanitizer` keeps an allow-list of tags and strips every attribute, on both save and import. |
| **Optimistic locking** (`UPDATE … WHERE version = ?`) | Prevents silent lost updates between collaborators, for the cost of one column | Not real-time co-editing. The second writer gets a clear "reload" banner instead of a merge. |
| **Roles: owner / editor / viewer** | Smallest model that is still meaningful. Viewer-vs-editor shows real authorisation logic. | No link-sharing, groups or "commenter" role |
| **Share by email of an existing user** | No email infrastructure needed, and it's demoable with seeded users | You can't invite someone without an account yet. The error message says so. |
| **Custom `.docx` parser** (ZipArchive + XPath, ~150 lines) instead of PHPWord's HTML writer | PHPWord output is style-heavy, and its list/heading mapping is unreliable. Reading `w:pStyle`, `w:numPr` and `numbering.xml` directly gives clean, predictable HTML and is unit-tested. | Ignores tables, images, nested list levels |
| **New doc per import** (not "import into current doc") | Simplest mental model, and it can't destroy existing work | No merge-into-existing |
| **Local MySQL, deployed Postgres** | Free Render Postgres lets one Blueprint provision everything with zero secrets | Tests run on SQLite. Nothing in the code is engine-specific (enum stored as string, no raw SQL). |
| **Laravel 12** (from the official React starter kit) | The kit pinned `^12.0`. Upgrading to 13 mid-timebox was risk without user value. | Known follow-up: upgrade to 13 |

## Validation and error handling

- **Server:** Form Request / `validate()` on every write. Title can't be empty and is ≤255 characters. Content is ≤~1 MB. Import files must be ≤2 MB and of an allowed extension. Corrupt `.docx` files return a validation error instead of a 500.
- **Client:** the same checks run before upload (type and size) and on the title field, for instant feedback.
- **Save failures are classified:**
  - Offline or 5xx → automatic retry
  - 409 conflict or 403 lost access → editing stops with a reload banner
  - 422 → message shown
  - Unsent changes are kept in memory and retried, never dropped.

## Intentionally deprioritised

- Real-time co-editing and presence (Yjs/CRDT + websockets): the largest cost, and optimistic locking covers safety
- Comments, suggestion mode, version history
- Export (HTML is stored, so a Markdown/PDF export is a small add-on)
- Images and tables in documents
- Email invites, password-reset email delivery (the mail driver logs only)
- Pagination and search on the dashboard

## With another 2–4 hours

1. **Version history:** a snapshot row per N saves plus a restore button. The `version` column already exists.
2. **Export to Markdown/PDF** from the stored HTML.
3. **Presence indicator:** "Bob is viewing" via polling or Laravel Reverb, as a cheap step towards real-time.
4. Browser E2E test suite (Playwright) in CI. The flows were verified with Playwright manually this time.
5. Upgrade to Laravel 13.
