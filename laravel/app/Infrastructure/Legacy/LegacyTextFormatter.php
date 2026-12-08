<?php

namespace App\Infrastructure\Legacy;

final class LegacyTextFormatter
{
    public function lineBreaksPreservingHtml(string $value): string
    {
        if (! preg_match('#</.*>#', $value)) {
            return nl2br($value);
        }

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $value));
        $output = '';

        foreach ($lines as $line) {
            $line = rtrim($line);
            if (! preg_match('#</?[^/<>]*>$#', $line)) {
                $line .= '<br />';
            }
            $output .= $line."\n";
        }

        return $output;
    }
}
