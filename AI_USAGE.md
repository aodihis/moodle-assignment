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

**Apply without a preview revision.** The AI proposed re-classifying at apply and comparing with the
saved preview, and said this needed no versioning. But a changed result replaces the saved preview,
so a second click compared new with new and wrote changes nobody had reviewed. An AI code review
found it, a test reproduced it, and apply now names the preview revision that was reviewed.

**Other writers during apply.** The first AI-written web apply held back only other imports, so a
direct database edit between the comparison and the write could be overwritten. An AI code review
found it. The first fix locked `people` and `enrolments` for CLI imports too, while they were still
reading the file; a second AI review caught that, and only the web apply locks them now.

**A preview read from two moments.** The AI-written preview classified the rows and then read the old
values in a second statement, so an import committing in between left an "update" with no old values.
An AI review of the pull request found it, a test reproduced it, and a preview now reads one snapshot.

**An unset filter sent as text.** The AI-written preview page built the query with
`URLSearchParams` from an object whose unset filter was `undefined`, which is sent as
`reason=undefined` and refused by the API. A route test that asserts the requested address failed.

**What the preview page forgot.** The first AI-written page sent a refused filter in the address on
to the API, took up a newer revision while paging without saying so, and offered Apply again on an
applied import after a reload. An AI code review found all three, and tests reproduced them.

**Startup moved without its callers.** The AI moved the start command from Compose into a new image
and checked it only where the image was built fresh. An old image, which Compose reuses, has no such
command, and the UI did not wait while the API was still installing. An AI code review found both.
The API now has a healthcheck, and the README says to rebuild.
