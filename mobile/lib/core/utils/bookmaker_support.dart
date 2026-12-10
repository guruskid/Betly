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
    'ht_result',
    'ht_over_under_1_5',
    'htft',
    'correct_score',
    'corners_over_under',
  },
  Bookmaker.betKing: <String>{
    'match_result',
    'double_chance',
    'draw_no_bet',
    'btts',
    'over_under_1_5',
    'over_under_2_5',
    'over_under_3_5',
  },
  Bookmaker.sportyBet: <String>{
    'match_result',
    'double_chance',
    'draw_no_bet',
    'btts',
    'over_under_1_5',
    'over_under_2_5',
    'over_under_3_5',
  },
};

bool bookmakerSupportsSelection(Bookmaker bookmaker, BuilderSelection selection) {
  return kBookmakerMarketSupport[bookmaker]?.contains(
        canonicalMarketCode(selection.prediction.marketCode),
      ) ??
      false;
}

/// Unsupported market names, de-duplicated in selection order.
List<String> unsupportedMarkets(Bookmaker bookmaker, List<BuilderSelection> selections) {
  final names = <String>[];

  for (final selection in selections) {
    if (bookmakerSupportsSelection(bookmaker, selection)) {
      continue;
    }
    final name = selection.prediction.marketName;
    if (!names.contains(name)) {
      names.add(name);
    }
  }

  return names;
}

/// Bookmakers that can book every current selection.
List<Bookmaker> bookmakersSupporting(List<BuilderSelection> selections) {
  if (selections.isEmpty) {
    return const <Bookmaker>[];
  }

  return Bookmaker.values
      .where(
        (bookmaker) => selections.every(
          (selection) => bookmakerSupportsSelection(bookmaker, selection),
        ),
      )
      .toList();
}
