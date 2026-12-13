<?php

namespace Tests\Unit;

use App\Services\Football\TeamNameMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TeamNameMatcherTest extends TestCase
{
    /**
     * Bookmaker feeds add city names, change spellings and abbreviate clubs.
     * These are pairs that previously could not be booked.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function equivalentNames(): array
    {
        return [
            // The reported regression: SportyBet adds the city to both clubs.
            ['CD Marathon San Pedro Sula', 'CD Marathon'],
            ['FC Motagua Tegucigalpa', 'CD Motagua'],
            ['Borussia M´gladbach', 'Borussia Mönchengladbach'],
            ['Royal Antwerp FC', 'Antwerp'],
            ['Oud-Heverlee Leuven', 'OH Leuven'],
            ['Sparta Prague', 'Sparta Praha'],
            ['Al Qadsiah', 'Al-Qadisiyah FC'],
            ['Al Ahli Saudi FC', 'Al-Ahli Jeddah'],
            ['Al Hilal SFC', 'Al-Hilal Saudi FC'],
            ['Club NXT', 'Club Brugge II'],
            ['RSC Anderlecht Futures', 'RSC Anderlecht II'],
            ['Jeugd KAA Gent B', 'KAA Gent II'],
            ['Mohun Bagan Super Giant', 'ATK Mohun Bagan'],
            ['Real Murcia Imperial FC', 'Real Murcia II'],
            ['Valencia CF Mestalla', 'Valencia II'],
            ['Union Touarga', 'UTS Rabat'],
            ['Maghreb AS de Fes', 'Maghreb Fès'],
            ['HB KOEGE W', 'Køge W'],
            ['Metalac Gornji Milanovac', 'Metalac GM'],
            ['Wolverhampton Wanderers U21', 'Wolves U21'],
            ['Maccabi Bney Reine', 'Maccabi Bnei Raina'],
            ['Hapoel Be`er Sheva FC', 'Hapoel Beer Sheva'],
            ['Ironi Modiin', "Ironi Modi'in"],
            ['UD Leiria U23', 'União Leiria U23'],
            ['CS Msaken', "M'saken"],
            ['Van Spor FK', 'Vanspor FK'],
            ["Queen's Park", 'Queens Park'],
            ['Colon de Santa Fe', 'Colon Santa Fe'],
            ['Universidad Catolica del Ecuador', 'Universidad Catolica'],
            ['Man Utd', 'Manchester United'],
            ['Newcastle', 'Newcastle United'],
            ['Inter', 'Inter Milan'],
            ['Alkmaar', 'AZ Alkmaar'],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    public static function distinctNames(): array
    {
        return [
            ['Manchester United', 'Manchester City'],
            ['Dundee', 'Dundee United'],
            ['Bristol City', 'Bristol Rovers'],
            ['Oxford', 'Oxford City'],
            // Women's and reserve sides must never resolve to the senior team.
            ['Brighton and Hove Albion WFC', 'Brighton'],
            ['Benfica U23', 'Benfica'],
            ['Burnley U21', 'Burnley'],
            ['Inter Turku', 'Inter Milan'],
        ];
    }

    #[DataProvider('equivalentNames')]
    public function test_equivalent_provider_names_match(string $feed, string $ours): void
    {
        $this->assertTrue(TeamNameMatcher::matches($feed, $ours));
        $this->assertTrue(TeamNameMatcher::matches($ours, $feed));
    }

    #[DataProvider('distinctNames')]
    public function test_different_clubs_do_not_match(string $feed, string $ours): void
    {
        $this->assertFalse(TeamNameMatcher::matches($feed, $ours));
        $this->assertFalse(TeamNameMatcher::matches($ours, $feed));
    }
}
