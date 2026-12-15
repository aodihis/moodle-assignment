# 0004. Which files and values are accepted

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/backend`

## Context

The data is messy, and the brief leaves open how to read it: casing, spaces, date forms, daylight
saving, broken quoting and unexpected columns.

## Decision

- UTF-8 with or without a BOM, comma separated.
- Columns are matched by name in any order. A missing or repeated required column fails the file. Extra
  columns, such as `notes` in the sample file, are ignored and not stored.
- Every field and header is trimmed, Unicode spaces included. Only spaces means empty.
- `role` and `status` ignore case. Emails are lowercased and course codes uppercased. A name changes
  casing only if it is all upper or all lower.
- Dates are `YYYY-MM-DDTHH:MM[:SS]` in Auckland time. A value with an offset, or before the year 1000,
  is `bad_date`. A time that happens twice is the earlier one; one that never happens is `bad_date`.
- `ends_at` is required, and may equal `starts_at`.
- A quote that never closes, or closes mid-value, fails the whole file, because the rows cannot be told
  apart. So does a record over 1 MB.
- `line` counts CSV records after the header, not physical lines, so the first data record is 1. Blank
  lines are ignored and not counted.

## Consequences

The 1 MB check runs after the record has been read, so an unclosed quote in a file of about 600,000
rows runs out of memory at 128M instead of being reported.
