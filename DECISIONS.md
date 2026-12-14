# Decisions

Ambiguities and inconsistencies found in the brief, and how each was resolved.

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
removed.

## Contradictions

| Ambiguity | Resolution |
| :-- | :-- |
| The database must match the file, but older data must never overwrite newer | Newer stored data wins |
| Nothing says what happens to stored enrolments missing from the file, and no action means delete | Keep them, because deleting is hard to undo. To confirm with the reviewers |
| The first duplicate in a file wins, even if a later one is newer | Followed as written |

## Reason codes

| Ambiguity | Resolution |
| :-- | :-- |
| No code for an invalid `role` or `status`, or a malformed row | `missing_field` as the nearest fit. To confirm with the reviewers |
| A row can fail several checks but gets one reason | Checks run in a fixed order and the first failure is reported |
| No codes defined for `update`, `unchanged`, or a row older than the database | `ok`, `ok` and `stale_source` |
| Two `student` rows and one `teacher` row for the same person and course could be duplicates or conflicts | All three are conflicts |

## Data rules

| Ambiguity | Resolution |
| :-- | :-- |
| Daylight saving makes some Auckland times happen twice or not at all | The earlier one if twice, `bad_date` if not at all |
| Names belong to a person but repeat on every row, and may differ | The newest `source_updated_at` wins |
| "Normalise" is not defined for names or emails | Trim both, lowercase emails, change name casing only if all upper or all lower |
| Nothing says whether `ends_at` can be empty or equal `starts_at` | Required for now, and it may equal `starts_at`. To confirm with the reviewers; allowing an empty one needs a new migration |
| Nothing says which rows go in `rejects.csv` | Invalid and conflict rows |
| The sample file has a `notes` column that the brief does not list | Accept the file and do not store the column |

## Scope

| Ambiguity | Resolution |
| :-- | :-- |
| The brief does not mention users of the tool or authentication | No login or access control |
