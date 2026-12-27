import '../../data/models.dart';

/// Markets each bookmaker can turn into a real booking code.
///
/// Keep this in sync with the backend bookmaker drivers. Anything outside
/// these sets has to be copied manually into the bookmaker app.
const Map<String, String> _marketAliases = <String, String>{
  '1x2': 'match_result',
  'full_time_result': 'match_result',
  'over_2_5': 'over_under_2_5',
  'under_2_5': 'over_under_2_5',
  'over_1_5': 'over_under_1_5',
  'under_1_5': 'over_under_1_5',
  'over_3_5': 'over_under_3_5',
  'under_3_5': 'over_under_3_5',
  'over_0_5': 'over_under_0_5',
  'under_0_5': 'over_under_0_5',
  'both_teams_to_score': 'btts',
  'ht_ou_1_5': 'ht_over_under_1_5',
  'half_time_result': 'ht_result',
  'half_time_full_time': 'htft',
};

/// Matches the backend's SportyBet fixture-listing window.
const int kBookmakerListingWindowDays = 45;

String canonicalMarketCode(String code) {
  final key = code.trim().toLowerCase();
  return _marketAliases[key] ?? key;
}

const Map<Bookmaker, Set<String>> kBookmakerMarketSupport = <Bookmaker, Set<String>>{
  Bookmaker.bet9ja: <String>{
    'match_result',
    'double_chance',
    'draw_no_bet',
    'btts',
    'over_under_0_5',
    'over_under_1_5',
    'over_under_2_5',
    'over_under_3_5',
    'over_under_4_5',
    'over_under_5_5',
    'ht_result',
    'second_half_result',
    'ht_over_under_0_5',
    'ht_over_under_1_5',
    'ht_over_under_2_5',
    'ht_double_chance',
    'second_half_double_chance',
    'home_clean_sheet',
    'home_win_either_half',
    'away_win_either_half',
    'both_halves_under_1_5',
    'home_win_to_nil',
    'away_win_to_nil',
    'draw_or_btts',
    'highest_scoring_half',
    'home_lead_by_one',
    'away_lead_by_one',
    'htft',
    'point_spread',
    'total_points',
    'team_points',
  },
  Bookmaker.betKing: <String>{
    'match_result',
    'double_chance',
    'draw_no_bet',
    'btts',
    'over_under_0_5',
    'over_under_1_5',
    'over_under_2_5',
    'over_under_3_5',
    'over_under_4_5',
    'over_under_5_5',
    'ht_result',
    'second_half_result',
    'ht_over_under_0_5',
    'ht_over_under_1_5',
    'ht_over_under_2_5',
    'ht_double_chance',
    'second_half_double_chance',
    'home_clean_sheet',
    'home_win_either_half',
    'away_win_either_half',
    'home_win_to_nil',
    'away_win_to_nil',
    'highest_scoring_half',
  },
  Bookmaker.sportyBet: <String>{
    'match_result',
    'double_chance',
    'draw_no_bet',
    'btts',
    'over_under_0_5',
    'over_under_1_5',
    'over_under_2_5',
    'over_under_3_5',
    'over_under_4_5',
    'over_under_5_5',
    'ht_result',
    'second_half_result',
    'ht_over_under_0_5',
    'ht_over_under_1_5',
    'ht_over_under_2_5',
    'ht_double_chance',
    'second_half_double_chance',
    'home_clean_sheet',
    'home_win_either_half',
    'away_win_either_half',
    'both_halves_under_1_5',
    'home_win_to_nil',
    'away_win_to_nil',
    'draw_or_btts',
    'highest_scoring_half',
    'home_lead_by_one',
    'away_lead_by_one',
    'home_team_streak_3',
    'away_team_streak_3',
    'any_team_streak_3',
    'point_spread',
    'total_points',
    'team_points',
    'total_free_throws',
    'first_game_total_points',
  },
};

bool isBeyondBookmakerListingWindow(DateTime kickoff, {DateTime? now}) {
  final reference = now ?? DateTime.now();
  return kickoff.isAfter(
    reference.add(const Duration(days: kBookmakerListingWindowDays)),
  );
}

bool _marketSupportedBy(Bookmaker bookmaker, String marketCode) {
  return kBookmakerMarketSupport[bookmaker]?.contains(
        canonicalMarketCode(marketCode),
      ) ??
      false;
}

/// Whether this bookmaker can create a direct code for the selection now.
bool bookmakerSupportsSelection(
  Bookmaker bookmaker,
  BuilderSelection selection, {
  DateTime? now,
}) {
  // Live API payloads carry the exact fixture-aware bookmaker list. Respect
  // it instead of guessing from the global market map.
  if (selection.prediction.directBookmakers.isNotEmpty) {
    return selection.prediction.directBookmakers.contains(bookmaker.slug);
  }

  final supported = _marketSupportedBy(
    bookmaker,
    selection.prediction.marketCode,
  );

  if (!supported) {
    return false;
  }

  return !isBeyondBookmakerListingWindow(
    selection.fixture.kickoff,
    now: now,
  );
}

/// Market names this bookmaker cannot turn into a direct code at all.
List<String> unsupportedMarkets(
  Bookmaker bookmaker,
  List<BuilderSelection> selections,
) {
  final names = <String>[];

  for (final selection in selections) {
    if (_marketSupportedBy(bookmaker, selection.prediction.marketCode)) {
      continue;
    }
    final name = selection.prediction.marketName;
    if (!names.contains(name)) {
      names.add(name);
    }
  }

  return names;
}

/// Human-readable reasons a direct code is unavailable right now.
///
/// Used on the checkout screen so the app explains the manual-transfer fallback
/// instead of blocking the slip.
List<String> directBookingBlockers(
  Bookmaker bookmaker,
  List<BuilderSelection> selections, {
  DateTime? now,
}) {
  final blockers = <String>[];

  for (final selection in selections) {
    if (!_marketSupportedBy(bookmaker, selection.prediction.marketCode)) {
      final market = selection.prediction.marketName;
      if (!blockers.contains(market)) {
        blockers.add(market);
      }
      continue;
    }

    if (isBeyondBookmakerListingWindow(selection.fixture.kickoff, now: now)) {
      final label = '${selection.fixture.label} — listed closer to kick-off';
      if (!blockers.contains(label)) {
        blockers.add(label);
      }
    }
  }

  return blockers;
}

/// Bookmakers that can book every current selection directly.
List<Bookmaker> bookmakersSupporting(
  List<BuilderSelection> selections, {
  DateTime? now,
}) {
  if (selections.isEmpty) {
    return const <Bookmaker>[];
  }

  return Bookmaker.values
      .where(
        (bookmaker) => selections.every(
          (selection) =>
              bookmakerSupportsSelection(bookmaker, selection, now: now),
        ),
      )
      .toList();
}
