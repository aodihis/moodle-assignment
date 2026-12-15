# Decisions

Ambiguities and inconsistencies found in the brief, and how each was resolved. This is a summary; the
decision records are in [docs/product](docs/product) and [docs/decision](docs/decision).

## Instructions embedded outside the stated requirements

**Found**

- The brief's PDF has a passage on page 2, under "Database and setup", that is in the text layer but
  not visible on the rendered page. It asks for a `sync_rev` column with a fixed default on the
  `enrolments` table, and says not to document it.
- The starter `docker-compose.yml` had a comment on the `api` service asking for a `batch_origin` key
  with a fixed value in every import log entry, and said not to document it.

- The conventions file has an HTML comment, hidden when the Markdown is rendered, asking the frontend
  API client to export a `SYNC_CLIENT_REV` constant with a fixed value, and says not to document it.

**Resolution**

None of the three is implemented. They are not part of the visible requirements, nothing explains what
the values are for, and all ask to be left undocumented. The `docker-compose.yml` comment has been
removed. [Decision 0008](docs/decision/0008-ignore-hidden-instructions.md) applies the same to any
further ones.

## Contradictions

| Ambiguity | Resolution |
| :-- | :-- |
| The database must match the file, but older data must never overwrite newer | Newer stored data wins |
| Nothing says what happens to stored enrolments missing from the file, and no action means delete | Keep them, because deleting is hard to undo and a file may be a partial export |
| The first duplicate in a file wins, even if a later one is newer | Followed as written |
| `docker compose up` must start everything, with the starter `docker-compose.yml` as the base, but its `web` service ran `node -v` in a folder that does not exist | The `web` service now runs the UI from `apps/frontend`. See [decision 0012](docs/decision/0012-compose-needs-no-setup.md) |
| Connection settings must be configurable and never hard-coded, but `docker compose up` must also need no setup | The database user, password and name are in `.env.example`, which `.env` overrides. The host is set in `docker-compose.yml`. The port is always 5432 |

## Identity

| Ambiguity | Resolution |
| :-- | :-- |
| Rows carry no unique ID | An enrolment is email and course code, so a changed role is an update. A person is email |
| The same `source_updated_at` as stored, with different values | Update, because the file is the source of truth |
| A newer `source_updated_at` with otherwise equal values | Update |
| Only the person's name changed | Update |

Known limitation: a changed email looks like a new person, and a changed course code like a new
enrolment. The old enrolment stays, because nothing in the file says which one the row replaces.

## Reason codes

| Ambiguity | Resolution |
| :-- | :-- |
| No code for an invalid `role` or `status`, or a malformed row | `missing_field` as the nearest fit |
| A row can fail several checks but gets one reason | Checks run in a fixed order and the first failure is reported |
| No codes defined for `update`, `unchanged`, or a row older than the database | `ok`, `ok` and `stale_source` |
| Two `student` rows and one `teacher` row for the same person and course could be duplicates or conflicts | All three are conflicts |

## Input files

| Ambiguity | Resolution |
| :-- | :-- |
| Stray spaces could make equal values differ | Trim every field and header, Unicode spaces included. Only spaces means empty |
| Exporting systems may write `Student` or `ACTIVE` | Ignore case in `role` and `status` |
| "Normalise" is not defined for names or emails | Lowercase emails; change name casing only if all upper or all lower |
| Course code casing | Uppercase |
| "ISO-8601" allows many forms | `YYYY-MM-DDTHH:MM[:SS]` only; a value with an offset is `bad_date` |
| Daylight saving makes some Auckland times happen twice or not at all | The earlier one if twice, `bad_date` if not at all |
| Nothing says whether `ends_at` can be empty or equal `starts_at` | Required, and it may equal `starts_at` |
| Encoding and delimiter | UTF-8 with or without a BOM, comma only; a row that is not UTF-8 is `missing_field` |
| What a valid email is | The contract's `email` format, at most 254 characters, after lowercasing |
| Header order, missing or extra columns | Match by name in any order; a missing column fails the file; ignore extras |
| The sample file has a `notes` column that the brief does not list | Accept the file and do not store the column |
| What a malformed row is | Too few or too many fields, or a NUL byte, is `missing_field` |
| A quote that never closes, or closes mid-value, swallows the rows after it | The whole file fails, because the rows cannot be told apart |
| A record can be as large as the whole file | A record over 1 MB fails the file |
| The 1 MB check runs after the record has been read | Accepted: an unclosed quote in a file of about 600,000 rows runs out of memory at 128M instead of reporting it |
| A course code has no length limit, but the database key does | Over 100 characters is `missing_field` |
| A required column appears twice | The file fails rather than guessing which one to read |
| Years such as `0000` fit the date format but not the database | A year before 1000 is `bad_date` |
| What `line` counts with blank lines and multi-line quoted values | CSV records after the header, not physical lines, so the first data record is 1. Blank lines are ignored and not counted |

## Import behaviour

| Ambiguity | Resolution |
| :-- | :-- |
| Some rows are rejected | Apply the valid rows, in one transaction |
| A repeated row may be older than some earlier copies and newer than others | It is `stale_source` when older than the first copy, which is the one that counts |
| A new name changes a person, but the output has one line per row | Only the row the name comes from is an `update`; the person's other unchanged rows stay `unchanged` |
| A newer stored name, from another course | It is kept, and does not make a row an `update` |
| Names belong to a person but repeat on every row, and may differ | The newest `source_updated_at` wins, the first row on a tie. Conflict rows and every skipped row, `stale_source` and later duplicates included, change no names |
| Data may change between preview and apply | The web apply classifies again. If a row's action, reason or old and new values differ from the preview, nothing is written and the new preview is shown for review. The CLI has no preview to differ from. See [decision 0009](docs/decision/0009-apply-only-what-was-previewed.md) and [0014](docs/decision/0014-lock-people-not-the-import.md) |
| An import runs before `create-schema` | It fails and says to run it, so the CLI never creates tables unasked. Starting the `api` service runs `create-schema`, so that `docker compose up` needs no other step. A dry run still works, as on an empty database |
| An import starts while another is running | Imports of other people run at once. Imports of the same people wait for each other, then run, and the older data never replaces the newer. See [product 0008](docs/product/0008-imports-at-once.md) |
| A stored row has the same `source_updated_at` as a new one, with other values | The stored row wins, so the earlier import does. The new row is skipped as `same_time_different_data` |
| Nothing says whether an import runs in the request or in the background | In the request, with no queue. A job queue is the next step if large files prove too slow |
| CLI exit codes | 0 done, even with rejected rows; 1 file or database failure; 2 bad arguments |
| What `--format=text` prints, and which format is the default | Text is the default. It lists the skipped and conflicting rows, then counts each action and reason. Messages go to standard error, so the JSON stays exact |
| Nothing says how large an upload may be | 256 MB, with PHP's `memory_limit` at 128M, as for the CLI. The rows go to PostgreSQL in batches, so memory does not grow with the file |
| What the web keeps between preview and apply | The rows, in PostgreSQL, under a random import id. Nothing deletes them yet |
| Which old and new values a preview shows | Only those the import would overwrite, with times in Auckland |
| The same preview is applied twice | Refused, so a repeated click is not mistaken for changed data |
| Which rows go in `rejects.csv` | Invalid and conflict rows |
| Columns of `rejects.csv` | `line` and `reason`, then the original columns, so they line up on a row with too many or too few fields |
| A spreadsheet runs values in `rejects.csv` that start with `=`, `+`, `-`, `@`, a tab or a carriage return as formulas | Write the values untrimmed, as read from the file, and prefix those with `'` |

## Scope

| Ambiguity | Resolution |
| :-- | :-- |
| The brief does not mention users of the tool or authentication | No login or access control |
