# AI usage

## Where AI output was wrong

**Repeated daylight saving hour.** The first AI-written date conversion built the time with
`new DateTimeImmutable($local, new DateTimeZone('Pacific/Auckland'))` and assumed PHP picks the
earlier instant for a time that happens twice. PHP 8.4 picked the later one, an hour off. A test for
`2026-04-05T02:30` failed, and the conversion now tries the zone's offsets, earlier first.
