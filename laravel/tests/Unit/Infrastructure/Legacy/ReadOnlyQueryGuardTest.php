<?php

namespace Tests\Unit\Infrastructure\Legacy;

use App\Exceptions\LegacyWriteAttemptException;
use App\Infrastructure\Legacy\ReadOnlyQueryGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReadOnlyQueryGuardTest extends TestCase
{
    #[DataProvider('readQueryProvider')]
    public function test_allows_read_queries(string $query): void
    {
        (new ReadOnlyQueryGuard)->assertReadOnly($query);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('writeQueryProvider')]
    public function test_blocks_queries_that_can_change_legacy_state(string $query): void
    {
        $this->expectException(LegacyWriteAttemptException::class);
        $this->expectExceptionMessage('A write query was blocked on the read-only legacy database connection.');

        (new ReadOnlyQueryGuard)->assertReadOnly($query);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function readQueryProvider(): array
    {
        return [
            'select' => ['SELECT * FROM tblclients'],
            'show' => ['SHOW TABLES'],
            'describe' => ["\n-- inventory\nDESCRIBE tblstaff"],
            'explain' => ['/* migration audit */ EXPLAIN SELECT * FROM tblcontacts'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writeQueryProvider(): array
    {
        return [
            'insert' => ['INSERT INTO tblclients (company) VALUES (?)'],
            'update' => ['UPDATE tblstaff SET active = 0'],
            'delete' => ['DELETE FROM tblcontacts'],
            'truncate' => ['TRUNCATE TABLE tbltasks'],
            'schema change' => ['ALTER TABLE tblclients ADD COLUMN test INT'],
            'stored procedure' => ['CALL migrate_customer(?)'],
            'common table expression' => ['WITH clients AS (SELECT * FROM tblclients) SELECT * FROM clients'],
            'locking select' => ['SELECT * FROM tblstaff FOR UPDATE'],
            'server file write' => ["SELECT email FROM tblstaff INTO OUTFILE '/tmp/staff.csv'"],
            'multiple statements' => ['SELECT 1; DELETE FROM tblstaff'],
            'empty statement' => [''],
        ];
    }
}
