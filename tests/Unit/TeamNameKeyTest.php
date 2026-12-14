<?php

namespace Tests\Unit;

use App\Services\Football\TeamNameKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TeamNameKeyTest extends TestCase
{
    public function test_legal_forms_and_transliterations_are_ignored(): void
    {
        $this->assertSame('sutton', TeamNameKey::for('Sutton'));
        $this->assertSame('bayern munich', TeamNameKey::for('FC Bayern München'));
        $this->assertSame('bayern munich', TeamNameKey::for('Bayern Munich'));
        $this->assertSame(TeamNameKey::for('1. FC Köln'), TeamNameKey::for('FC Koln'));
        $this->assertSame(TeamNameKey::for('AS Roma'), TeamNameKey::for('Roma'));
    }

    public function test_descriptive_suffixes_stay_in_the_key_so_clubs_are_not_confused(): void
    {
        $this->assertSame('manchester united', TeamNameKey::for('Manchester United'));
        $this->assertSame('manchester city', TeamNameKey::for('Manchester City'));
        $this->assertSame('oxford city', TeamNameKey::for('Oxford City'));
    }

    public function test_genuinely_different_clubs_do_not_match(): void
    {
        $this->assertFalse(TeamNameKey::matches('Manchester United', 'Manchester City'));
        $this->assertFalse(TeamNameKey::matches('Bristol City', 'Bristol Rovers'));
        $this->assertFalse(TeamNameKey::matches('Sparta Prague', 'Sparta Rotterdam'));
    }

    public function test_short_club_names_that_are_different_teams_never_match(): void
    {
        // "Dundee" play Dundee United in the same league; "Oxford" is Oxford
        // United while Oxford City is a separate club.
        $this->assertFalse(TeamNameKey::matches('Dundee', 'Dundee United'));
        $this->assertFalse(TeamNameKey::matches('Oxford', 'Oxford City'));
    }

    public function test_historical_matching_allows_a_dropped_leading_club_name(): void
    {
        $this->assertTrue(TeamNameKey::matchesHistorical('Sociedad', 'Real Sociedad'));
        $this->assertTrue(TeamNameKey::matchesHistorical('Getafe', 'Getafe'));
        $this->assertTrue(TeamNameKey::matchesHistorical('Union St. Gilloise', 'Union Saint-Gilloise'));

        // A generic prefix must not pull in every club that uses it, and
        // reserve or women's sides stay separate.
        $this->assertFalse(TeamNameKey::matchesHistorical('Real', 'Real Sociedad'));
        $this->assertFalse(TeamNameKey::matchesHistorical('Real Sociedad III', 'Real Sociedad'));
        $this->assertFalse(TeamNameKey::matchesHistorical('Real Sociedad W', 'Real Sociedad'));
        $this->assertFalse(TeamNameKey::matchesHistorical('Manchester United', 'Manchester City'));
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: bool}>
     */
    public static function namePairs(): array
    {
        return [
            ['Sutton', 'Sutton United', true],
            ['Birmingham', 'Birmingham City', true],
            ['Boston Utd', 'Boston United', true],
            ['Cambridge Utd', 'Cambridge United', true],
            ['Stockport', 'Stockport County', true],
            ['Oldham', 'Oldham Athletic', true],
            ['Wigan', 'Wigan Athletic', true],
            ['Real Sociedad', 'Real Sociedad de Fútbol', true],
            ['FC Bayern München', 'Bayern Munich', true],
            ['Union Gilloise', 'Union St. Gilloise', true],
            ['St Etienne', 'Saint-Etienne', true],
            ['CD Marathon San Pedro Sula', 'CD Marathon', true],
            ['FC Motagua Tegucigalpa', 'CD Motagua', true],
            ['Brighton & Hove Albion U21', 'Brighton U21', true],
            ['Manchester United', 'Manchester City', false],
            ['Bristol City', 'Bristol Rovers', false],
            ['Arsenal WFC', 'Arsenal', false],
            ['Benfica U23', 'Benfica', false],
            ['Chelsea W', 'Chelsea', false],
        ];
    }

    #[DataProvider('namePairs')]
    public function test_matches_reports_whether_two_names_are_the_same_club(string $left, string $right, bool $expected): void
    {
        $this->assertSame($expected, TeamNameKey::matches($left, $right));
    }
}
