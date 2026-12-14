# AI usage

## Where AI output was wrong

**Repeated daylight saving hour.** The first AI-written date conversion built the time with
`new DateTimeImmutable($local, new DateTimeZone('Pacific/Auckland'))` and assumed PHP picks the
earlier instant for a time that happens twice. PHP 8.4 picked the later one, an hour off. A test for
`2026-04-05T02:30` failed, and the conversion now tries the zone's offsets, earlier first.

**`--file` without a path.** The first AI-written argument parsing took the next argument as the
path, so `import --file --format=json --dry-run` reported an unreadable file and exited 1 instead of
2. An AI code review reproduced it, and `CommandLineTest` now covers it.

**Two processes creating the tables.** The first AI-written apply created missing tables inside its
own long transaction, so a dry run started during the first import on a new database failed with a
unique violation once the import committed. `create-schema` could fail the same way. AI code reviews
found both, and `Migrations::migrate` now takes an advisory lock.
