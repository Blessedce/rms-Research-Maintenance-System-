# Database migrations

Each `.sql` file here is applied **once**, in filename order, by the deploy
script, before the new code goes live. Applied files are recorded in the
`schema_migrations` table, so they never run twice. The deploy takes a
`mysqldump` backup first.

Rules:
- Name files `YYYYMMDD_NNN_short_description.sql` (e.g. `20261105_001_add_topic_index.sql`).
- **Never edit a migration that has already been deployed** — add a new one.
- Keep each file safe to run against the live data; prefer additive changes.
- **One schema change per file where you can.** MySQL can't roll back
  ALTER/CREATE, so if a file with several statements fails halfway, the first
  ones stay applied. The deploy stops, the old code stays live, and nothing
  retries until a new commit arrives. Fix it by editing that same (never-
  successfully-applied) file so it can run from the half-applied state, or by
  adding a new file.
- Migrations run **before** the new code goes live, so the *old* code must keep
  working with the new schema (add columns/tables first; remove old ones in a
  later deploy).
- `database/schema.sql` is the schema-only snapshot (no personal data) for new
  installs; it is NOT run by the deploy.
