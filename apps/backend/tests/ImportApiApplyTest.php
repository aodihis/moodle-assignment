<?php

declare(strict_types=1);

namespace App\Tests;

/** Applying a previewed file over the API. */
final class ImportApiApplyTest extends ApiTestCase
{
    public function testAppliesNothingAndShowsTheNewDiffWhenTheDataChanged(): void
    {
        $this->migrate();

        $id = $this->upload($this->row('ada@example.com'), $this->row('new@example.com'))->id;
        $this->apply($this->row('ada@example.com', updated: '2026-02-01', last: 'King'));

        $changed = $this->checked(409, 'imports/changed', $this->applyOf($id));

        self::assertSame(1, $changed->revised);
        self::assertSame(['create ok 1', 'skip stale_source 1'], $this->counts($changed));
        self::assertSame(['skip', 'create'], array_column($this->rows($id)->rows, 'action'));
        self::assertSame(1, $this->stored());

        $done = $this->checked(200, 'imports/result', $this->applyOf($id, $changed->revision));

        self::assertSame(['create ok 1', 'skip stale_source 1'], $this->counts($done));
        self::assertSame(2, $this->stored());
    }

    public function testARepeatedApplyDoesNotWriteWhatWasNeverReviewed(): void
    {
        $this->migrate();
        $id = $this->upload($this->row('ada@example.com'), $this->row('new@example.com'))->id;
        $this->apply($this->row('ada@example.com', updated: '2026-02-01', last: 'King'));
        $this->checked(409, 'imports/changed', $this->applyOf($id));

        $again = $this->checked(409, 'imports/changed', $this->applyOf($id));

        self::assertSame(0, $again->revised);
        self::assertSame(2, $again->revision);
        self::assertSame(2, $this->rows($id)->revision);
        self::assertSame(1, $this->stored());
    }

    public function testStopsWhenOnlyTheOldValuesChanged(): void
    {
        $this->apply($this->row('ada@example.com'));

        $id = $this->upload($this->row(
            'ada@example.com',
            role: 'teacher',
            updated: '2026-03-01'
        ))->id;

        $this->apply($this->row('ada@example.com', role: 'assistant', updated: '2026-02-01'));

        $this->checked(409, 'imports/changed', $this->applyOf($id));

        self::assertSame('assistant', $this->rows($id)->rows[0]->changes->role->old);
    }

    public function testAppliesWhenOnlyUnrelatedDataChanged(): void
    {
        $this->migrate();

        $id = $this->upload($this->row('ada@example.com'))->id;
        $this->apply($this->row('other@example.com'));

        $done = $this->checked(200, 'imports/result', $this->applyOf($id));

        self::assertFalse($done->waited);
        self::assertSame(2, $this->stored());
    }

    public function testAppliesAPreviewOnlyOnce(): void
    {
        $this->migrate();

        $id = $this->upload($this->row('ada@example.com'))->id;
        $this->checked(200, 'imports/result', $this->applyOf($id));

        $this->assertError(409, 'already_applied', $this->applyOf($id));
        self::assertSame(['create'], array_column($this->rows($id)->rows, 'action'));
    }
}
