<?php

namespace App\Services\Football;

use App\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TeamNameResolver
{
    /**
     * Teams already known to the current import run.
     *
     * @var Collection<int, Team>|null
     */
    private ?Collection $knownTeams = null;

    /**
     * Provider team names → existing Betly team slugs.
     *
     * @var array<string, string>
     */
    private array $aliases = [
        'man-city' => 'manchester-city',
        'man-utd' => 'manchester-united',
        'man-united' => 'manchester-united',
        'newcastle' => 'newcastle-united',
        'newcastle-utd' => 'newcastle-united',
        'tottenham' => 'tottenham-hotspur',
        'spurs' => 'tottenham-hotspur',
        'nott-m-forest' => 'nottingham-forest',
        'nottm-forest' => 'nottingham-forest',
        'west-ham' => 'west-ham-united',
        'brighton' => 'brighton-hove-albion',
        'ath-bilbao' => 'athletic-club',
        'ath-madrid' => 'atletico-madrid',
        'sociedad' => 'real-sociedad',
        'betis' => 'real-betis',
        'dortmund' => 'borussia-dortmund',
        'leverkusen' => 'bayer-leverkusen',
        'leipzig' => 'rb-leipzig',
        'frankfurt' => 'eintracht-frankfurt',
        'ein-frankfurt' => 'eintracht-frankfurt',
        'm-gladbach' => 'borussia-monchengladbach',
        'wolves' => 'wolverhampton-wanderers',
        'west-brom' => 'west-bromwich-albion',
        'sheffield-utd' => 'sheffield-united',
        'sheffield-wed' => 'sheffield-wednesday',
        'qpr' => 'queens-park-rangers',
        'hamburg' => 'hamburger-sv',
        'stoke' => 'stoke-city',
        'swansea' => 'swansea-city',
        'hull' => 'hull-city',
        'leicester' => 'leicester-city',
        'leeds' => 'leeds-united',
        'inter' => 'inter-milan',
        'inter-milan' => 'inter-milan',
        'fc-internazionale-milano' => 'inter-milan',
        'milan' => 'ac-milan',
        'ac-milan' => 'ac-milan',
        'juve' => 'juventus',
        'ssc-napoli' => 'napoli',
        'as-roma' => 'roma',
        'ss-lazio' => 'lazio',
        'atalanta-bc' => 'atalanta',
        'acf-fiorentina' => 'fiorentina',
        'barca' => 'barcelona',
        'fc-barcelona' => 'barcelona',
        'ca-osasuna' => 'osasuna',
        'club-atletico-de-madrid' => 'atletico-madrid',
        'real-sociedad-de-futbol' => 'real-sociedad',
        'real-betis-balompie' => 'real-betis',
        'bayern' => 'bayern-munich',
        'fc-bayern-munchen' => 'bayern-munich',
        'bayern-munchen' => 'bayern-munich',
        'bayer-04-leverkusen' => 'bayer-leverkusen',
        'vfb-stuttgart' => 'stuttgart',
        'vfl-wolfsburg' => 'wolfsburg',
        'psg' => 'paris-saint-germain',
        'paris-sg' => 'paris-saint-germain',
        'olympique-de-marseille' => 'marseille',
        'as-monaco' => 'monaco',
        'losc-lille' => 'lille',
        'olympique-lyonnais' => 'lyon',
        'ogc-nice' => 'nice',
        'rc-lens' => 'lens',
        'stade-rennais-1901' => 'rennes',
        'afc-ajax' => 'ajax',
        'psv-eindhoven' => 'psv',
        'feyenoord-rotterdam' => 'feyenoord',
        'sl-benfica' => 'benfica',
        'fc-porto' => 'porto',
        'sporting-cp' => 'sporting',
        'rb-salzburg' => 'salzburg',
        'fc-ararat-armenia' => 'ararat-armenia',
        'fk-borac-banja-luka' => 'borac-banja-luka',
        'heart-of-midlothian' => 'hearts',
        'st-truidense' => 'sint-truidense',
        'st-truidense-vv' => 'sint-truidense',
        'sint-truidense' => 'sint-truidense',
        'f-c-kobenhavn' => 'copenhagen',
        'fc-kobenhavn' => 'copenhagen',
        'copenhagen' => 'copenhagen',
        'sabah-masazir' => 'sabah',
        'sabah-fk' => 'sabah',
        'agf-aarhus' => 'agf',
        'agf' => 'agf',
        'fc-twente' => 'twente',
        'fc-twente-enschede' => 'twente',
        'scu-torreense' => 'torreense',
        'ajax-amsterdam' => 'ajax',
        'stade-rennais' => 'rennes',
    ];

    public function resolve(string $name, ?string $country = null, ?string $logo = null): Team
    {
        $clean = $this->clean($name);
        $slug = $this->aliases[Str::slug($clean)] ?? Str::slug($clean);

        $team = Team::query()->where('sport', 'football')->where('slug', $slug)->first();

        if ($team) {
            if ($logo && blank($team->logo_url)) {
                $team->update(['logo_url' => $logo]);
            }

            return $team;
        }

        $team = Team::query()->where('sport', 'football')->where('name', $clean)->first();

        if ($team) {
            if ($logo && blank($team->logo_url)) {
                $team->update(['logo_url' => $logo]);
            }

            return $team;
        }

        // Reuse an existing club when the provider only differs in legal forms or
        // descriptive suffixes ("Sutton United" vs "Sutton", "FC Bayern München").
        // With a country available the fuzzy match stays inside compatible
        // countries: "Wolves" (England) must not resolve to Warri Wolves
        // (Nigeria) just because the token appears in both names.
        $team = $country !== null && trim($country) !== ''
            ? $this->findByKeyInCountries($clean, $this->compatibleCountries($country))
            : $this->findByKey($clean);

        if ($team) {
            if ($logo && blank($team->logo_url)) {
                $team->update(['logo_url' => $logo]);
            }

            return $team;
        }

        $team = Team::create([
            'name' => $clean,
            'short_name' => Str::limit($clean, 30, ''),
            'slug' => $this->uniqueSlug($slug),
            'country' => $country,
            'sport' => 'football',
            'logo_url' => $logo,
            'is_active' => true,
        ]);

        $this->knownTeams?->push($team);

        return $team;
    }

    private function findByKey(string $name): ?Team
    {
        $key = TeamNameKey::for($name);

        if ($key === '') {
            return null;
        }

        $this->knownTeams ??= Team::query()->where('sport', 'football')->get(['id', 'name', 'slug', 'logo_url', 'country']);

        $matches = $this->knownTeams->filter(
            fn (Team $team): bool => TeamNameKey::matchesKey($key, TeamNameKey::for($team->name)),
        );

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * Resolve a club without merging same-named clubs from another country
     * (for example Nacional from Uruguay must not reuse Nacional from
     * Portugal). Continental records stored as Europe/World are still
     * considered compatible so a club is not duplicated across competitions.
     */
    public function resolveInCountry(string $name, ?string $country = null, ?string $logo = null): Team
    {
        $clean = $this->clean($name);
        $slug = $this->aliases[Str::slug($clean)] ?? Str::slug($clean);
        $countries = $this->compatibleCountries($country);

        $team = Team::query()
            ->where('sport', 'football')
            ->where('slug', $slug)
            ->when($countries !== [], fn ($query) => $query->where(fn ($inner) => $inner
                ->whereIn('country', $countries)
                ->orWhereNull('country')
                ->orWhere('country', '')))
            ->first();

        if (! $team) {
            $team = Team::query()
                ->where('sport', 'football')
                ->where('name', $clean)
                ->when($countries !== [], fn ($query) => $query->where(fn ($inner) => $inner
                    ->whereIn('country', $countries)
                    ->orWhereNull('country')
                    ->orWhere('country', '')))
                ->first();
        }

        if (! $team) {
            $team = $this->findByKeyInCountries($clean, $countries);
        }

        if ($team) {
            if ($logo && blank($team->logo_url)) {
                $team->update(['logo_url' => $logo]);
            }

            return $team;
        }

        $team = Team::create([
            'name' => $clean,
            'short_name' => Str::limit($clean, 30, ''),
            'slug' => $this->uniqueSlug($slug),
            'country' => $country,
            'sport' => 'football',
            'logo_url' => $logo,
            'is_active' => true,
        ]);

        $this->knownTeams?->push($team);

        return $team;
    }

    /**
     * @param  array<int, string>  $countries
     */
    private function findByKeyInCountries(string $name, array $countries): ?Team
    {
        $key = TeamNameKey::for($name);

        if ($key === '') {
            return null;
        }

        $this->knownTeams ??= Team::query()->where('sport', 'football')->get(['id', 'name', 'slug', 'logo_url', 'country']);

        $matches = $this->knownTeams
            ->filter(fn (Team $team): bool => $countries === []
                || blank($team->country)
                || in_array($team->country, $countries, true))
            ->filter(fn (Team $team): bool => TeamNameKey::matchesKey($key, TeamNameKey::for($team->name)));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * @return array<int, string>
     */
    private function compatibleCountries(?string $country): array
    {
        $country = $this->normalizeCountry($country);

        if ($country === null) {
            return [];
        }

        return array_values(array_unique(array_filter([
            $country,
            $this->continentFor($country),
            'Europe',
            'World',
            'International',
        ])));
    }

    private function continentFor(string $country): ?string
    {
        return match ($country) {
            'Egypt', 'Nigeria', 'South Africa', 'Ghana', 'Morocco', 'Algeria', 'Tunisia',
            'Senegal', 'Ivory Coast', 'Cameroon', 'Zambia', 'Kenya', 'Tanzania', 'Uganda',
            'Angola', 'Sudan', 'Libya', 'Ethiopia', 'Mozambique' => 'Africa',
            'United Arab Emirates', 'Qatar', 'Saudi Arabia', 'Israel', 'South Korea', 'Japan',
            'China', 'India', 'Iran', 'Iraq', 'Jordan', 'Kuwait', 'Oman', 'Bahrain',
            'Uzbekistan', 'Australia', 'Thailand', 'Vietnam', 'Indonesia', 'Malaysia' => 'Asia',
            'Brazil', 'Argentina', 'Chile', 'Uruguay', 'Colombia', 'Peru', 'Ecuador',
            'Paraguay', 'Bolivia', 'Venezuela' => 'South America',
            'USA', 'Mexico', 'Canada', 'Costa Rica', 'Honduras', 'Guatemala',
            'El Salvador', 'Jamaica', 'Panama' => 'North America',
            'New Zealand', 'Fiji' => 'Oceania',
            default => null,
        };
    }

    public function normalizeCountry(?string $country): ?string
    {
        $country = trim((string) $country);

        if ($country === '') {
            return null;
        }

        return match (mb_strtolower($country)) {
            'south-korea', 'korea republic', 'republic of korea' => 'South Korea',
            'saudi-arabia' => 'Saudi Arabia',
            'czech-republic', 'czech republic' => 'Czechia',
            'united-arab-emirates', 'uae', 'u.a.e.' => 'United Arab Emirates',
            'usa', 'united-states' => 'USA',
            'turkey' => 'Türkiye',
            default => $country,
        };
    }

    private function uniqueSlug(string $slug): string
    {
        $base = $slug;
        $suffix = 2;

        while (Team::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function clean(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/\s+(FC|AFC|CF|SC|BK|IF|FF)$/i', '', $name) ?? $name;

        return trim($name);
    }
}
