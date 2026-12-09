<?php

namespace App\Services\Football;

interface FootballProvider
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fixturesByDate(string $date): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function liveFixtures(): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function leagues(): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function standings(int $leagueProviderId, int $season): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function injuries(int $fixtureProviderId): array;

    /**
     * @return array<string, mixed>|null
     */
    public function fixtureStatistics(int $fixtureProviderId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function odds(int $fixtureProviderId): ?array;
}
