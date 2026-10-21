# Database migrations

Each `.sql` file here is applied **once**, in filename order, by the deploy
script, before the new code goes live. Applied files are recorded in the
`schema_migrations` table, so they never run twice. The deploy takes a
`mysqldump` backup first.

Rules:
- Name files `YYYYMMDD_NNN_short_description.sql` (e.g. `20261105_001_add_topic_index.sql`).
- **Never edit a migration that has already been deployed** — add a new one.
- Keep each file safe to run against the live data; prefer additive changes.
- MySQL runs DDL (ALTER/CREATE) outside transactions — if a file fails halfway
  the deploy stops and the old code stays live; fix forward with a new file.
- `database/schema.sql` is the schema-only snapshot (no personal data) for new
  installs; it is NOT run by the deploy.
