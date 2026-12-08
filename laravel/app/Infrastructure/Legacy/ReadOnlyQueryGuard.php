<?php

namespace App\Infrastructure\Legacy;

use App\Exceptions\LegacyWriteAttemptException;

final class ReadOnlyQueryGuard
{
    private const array ALLOWED_STATEMENTS = [
        'desc',
        'describe',
        'explain',
        'select',
        'show',
    ];

    /**
     * @throws LegacyWriteAttemptException
     */
    public function assertReadOnly(string $query): void
    {
        $statement = $this->firstStatementKeyword($query);

        if (! in_array($statement, self::ALLOWED_STATEMENTS, true)
            || $this->containsAdditionalStatement($query)
            || $this->containsSelectSideEffect($query)) {
            throw LegacyWriteAttemptException::forQuery();
        }
    }

    private function containsAdditionalStatement(string $query): bool
    {
        return preg_match('/;\s*\S/s', $query) === 1;
    }

    private function containsSelectSideEffect(string $query): bool
    {
        return preg_match(
            '/\b(?:for\s+update|lock\s+in\s+share\s+mode|into\s+(?:dump|out)file)\b/i',
            $query,
        ) === 1;
    }

    private function firstStatementKeyword(string $query): ?string
    {
        $withoutLeadingComments = preg_replace(
            '/\A(?:\xEF\xBB\xBF|\s+|--[^\r\n]*(?:\r?\n|\z)|#[^\r\n]*(?:\r?\n|\z)|\/\*.*?\*\/)+/s',
            '',
            $query,
        );

        if (! is_string($withoutLeadingComments)
            || preg_match('/\A([a-z]+)/i', $withoutLeadingComments, $matches) !== 1) {
            return null;
        }

        return mb_strtolower($matches[1]);
    }
}
