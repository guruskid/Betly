<?php

namespace App\Services\Bookmakers;

use App\Models\BettingSlip;
use App\Models\BookmakerBookingCode;
use App\Models\BookmakerIntegration;
use App\Services\Football\TeamNameKey;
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
        $isBet9ja = $integration->slug === 'bet9ja';
        $isBetKing = $integration->slug === 'betking';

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

        if ($isBet9ja) {
            // Bet9ja's edge rejects requests lacking the same browser headers
            // its own sportsbook sends. Without these it returns a 403 HTML
            // page even when the code is valid.
            $headers = array_merge($headers, [
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'en-GB,en;q=0.9',
                'Sec-Fetch-Dest' => 'empty',
                'Sec-Fetch-Mode' => 'cors',
                'Sec-Fetch-Site' => 'same-origin',
            ]);
        }

        $customHeaders = json_decode((string) ($integration->configuration['lookup_headers'] ?? ''), true);

        if (is_array($customHeaders)) {
            $headers = array_merge($headers, array_map('strval', $customHeaders));
        }

        $timeout = (int) ($integration->configuration['lookup_timeout'] ?? ($isBetKing ? 30 : 20));
        $connectTimeout = $isBetKing ? 10 : 5;
        $attempts = $isBetKing || $isBet9ja ? 2 : 1;

        $response = null;
        $lastError = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $pending = Http::withHeaders($headers)
                    ->connectTimeout($connectTimeout)
                    // BetKing's public lookup regularly takes 10s+ from
                    // outside Nigeria, so a single short timeout is unreliable.
                    ->timeout($timeout);

                if ($isBet9ja) {
                    $pending->withOptions(['version' => '2.0']);
                }

                $response = $pending->get($url);

                if (! $isBet9ja || $response->successful() || $response->status() !== 403) {
                    break;
                }
            } catch (Throwable $exception) {
                $lastError = $exception;
                $response = null;
            }

            if ($attempt < $attempts) {
                usleep(250_000);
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
                $payload = $isBet9ja && $response->status() === 403
                    ? $this->bet9jaReaderPayload($url, $code)
                    : null;

                if (! is_array($payload)) {
                    $this->lookupFailure = 'Their lookup returned HTTP '.$response->status().'.';

                    return [];
                }
            } else {
                $payload = $response->json();
            }

            if (! is_array($payload)) {
                $this->lookupFailure = 'Their lookup did not return a readable slip.';

                return [];
            }

            $selections = $this->extractSelections($payload, $integration);

            if ($selections !== []) {
                Cache::put($cacheKey, $selections, now()->addMinutes(10));
            } else {
                if ($integration->slug === 'betking') {
                    Log::warning('BetKing lookup returned no readable selections', [
                        'code' => $code,
                        'status' => data_get($payload, 'ResponseStatus'),
                        'has_coupon' => is_array(data_get($payload, 'BookedCoupon')),
                        'odds_count' => is_array(data_get($payload, 'BookedCoupon.Odds'))
                            ? count((array) data_get($payload, 'BookedCoupon.Odds'))
                            : null,
                    ]);
                }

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
     * Bet9ja blocks non-Nigerian datacenter egress with an HTTP 403 at its
     * Akamai edge. When that happens, retry the same public coupon endpoint
     * through the configured reader/proxy service and parse the JSON payload
     * from its plain-text response.
     *
     * @return array<string, mixed>|null
     */
    private function bet9jaReaderPayload(string $url, string $code): ?array
    {
        $readerUrl = rtrim((string) config('betly.bet9ja_lookup_reader_url', ''), '/');

        if ($readerUrl === '' || ! str_starts_with($url, 'https://')) {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'Accept' => 'text/plain',
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
                    .'(KHTML, like Gecko) Chrome/122.0 Safari/537.36',
            ])
                ->connectTimeout(5)
                ->timeout(25)
                ->get($readerUrl.'/'.$url);
        } catch (Throwable $exception) {
            Log::warning('Bet9ja lookup reader did not respond', [
                'code' => $code,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Bet9ja lookup reader failed', [
                'code' => $code,
                'status' => $response->status(),
            ]);

            return null;
        }

        $body = $response->body();
        $start = strpos($body, '{');
        $end = strrpos($body, '}');

        if ($start === false || $end === false || $end <= $start) {
            return null;
        }

        $payload = json_decode(substr($body, $start, $end - $start + 1), true);

        return is_array($payload) ? $payload : null;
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

        if ($integration->slug === 'betking') {
            $responseStatus = (int) data_get($payload, 'ResponseStatus', 0);
            $coupon = data_get($payload, 'BookedCoupon');

            if ($responseStatus !== 1 || ! is_array($coupon)) {
                return 'BetKing rejected the code itself. Double-check that you copied the full booking code (not a match or ticket code), that it is still active, and that it was created on BetKing.';
            }

            $odds = data_get($payload, 'BookedCoupon.Odds');

            if (is_array($odds) && $odds === []) {
                return 'BetKing returned this coupon with no selections. Create a fresh booking code on BetKing and try again.';
            }

            return 'The code opened but its selections could not be read. Paste the slip text below or create a fresh BetKing booking code.';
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
                'bet9ja' => 'https://sports.bet9ja.com/desktop/feapi/CouponAjax/GetBookABetCouponV2?couponCode={code}&v_cache_version=1.333.2.253',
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

                [$marketCode, $outcomeCode] = $this->canonicalSelectionCodes((string) $marketName, (string) $outcomeName, (string) $home, (string) $away);
                $line = $this->canonicalLine((string) $marketName, (string) $outcomeName, $market['specifier'] ?? null);

                $selections[] = [
                    'home' => (string) $home,
                    'away' => (string) $away,
                    'market' => (string) $marketName,
                    'outcome' => (string) $outcomeName,
                    'market_code' => $marketCode,
                    'outcome_code' => $outcomeCode,
                    'line' => $line,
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
            [$marketCode, $outcomeCode] = $this->canonicalSelectionCodes(
                (string) $market,
                (string) $outcome,
                (string) $home,
                (string) $away,
            );
            $line = $this->canonicalLine((string) $market, (string) $outcome, (string) ($odd['SpecialValue'] ?? ''));

            $selections[] = [
                'home' => $home,
                'away' => $away,
                'market' => (string) $market,
                'outcome' => (string) $outcome,
                'market_code' => $marketCode,
                'outcome_code' => $outcomeCode,
                'line' => $line,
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
            [$marketCode, $outcomeCode] = $this->canonicalSelectionCodes($market, $selection, (string) $home, (string) $away);
            $line = $this->canonicalLine($market, $selection, (string) ($row['HND'] ?? ''));

            $selections[] = [
                'home' => $home,
                'away' => $away,
                'market' => $market,
                'outcome' => $selection,
                'market_code' => $marketCode,
                'outcome_code' => $outcomeCode,
                'line' => $line,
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
     * Canonical codes with team context for team-total markets whose home/away
     * side is named in the market label (e.g. "Wydad AC Over/Under").
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function canonicalSelectionCodes(string $market, string $outcome, string $home, string $away): array
    {
        [$marketCode, $outcomeCode] = $this->canonical($market, $outcome);

        if ($marketCode !== 'team_total_goals') {
            return [$marketCode, $outcomeCode];
        }

        $normalized = $this->norm($market);
        $prefix = trim(preg_replace('/\s+(?:over under|o u)$/', '', $normalized) ?? '');
        $prefixTokens = TeamNameKey::tokens($prefix);
        $homeTokens = TeamNameKey::tokens($home);
        $awayTokens = TeamNameKey::tokens($away);

        if ($prefixTokens === [] || ($homeTokens === [] && $awayTokens === [])) {
            return [null, null];
        }

        $homeShared = count(array_intersect($prefixTokens, $homeTokens));
        $awayShared = count(array_intersect($prefixTokens, $awayTokens));

        if ($homeShared === 0 && $awayShared === 0) {
            return [null, null];
        }

        return $homeShared >= $awayShared
            ? ['home_team_goals', $outcomeCode]
            : ['away_team_goals', $outcomeCode];
    }

    /**
     * The exact line a selection refers to when the outcome carries its own
     * handicap/total (e.g. "Away (-2.5)" or "Over 207.5").
     */
    public function canonicalLine(string $market, string $outcome, ?string $specifier = null): ?float
    {
        $rawOutcome = trim($outcome);
        $marketNorm = $this->norm($market);

        if (str_contains($marketNorm, 'goal bound') && preg_match('/^1\s+3$/', $this->norm($outcome)) === 1) {
            return 0.5;
        }

        if (str_contains($marketNorm, 'checkout total') && preg_match('/([0-9]+(?:\.[0-9]+)?)/', $outcome, $lineMatch) === 1) {
            return (float) $lineMatch[1];
        }

        if (preg_match('/^(home|away)\s*\(\s*([0-9]+):([0-9]+)\s*\)$/i', $rawOutcome, $scoreLine)) {
            // European/score handicap notation "(0:2)" adds the second score to
            // the away side, so the home margin threshold is b - a.
            return (float) ((int) $scoreLine[3] - (int) $scoreLine[2]);
        }

        if (preg_match('/^(home|away)\s*\(\s*([+-]?[0-9]+(?:\.[0-9]+)?)\s*\)$/i', $rawOutcome, $matches)) {
            $value = (float) $matches[2];

            // Betly stores spreads as the home-margin threshold: Home (-9.5)
            // means the home side must win by more than 9.5 (line +9.5), while
            // Away (-2.5) means home +2.5 (line -2.5).
            return strtolower($matches[1]) === 'home' ? -$value : $value;
        }

        [$marketCode] = $this->canonical($market, $outcome, $specifier);

        if (in_array($marketCode, ['total_points', 'team_points', 'total_free_throws', 'ht_total_points', 'first_game_total_points', 'team_total_goals', 'home_team_goals', 'away_team_goals', 'total_games', 'total_sets', 'total_rounds', 'total_runs', 'team_runs'], true)) {
            $line = $this->totalLine($specifier, $outcome);

            return $line !== null ? (float) $line : null;
        }

        if ($marketCode === 'game_handicap') {
            $line = $this->totalLine($specifier, $outcome) ?? $this->totalLine($this->norm($market), null);

            if ($line !== null) {
                $signed = preg_match('/-\s*([0-9]+(?:\.[0-9]+)?)/', (string) $specifier, $negative)
                    ? -1.0 * (float) $negative[1]
                    : (float) $line;

                return -1.0 * $signed;
            }
        }

        if ($marketCode === 'point_spread') {
            $marketNorm = $this->norm($market);
            $line = $this->totalLine($specifier, $outcome) ?? $this->totalLine($marketNorm, null);

            if ($line !== null) {
                $signed = preg_match('/-\s*([0-9]+(?:\.[0-9]+)?)/', (string) $specifier, $negative)
                    ? -1.0 * (float) $negative[1]
                    : (float) $line;

                return -1.0 * $signed;
            }
        }

        return null;
    }

    /**
     * @return array{0: string, 1: float}|null
     */
    private function basketballSpreadOutcome(string $rawOutcome): ?array
    {
        if (preg_match('/^(home|away)\s*\(\s*([0-9]+):([0-9]+)\s*\)$/i', trim($rawOutcome), $scoreLine)) {
            return [strtolower($scoreLine[1]), (float) ((int) $scoreLine[3] - (int) $scoreLine[2])];
        }

        if (! preg_match('/^(home|away)\s*\(\s*([+-]?[0-9]+(?:\.[0-9]+)?)\s*\)$/i', trim($rawOutcome), $matches)) {
            return null;
        }

        $side = strtolower($matches[1]);
        $value = (float) $matches[2];

        return [$side, $side === 'home' ? -$value : $value];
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

        // Excluded Number of Goals (home, away or first half). The selected
        // number wins unless that exact goal count occurs.
        if (str_contains($m, 'excluded') && str_contains($m, 'goal')) {
            $marketCode = match (true) {
                str_contains($m, 'first half'), str_contains($m, '1st half') => 'excluded_goals_first_half',
                str_contains($m, 'away') => 'excluded_goals_away',
                str_contains($m, 'home') => 'excluded_goals_home',
                default => null,
            };

            if ($marketCode === null) {
                return [null, null];
            }

            $outcomeCode = match (true) {
                $o === '0' => '0',
                $o === '1' => '1',
                $o === '2' => '2',
                $o === '3', str_contains($o, '3 plus'), str_contains($o, '3 or more') => '3plus',
                default => null,
            };

            return $outcomeCode !== null ? [$marketCode, $outcomeCode] : [null, null];
        }

        // Both Halves Under 1.5: yes when each half has at most one goal.
        if (str_contains($m, 'both halves') && str_contains($m, 'under') && str_contains($market, '1.5')) {
            $answer = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            return $answer !== null ? ['both_halves_under_1_5', $answer] : [null, null];
        }

        // Team to win either half.
        if (str_contains($m, 'win either half') || str_contains($m, 'wins either half')) {
            $side = str_contains($m, 'away') ? 'away' : (str_contains($m, 'home') ? 'home' : null);
            $answer = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            return $side !== null && $answer !== null ? [$side.'_win_either_half', $answer] : [null, null];
        }

        // Team to win to nil (wins while keeping a clean sheet).
        if (str_contains($m, 'win to nil') || str_contains($m, 'wins to nil')) {
            $side = str_contains($m, 'away') ? 'away' : (str_contains($m, 'home') ? 'home' : null);
            $answer = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            return $side !== null && $answer !== null ? [$side.'_win_to_nil', $answer] : [null, null];
        }

        // Draw or GG (both teams to score) is a union, not plain BTTS.
        if (str_contains($m, 'draw or gg') || str_contains($m, 'draw or both teams')) {
            $answer = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            return $answer !== null ? ['draw_or_btts', $answer] : [null, null];
        }

        // Double Chance - 1UP pays early when the selected side leads by one
        // goal at any moment; the draw still settles as a normal draw.
        if (str_contains($m, 'double chance')
            && (str_contains($m, '1up') || str_contains($m, '1 up'))) {
            $code = match (true) {
                str_contains($o, 'home or draw') || str_contains($o, 'home draw') || $o === '1x' => 'home_or_draw',
                str_contains($o, 'draw or away') || str_contains($o, 'draw away') || $o === 'x2' => 'draw_or_away',
                default => null,
            };

            return $code !== null ? ['double_chance_1up', $code] : [null, null];
        }

        // Darts first-leg checkout total.
        if (str_contains($m, '1st leg checkout total') || str_contains($m, 'first leg checkout total')) {
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            return $side !== null ? ['first_leg_checkout_total', $side] : [null, null];
        }

        // Boxing: fight goes the distance and total rounds.
        if (str_contains($m, 'go the distance') || str_contains($m, 'goes the distance')
            || str_contains($m, 'fight distance')) {
            $answer = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            return $answer !== null ? ['fight_goes_distance', $answer] : [null, null];
        }

        if (str_contains($m, 'total rounds') || str_contains($m, 'total round')
            || str_contains($m, 'rounds over under') || str_contains($m, 'over under rounds')) {
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            return $side !== null ? ['total_rounds', $side] : [null, null];
        }

        // Tennis first-set winner.
        if ((str_contains($m, '1st set') || str_contains($m, 'first set') || str_contains($m, 'set 1'))
            && str_contains($m, 'winner')) {
            $side = $this->resultCode($o) ?? match (true) {
                str_contains($o, 'home') => 'home',
                str_contains($o, 'away') => 'away',
                default => null,
            };

            return $side !== null ? ['set_winner', $side] : [null, null];
        }

        // Cricket total runs and home team runs.
        if (str_contains($m, 'total runs') || str_contains($m, 'runs over under') || str_contains($m, 'over under runs')) {
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            return $side !== null ? ['total_runs', $side] : [null, null];
        }

        if (str_contains($m, 'team runs') || str_contains($m, 'home team runs')
            || (str_contains($m, 'runs') && (str_contains($o, 'over') || str_contains($o, 'under')) && ! str_contains($m, 'total'))) {
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            return $side !== null ? ['team_runs', $side] : [null, null];
        }

        // Tennis total games and total sets lines. Checked before generic
        // over/under because the market name also contains over/under wording.
        if (! str_contains($m, 'point')
            && (str_contains($m, 'total games') || str_contains($m, 'game total')
                || (str_contains($m, 'games') && (str_contains($m, 'over') || str_contains($m, 'under'))))) {
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            return $side !== null ? ['total_games', $side] : [null, null];
        }

        if (! str_contains($m, 'point')
            && (str_contains($m, 'total sets') || str_contains($m, 'set total')
                || (str_contains($m, 'sets') && (str_contains($m, 'over') || str_contains($m, 'under'))))) {
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            return $side !== null ? ['total_sets', $side] : [null, null];
        }

        // Result-or-over 2.5 combos ("Draw or Over 2.5", "Away or Over 2.5").
        if (str_contains($m, 'or over 2 5')) {
            $side = match (true) {
                str_contains($m, 'draw') => 'draw',
                str_contains($m, 'away') => 'away',
                str_contains($m, 'home') => 'home',
                default => null,
            };
            $answer = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            if ($side !== null && $answer !== null) {
                return [$side.'_or_over_2_5', $answer];
            }

            return [null, null];
        }

        // Double Chance combined with a total-goals line.
        if (str_contains($m, 'double chance')
            && (str_contains($m, 'over under') || str_contains($m, 'under') || str_contains($m, 'over'))) {
            $line = $this->totalLine($specifier, $outcome);
            $wantUnder = str_contains($o, 'under') ? true : (str_contains($o, 'over') ? false : null);
            $dcCode = match (true) {
                str_contains($o, 'draw away') || str_contains($o, 'draw or away') || str_contains($o, 'x2') => 'draw_or_away',
                str_contains($o, 'home away') || str_contains($o, 'home or away') || str_contains($o, '12') => 'home_or_away',
                str_contains($o, 'home draw') || str_contains($o, 'home or draw') || str_contains($o, '1x') => 'home_or_draw',
                default => null,
            };

            if ($line !== null && abs((float) $line - 4.5) < 0.001 && $wantUnder !== null && $dcCode !== null) {
                return [($wantUnder ? 'double_chance_under_4_5' : 'double_chance_over_4_5'), $dcCode];
            }

            return [null, null];
        }

        // Goal Bounds team ranges ("Goal Bounds - Away" 1-3+ needs 1+ goals).
        if (str_contains($m, 'goal bound')) {
            $side = str_contains($m, 'away') ? 'away' : (str_contains($m, 'home') ? 'home' : null);

            if ($side !== null && preg_match('/^1\s+3$/', $o) === 1) {
                return [$side.'_team_goals', 'over'];
            }

            return [null, null];
        }

        if (str_contains($m, 'multigoal') || str_contains($m, 'multi goal')) {
            $marketCode = match (true) {
                str_contains($m, '2nd half'), str_contains($m, 'second half') => 'second_half_multigoals',
                str_contains($m, 'home') => 'home_multigoals',
                str_contains($m, 'away') => 'away_multigoals',
                default => 'multigoals',
            };

            if (preg_match('/^(\d+)\s+(\d+)$/', $o, $range) === 1) {
                return [$marketCode, $range[1].'_'.$range[2]];
            }

            return [null, null];
        }

        if (str_contains($m, 'lead by 1 goal') || str_contains($m, 'lead by one goal')) {
            $side = str_contains($m, 'away') ? 'away' : (str_contains($m, 'home') ? 'home' : null);
            $answer = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            return $side !== null && $answer !== null ? [$side.'_lead_by_one', $answer] : [null, null];
        }

        // Combination markets cannot be reduced to a single Betly market.
        if (str_contains($market, '&') || str_contains($m, 'combo')) {
            return [null, null];
        }

        if (str_contains($m, 'clean sheet')) {
            $side = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            if ($side !== null && str_contains($m, 'home')) {
                return ['home_clean_sheet', $side];
            }
        }

        // 1X2-1UP pays early when the selected side leads by one goal at any
        // time; otherwise it settles as that side's match result. Since a
        // winner must have led at some point, the winning event is exactly
        // "team ever leads", which the lead_by_one model already measures.
        if ((str_contains($m, '1x2') || str_contains($m, 'match result')) && str_contains($m, '1up')) {
            return match ($this->resultCode($o)) {
                'home' => ['home_lead_by_one', 'yes'],
                'away' => ['away_lead_by_one', 'yes'],
                default => [null, null],
            };
        }

        // Penalty-shootout and 1UP/2UP outcomes cannot be reduced to a single 1X2 pick.
        if (str_contains($m, '1up') || str_contains($m, '1 up')
            || str_contains($m, '2up') || str_contains($m, '2 up')) {
            return [null, null];
        }

        // Home team points total ("Home Team Over/Under", "Home O/U").
        if ((str_contains($m, 'home o/u')
            || str_contains($m, 'home team total')
            || str_contains($m, 'over/under home')
            || str_contains($m, 'home team over under')
            || str_contains($m, 'home team points'))
            && (str_contains($o, 'over') || str_contains($o, 'under'))) {
            return ['team_points', str_contains($o, 'under') ? 'under' : 'over'];
        }

        // SportyBet team totals ("Modern Sport FC Over/Under"). The home/away
        // side is resolved from the team name by canonicalSelectionCodes().
        if (preg_match('/^(.+?)\s+(?:over under|o u)$/', $m, $teamTotalMatch) !== 0
            && trim($teamTotalMatch[1]) !== ''
            && ! preg_match('/\b(1st|first|2nd|second|half|game|set|period|quarter|total|goals|match)\b/', $teamTotalMatch[1])) {
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            if ($side !== null) {
                return ['team_total_goals', $side];
            }
        }

        // Tennis game handicap ("Game Handicap" Home (-3.5)).
        if (str_contains($m, 'game handicap') || str_contains($m, 'games handicap')) {
            $side = null;

            if (preg_match('/^(home|away)\b/i', $rawOutcome, $sideMatch)) {
                $side = strtolower($sideMatch[1]);
            } else {
                $side = $this->resultCode($o);
            }

            return $side !== null ? ['game_handicap', $side] : [null, null];
        }

        // Rugby handicap ("Handicap" Home (-7.5)).
        if (str_contains($m, 'handicap')
            && ! str_contains($m, 'game')
            && ! str_contains($m, 'point')
            && ! str_contains($m, 'asian')
            && preg_match('/\d+\s+\d+/', $m) !== 1) {
            $side = null;

            if (preg_match('/^(home|away)\b/i', $rawOutcome, $sideMatch)) {
                $side = strtolower($sideMatch[1]);
            } else {
                $side = $this->resultCode($o);
            }

            return $side !== null ? ['handicap', $side] : [null, null];
        }

        // Basketball handicap selections carry their signed line in the
        // outcome itself: "Away (-2.5)", "Home (+11.5)".
        if (($spread = $this->basketballSpreadOutcome($rawOutcome)) !== null) {
            return ['point_spread', $spread[0]];
        }

        if (str_contains($m, 'point spread') || str_contains($m, 'run line') || str_contains($m, 'point handicap')) {
            $side = null;

            if (preg_match('/^(home|away)\b/i', $rawOutcome, $sideMatch)) {
                $side = strtolower($sideMatch[1]);
            } else {
                $side = $this->resultCode($o);
            }

            return $side !== null ? ['point_spread', $side] : [null, null];
        }

        // Basketball team totals ("Home O/U (incl. overtime)"), checked before
        // total points because the wording also contains "over/under".
        if ((str_contains($m, 'home o/u')
            || str_contains($m, 'home team total')
            || str_contains($m, 'over/under home')
            || str_contains($m, 'home team over under')
            || str_contains($m, 'home team points'))
            && (str_contains($o, 'over') || str_contains($o, 'under'))) {
            return ['team_points', str_contains($o, 'under') ? 'under' : 'over'];
        }

        // Table-tennis first-game total ("1st game - total points").
        if ((str_contains($m, '1st game') || str_contains($m, 'first game') || str_contains($m, '1st set') || str_contains($m, 'first set'))
            && (str_contains($m, 'total') || str_contains($m, 'over under') || str_contains($m, 'o u'))) {
            $line = $this->totalLine($specifier, $outcome);
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            if ($line !== null && $side !== null) {
                return ['first_game_total_points', $side];
            }
        }

        // Basketball first-half totals ("1st Half - Over/Under"). Checked before
        // generic totals because the wording also contains "over/under".
        // Team goal streak market ("Home Team To Score 3 or More Goals in a Row").
        if (str_contains($m, 'goals in a row') || str_contains($m, 'goal in a row')) {
            $answer = str_contains($o, 'yes') ? 'yes' : (str_contains($o, 'no') ? 'no' : null);

            if ($answer === null) {
                return [null, null];
            }

            if (str_contains($m, 'any team')) {
                return ['any_team_streak_3', $answer];
            }

            $side = str_contains($m, 'away') ? 'away' : (str_contains($m, 'home') ? 'home' : null);

            if ($side !== null) {
                return [$side.'_team_streak_3', $answer];
            }

            return [null, null];
        }

        if ((str_contains($m, '1st half') || str_contains($m, 'first half'))
            && (str_contains($m, 'over under') || str_contains($m, 'o u') || str_contains($m, 'total') || str_contains($m, 'points'))) {
            $line = $this->totalLine($specifier, $outcome);
            $side = str_contains($o, 'under') ? 'under' : (str_contains($o, 'over') ? 'over' : null);

            if ($line !== null && $side !== null) {
                if ((float) $line > 10.0) {
                    return ['ht_total_points', $side];
                }

                $sideRaw = $side.'_';
                $suffix = $this->canonicalGoalLine($sideRaw, $line);

                return ['ht_over_under_'.$suffix, $sideRaw.$suffix];
            }
        }

        // Basketball free-throw totals ("Total Free Throws Scored (incl. OT)").
        // Checked before generic over/under because "Scored" and "OT" also
        // appear on other basketball totals.
        if (str_contains($m, 'free throw') || str_contains($o, 'free throw')) {
            $side = str_contains($o, 'under')
                ? 'under'
                : (str_contains($o, 'over')
                    ? 'over'
                    : (preg_match('/^([OU])@/', $rawOutcome, $ouMatch) ? (strtoupper($ouMatch[1]) === 'O' ? 'over' : 'under') : null));

            return $side !== null ? ['total_free_throws', $side] : [null, null];
        }

        // Bet9ja-style O@2.5 / U@2.5 selections.
        if (preg_match('/^([OU])@([0-9]+(?:\.[0-9]+)?)$/i', $rawOutcome, $matches)) {
            $line = str_replace('.', '_', $matches[2]);
            $side = strtoupper($matches[1]) === 'O' ? 'over_' : 'under_';

            if (str_contains($m, 'free throw')) {
                return ['total_free_throws', trim($side, '_')];
            }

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

        // Highest-scoring half must be checked before the generic half-time
        // result branches.
        if (str_contains($m, 'highest scoring half')) {
            $outcome = match (true) {
                str_contains($o, '1st') || str_contains($o, 'first') => 'first_half',
                str_contains($o, '2nd') || str_contains($o, 'second') => 'second_half',
                str_contains($o, 'tie') || str_contains($o, 'equal') || str_contains($o, 'draw') => 'tie',
                default => null,
            };

            return ['highest_scoring_half', $outcome];
        }

        // Second-half result must be checked before the generic 1X2 branch.
        if ((str_contains($m, '2nd half') || str_contains($m, 'second half'))
            && (str_contains($m, '1x2') || str_contains($m, 'result') || str_contains($m, 'winner'))) {
            return ['second_half_result', $this->resultCode($o)];
        }

        // Half-time markets must be checked before the generic 1X2 branch.
        if ((str_contains($m, 'half time') && str_contains($m, 'full time')) || str_contains($m, 'ht ft') || str_contains($m, 'htft')) {
            return ['htft', $this->htftCode($outcome)];
        }

        if (str_contains($m, 'half time result') || str_contains($m, 'ht result') || str_contains($m, '1st half result') || str_contains($m, '1x2 1st half') || str_contains($m, '1x2 first half')) {
            return ['ht_result', $this->resultCode($o)];
        }

        if (str_contains($m, '1x2') || str_contains($m, 'match result') || str_contains($m, 'match winner') || str_contains($m, 'winner') || str_contains($m, 'moneyline')) {
            return ['match_result', $this->resultCode($o)];
        }

        if (str_contains($m, 'double chance')) {
            $code = match (true) {
                in_array($o, ['1x', 'home or draw', 'home draw'], true) => 'home_or_draw',
                in_array($o, ['12', 'home or away', 'home away'], true) => 'home_or_away',
                in_array($o, ['x2', 'draw or away', 'draw away'], true) => 'draw_or_away',
                default => null,
            };

            if (str_contains($m, '1st half') || str_contains($m, 'first half')) {
                return ['ht_double_chance', $code];
            }

            if (str_contains($m, '2nd half') || str_contains($m, 'second half')) {
                return ['second_half_double_chance', $code];
            }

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

        if (str_contains($m, 'over') || str_contains($m, 'under') || str_contains($m, 'total goals') || str_contains($m, 'total points') || $m === 'total') {
            $line = $this->totalLine($specifier, $outcome);

            if ($line !== null) {
                $sideRaw = str_contains($o, 'over') ? 'over_' : (str_contains($o, 'under') ? 'under_' : null);
                $side = str_contains($o, 'over') ? 'over' : (str_contains($o, 'under') ? 'under' : null);

                if ($sideRaw === null || $side === null) {
                    return ['over_under_'.str_replace('.', '_', $line), null];
                }

                $isBasketballTotal = str_contains($m, 'overtime')
                    || str_contains($m, 'total points')
                    || str_contains($m, 'points')
                    || (float) $line > 10.0;

                if ($isBasketballTotal) {
                    if (str_contains($m, 'away o/u') || str_contains($m, 'away team total') || str_contains($m, 'over/under away')) {
                        return [null, null];
                    }

                    return ['total_points', $side];
                }

                $suffix = $this->canonicalGoalLine($sideRaw, $line);

                return ['over_under_'.$suffix, $sideRaw.$suffix];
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

        [$marketCode, $outcomeCode] = $this->canonicalSelectionCodes((string) $market, (string) $outcome, (string) $home, (string) $away);
        $line = $this->canonicalLine((string) $market, (string) $outcome);

        return [
            'home' => (string) $home,
            'away' => (string) $away,
            'market' => (string) $market,
            'outcome' => (string) $outcome,
            'market_code' => $marketCode,
            'outcome_code' => $outcomeCode,
            'line' => $line,
            'league' => $this->firstValue($selection, ['league', 'league_name', 'leagueName']),
            'kickoff' => $this->firstValue($selection, ['kickoff', 'kickoff_at', 'start_time', 'startTime']),
            'odds' => isset($selection['odds']) && is_numeric($selection['odds']) ? (float) $selection['odds'] : null,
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
