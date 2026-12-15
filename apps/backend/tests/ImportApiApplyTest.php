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

        self::assertSame(1, $done->rows);
        self::assertSame(2, $this->stored());
    }

    public function testPreviewsFromOneSnapshotWhileTheDataChanges(): void
    {
        $this->apply($this->row('ada@example.com'));
        $this->changeRoleWhileAPreviewIsKept();

        $id = $this->upload($this->row(
            'ada@example.com',
            role: 'teacher',
            updated: '2026-03-01'
        ))->id;

        self::assertSame('student', $this->rows($id)->rows[0]->changes->role->old);
    }

    /** Another session commits after the file is classified, before its rows are kept. */
    private function changeRoleWhileAPreviewIsKept(): void
    {
        $database = $this->connect(self::DATABASE);
        $database->executeStatement('CREATE EXTENSION dblink');
        $database->executeStatement(<<<'SQL'
            CREATE FUNCTION change_role() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM dblink_exec(
                    format('dbname=%s user=%s', current_database(), current_user),
                    'UPDATE enrolments SET role = ''teacher'''
                );
                RETURN NEW;
            END $$
            SQL);
        $database->executeStatement('CREATE TRIGGER change_role AFTER INSERT ON imports
            FOR EACH ROW EXECUTE FUNCTION change_role()');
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
