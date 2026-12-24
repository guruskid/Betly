<?php

namespace App\Services\Bookmakers;

use Illuminate\Support\Str;

class SlipTextParser
{
    public function __construct(private readonly BookingCodeResolver $resolver) {}

    /**
     * Parse pasted slip text into normalized selections.
     *
     * Accepted line formats (one leg per line):
     *   Home vs Away | Market | Outcome
     *   Home vs Away — Market: Outcome
     *   Home - Away - Market - Outcome
     *
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $selections = [];

        foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || Str::startsWith($line, '#')) {
                continue;
            }

            $parts = array_values(array_filter(
                array_map('trim', preg_split('/\s*\|\s*/', $line) ?: []),
                fn (string $part): bool => $part !== '',
            ));

            if (count($parts) < 3 && preg_match('/^(.*?)\s+[—–-]\s+(.*?):\s*(.*)$/u', $line, $matches)) {
                $parts = [trim($matches[1]), trim($matches[2]), trim($matches[3])];
            }

            if (count($parts) < 3) {
                continue;
            }

            $event = $parts[0];
            $market = $parts[1];
            $outcome = $parts[2];

            $teams = preg_split('/\s+(?:vs\.?|v\.?)\s+/i', $event) ?: [];

            if (count($teams) < 2) {
                continue;
            }

            [$marketCode, $outcomeCode] = $this->resolver->canonicalSelectionCodes($market, $outcome, trim($teams[0]), trim($teams[1]));
            $line = $this->resolver->canonicalLine($market, $outcome);

            $selections[] = [
                'home' => trim($teams[0]),
                'away' => trim($teams[1]),
                'market' => $market,
                'outcome' => $outcome,
                'market_code' => $marketCode,
                'outcome_code' => $outcomeCode,
                'line' => $line,
                'probability' => null,
            ];
        }

        return $selections;
    }
}
