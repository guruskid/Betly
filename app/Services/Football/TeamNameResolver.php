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

        $team = Team::query()->where('slug', $slug)->first();

        if ($team) {
            if ($logo && blank($team->logo_url)) {
                $team->update(['logo_url' => $logo]);
            }

            return $team;
        }

        $team = Team::query()->where('name', $clean)->first();

        if ($team) {
            if ($logo && blank($team->logo_url)) {
                $team->update(['logo_url' => $logo]);
            }

            return $team;
        }

        // Reuse an existing club when the provider only differs in legal forms or
        // descriptive suffixes ("Sutton United" vs "Sutton", "FC Bayern München").
        $team = $this->findByKey($clean);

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

        $this->knownTeams ??= Team::query()->get(['id', 'name', 'slug', 'logo_url', 'country']);

        $matches = $this->knownTeams->filter(
            fn (Team $team): bool => TeamNameKey::matchesKey($key, TeamNameKey::for($team->name)),
        );

        return $matches->count() === 1 ? $matches->first() : null;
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
