<?php

namespace App\Services\Bookmakers;

use App\Models\BookmakerIntegration;
use App\Models\Fixture;
use App\Services\Bookmakers\Drivers\Bet9jaDriver;
use App\Services\Bookmakers\Drivers\BetKingDriver;
use App\Services\Bookmakers\Drivers\SportyBetDriver;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class BookmakerManager
{
    /** @var Collection<int, BookmakerIntegration>|null */
    private ?Collection $enabledCache = null;

    /** @var array<string, array<int, string>> */
    private array $marketSupportCache = [];

    /** @var array<string, array<int, string>> */
    private array $directBookmakerCache = [];

    /**
     * @return array<string, BookmakerDriver>
     */
    public function drivers(): array
    {
        return [
            'sportybet' => new SportyBetDriver,
            'bet9ja' => new Bet9jaDriver,
            'betking' => new BetKingDriver,
        ];
    }

    /**
     * Market codes a bookmaker can book, so the builder can warn before a
     * slip is created instead of failing at the bookmaker.
     *
     * @return array<int, string>
     */
    public function supportedMarketCodes(BookmakerIntegration|string $bookmaker): array
    {
        $slug = $bookmaker instanceof BookmakerIntegration ? $bookmaker->driver : $bookmaker;

        if (isset($this->marketSupportCache[$slug])) {
            return $this->marketSupportCache[$slug];
        }

        return $this->marketSupportCache[$slug] = match ($slug) {
            'sportybet' => app(SportyBetBooker::class)->supportedMarketCodes(),
            'bet9ja' => app(Bet9jaBooker::class)->supportedMarketCodes(),
            'betking' => app(BetKingBooker::class)->supportedMarketCodes(),
            default => [],
        };
    }

    /**
     * Union of market codes at least one enabled bookmaker can turn into a
     * direct booking code.
     *
     * @return array<int, string>
     */
    public function directlyBookableMarketCodes(): array
    {
        $codes = [];

        foreach ($this->enabled() as $bookmaker) {
            $codes = array_merge($codes, $this->supportedMarketCodes($bookmaker));
        }

        return array_values(array_unique($codes));
    }

    /**
     * Enabled bookmakers that can generate a direct code for this exact
     * fixture + market today.
     *
     * - Respects the 45-day listing window when $respectListingWindow is on.
     * - When the fixture has an odds/coverage snapshot, only bookmakers present
     *   in it qualify.
     * - When coverage is unknown, a bookmaker-sourced fixture confirms that
     *   bookmaker; otherwise markets offered by multiple bookmakers are allowed
     *   and single-bookmaker niche markets require explicit coverage evidence.
     *
     * @return array<int, string>
     */
    public function directBookmakersForFixture(
        Fixture $fixture,
        string $marketCode,
        bool $respectListingWindow = true,
    ): array {
        $key = $fixture->id.'|'.$marketCode.'|'.($respectListingWindow ? '1' : '0');

        if (isset($this->directBookmakerCache[$key])) {
            return $this->directBookmakerCache[$key];
        }

        $bookmakers = $this->enabled();

        if ($bookmakers->isEmpty()) {
            return $this->directBookmakerCache[$key] = [];
        }

        $supporting = [];

        foreach ($bookmakers as $bookmaker) {
            if (in_array($marketCode, $this->supportedMarketCodes($bookmaker), true)) {
                $supporting[$bookmaker->slug] = $bookmaker;
            }
        }

        if ($supporting === []) {
            return $this->directBookmakerCache[$key] = [];
        }

        if ($respectListingWindow
            && $fixture->kickoff_at !== null
            && $fixture->kickoff_at->gt(now()->addDays(BettingSlipService::BOOKMAKER_LISTING_WINDOW_DAYS))) {
            return $this->directBookmakerCache[$key] = [];
        }

        $coverage = null;

        if (strtolower((string) $fixture->sport) === 'basketball') {
            $basketballCoverage = data_get($fixture->external_payload ?? [], 'basketball_odds');

            if (is_array($basketballCoverage) && $basketballCoverage !== []) {
                $coverage = $basketballCoverage;
            }
        }

        if ($coverage === null) {
            $bookmakerCoverage = data_get($fixture->external_payload ?? [], 'odds_bookmakers');

            if (is_array($bookmakerCoverage) && $bookmakerCoverage !== []) {
                $coverage = $bookmakerCoverage;
            }
        }

        if (is_array($coverage) && $coverage !== []) {
            $covered = array_map('strval', array_keys($coverage));

            return $this->directBookmakerCache[$key] = array_values(array_intersect(
                array_keys($supporting),
                $covered,
            ));
        }

        $provider = strtolower((string) $fixture->provider_id);
        $source = strtolower((string) data_get($fixture->external_payload ?? [], 'source', ''));

        foreach (['sportybet', 'betking', 'bet9ja'] as $slug) {
            if (str_starts_with($provider, $slug.':') || $source === $slug) {
                return $this->directBookmakerCache[$key] = isset($supporting[$slug]) ? [$slug] : [];
            }
        }

        // Odds sync already tried this fixture and no enabled bookmaker
        // returned coverage. Treat non-bookmaker-sourced fixtures as unlisted
        // rather than optimistic.
        if (data_get($fixture->external_payload ?? [], 'odds_attempted_at') !== null) {
            return $this->directBookmakerCache[$key] = [];
        }

        if (count($supporting) < 2) {
            return $this->directBookmakerCache[$key] = [];
        }

        return $this->directBookmakerCache[$key] = array_keys($supporting);
    }

    public function supportsDirectCode(
        Fixture $fixture,
        string $marketCode,
        bool $respectListingWindow = true,
    ): bool {
        if ($this->enabled()->isEmpty()) {
            return true;
        }

        return $this->directBookmakersForFixture($fixture, $marketCode, $respectListingWindow) !== [];
    }

    /**
     * Enabled bookmakers that price this exact market outcome/line.
     *
     * @return array<int, string>
     */
    public function directBookmakersForSelection(
        Fixture $fixture,
        string $marketCode,
        ?string $outcomeCode = null,
        ?float $line = null,
        bool $respectListingWindow = true,
    ): array {
        $bookmakers = $this->directBookmakersForFixture($fixture, $marketCode, $respectListingWindow);

        if ($bookmakers === [] || $outcomeCode === null || trim($outcomeCode) === '') {
            return $bookmakers;
        }

        return array_values(array_filter(
            $bookmakers,
            fn (string $slug): bool => MarketAvailability::supportsSelection(
                $fixture,
                $slug,
                $marketCode,
                $outcomeCode,
                $line,
            ) !== false,
        ));
    }

    public function supportsDirectSelection(
        Fixture $fixture,
        string $marketCode,
        ?string $outcomeCode = null,
        ?float $line = null,
        bool $respectListingWindow = true,
    ): bool {
        if ($this->enabled()->isEmpty()) {
            return true;
        }

        return $this->directBookmakersForSelection(
            $fixture,
            $marketCode,
            $outcomeCode,
            $line,
            $respectListingWindow,
        ) !== [];
    }

    public function driver(BookmakerIntegration|string $bookmaker): BookmakerDriver
    {
        $slug = $bookmaker instanceof BookmakerIntegration ? $bookmaker->driver : $bookmaker;

        return $this->drivers()[$slug]
            ?? throw new InvalidArgumentException("No bookmaker driver registered for [{$slug}].");
    }

    /**
     * @return Collection<int, BookmakerIntegration>
     */
    public function enabled(): Collection
    {
        return $this->enabledCache ??= BookmakerIntegration::query()
            ->where('is_enabled', true)
            ->orderBy('name')
            ->get();
    }
}
