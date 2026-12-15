<?php

declare(strict_types=1);

namespace App\Tests;

/** Previewing a file over the API, and what the preview shows. */
final class ImportApiTest extends ApiTestCase
{
    public function testPreviewsAFileWithoutImportingIt(): void
    {
        $this->migrate();

        $preview = $this->upload(
            $this->row('ada@example.com'),
            $this->row('bad-email'),
            $this->row('two@example.com'),
            $this->row('two@example.com', role: 'teacher')
        );

        self::assertSame(4, $preview->rows);
        self::assertSame(
            ['conflict role_conflict_in_file 2', 'create ok 1', 'skip invalid_email 1'],
            $this->counts($preview)
        );
        self::assertSame(0, $this->stored());
    }

    public function testGivesAPreviewAgainByItsId(): void
    {
        $this->migrate();
        $uploaded = $this->upload($this->row('ada@example.com'), $this->row('bad-email'));

        $response = $this->send('GET', "/api/imports/{$uploaded->id}");

        self::assertEquals($uploaded, $this->checked(200, 'imports/preview', $response));
        self::assertFalse($uploaded->applied);
        $this->applyOf($uploaded->id);
        $applied = $this->send('GET', "/api/imports/{$uploaded->id}");
        self::assertTrue($this->checked(200, 'imports/preview', $applied)->applied);
        $this->assertError(404, 'not_found', $this->send('GET', '/api/imports/' . self::UNKNOWN));
    }

    public function testPagesAndFiltersTheRowsOfAPreview(): void
    {
        $this->migrate();

        $rows = array_map(
            fn(int $number): string => $this->row("p{$number}@example.com"),
            range(start: 1, end: 51)
        );

        $id = $this->upload($this->row('bad-email'), ...$rows)->id;

        $second = $this->rows($id, ['page' => '2']);
        $skipped = $this->rows($id, ['action' => 'skip']);
        $none = $this->rows($id, ['reason' => 'bad_date']);

        self::assertSame(52, $second->total);
        self::assertSame([51, 52], array_column($second->rows, 'line'));
        self::assertSame([1], array_column($skipped->rows, 'line'));
        self::assertSame('email', $skipped->columns[0]);
        self::assertSame('bad-email', $skipped->rows[0]->cells[0]);
        self::assertSame(0, $none->total);
    }

    public function testShowsOnlyWhatAnUpdateWouldOverwrite(): void
    {
        $this->apply($this->row('ada@example.com'));

        $changed = $this->row(
            'ada@example.com',
            role: 'teacher',
            updated: '2026-03-01',
            last: 'King'
        );

        $rows = $this->rows($this->upload($changed)->id);

        self::assertEquals(
            (object) [
                'last_name' => (object) ['old' => 'Lovelace', 'new' => 'King'],
                'role' => (object) ['old' => 'student', 'new' => 'teacher'],
                'source_updated_at' => (object) [
                    'old' => '2026-01-01T00:00:00',
                    'new' => '2026-03-01T00:00:00'
                ]
            ],
            $rows->rows[0]->changes
        );
    }

    public function testShowsARenameMadeByARowThatCreatesAnEnrolment(): void
    {
        $this->apply($this->row('ada@example.com'));
        $added = $this->row('ada@example.com', 'PHYS', updated: '2026-03-01', last: 'King');

        $rows = $this->rows($this->upload($added)->id);

        self::assertSame('create', $rows->rows[0]->action);
        self::assertEquals(
            (object) ['last_name' => (object) ['old' => 'Lovelace', 'new' => 'King']],
            $rows->rows[0]->changes
        );
    }

    public function testPreviewsWideColumnsWithinTheMemoryLimit(): void
    {
        $this->migrate();
        $this->writeWide();

        $response = $this->send('POST', '/api/imports', files: $this->file());

        self::assertSame(1200, $this->checked(201, 'imports/preview', $response)->rows);
    }

    public function testDownloadsInvalidAndConflictRowsAsTheyWereRead(): void
    {
        $this->migrate();
        $valid = ',a@example.com,A,B,MATH,student,2026-01-01T00:00,2026-02-01T00:00,active,2026-01-01T00:00';
        $header = 'notes,' . self::HEADER;

        file_put_contents($this->path, implode("\n", [
            $header,
            "=1+1, bad ,@Ada,L\xff,MATH,student,x,y,active,z",
            'short,row',
            $valid,
            $valid
        ]));
        $preview = $this->send('POST', '/api/imports', files: $this->file());
        $id = $this->checked(201, 'imports/preview', $preview)->id;

        [$status, $headers, $body] = $this->send('GET', "/api/imports/{$id}/rejects.csv");

        self::assertSame(200, $status);
        self::assertSame('attachment; filename="rejects.csv"', $headers['Content-Disposition']);
        self::assertSame(
            "line,reason,{$header}\n"
            . "1,missing_field,'=1+1,\" bad \",'@Ada,L\xff,MATH,student,x,y,active,z\n"
            . "2,missing_field,short,row\n",
            $body
        );
    }
}
