<?php

namespace App\Support;

use App\Models\Fixture;

/**
 * JSON-LD for match pages.
 *
 * Google requires an Event to name a start date and a location before it will
 * render a rich result; end date, image, description, status, teams and
 * organiser turn a valid entry into a rich one. Everything here is derived from
 * the fixture we already hold — no invented venue, price or organiser.
 */
final class EventStructuredData
{
    /**
     * @return array<string, mixed>
     */
    public static function forFixture(Fixture $fixture): array
    {
        $fixture->loadMissing(['homeTeam', 'awayTeam', 'league']);

        $home = $fixture->homeTeam;
        $away = $fixture->awayTeam;
        $league = $fixture->league;

        $location = array_filter([
            '@type' => 'Place',
            'name' => $fixture->venue ?: ($home?->name ? $home->name.' home ground' : 'Football stadium'),
            'address' => $league?->country ? [
                '@type' => 'PostalAddress',
                'addressCountry' => $league->country,
            ] : null,
        ], fn ($value): bool => $value !== null);

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'SportsEvent',
            'name' => $fixture->fixtureLabel(),
            'startDate' => $fixture->kickoff_at?->toIso8601String(),
            // A football match runs about two hours including half-time.
            'endDate' => $fixture->kickoff_at?->copy()->addMinutes(130)->toIso8601String(),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'url' => route('predictions.show', $fixture),
            'description' => self::description($fixture),
            'image' => asset('assets/og-betly.png'),
            'location' => $location,
            'homeTeam' => ['@type' => 'SportsTeam', 'name' => $home?->name],
            'awayTeam' => ['@type' => 'SportsTeam', 'name' => $away?->name],
            // Google reads performer as the teams taking part.
            'performer' => array_values(array_filter([
                $home?->name ? ['@type' => 'SportsTeam', 'name' => $home->name] : null,
                $away?->name ? ['@type' => 'SportsTeam', 'name' => $away->name] : null,
            ])),
            'organizer' => array_filter([
                '@type' => 'SportsOrganization',
                'name' => $league?->name,
                'url' => $league ? route('leagues.show', $league) : null,
            ]),
        ], fn ($value): bool => $value !== null && $value !== [] && $value !== '');
    }

    private static function description(Fixture $fixture): string
    {
        $league = $fixture->league?->name;
        $when = $fixture->kickoff_at?->format('D j M Y, H:i');

        return trim(sprintf(
            'Model probabilities, recent form and head-to-head for %s%s%s. Probabilities are estimates, not guarantees.',
            $fixture->fixtureLabel(),
            $league ? ' in '.$league : '',
            $when ? ' on '.$when : '',
        ));
    }
}
