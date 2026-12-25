import 'package:betly_mobile/core/utils/bookmaker_support.dart';
import 'package:betly_mobile/data/models.dart';
import 'package:betly_mobile/data/sample_data.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  final baseFixture = SampleData.fixtureViews.first.fixture;

  BuilderSelection selectionFor({
    required String marketCode,
    required String marketName,
    required DateTime kickoff,
  }) {
    final fixture = Fixture(
      id: baseFixture.id,
      league: baseFixture.league,
      homeTeam: baseFixture.homeTeam,
      awayTeam: baseFixture.awayTeam,
      kickoff: kickoff,
      status: FixtureStatus.scheduled,
      venue: baseFixture.venue,
      round: baseFixture.round,
    );
    final prediction = Prediction(
      id: 'streak-test',
      fixtureId: fixture.id,
      marketCode: marketCode,
      marketName: marketName,
      category: MarketCategory.goals,
      outcomeLabel: 'No',
      probability: 91,
      confidence: Confidence.high,
      recommended: true,
      explanation: '',
    );
    return BuilderSelection(fixture: fixture, prediction: prediction);
  }

  test('near-term goal streak markets are direct for SportyBet only', () {
    final now = DateTime(2026, 12, 24, 12);
    final selection = selectionFor(
      marketCode: 'away_team_streak_3',
      marketName: 'Away Team To Score 3 or More Goals in a Row',
      kickoff: now.add(const Duration(days: 2)),
    );

    expect(
      bookmakerSupportsSelection(Bookmaker.sportyBet, selection, now: now),
      isTrue,
    );
    expect(
      bookmakerSupportsSelection(Bookmaker.betKing, selection, now: now),
      isFalse,
    );
    expect(
      directBookingBlockers(
        Bookmaker.betKing,
        <BuilderSelection>[selection],
        now: now,
      ),
      contains('Away Team To Score 3 or More Goals in a Row'),
    );
    expect(
      bookmakersSupporting(<BuilderSelection>[selection], now: now),
      <Bookmaker>[Bookmaker.sportyBet],
    );
  });

  test('far-future selections are flagged as not listed yet', () {
    final now = DateTime(2026, 12, 24, 12);
    final selection = selectionFor(
      marketCode: 'home_team_streak_3',
      marketName: 'Home Team To Score 3 or More Goals in a Row',
      kickoff: now.add(const Duration(days: 120)),
    );

    expect(
      bookmakerSupportsSelection(Bookmaker.sportyBet, selection, now: now),
      isFalse,
    );
    expect(
      bookmakersSupporting(<BuilderSelection>[selection], now: now),
      isEmpty,
    );
    expect(
      directBookingBlockers(
        Bookmaker.sportyBet,
        <BuilderSelection>[selection],
        now: now,
      ).single,
      contains('listed closer to kick-off'),
    );
  });
}
