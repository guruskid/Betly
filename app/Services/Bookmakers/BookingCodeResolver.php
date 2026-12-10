<?php

namespace App\Services\Bookmakers;

use App\Models\BettingSlip;
use App\Models\BookmakerBookingCode;
use App\Models\BookmakerIntegration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class BookingCodeResolver
{
    /**
     * Why the last external lookup returned nothing, for the user-facing message.
     */
    private ?string $lookupFailure = null;

    /**
     * Resolve a booking code into normalized selections.
     *
     * Resolution order:
     *  1. A slip stored in Betly (bookmaker-confirmed code, share token or BETLY-{id}).
     *  2. The bookmaker's configured lookup endpoint (scraping / partner API).
     *
     * @return array{found: bool, source: ?string, selections: array<int, array<string, mixed>>, message: ?string}
     */
    public function resolve(string $code, ?string $bookmakerSlug = null): array
    {
        $this->lookupFailure = null;

        $raw = trim($code);
        $normalized = Str::upper($raw);

        $slip = $this->localSlip($normalized, $raw, $bookmakerSlug);

        if ($slip) {
            return [
                'found' => true,
                'source' => 'Betly slip',
                'message' => null,
                'selections' => $this->fromSlip($slip),
            ];
        }

        $booking = BookmakerBookingCode::query()
            ->with(['slip.selections', 'slip.bookmaker'])
            ->whereRaw('UPPER(code) = ?', [$normalized])
            ->first();

        if ($booking?->slip) {
            return [
                'found' => true,
                'source' => $booking->bookmaker?->name.' code',
                'message' => null,
                'selections' => $this->fromSlip($booking->slip),
            ];
        }

        if ($bookmakerSlug) {
            $bookmaker = BookmakerIntegration::query()
                ->where('slug', $bookmakerSlug)
                ->where('is_enabled', true)
                ->first();

            if ($bookmaker) {
                $selections = $this->scrape($code, $bookmaker);

                if ($selections !== []) {
                    return [
                        'found' => true,
                        'source' => $bookmaker->name.' lookup',
                        'message' => null,
                        'selections' => $selections,
                    ];
                }

                return [
                    'found' => false,
                    'source' => null,
                    'selections' => [],
                    'message' => 'We could not retrieve this code from '.$bookmaker->name.'. '
                        .($this->lookupFailure ?? 'They may block automated lookups, or the code may be invalid.'),
                ];
            }
        }

        return [
            'found' => false,
            'source' => null,
            'selections' => [],
            'message' => 'No stored slip matches that code. External bookmaker codes can only be decoded '
                .'through a working lookup endpoint — paste the slip text and Betly will analyse it instead.',
        ];
    }

    private function localSlip(string $normalized, string $raw, ?string $bookmakerSlug): ?BettingSlip
    {
        $query = BettingSlip::query()->with(['selections', 'bookmaker']);

        if ($bookmakerSlug) {
            $query->whereHas('bookmaker', fn ($builder) => $builder->where('slug', $bookmakerSlug));
        }

        if (preg_match('/^BETLY-?(\d+)$/', $normalized, $matches)) {
            return $query->whereKey((int) $matches[1])->first();
        }

        return $query->where(function ($builder) use ($normalized, $raw): void {
            $builder->whereRaw('UPPER(code) = ?', [$normalized])
                ->orWhere('share_token', $raw);
        })->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fromSlip(BettingSlip $slip): array
    {
        return $slip->selections
            ->map(fn ($selection): array => [
                'home' => $selection->home_team_name,
                'away' => $selection->away_team_name,
                'market' => $selection->market_name,
                'outcome' => $selection->outcome_label,
                'league' => $selection->league_name,
                'kickoff' => $selection->kickoff_at,
                'odds' => $selection->odds !== null ? (float) $selection->odds : null,
                'probability' => (float) $selection->probability,
            ])
            ->values()
            ->all();
    }

    /**
     * Attempt to fetch a slip from the bookmaker's lookup endpoint.
     *
     * SportyBet and BetKing have working public share endpoints; Bet9ja and
     * any other book can be wired through an admin-configured lookup URL.
     *
     * @return array<int, array<string, mixed>>
     */
    private function scrape(string $code, BookmakerIntegration $integration): array
    {
        $url = $this->lookupUrl($code, $integration);

        if (blank($url)) {
            return [];
        }

        $cacheKey = 'booking-code:'.$integration->slug.':'.Str::upper(trim($code));
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $host = parse_url($url, PHP_URL_HOST) ?: '';

        $headers = [
            'Accept' => 'application/json, text/plain;q=0.9, text/html;q=0.8',
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
                .'(KHTML, like Gecko) Chrome/122.0 Safari/537.36',
            'X-Requested-With' => 'XMLHttpRequest',
        ];

        if ($host !== '') {
            $headers['Referer'] = 'https://'.$host.'/';
            $headers['Origin'] = 'https://'.$host;
        }

        $customHeaders = json_decode((string) ($integration->configuration['lookup_headers'] ?? ''), true);

        if (is_array($customHeaders)) {
            $headers = array_merge($headers, array_map('strval', $customHeaders));
        }

        $isBetKing = $integration->slug === 'betking';
        $timeout = (int) ($integration->configuration['lookup_timeout'] ?? ($isBetKing ? 30 : 20));
        $connectTimeout = $isBetKing ? 10 : 5;
        $attempts = $isBetKing ? 2 : 1;

        $response = null;
        $lastError = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::withHeaders($headers)
                    ->connectTimeout($connectTimeout)
                    // BetKing's public lookup regularly takes 10s+ from
                    // outside Nigeria, so a single short timeout is unreliable.
                    ->timeout($timeout)
                    ->get($url);
                break;
            } catch (Throwable $exception) {
                $lastError = $exception;
                $response = null;

                if ($attempt < $attempts) {
                    usleep(250_000);
                }
            }
        }

        if ($response === null) {
            Log::warning('Bookmaker lookup did not respond', [
                'bookmaker' => $integration->slug,
                'code' => $code,
                'timeout' => $timeout,
                'attempts' => $attempts,
                'error' => $lastError?->getMessage(),
            ]);

            $this->lookupFailure = 'Their lookup did not respond in time. Try again in a moment.';

            return [];
        }

        try {
            if (! $response->successful()) {
                $this->lookupFailure = 'Their lookup returned HTTP '.$response->status().'.';

                return [];
            }

            $payload = $response->json();

            if (! is_array($payload)) {
                $this->lookupFailure = 'Their lookup did not return a readable slip.';

                return [];
            }

            $selections = $this->extractSelections($payload, $integration);

            if ($selections !== []) {
                Cache::put($cacheKey, $selections, now()->addMinutes(10));
            } else {
                $this->lookupFailure = $this->failureReason($payload, $integration);
            }

            return $selections;
        } catch (Throwable $exception) {
            Log::warning('Bookmaker lookup payload failed', [
                'bookmaker' => $integration->slug,
                'code' => $code,
                'error' => $exception->getMessage(),
            ]);

            $this->lookupFailure = 'Their lookup did not respond in time.';

            return [];
        }
    }

    /**
     * Explain an empty lookup in the bookmaker's own terms where possible.
     *
     * @param  array<string, mixed>  $payload
     */
    private function failureReason(array $payload, BookmakerIntegration $integration): string
    {
        $status = data_get($payload, 'R');
        $code = data_get($payload, 'D.ERROR_CODE');
        $message = trim((string) data_get($payload, 'D.ERROR_MESSAGE', ''));

        if ($integration->slug === 'bet9ja' && $status === 'ERROR') {
            if ((int) $code === 333 || $message === '') {
                return 'Bet9ja rejected the code itself. Double-check that the code is complete and still saved on your Bet9ja slip.';
            }

            return 'Bet9ja said: '.$message.' (error '.$code.').';
        }

        if (filled($message)) {
            return 'They said: '.$message;
        }

        return 'The code opened but no selections were readable, so the code may be invalid.';
    }

    private function lookupUrl(string $code, BookmakerIntegration $integration): ?string
    {
        $template = $integration->configuration['lookup_url'] ?? null;

        if (blank($template)) {
            $template = match ($integration->slug) {
                'sportybet' => 'https://www.sportybet.com/api/ng/orders/share/{code}',
                'betking' => 'https://www.betking.com/api/sports/v1/bet/Booked/{code}/en',
                'bet9ja' => 'https://coupon.bet9ja.com/desktop/feapi/CouponAjax/GetBookABetCouponV2?couponCode={code}&type=TYPE_DESKTOP_REPRINT',
                default => null,
            };
        }

        return blank($template)
            ? null
            : str_replace('{code}', rawurlencode(trim($code)), (string) $template);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function extractSelections(array $payload, BookmakerIntegration $integration): array
    {
        $path = $integration->configuration['lookup_selections_path'] ?? null;

        if (filled($path)) {
            $configured = data_get($payload, $path);

            if (is_array($configured)) {
                $normalized = $this->normalizeList($configured);

                if ($normalized !== []) {
                    return $normalized;
                }
            }
        }

        $byBookmaker = match ($integration->slug) {
            'sportybet' => $this->sportyBetSelections($payload),
            'betking' => $this->betKingSelections($payload),
            'bet9ja' => $this->bet9jaSelections($payload),
            default => [],
        };

        if ($byBookmaker !== []) {
            return $byBookmaker;
        }

        foreach (['data.selections', 'data.outcomes', 'selections', 'outcomes', 'BookedCoupon.Odds', 'data'] as $guess) {
            $candidate = data_get($payload, $guess);

            if (is_array($candidate)) {
                $normalized = $this->normalizeList($candidate);

                if ($normalized !== []) {
                    return $normalized;
                }
            }
        }

        return $this->flattenSelections($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function sportyBetSelections(array $payload): array
    {
        $events = data_get($payload, 'data.outcomes');

        if (! is_array($events)) {
            return [];
        }

        $selections = [];

        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            $home = $event['homeTeamName'] ?? $event['home'] ?? null;
            $away = $event['awayTeamName'] ?? $event['away'] ?? null;
            $league = data_get($event, 'sport.category.tournament.name');
            $markets = $event['markets'] ?? [];

            if (! is_array($markets)) {
                continue;
            }

            foreach ($markets as $market) {
                if (! is_array($market)) {
                    continue;
                }

                $marketName = $market['desc'] ?? $market['name'] ?? null;
                $outcomes = $market['outcomes'] ?? [];

                if (! is_array($outcomes) || $outcomes === []) {
                    continue;
                }

                $selected = null;

                foreach ($outcomes as $outcome) {
                    if (is_array($outcome) && (($outcome['isSelected'] ?? false) || ($outcome['selected'] ?? false) || ($outcome['hit'] ?? false))) {
                        $selected = $outcome;

                        break;
                    }
                }

                $selected ??= reset($outcomes);
                $outcomeName = is_array($selected) ? ($selected['desc'] ?? $selected['name'] ?? null) : null;
                $odds = is_array($selected) && is_numeric($selected['odds'] ?? null) ? (float) $selected['odds'] : null;

                if (blank($home) || blank($away) || blank($marketName) || blank($outcomeName)) {
                    continue;
                }

                [$marketCode, $outcomeCode] = $this->canonical((string) $marketName, (string) $outcomeName, $market['specifier'] ?? null);

                $selections[] = [
                    'home' => (string) $home,
                    'away' => (string) $away,
                    'market' => (string) $marketName,
                    'outcome' => (string) $outcomeName,
                    'market_code' => $marketCode,
                    'outcome_code' => $outcomeCode,
                    'odds' => $odds,
                    'league' => $league,
                    'probability' => null,
                ];
            }
        }

        return $selections;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function betKingSelections(array $payload): array
    {
        $odds = data_get($payload, 'BookedCoupon.Odds');

        if (! is_array($odds)) {
            return [];
        }

        $selections = [];

        foreach ($odds as $odd) {
            if (! is_array($odd)) {
                continue;
            }

            $event = (string) ($odd['MatchName'] ?? $odd['EventName'] ?? '');
            [$home, $away] = $this->splitEvent($event);
            $market = $odd['MarketName'] ?? $odd['marketName'] ?? null;
            $outcome = $odd['SelectionName'] ?? $odd['selectionName'] ?? null;

            if (blank($home) || blank($away) || blank($market) || blank($outcome)) {
                continue;
            }

            $oddsValue = $odd['OddValue'] ?? $odd['oddValue'] ?? null;
            [$marketCode, $outcomeCode] = $this->canonical(
                (string) $market,
                (string) $outcome,
                (string) ($odd['SpecialValue'] ?? ''),
                $odd['Spread'] ?? null,
            );

            $selections[] = [
                'home' => $home,
                'away' => $away,
                'market' => (string) $market,
                'outcome' => (string) $outcome,
                'market_code' => $marketCode,
                'outcome_code' => $outcomeCode,
                'odds' => is_numeric($oddsValue) ? (float) $oddsValue : null,
                'league' => $odd['TournamentName'] ?? $odd['Championship'] ?? $odd['CategoryName'] ?? null,
                'probability' => null,
            ];
        }

        return $selections;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function bet9jaSelections(array $payload): array
    {
        $rows = data_get($payload, 'D.O');

        if (! is_array($rows)) {
            return [];
        }

        $selections = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $event = trim((string) ($row['E_NAME'] ?? ''));
            $group = trim((string) ($row['GN'] ?? ''));
            $sport = trim((string) ($row['sportName'] ?? ''));

            // Skip virtual / zoom games that reuse real club names.
            $haystack = $event.' '.$group.' '.$sport;

            if (str_starts_with($event, 'Z.') || str_starts_with($event, 'S.')
                || stripos($haystack, 'Zoom') !== false
                || stripos($haystack, 'Virtual') !== false) {
                continue;
            }

            // Standard markets name the fixture in E_NAME and the league in GN.
            // Specials / bet-builder legs invert that: GN holds the fixture and
            // E_NAME holds the selection ("Manchester Utd To Win, ... to Score").
            [$home, $away] = $this->splitEvent($event);
            $league = $group;
            $selection = (string) ($row['SGN'] ?? '');

            if (blank($home) || blank($away)) {
                [$home, $away] = $this->splitEvent($group);
                $league = $sport;
                $selection = $event !== '' ? $event : $selection;
            }

            $market = (string) ($row['M_NAME'] ?? '');

            if (blank($market)) {
                $market = $sport;
            }

            if (blank($home) || blank($away) || blank($market) || blank($selection)) {
                continue;
            }

            $oddsValue = $row['V'] ?? null;
            [$marketCode, $outcomeCode] = $this->canonical($market, $selection);

            $selections[] = [
                'home' => $home,
                'away' => $away,
                'market' => $market,
                'outcome' => $selection,
                'market_code' => $marketCode,
                'outcome_code' => $outcomeCode,
                'odds' => is_numeric($oddsValue) ? (float) $oddsValue : null,
                'league' => $league,
                'kickoff' => $row['STARTDATEUTC'] ?? $row['STARTDATE'] ?? null,
                'probability' => null,
            ];
        }

        return $selections;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normalizeList(array $items): array
    {
        return collect($items)
            ->map(fn (mixed $item): ?array => $this->normalizeSelection($item))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Recursively find objects that look like selections.
     *
     * @return array<int, array<string, mixed>>
     */
    private function flattenSelections(mixed $node): array
    {
        if (! is_array($node)) {
            return [];
        }

        $normalized = $this->normalizeSelection($node);

        if ($normalized !== null) {
            return [$normalized];
        }

        $selections = [];

        foreach ($node as $child) {
            if (is_array($child)) {
                $selections = array_merge($selections, $this->flattenSelections($child));
            }
        }

        return $selections;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function splitEvent(string $event): array
    {
        $parts = preg_split('/\s+(?:vs\.?|v\.?|—|–|-)\s+/i', trim($event));

        if (! is_array($parts) || count($parts) < 2) {
            return [null, null];
        }

        return [trim($parts[0]), trim($parts[1])];
    }

    /**
     * Expose canonical market/outcome codes for callers that parse selections
     * outside a bookmaker payload (configured lookups, pasted slip text).
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function canonicalCodes(string $market, string $outcome): array
    {
        return $this->canonical($market, $outcome);
    }

    /**
     * Translate a bookmaker market/outcome pair into Betly's canonical codes.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function canonical(string $market, string $outcome, ?string $specifier = null, mixed $spread = null): array
    {
        $m = $this->norm($market);
        $o = $this->norm($outcome);
        $rawOutcome = trim($outcome);

        // Combination markets cannot be reduced to a single Betly market.
        if (str_contains($market, '&') || str_contains($m, 'combo')) {
            return [null, null];
        }

        // Bet9ja-style O@2.5 / U@2.5 selections.
        if (preg_match('/^([OU])@([0-9]+(?:\.[0-9]+)?)$/i', $rawOutcome, $matches)) {
            $line = str_replace('.', '_', $matches[2]);
            $side = strtoupper($matches[1]) === 'O' ? 'over_' : 'under_';

            if (str_contains($m, 'corner')) {
                return ['corners_over_under', $side.$line];
            }

            if (str_contains($m, 'card')) {
                return ['cards_over_under', $side.$line];
            }

            if (str_contains($m, 'half') || str_contains($m, '1st')) {
                return ['ht_over_under_'.$line, $side.$line];
            }

            $suffix = $this->canonicalGoalLine($side, $matches[2]);

            return ['over_under_'.$suffix, $side.$suffix];
        }

        // Half-time markets must be checked before the generic 1X2 branch.
        if ((str_contains($m, 'half time') && str_contains($m, 'full time')) || str_contains($m, 'ht ft') || str_contains($m, 'htft')) {
            return ['htft', $this->htftCode($outcome)];
        }

        if (str_contains($m, 'half time result') || str_contains($m, 'ht result') || str_contains($m, '1st half result') || str_contains($m, '1x2 1st half') || str_contains($m, '1x2 first half')) {
            return ['ht_result', $this->resultCode($o)];
        }

        if (str_contains($m, '1x2') || str_contains($m, 'match result') || str_contains($m, 'match winner') || str_contains($m, '1up')) {
            return ['match_result', $this->resultCode($o)];
        }

        if (str_contains($m, 'double chance')) {
            $code = match (true) {
                in_array($o, ['1x', 'home or draw', 'home draw'], true) => 'home_or_draw',
                in_array($o, ['12', 'home or away', 'home away'], true) => 'home_or_away',
                in_array($o, ['x2', 'draw or away', 'draw away'], true) => 'draw_or_away',
                default => null,
            };

            return ['double_chance', $code];
        }

        if (str_contains($m, 'both teams') || str_contains($m, 'btts') || $m === 'gg ng' || str_contains($m, 'gg')) {
            $code = match (true) {
                in_array($o, ['gg', 'yes', 'y', 'both teams to score yes'], true) => 'yes',
                in_array($o, ['ng', 'no', 'n', 'both teams to score no'], true) => 'no',
                default => null,
            };

            return ['btts', $code];
        }

        if (str_contains($m, 'over') || str_contains($m, 'under') || str_contains($m, 'total goals') || $m === 'total') {
            $line = $this->totalLine($specifier, $outcome);

            if ($line !== null) {
                $side = str_contains($o, 'over') ? 'over_' : (str_contains($o, 'under') ? 'under_' : null);

                if ($side === null) {
                    return ['over_under_'.str_replace('.', '_', $line), null];
                }

                $suffix = $this->canonicalGoalLine($side, $line);

                return ['over_under_'.$suffix, $side.$suffix];
            }
        }

        if (str_contains($m, 'correct score')) {
            $score = preg_replace('/[^0-9]+/', '_', $o);

            return ['correct_score', $score !== '' ? $score : null];
        }

        if (str_contains($m, 'corners')) {
            $line = $this->totalLine($specifier, $outcome);

            if ($line !== null) {
                $suffix = str_replace('.', '_', $line);

                return ['corners_over_under', str_contains($o, 'under') ? 'under_'.$suffix : 'over_'.$suffix];
            }
        }

        if (str_contains($m, 'cards')) {
            $line = $this->totalLine($specifier, $outcome);

            if ($line !== null) {
                $suffix = str_replace('.', '_', $line);

                return ['cards_over_under', str_contains($o, 'under') ? 'under_'.$suffix : 'over_'.$suffix];
            }
        }

        if (str_contains($m, 'draw no bet') || $m === 'dnb') {
            $result = $this->resultCode($o);

            return ['draw_no_bet', match ($result) {
                'home' => 'home_dnb',
                'away' => 'away_dnb',
                default => null,
            }];
        }

        return [null, null];
    }

    private function resultCode(string $normalized): ?string
    {
        return match (true) {
            in_array($normalized, ['1', 'home', 'home win'], true) => 'home',
            in_array($normalized, ['x', 'draw'], true) => 'draw',
            in_array($normalized, ['2', 'away', 'away win'], true) => 'away',
            default => null,
        };
    }

    private function htftCode(string $outcome): ?string
    {
        $normalized = str_replace([' ', '-', ':'], '_', $this->norm($outcome));

        return [
            '1_1' => 'home_home', '1_x' => 'home_draw', '1_2' => 'home_away',
            'x_1' => 'draw_home', 'x_x' => 'draw_draw', 'x_2' => 'draw_away',
            '2_1' => 'away_home', '2_x' => 'away_draw', '2_2' => 'away_away',
            'home_home' => 'home_home', 'home_draw' => 'home_draw', 'home_away' => 'home_away',
            'draw_home' => 'draw_home', 'draw_draw' => 'draw_draw', 'draw_away' => 'draw_away',
            'away_home' => 'away_home', 'away_draw' => 'away_draw', 'away_away' => 'away_away',
        ][$normalized] ?? null;
    }

    /**
     * Goals are whole numbers, so a whole-number line covers the same event as
     * the half-line just below it for an under and just above it for an over
     * (Under 3 == Under 2.5, Over 3 == Over 3.5). Normalise to the modelled
     * line so the AI model scores the leg instead of returning no probability.
     */
    private function canonicalGoalLine(string $side, string $line): string
    {
        if (str_contains($line, '.')) {
            return str_replace('.', '_', $line);
        }

        $value = (float) $line;

        if ($side === 'under_' && $value >= 1) {
            $value -= 0.5;
        } elseif ($side === 'over_') {
            $value += 0.5;
        }

        $formatted = rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');

        return str_replace('.', '_', $formatted);
    }

    private function totalLine(?string $specifier, string $outcome): ?string
    {
        foreach ([$specifier, $outcome] as $source) {
            if ($source !== null && preg_match('/([0-9]+(?:\.[0-9]+)?)/', $source, $matches)) {
                return $matches[1];
            }
        }

        return null;
    }

    private function norm(string $value): string
    {
        $value = Str::ascii($value);
        $value = Str::lower($value);
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        return trim($value);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeSelection(mixed $selection): ?array
    {
        if (! is_array($selection)) {
            return null;
        }

        $home = $this->firstValue($selection, ['home', 'home_team', 'homeTeam', 'team1', 'home_name', 'homeName']);
        $away = $this->firstValue($selection, ['away', 'away_team', 'awayTeam', 'team2', 'away_name', 'awayName']);
        $event = $this->firstValue($selection, ['event', 'fixture', 'match', 'game', 'event_name', 'eventName']);

        if ((blank($home) || blank($away)) && filled($event)) {
            $parts = preg_split('/\s+(?:vs\.?|v\.?|—|–|-)\s+/i', (string) $event);

            if (is_array($parts) && count($parts) >= 2) {
                $home = $home ?: trim($parts[0]);
                $away = $away ?: trim($parts[1]);
            }
        }

        $market = $this->firstValue($selection, ['market', 'market_name', 'marketName', 'market_type', 'bet_type', 'betType']);
        $outcome = $this->firstValue($selection, ['outcome', 'selection', 'outcome_label', 'outcomeLabel', 'pick', 'selection_name', 'selectionName']);

        if (blank($home) || blank($away) || blank($market) || blank($outcome)) {
            return null;
        }

        [$marketCode, $outcomeCode] = $this->canonical((string) $market, (string) $outcome);

        return [
            'home' => (string) $home,
            'away' => (string) $away,
            'market' => (string) $market,
            'outcome' => (string) $outcome,
            'market_code' => $marketCode,
            'outcome_code' => $outcomeCode,
            'league' => $this->firstValue($selection, ['league', 'league_name', 'leagueName']),
            'kickoff' => $this->firstValue($selection, ['kickoff', 'kickoff_at', 'start_time', 'startTime']),
            'probability' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $keys
     */
    private function firstValue(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (filled($data[$key] ?? null)) {
                return $data[$key];
            }
        }

        return null;
    }
}
