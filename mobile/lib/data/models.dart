import 'package:flutter/foundation.dart';

List<Map<String, dynamic>> _listOf(Object? value) {
  if (value is! List) {
    return const <Map<String, dynamic>>[];
  }
  return value.map(_jsonMap).toList();
}

Map<String, dynamic> _jsonMap(Object? value) {
  if (value is Map<String, dynamic>) {
    return value;
  }
  if (value is Map) {
    return value.map((key, item) => MapEntry('$key', item));
  }
  return const <String, dynamic>{};
}

List<String> _strings(Object? value) {
  if (value is! List) {
    return const <String>[];
  }
  return value
      .map((item) => _text(item))
      .where((item) => item.isNotEmpty)
      .toList();
}

String _text(Object? value, {String fallback = ''}) {
  final text = value?.toString().trim();
  return text == null || text.isEmpty ? fallback : text;
}

String? _optionalText(Object? value) {
  final text = value?.toString().trim();
  return text == null || text.isEmpty ? null : text;
}

double _number(Object? value, {double fallback = 0}) {
  if (value is num) {
    return value.toDouble();
  }
  return double.tryParse(_text(value)) ?? fallback;
}

int? _integer(Object? value) {
  if (value is num) {
    return value.toInt();
  }
  return int.tryParse(_text(value));
}

bool _boolean(Object? value) {
  if (value is bool) {
    return value;
  }
  if (value is num) {
    return value != 0;
  }
  return <String>{'true', '1', 'yes'}.contains(_text(value).toLowerCase());
}

bool? _optionalBoolean(Object? value) {
  if (value == null) {
    return null;
  }
  if (value is bool) {
    return value;
  }
  if (value is num) {
    return value != 0;
  }
  final text = _text(value);
  if (text.isEmpty) {
    return null;
  }
  return <String>{'true', '1', 'yes'}.contains(text.toLowerCase());
}

DateTime? _date(Object? value) {
  if (value == null) {
    return null;
  }
  return DateTime.tryParse(_text(value))?.toLocal();
}

T _safeEnum<T extends Enum>(
  Object? value,
  List<T> values,
  T fallback, {
  bool camelCase = false,
}) {
  final raw = _text(value)
      .replaceAll('-', '_')
      .replaceAll(' ', '_')
      .toLowerCase();
  if (fallback is FixtureStatus) {
    final alias = switch (raw) {
      'not_started' || 'upcoming' || 'ns' => FixtureStatus.scheduled,
      'in_progress' || 'in_play' || 'playing' => FixtureStatus.live,
      'half_time' || 'ht' => FixtureStatus.halftime,
      'full_time' ||
      'ft' ||
      'completed' ||
      'finished' => FixtureStatus.finished,
      'cancelled' || 'canceled' || 'abandoned' => FixtureStatus.postponed,
      _ => null,
    };
    if (alias != null) {
      return alias as T;
    }
  }
  if (fallback is MarketCategory) {
    final alias = switch (raw) {
      'match_result' || 'full_time_result' || '1x2' => MarketCategory.result,
      'double_chance' => MarketCategory.doubleChance,
      'goals' || 'total_goals' => MarketCategory.goals,
      'both_teams_to_score' || 'btts' => MarketCategory.btts,
      'half_time' || 'halftime' || 'first_half' => MarketCategory.halfTime,
      _ => null,
    };
    if (alias != null) {
      return alias as T;
    }
  }
  if (fallback is HistoryStatus && <String>{'void', 'voided'}.contains(raw)) {
    return HistoryStatus.void_ as T;
  }
  for (final item in values) {
    final name = camelCase
        ? item.name.replaceAllMapped(
            RegExp('[A-Z]'),
            (match) => '_${match[0]!.toLowerCase()}',
          )
        : item.name;
    if (name.toLowerCase().replaceFirst(RegExp(r'_+$'), '') ==
            raw.replaceFirst(RegExp(r'_+$'), '') ||
        _text(value).toLowerCase() == item.name.toLowerCase()) {
      return item;
    }
  }
  return fallback;
}

enum Confidence {
  low('Low'),
  medium('Medium'),
  high('High');

  const Confidence(this.label);

  final String label;
}

enum FixtureStatus {
  scheduled('Scheduled'),
  live('Live'),
  halftime('Half-time'),
  finished('Full time'),
  postponed('Postponed');

  const FixtureStatus(this.label);

  final String label;

  bool get isLive =>
      this == FixtureStatus.live || this == FixtureStatus.halftime;
  bool get isFinished => this == FixtureStatus.finished;
}

enum MarketCategory {
  result('Match result'),
  doubleChance('Double chance'),
  goals('Goals'),
  btts('Both teams to score'),
  halfTime('Half-time'),
  specials('Specials');

  const MarketCategory(this.label);

  final String label;
}

enum HistoryStatus {
  won('Won'),
  lost('Lost'),
  pending('Pending'),
  void_('Void');

  const HistoryStatus(this.label);

  final String label;
}

@immutable
class AppAnnouncement {
  const AppAnnouncement({
    required this.id,
    required this.title,
    required this.message,
    this.level = 'info',
    this.actionLabel,
    this.actionUrl,
  });

  factory AppAnnouncement.fromJson(Map<String, dynamic> json) {
    return AppAnnouncement(
      id: _integer(json['id']) ?? 0,
      title: _text(json['title'], fallback: 'Betly update'),
      message: _text(json['message']),
      level: _text(json['level'], fallback: 'info'),
      actionLabel: _optionalText(json['action_label']),
      actionUrl: _optionalText(json['action_url']),
    );
  }

  final int id;
  final String title;
  final String message;
  final String level;
  final String? actionLabel;
  final String? actionUrl;

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'title': title,
    'message': message,
    'level': level,
    'action_label': actionLabel,
    'action_url': actionUrl,
  };
}

@immutable
class League {
  const League({
    this.id = '',
    required this.name,
    required this.shortName,
    required this.country,
    this.sport = 'football',
  });

  final String id;
  final String name;
  final String shortName;
  final String country;
  final String sport;

  /// Stable identity for filtering; provider short codes are often missing.
  String get key => id.isNotEmpty ? id : '$name|$country';

  factory League.fromJson(Map<String, dynamic> json) {
    final name = _text(json['name'], fallback: 'Unknown league');
    final shortName = _text(
      json['short_name'] ?? json['shortName'] ?? json['abbreviation'],
    );
    return League(
      id: _text(json['id'] ?? json['league_id']),
      name: name,
      shortName: shortName.isEmpty ? _leagueAbbreviation(name) : shortName,
      country: _text(json['country'], fallback: 'International'),
      sport: _text(
        json['sport'] ?? json['sport_key'],
        fallback: 'football',
      ).toLowerCase(),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'name': name,
    'short_name': shortName,
    'country': country,
    'sport': sport,
  };
}

String _leagueAbbreviation(String name) {
  final words = name
      .split(RegExp(r'[^A-Za-z0-9]+'))
      .where((word) => word.isNotEmpty)
      .toList();
  if (words.isEmpty) {
    return 'LEA';
  }
  if (words.length == 1) {
    final word = words.first;
    return word.substring(0, word.length > 3 ? 3 : word.length).toUpperCase();
  }
  return words.take(4).map((word) => word[0]).join().toUpperCase();
}

@immutable
class MarketOption {
  const MarketOption({required this.code, required this.name});

  final String code;
  final String name;

  factory MarketOption.fromJson(Map<String, dynamic> json) {
    return MarketOption(
      code: _text(json['code'] ?? json['market_code']),
      name: _text(
        json['name'] ?? json['market_name'],
        fallback: _text(json['code'] ?? json['market_code']),
      ),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'code': code,
    'name': name,
  };
}

@immutable
class SportOption {
  const SportOption({required this.key, required this.label});

  final String key;
  final String label;

  factory SportOption.fromJson(Map<String, dynamic> json) {
    final key = _text(
      json['key'] ?? json['sport'],
      fallback: 'football',
    ).toLowerCase();
    return SportOption(
      key: key,
      label: _text(json['label'] ?? json['name'], fallback: 'Football'),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'key': key,
    'label': label,
  };
}

/// Canonical active market catalogue matching the server seeder. Used as a
/// local fallback when an older API build does not send `markets` yet.
const List<MarketOption> defaultPredictionMarkets = <MarketOption>[
  MarketOption(code: 'match_result', name: 'Match Result'),
  MarketOption(code: 'double_chance', name: 'Double Chance'),
  MarketOption(code: 'draw_no_bet', name: 'Draw No Bet'),
  MarketOption(code: 'over_under_0_5', name: 'Total Goals 0.5'),
  MarketOption(code: 'over_under_1_5', name: 'Total Goals 1.5'),
  MarketOption(code: 'over_under_2_5', name: 'Total Goals 2.5'),
  MarketOption(code: 'over_under_3_5', name: 'Total Goals 3.5'),
  MarketOption(code: 'btts', name: 'Both Teams To Score'),
  MarketOption(code: 'ht_result', name: 'Half-time Result'),
  MarketOption(code: 'ht_over_under_1_5', name: 'Half-time Goals 1.5'),
  MarketOption(code: 'htft', name: 'Half-time / Full-time'),
  MarketOption(code: 'correct_score', name: 'Correct Score'),
  MarketOption(code: 'corners_over_under', name: 'Total Corners'),
  MarketOption(code: 'cards_over_under', name: 'Total Cards'),
];

@immutable
class Team {
  const Team({
    required this.name,
    required this.shortName,
    required this.form,
    this.logoUrl,
  });

  final String name;
  final String shortName;
  final String? logoUrl;

  /// Most recent first, e.g. `W D L W W`.
  final String form;

  factory Team.fromJson(Map<String, dynamic> json) {
    final form = json['form'];
    return Team(
      name: _text(json['name'], fallback: 'Unknown team'),
      shortName: _text(
        json['short_name'] ?? json['shortName'] ?? json['code'],
        fallback: '—',
      ),
      form: _text(form is List ? form.join(' ') : form),
      logoUrl:
          _text(json['logo_url'] ?? json['logoUrl'] ?? json['crest']).isEmpty
          ? null
          : _text(json['logo_url'] ?? json['logoUrl'] ?? json['crest']),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'name': name,
    'short_name': shortName,
    'form': form,
    'logo_url': logoUrl,
  };

  List<String> get formSequence =>
      form.split(' ').where((result) => result.isNotEmpty).toList();
}

@immutable
class PreviousMatch {
  const PreviousMatch({
    required this.kickoff,
    required this.homeTeam,
    required this.awayTeam,
    required this.homeScore,
    required this.awayScore,
    this.result,
  });

  factory PreviousMatch.fromJson(Map<String, dynamic> json) {
    return PreviousMatch(
      kickoff:
          _date(json['kickoff_at']) ?? DateTime.fromMillisecondsSinceEpoch(0),
      homeTeam: _text(json['home_team'], fallback: 'Home'),
      awayTeam: _text(json['away_team'], fallback: 'Away'),
      homeScore: _integer(json['home_score']) ?? 0,
      awayScore: _integer(json['away_score']) ?? 0,
      result: json['result'] == null ? null : _text(json['result']),
    );
  }

  final DateTime kickoff;
  final String homeTeam;
  final String awayTeam;
  final int homeScore;
  final int awayScore;

  /// W/D/L from the club's own point of view.
  final String? result;

  Map<String, dynamic> toJson() => <String, dynamic>{
    'kickoff_at': kickoff.toIso8601String(),
    'home_team': homeTeam,
    'away_team': awayTeam,
    'home_score': homeScore,
    'away_score': awayScore,
    'result': result,
  };
}

class HeadToHeadMatch {
  const HeadToHeadMatch({
    required this.id,
    required this.kickoff,
    required this.homeTeam,
    required this.awayTeam,
    required this.homeScore,
    required this.awayScore,
    required this.homeIsCurrentHome,
  });

  factory HeadToHeadMatch.fromJson(Map<String, dynamic> json) {
    return HeadToHeadMatch(
      id: _text(json['id'], fallback: 'h2h'),
      kickoff:
          _date(json['kickoff_at'] ?? json['kickoff']) ??
          DateTime.fromMillisecondsSinceEpoch(0),
      homeTeam: _text(json['home_team'], fallback: 'Home'),
      awayTeam: _text(json['away_team'], fallback: 'Away'),
      homeScore: _integer(json['home_score']) ?? 0,
      awayScore: _integer(json['away_score']) ?? 0,
      homeIsCurrentHome: _boolean(json['home_is_current_home']),
    );
  }

  final String id;
  final DateTime kickoff;
  final String homeTeam;
  final String awayTeam;
  final int homeScore;
  final int awayScore;
  final bool homeIsCurrentHome;

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'kickoff_at': kickoff.toUtc().toIso8601String(),
    'home_team': homeTeam,
    'away_team': awayTeam,
    'home_score': homeScore,
    'away_score': awayScore,
    'home_is_current_home': homeIsCurrentHome,
  };
}

@immutable
class Fixture {
  const Fixture({
    required this.id,
    required this.league,
    required this.homeTeam,
    required this.awayTeam,
    required this.kickoff,
    required this.status,
    required this.venue,
    required this.round,
    this.homeScore,
    this.awayScore,
    this.htHomeScore,
    this.htAwayScore,
    this.minute,
    this.headToHead = const <HeadToHeadMatch>[],
    this.previousHome,
    this.previousAway,
  });

  final String id;
  final League league;
  final Team homeTeam;
  final Team awayTeam;
  final DateTime kickoff;
  final FixtureStatus status;
  final String venue;
  final String round;
  final int? homeScore;
  final int? awayScore;
  final int? htHomeScore;
  final int? htAwayScore;
  final int? minute;
  final List<HeadToHeadMatch> headToHead;

  /// Each club's last completed match before this one.
  final PreviousMatch? previousHome;
  final PreviousMatch? previousAway;

  factory Fixture.fromJson(Map<String, dynamic> json) {
    final homeTeam = _jsonMap(
      json['home_team'] ?? json['homeTeam'] ?? json['home'],
    );
    final awayTeam = _jsonMap(
      json['away_team'] ?? json['awayTeam'] ?? json['away'],
    );
    final score = _jsonMap(json['scores'] ?? json['score']);
    return Fixture(
      id: _text(json['id'], fallback: 'fixture'),
      league: League.fromJson(_jsonMap(json['league'])),
      homeTeam: Team.fromJson(homeTeam),
      awayTeam: Team.fromJson(awayTeam),
      kickoff:
          _date(json['kickoff'] ?? json['kickoff_at'] ?? json['starts_at']) ??
          DateTime.fromMillisecondsSinceEpoch(0),
      status: _safeEnum(
        json['status'],
        FixtureStatus.values,
        FixtureStatus.scheduled,
      ),
      venue: _text(json['venue'] ?? json['stadium']),
      round: _text(json['round'] ?? json['matchday'], fallback: 'Matchday'),
      homeScore: _integer(json['home_score'] ?? score['home']),
      awayScore: _integer(json['away_score'] ?? score['away']),
      htHomeScore: _integer(json['ht_home_score'] ?? score['halftime_home']),
      htAwayScore: _integer(json['ht_away_score'] ?? score['halftime_away']),
      minute: _integer(json['minute']),
      headToHead:
          (json['head_to_head'] is List
                  ? json['head_to_head'] as List
                  : const <Object?>[])
              .map((value) => HeadToHeadMatch.fromJson(_jsonMap(value)))
              .toList(),
      previousHome: _previousMatch(json['previous_matches'], 'home'),
      previousAway: _previousMatch(json['previous_matches'], 'away'),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'league': league.toJson(),
    'home_team': homeTeam.toJson(),
    'away_team': awayTeam.toJson(),
    'kickoff': kickoff.toUtc().toIso8601String(),
    'status': status.name,
    'venue': venue,
    'round': round,
    'home_score': homeScore,
    'away_score': awayScore,
    'ht_home_score': htHomeScore,
    'ht_away_score': htAwayScore,
    'minute': minute,
    'head_to_head': headToHead.map((item) => item.toJson()).toList(),
    'previous_matches': <String, dynamic>{
      'home': previousHome?.toJson(),
      'away': previousAway?.toJson(),
    },
  };

  String get sport => league.sport;

  bool get hasScore => homeScore != null && awayScore != null;

  int? get remainingMinutes =>
      status.isLive && minute != null ? (90 - minute!).clamp(0, 90) : null;

  String? get liveClockLabel {
    if (status == FixtureStatus.halftime) {
      return 'HT';
    }
    if (status == FixtureStatus.live) {
      if (minute == null) {
        return 'LIVE';
      }
      return minute! > 90 ? "90+${minute! - 90}'" : "${minute!}'";
    }
    if (status.isFinished) {
      return 'FT';
    }
    return null;
  }

  bool get isToday {
    final now = DateTime.now();
    return kickoff.year == now.year &&
        kickoff.month == now.month &&
        kickoff.day == now.day;
  }

  bool get isTomorrow {
    final tomorrow = DateTime.now().add(const Duration(days: 1));
    return kickoff.year == tomorrow.year &&
        kickoff.month == tomorrow.month &&
        kickoff.day == tomorrow.day;
  }

  bool get isWeekend => kickoff.weekday >= DateTime.saturday;

  /// A match only belongs on the prediction table while it is still scheduled
  /// and has not kicked off. Once it is live, at half-time or finished it moves
  /// to the dedicated live scoreboard.
  ///
  /// It also drops off [predictionCutoff] before kick-off: building a slip
  /// takes time, and a pick that locks mid-build is a wasted selection.
  bool get isOpenForPredictions =>
      status == FixtureStatus.scheduled &&
      kickoff.isAfter(DateTime.now().add(predictionCutoff));

  /// Matches the server's `fixture.prediction_cutoff_minutes`.
  static const Duration predictionCutoff = Duration(minutes: 5);

  bool get isInPlay => status.isLive;

  String get label => '${homeTeam.name} vs ${awayTeam.name}';

  String? get resultLabel {
    if (!hasScore) {
      return null;
    }
    if (homeScore! > awayScore!) {
      return 'Home win';
    }
    if (awayScore! > homeScore!) {
      return 'Away win';
    }
    return 'Draw';
  }

  String? get halfTimeScoreline => htHomeScore != null && htAwayScore != null
      ? '$htHomeScore–$htAwayScore'
      : null;
}

@immutable
class Prediction {
  const Prediction({
    required this.id,
    required this.fixtureId,
    required this.marketCode,
    required this.marketName,
    required this.category,
    required this.outcomeLabel,
    required this.probability,
    required this.confidence,
    required this.recommended,
    required this.explanation,
    this.marketDescription = '',
    this.odds,
    this.impliedProbability,
    this.valueEdge,
    this.isBest = false,
    this.resultStatus,
    this.actualOutcome,
    this.directBookable = true,
    this.directBookmakers = const <String>[],
  });

  final String id;
  final String fixtureId;
  final String marketCode;
  final String marketName;
  final String marketDescription;
  final MarketCategory category;
  final String outcomeLabel;

  /// 0–100.
  final double probability;
  final Confidence confidence;
  final bool recommended;
  final String explanation;
  final bool isBest;

  /// Best bookmaker decimal odds for this outcome, when a book prices it.
  final double? odds;

  /// 0–100 implied chance at the best bookmaker price.
  final double? impliedProbability;
  final double? valueEdge;

  /// Settlement state of this call once the match has finished.
  final HistoryStatus? resultStatus;
  final String? actualOutcome;

  /// Whether at least one enabled bookmaker can turn this market into a code.
  final bool directBookable;

  /// Enabled bookmaker slugs that can directly book this fixture + market.
  final List<String> directBookmakers;

  Prediction copyWith({
    bool? recommended,
    bool? isBest,
    HistoryStatus? resultStatus,
    String? actualOutcome,
    bool? directBookable,
    List<String>? directBookmakers,
  }) {
    return Prediction(
      id: id,
      fixtureId: fixtureId,
      marketCode: marketCode,
      marketName: marketName,
      marketDescription: marketDescription,
      category: category,
      outcomeLabel: outcomeLabel,
      probability: probability,
      confidence: confidence,
      recommended: recommended ?? this.recommended,
      explanation: explanation,
      odds: odds,
      impliedProbability: impliedProbability,
      valueEdge: valueEdge,
      isBest: isBest ?? this.isBest,
      resultStatus: resultStatus ?? this.resultStatus,
      actualOutcome: actualOutcome ?? this.actualOutcome,
      directBookable: directBookable ?? this.directBookable,
      directBookmakers: directBookmakers ?? this.directBookmakers,
    );
  }

  factory Prediction.fromJson(Map<String, dynamic> json) {
    final market = _jsonMap(json['market']);
    final probability = _number(json['probability']);
    final resultRaw = _optionalText(json['result_status'] ?? json['result']);
    return Prediction(
      id: _text(
        json['id'],
        fallback: '${json['fixture_id'] ?? 'prediction'}-unknown',
      ),
      fixtureId: _text(json['fixture_id'] ?? json['fixtureId']),
      marketCode: _text(
        json['market_code'] ?? market['code'],
        fallback: 'market',
      ),
      marketName: _text(
        json['market_name'] ?? market['name'],
        fallback: 'Prediction market',
      ),
      marketDescription: _text(
        json['market_description'] ?? market['description'],
        fallback: '',
      ),
      category: _safeEnum(
        json['category'] ?? market['category'],
        MarketCategory.values,
        MarketCategory.specials,
        camelCase: true,
      ),
      outcomeLabel: _text(
        json['outcome_label'] ?? json['outcome'] ?? json['selection'],
        fallback: 'Prediction',
      ),
      probability: probability <= 1 && probability > 0
          ? probability * 100
          : probability,
      confidence: _safeEnum(
        json['confidence'],
        Confidence.values,
        Confidence.medium,
      ),
      recommended: _boolean(json['recommended'] ?? json['is_recommended']),
      explanation: _text(json['explanation'] ?? json['rationale']),
      odds: json['odds'] == null ? null : _number(json['odds']),
      impliedProbability: json['implied_probability'] == null
          ? null
          : _number(json['implied_probability']),
      valueEdge: json['value_edge'] == null
          ? null
          : _number(json['value_edge']),
      isBest: _boolean(json['is_best']),
      resultStatus: resultRaw == null
          ? null
          : _safeEnum(resultRaw, HistoryStatus.values, HistoryStatus.pending),
      actualOutcome: _optionalText(json['actual_outcome']),
      directBookable: json['direct_bookable'] == null
          ? true
          : _boolean(json['direct_bookable']),
      directBookmakers: _strings(json['bookmakers']),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'fixture_id': fixtureId,
    'market_code': marketCode,
    'market_name': marketName,
    'market_description': marketDescription,
    'category': category.name,
    'outcome_label': outcomeLabel,
    'probability': probability,
    'confidence': confidence.name,
    'recommended': recommended,
    'explanation': explanation,
    'odds': odds,
    'implied_probability': impliedProbability,
    'value_edge': valueEdge,
    'is_best': isBest,
    'result_status': resultStatus?.name,
    'actual_outcome': actualOutcome,
    'direct_bookable': directBookable,
    'bookmakers': directBookmakers,
  };

  bool get hasValue => valueEdge != null && valueEdge! > 0;

  /// Compact market label for dense fixture rows.
  String get shortMarketName => switch (marketCode) {
    'btts' => 'BTTS',
    'over_under_1_5' => 'O/U 1.5',
    'over_under_2_5' => 'O/U 2.5',
    'over_under_3_5' => 'O/U 3.5',
    'draw_no_bet' => 'DNB',
    'correct_score' => 'CS',
    'htft' => 'HT/FT',
    'ht_over_under_1_5' => 'HT O/U',
    'over_2_5' => 'O2.5',
    'under_2_5' => 'U2.5',
    '1x2' => '1X2',
    'match_result' => '1X2',
    'double_chance' => 'DC',
    'ht_result' => 'HT',
    _ => marketName,
  };
}

@immutable
class AiMarketNote {
  const AiMarketNote({
    required this.marketCode,
    required this.marketName,
    required this.assessment,
    this.confidenceNote = '',
  });

  factory AiMarketNote.fromJson(Map<String, dynamic> json) {
    final code = _text(json['market_code']);
    return AiMarketNote(
      marketCode: code,
      marketName: _text(json['market_name'], fallback: code),
      assessment: _text(json['assessment']),
      confidenceNote: _text(json['confidence_note']),
    );
  }

  final String marketCode;
  final String marketName;
  final String assessment;
  final String confidenceNote;

  Map<String, dynamic> toJson() => <String, dynamic>{
    'market_code': marketCode,
    'market_name': marketName,
    'assessment': assessment,
    'confidence_note': confidenceNote,
  };
}

@immutable
class AiAnalysis {
  const AiAnalysis({
    required this.fixtureId,
    required this.status,
    required this.source,
    this.model,
    this.dataQuality,
    this.recommendedReview = false,
    this.summary = '',
    this.teamHome = '',
    this.teamAway = '',
    this.marketNotes = const <AiMarketNote>[],
    this.modelAgreement = '',
    this.modelDisagreement = const <String>[],
    this.riskItems = const <String>[],
    this.missingInformation = const <String>[],
    this.explanation = '',
    this.errorCode,
    this.durationMs,
    this.generatedAt,
    this.message = '',
  });

  factory AiAnalysis.fromJson(Map<String, dynamic> json) {
    final analysis = _jsonMap(json['analysis']);
    final team = _jsonMap(analysis['team_analysis']);
    final quality = _jsonMap(analysis['data_quality']);
    final llm = _jsonMap(json['llm']);
    final rawTopQuality = json['data_quality'];
    final topQuality = rawTopQuality is Map
        ? _text(_jsonMap(rawTopQuality)['status'])
        : _text(rawTopQuality);
    final rawMarkets = analysis['market_analysis'];
    final notes = rawMarkets is List
        ? rawMarkets
              .whereType<Object>()
              .map((value) => AiMarketNote.fromJson(_jsonMap(value)))
              .where((note) => note.assessment.isNotEmpty)
              .toList()
        : const <AiMarketNote>[];

    return AiAnalysis(
      fixtureId: _text(json['fixture_id']),
      status: _text(
        json['status'],
        fallback: analysis.isEmpty ? 'pending' : 'completed',
      ),
      source: _text(json['source']),
      model: _optionalText(json['model'] ?? llm['model']),
      dataQuality:
          _optionalText(topQuality) ?? _optionalText(quality['status']),
      recommendedReview: _boolean(
        json['recommended_review'] ?? analysis['recommended_review'],
      ),
      summary: _text(analysis['summary'] ?? json['summary']),
      teamHome: _text(team['home']),
      teamAway: _text(team['away']),
      marketNotes: notes,
      modelAgreement: _text(analysis['model_agreement']),
      modelDisagreement: _strings(analysis['model_disagreement']),
      riskItems: _strings(analysis['risks']),
      missingInformation: _strings(
        quality['missing_information'] ?? analysis['missing_information'],
      ),
      explanation: _text(analysis['explanation'] ?? json['explanation']),
      errorCode: _optionalText(llm['error_code'] ?? json['error_code']),
      durationMs: _integer(json['duration_ms']),
      generatedAt: _date(json['generated_at']),
      message: _text(json['message']),
    );
  }

  final String fixtureId;
  final String status;
  final String source;
  final String? model;
  final String? dataQuality;
  final bool recommendedReview;
  final String summary;
  final String teamHome;
  final String teamAway;
  final List<AiMarketNote> marketNotes;
  final String modelAgreement;
  final List<String> modelDisagreement;
  final List<String> riskItems;
  final List<String> missingInformation;
  final String explanation;
  final String? errorCode;
  final int? durationMs;
  final DateTime? generatedAt;
  final String message;

  bool get hasContent =>
      summary.isNotEmpty ||
      teamHome.isNotEmpty ||
      teamAway.isNotEmpty ||
      marketNotes.isNotEmpty ||
      modelAgreement.isNotEmpty ||
      explanation.isNotEmpty;

  bool get isQwen => source == 'qwen';
  bool get isPending => !hasContent && status == 'pending';

  String get badgeLabel {
    if (isQwen) {
      return 'Qwen3';
    }
    return hasContent ? 'Deterministic' : 'Pending';
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'fixture_id': fixtureId,
    'status': status,
    'source': source,
    'model': model,
    'data_quality': dataQuality,
    'recommended_review': recommendedReview,
    'summary': summary,
    'analysis': <String, dynamic>{
      'fixture_id': fixtureId,
      'summary': summary,
      'team_analysis': <String, dynamic>{'home': teamHome, 'away': teamAway},
      'market_analysis': marketNotes.map((note) => note.toJson()).toList(),
      'model_agreement': modelAgreement,
      'model_disagreement': modelDisagreement,
      'data_quality': <String, dynamic>{
        'status': dataQuality ?? 'limited',
        'missing_information': missingInformation,
      },
      'risks': riskItems,
      'recommended_review': recommendedReview,
      'explanation': explanation,
    },
    'llm': <String, dynamic>{'error_code': errorCode, 'model': model},
    'duration_ms': durationMs,
    'generated_at': generatedAt?.toUtc().toIso8601String(),
    'message': message,
  };
}

@immutable
class FixtureView {
  const FixtureView({
    required this.fixture,
    required this.predictions,
    this.analysis,
    this.hasAnalysis = false,
  });

  final Fixture fixture;
  final List<Prediction> predictions;
  final AiAnalysis? analysis;
  final bool hasAnalysis;

  factory FixtureView.fromJson(Map<String, dynamic> json) {
    final fixture = Fixture.fromJson(
      _jsonMap(json['fixture']).isEmpty ? json : _jsonMap(json['fixture']),
    );
    final rawPredictions =
        (json['predictions'] is List
                ? json['predictions'] as List
                : const <Object?>[])
            .map((value) {
              final prediction = _jsonMap(value);
              return Prediction.fromJson(
                prediction.containsKey('fixture_id')
                    ? prediction
                    : <String, dynamic>{
                        ...prediction,
                        'fixture_id': fixture.id,
                      },
              );
            })
            .toList();
    final predictions = _normalizePredictions(
      rawPredictions.where((prediction) => prediction.directBookable).toList(),
    );
    final rawAnalysis = _jsonMap(json['analysis']);
    final analysis = rawAnalysis.isEmpty
        ? null
        : AiAnalysis.fromJson(rawAnalysis);
    return FixtureView(
      fixture: fixture,
      predictions: predictions,
      analysis: analysis,
      hasAnalysis:
          _boolean(json['has_analysis']) ||
          (analysis != null && analysis.hasContent),
    );
  }

  FixtureView copyWith({AiAnalysis? analysis, bool? hasAnalysis}) {
    return FixtureView(
      fixture: fixture,
      predictions: predictions,
      analysis: analysis ?? this.analysis,
      hasAnalysis: hasAnalysis ?? this.hasAnalysis,
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'fixture': fixture.toJson(),
    'predictions': predictions
        .map((prediction) => prediction.toJson())
        .toList(),
    'has_analysis': hasAnalysis,
    'analysis': analysis?.toJson(),
  };

  Prediction? get topPick {
    if (predictions.isEmpty) {
      return null;
    }
    for (final pick in predictions) {
      if (pick.isBest) {
        return pick;
      }
    }
    final recommended = predictions.where((pick) => pick.recommended);
    final pool = recommended.isNotEmpty ? recommended : predictions;
    return pool.reduce(
      (best, pick) => pick.probability > best.probability ? pick : best,
    );
  }

  List<Prediction> byCategory(MarketCategory category) =>
      predictions.where((pick) => pick.category == category).toList();

  /// Market boards ordered for the analysis screen.
  List<MarketCategory> get categories {
    final seen = <MarketCategory>[];
    for (final pick in predictions) {
      if (!seen.contains(pick.category)) {
        seen.add(pick.category);
      }
    }
    return seen;
  }
}

@immutable
class HistoryRecord {
  const HistoryRecord({
    required this.id,
    required this.fixtureLabel,
    required this.leagueName,
    required this.marketName,
    required this.outcomeLabel,
    required this.probability,
    required this.confidence,
    required this.status,
    required this.kickoff,
    required this.settledAt,
    this.sport = 'football',
    this.fixtureId,
    this.actualOutcome,
    this.homeScore,
    this.awayScore,
    this.htHomeScore,
    this.htAwayScore,
  });

  final String id;
  final String? fixtureId;
  final String sport;
  final String fixtureLabel;
  final String leagueName;
  final String marketName;
  final String outcomeLabel;
  final double probability;
  final Confidence confidence;
  final HistoryStatus status;
  final DateTime kickoff;
  final DateTime? settledAt;
  final String? actualOutcome;
  final int? homeScore;
  final int? awayScore;
  final int? htHomeScore;
  final int? htAwayScore;

  bool get hasFixtureLink => fixtureId != null && fixtureId!.isNotEmpty;
  bool get hasScore => homeScore != null && awayScore != null;

  factory HistoryRecord.fromJson(Map<String, dynamic> json) {
    final fixture = _jsonMap(json['fixture']);
    final prediction = _jsonMap(json['prediction']);
    final score = _jsonMap(json['score'] ?? json['scores']);
    return HistoryRecord(
      id: _text(json['id'], fallback: 'history'),
      fixtureId: _optionalText(json['fixture_id'] ?? fixture['id']),
      sport: _text(
        json['sport'] ?? _jsonMap(fixture['league'])['sport'],
        fallback: 'football',
      ).toLowerCase(),
      actualOutcome: _optionalText(json['actual_outcome']),
      homeScore: _integer(json['home_score'] ?? score['home']),
      awayScore: _integer(json['away_score'] ?? score['away']),
      htHomeScore: _integer(json['ht_home_score'] ?? score['halftime_home']),
      htAwayScore: _integer(json['ht_away_score'] ?? score['halftime_away']),
      fixtureLabel: _text(
        json['fixture_label'] ?? json['match'],
        fallback: fixture.isEmpty
            ? 'Unknown fixture'
            : '${_jsonMap(fixture['home_team'])['name'] ?? 'Home'} vs '
                  '${_jsonMap(fixture['away_team'])['name'] ?? 'Away'}',
      ),
      leagueName: _text(
        json['league_name'] ?? _jsonMap(fixture['league'])['name'],
        fallback: 'League',
      ),
      marketName: _text(
        json['market_name'] ?? prediction['market_name'],
        fallback: 'Market',
      ),
      outcomeLabel: _text(
        json['outcome_label'] ?? prediction['outcome_label'],
        fallback: 'Prediction',
      ),
      probability: _number(json['probability'] ?? prediction['probability']),
      confidence: _safeEnum(
        json['confidence'] ?? prediction['confidence'],
        Confidence.values,
        Confidence.medium,
      ),
      status: _safeEnum(
        json['status'] ?? json['result'],
        HistoryStatus.values,
        HistoryStatus.pending,
      ),
      kickoff:
          _date(
            json['kickoff'] ?? json['kickoff_at'] ?? fixture['kickoff_at'],
          ) ??
          DateTime.now(),
      settledAt: _date(json['settled_at']),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'fixture_id': fixtureId,
    'sport': sport,
    'fixture_label': fixtureLabel,
    'league_name': leagueName,
    'market_name': marketName,
    'outcome_label': outcomeLabel,
    'probability': probability,
    'confidence': confidence.name,
    'status': status.name,
    'actual_outcome': actualOutcome,
    'score': <String, dynamic>{
      'home': homeScore,
      'away': awayScore,
      'halftime_home': htHomeScore,
      'halftime_away': htAwayScore,
    },
    'kickoff': kickoff.toUtc().toIso8601String(),
    'settled_at': settledAt?.toUtc().toIso8601String(),
  };
}

/// Re-derive the recommended pick per market from the model probabilities.
///
/// This protects cached snapshots and older API payloads: a value-edge longshot
/// must never stay highlighted over the model's favourite.
List<Prediction> _normalizePredictions(List<Prediction> predictions) {
  if (predictions.isEmpty) {
    return predictions;
  }

  final topIndexByMarket = <String, int>{};
  for (var index = 0; index < predictions.length; index++) {
    final pick = predictions[index];
    if (!pick.directBookable) {
      continue;
    }
    final current = topIndexByMarket[pick.marketCode];
    if (current == null ||
        pick.probability > predictions[current].probability) {
      topIndexByMarket[pick.marketCode] = index;
    }
  }

  final normalized = <Prediction>[];
  var bestIndex = -1;
  for (var index = 0; index < predictions.length; index++) {
    final pick = predictions[index];
    final recommended =
        pick.directBookable && topIndexByMarket[pick.marketCode] == index;
    if (pick.isBest && recommended) {
      bestIndex = index;
    }
    normalized.add(pick.copyWith(recommended: recommended, isBest: false));
  }

  if (bestIndex == -1) {
    for (var index = 0; index < normalized.length; index++) {
      if (!normalized[index].recommended) {
        continue;
      }
      if (bestIndex == -1 ||
          normalized[index].probability > normalized[bestIndex].probability) {
        bestIndex = index;
      }
    }
  }

  if (bestIndex != -1) {
    normalized[bestIndex] = normalized[bestIndex].copyWith(isBest: true);
  }

  return normalized;
}

@immutable
class ModelStats {
  const ModelStats({
    required this.accuracy,
    required this.settled,
    required this.pending,
    required this.averageProbability,
    required this.currentStreak,
    required this.weeklyAccuracy,
  });

  final double accuracy;
  final int settled;
  final int pending;
  final double averageProbability;
  final int currentStreak;

  /// Oldest to newest, used by the trend sparkline.
  final List<double> weeklyAccuracy;

  factory ModelStats.fromJson(Map<String, dynamic> json) {
    final weekly =
        json['weekly_accuracy_series'] ??
        json['weekly_accuracy'] ??
        json['weeklyAccuracy'] ??
        json['trend'];
    return ModelStats(
      accuracy: _number(json['accuracy'] ?? json['settled_accuracy']),
      settled: _integer(json['settled'] ?? json['settled_count']) ?? 0,
      pending: _integer(json['pending'] ?? json['pending_count']) ?? 0,
      averageProbability: _number(
        json['average_probability'] ?? json['averageProbability'],
      ),
      currentStreak: _integer(json['current_streak'] ?? json['streak']) ?? 0,
      weeklyAccuracy: weekly is List
          ? weekly.map(_number).toList()
          : weekly == null
          ? const <double>[]
          : <double>[_number(weekly)],
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'accuracy': accuracy,
    'settled': settled,
    'pending': pending,
    'average_probability': averageProbability,
    'current_streak': currentStreak,
    'weekly_accuracy': weeklyAccuracy,
  };
}

@immutable
class BuilderSelection {
  const BuilderSelection({required this.fixture, required this.prediction});

  final Fixture fixture;
  final Prediction prediction;

  double get probability => prediction.probability;
}

/// Result of the server-side auto-pick builder: a set of selections chosen to
/// reach a requested target total odds for one match day.
@immutable
class AutoPickResult {
  const AutoPickResult({
    required this.date,
    required this.targetOdds,
    required this.combinedOdds,
    required this.combinedProbability,
    required this.reached,
    required this.maxSelections,
    required this.selections,
    required this.message,
  });

  final String date;
  final double targetOdds;
  final double? combinedOdds;
  final double? combinedProbability;
  final bool reached;
  final int maxSelections;
  final List<BuilderSelection> selections;
  final String message;

  factory AutoPickResult.fromJson(Map<String, dynamic> json) {
    final selections = <BuilderSelection>[];
    final rawSelections = json['selections'];
    if (rawSelections is List) {
      for (final raw in rawSelections) {
        final map = _jsonMap(raw);
        final fixtureMap = _jsonMap(map['fixture']);
        final predictionMap = _jsonMap(map['prediction']);
        if (fixtureMap.isEmpty || predictionMap.isEmpty) {
          continue;
        }
        final fixture = Fixture.fromJson(fixtureMap);
        final prediction = Prediction.fromJson(<String, dynamic>{
          ...predictionMap,
          if (!predictionMap.containsKey('fixture_id'))
            'fixture_id': fixture.id,
        });
        selections.add(
          BuilderSelection(fixture: fixture, prediction: prediction),
        );
      }
    }
    return AutoPickResult(
      date: _text(json['date'], fallback: 'today'),
      targetOdds: _number(json['target_odds']),
      combinedOdds: json['combined_odds'] == null
          ? null
          : _number(json['combined_odds']),
      combinedProbability: json['combined_probability'] == null
          ? null
          : _number(json['combined_probability']),
      reached: _boolean(json['reached']),
      maxSelections: _integer(json['max_selections']) ?? 20,
      selections: selections,
      message: _text(json['message']),
    );
  }
}

enum NotificationType {
  pick('Pick published'),
  settlement('Settlement'),
  value('Value alert'),
  model('Model update'),
  safety('Safer play');

  const NotificationType(this.label);

  final String label;
}

@immutable
class AppNotification {
  const AppNotification({
    required this.id,
    required this.type,
    required this.title,
    required this.body,
    required this.createdAt,
    this.fixtureId,
    this.read = false,
  });

  final String id;
  final NotificationType type;
  final String title;
  final String body;
  final DateTime createdAt;

  /// Links the notification to a fixture the user can open.
  final String? fixtureId;
  final bool read;

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    final data = _jsonMap(json['data']);
    final body = <String, dynamic>{...data, ...json};
    final kind = _text(body['kind']);
    final type = switch (kind) {
      'pick' => NotificationType.pick,
      'settlement' => NotificationType.settlement,
      'value' => NotificationType.value,
      'model' => NotificationType.model,
      'safety' => NotificationType.safety,
      _ => _safeEnum(
        body['notification_type'] ?? body['type'],
        NotificationType.values,
        NotificationType.pick,
      ),
    };
    return AppNotification(
      id: _text(body['id'], fallback: 'notification'),
      type: type,
      title: _text(body['title'], fallback: 'Betly update'),
      body: _text(body['body'] ?? body['message']),
      createdAt:
          _date(body['created_at'] ?? body['createdAt']) ?? DateTime.now(),
      fixtureId: body['fixture_id'] == null ? null : _text(body['fixture_id']),
      read: body['read'] == null
          ? body['read_at'] != null
          : _boolean(body['read']),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'type': type.name,
    'title': title,
    'body': body,
    'created_at': createdAt.toUtc().toIso8601String(),
    'fixture_id': fixtureId,
    'read': read,
  };

  AppNotification copyWith({bool? read}) {
    return AppNotification(
      id: id,
      type: type,
      title: title,
      body: body,
      createdAt: createdAt,
      fixtureId: fixtureId,
      read: read ?? this.read,
    );
  }
}

@immutable
class AppUser {
  const AppUser({
    required this.id,
    required this.name,
    required this.email,
    this.username = '',
    this.timezone = 'Africa/Lagos',
    this.pro = false,
    this.planName = '',
    this.autoRenew = false,
    this.cancelAtPeriodEnd = false,
    this.planEndsAt,
    this.pushEnabled,
  });

  factory AppUser.fromJson(Map<String, dynamic> json) {
    final profile = _jsonMap(json['profile']);
    final plan = _jsonMap(json['plan']);
    return AppUser(
      id: _text(json['id']),
      name: _text(json['name'] ?? profile['name'], fallback: 'Betly member'),
      email: _text(json['email']),
      username: _text(json['username']),
      timezone: _text(json['timezone'], fallback: 'Africa/Lagos'),
      pro: _boolean(
        json['pro'] ?? json['is_pro'] ?? profile['is_pro'] ?? plan['premium'],
      ),
      planName: _text(plan['name'] ?? json['plan_name']),
      autoRenew: _boolean(plan['auto_renew'] ?? json['auto_renew']),
      cancelAtPeriodEnd: _boolean(
        plan['cancel_at_period_end'] ?? json['cancel_at_period_end'],
      ),
      planEndsAt: _optionalText(plan['ends_at'] ?? json['plan_ends_at']),
      pushEnabled: _optionalBoolean(json['push_enabled']),
    );
  }

  final String id;
  final String name;
  final String email;
  final String username;
  final String timezone;
  final bool pro;
  final String planName;
  final bool autoRenew;
  final bool cancelAtPeriodEnd;
  final String? planEndsAt;
  final bool? pushEnabled;

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'name': name,
    'email': email,
    'username': username,
    'timezone': timezone,
    'is_pro': pro,
    'plan_name': planName,
    'auto_renew': autoRenew,
    'cancel_at_period_end': cancelAtPeriodEnd,
    'plan_ends_at': planEndsAt,
    'push_enabled': pushEnabled,
  };
}

enum Bookmaker {
  bet9ja('Bet9ja', 'B9', 'bet9ja', 'assets/bookmakers/bet9ja.jpg'),
  betKing('BetKing', 'BK', 'betking', 'assets/bookmakers/betking.svg'),
  sportyBet('SportyBet', 'SB', 'sportybet', 'assets/bookmakers/sportybet.jpg');

  const Bookmaker(this.label, this.monogram, this.slug, this.logoAsset);

  final String label;
  final String monogram;
  final String slug;
  final String logoAsset;
}

enum LegStrength {
  strong('Strong'),
  lean('Lean'),
  weak('Weak'),
  drop('Drop');

  const LegStrength(this.label);

  final String label;
}

enum SlipGrade {
  strong(
    'Strong',
    'The model gives this slip a high chance of landing, but no bet is guaranteed.',
  ),
  moderate(
    'Moderate',
    'A realistic slip with meaningful risk. Consider trimming the weakest leg.',
  ),
  risky(
    'Risky',
    'Several legs need to fall your way. Keep selections conservative.',
  ),
  longShot(
    'Long shot',
    'The combined probability is low. Treat this as a long shot, not a plan.',
  );

  const SlipGrade(this.label, this.note);

  final String label;
  final String note;
}

@immutable
class SlipLeg {
  const SlipLeg({
    required this.fixtureId,
    required this.fixtureLabel,
    required this.league,
    required this.marketName,
    required this.outcomeLabel,
    required this.probability,
    required this.confidence,
  });

  final String fixtureId;
  final String fixtureLabel;
  final String league;
  final String marketName;
  final String outcomeLabel;

  /// Model probability, 0–100.
  final double probability;
  final Confidence confidence;

  LegStrength get strength => switch (probability) {
    >= 65 => LegStrength.strong,
    >= 55 => LegStrength.lean,
    >= 48 => LegStrength.weak,
    _ => LegStrength.drop,
  };
}

@immutable
class LegSuggestion {
  const LegSuggestion({
    required this.fixture,
    required this.prediction,
    required this.fixtureLabel,
    required this.marketName,
    required this.outcomeLabel,
    required this.probability,
    required this.currentProbability,
    required this.isCurrent,
    this.canAdd = true,
  });

  final Fixture fixture;
  final Prediction prediction;
  final String fixtureLabel;
  final String marketName;
  final String outcomeLabel;
  final double probability;
  final double currentProbability;

  /// True when the suggested market is already the leg on the slip.
  final bool isCurrent;

  /// False when the game is no longer open for builder selections.
  final bool canAdd;

  factory LegSuggestion.fromJson(Map<String, dynamic> json) {
    final fixture = Fixture.fromJson(_jsonMap(json['fixture']));
    final prediction = Prediction.fromJson(_jsonMap(json['prediction']));
    final probability = _number(json['probability'] ?? prediction.probability);
    final currentProbability = json['current_probability'];

    return LegSuggestion(
      fixture: fixture,
      prediction: prediction,
      fixtureLabel: '${fixture.homeTeam.name} vs ${fixture.awayTeam.name}',
      marketName: _text(
        json['market_name'] ?? prediction.marketName,
        fallback: prediction.marketName,
      ),
      outcomeLabel: _text(
        json['outcome_label'] ?? prediction.outcomeLabel,
        fallback: prediction.outcomeLabel,
      ),
      probability: probability,
      currentProbability: currentProbability == null
          ? probability
          : _number(currentProbability),
      isCurrent: json['is_current'] == true,
      canAdd: json['can_add'] == true,
    );
  }

  LegStrength get strength => switch (probability) {
    >= 65 => LegStrength.strong,
    >= 55 => LegStrength.lean,
    >= 48 => LegStrength.weak,
    _ => LegStrength.drop,
  };
}

@immutable
class SlipAnalysis {
  const SlipAnalysis({
    required this.bookmaker,
    required this.code,
    required this.legs,
    required this.suggestions,
    required this.flags,
    required this.overallProbability,
    required this.averageLeg,
    required this.grade,
    required this.sample,
  });

  factory SlipAnalysis.fromJson(
    Map<String, dynamic> json, {
    required Bookmaker bookmaker,
    required String requestedCode,
  }) {
    double? asDouble(Object? value) => switch (value) {
      num() => value.toDouble(),
      _ => double.tryParse('$value'),
    };

    final rawLegs = json['legs'];
    final legs = rawLegs is List
        ? rawLegs.whereType<Map>().map((raw) {
            final leg = raw.map((key, value) => MapEntry('$key', value));
            final probability = asDouble(leg['model_probability']) ?? 0;
            final confidence = Confidence.values.firstWhere(
              (item) => item.name == '${leg['confidence']}',
              orElse: () => Confidence.low,
            );

            return SlipLeg(
              fixtureId: '${leg['fixture_id'] ?? ''}',
              fixtureLabel: '${leg['fixture'] ?? 'Unavailable fixture'}',
              league: '${leg['league'] ?? 'Bookmaker code'}',
              marketName: '${leg['market'] ?? 'Unknown market'}',
              outcomeLabel: '${leg['outcome'] ?? 'Unknown outcome'}',
              probability: probability,
              confidence: confidence,
            );
          }).toList()
        : const <SlipLeg>[];
    final overall = asDouble(json['combined_probability']) ?? 0;
    final analyzed = legs.where((leg) => leg.probability > 0).toList();
    final average = analyzed.isEmpty
        ? 0.0
        : analyzed.map((leg) => leg.probability).reduce((a, b) => a + b) /
              analyzed.length;
    final grade = switch (overall) {
      >= 60 => SlipGrade.strong,
      >= 35 => SlipGrade.moderate,
      >= 15 => SlipGrade.risky,
      _ => SlipGrade.longShot,
    };
    final flags = <String>[];
    final unavailable = legs.length - analyzed.length;

    if (unavailable > 0) {
      flags.add(
        '$unavailable ${unavailable == 1 ? 'leg has' : 'legs have'} no '
        'accessible model probability.',
      );
    }
    if ('${json['combined_source']}' == 'model_partial') {
      flags.add(
        'Only part of the slip could be matched to accessible Betly predictions.',
      );
    }
    if (json['analysis_available'] != true) {
      flags.add('The bookmaker returned no leg-level data that can be graded.');
    }

    final rawSuggestions = json['suggestions'];
    final suggestions = rawSuggestions is List
        ? rawSuggestions.whereType<Map>().map((raw) {
            final suggestion = raw.map((key, value) => MapEntry('$key', value));
            return LegSuggestion.fromJson(suggestion);
          }).toList()
        : const <LegSuggestion>[];

    return SlipAnalysis(
      bookmaker: bookmaker,
      code: '${json['code'] ?? requestedCode}'.trim().toUpperCase(),
      legs: legs,
      suggestions: suggestions,
      flags: flags,
      overallProbability: overall,
      averageLeg: average,
      grade: grade,
      sample: false,
    );
  }

  final Bookmaker bookmaker;
  final String code;
  final List<SlipLeg> legs;
  final List<LegSuggestion> suggestions;
  final List<String> flags;
  final double overallProbability;
  final double averageLeg;
  final SlipGrade grade;
  final bool sample;

  int get belowEvenCount => legs.where((leg) => leg.probability < 50).length;

  SlipLeg? get weakestLeg => legs.isEmpty
      ? null
      : legs.reduce((a, b) => a.probability <= b.probability ? a : b);
}

@immutable
@immutable
class CheckoutSession {
  const CheckoutSession({
    required this.reference,
    required this.authorizationUrl,
    required this.successUrl,
    required this.cancelUrl,
    required this.amount,
    required this.currency,
    required this.planName,
  });

  final String reference;
  final String authorizationUrl;
  final String successUrl;
  final String cancelUrl;
  final double amount;
  final String currency;
  final String planName;

  factory CheckoutSession.fromJson(Map<String, dynamic> json) {
    final plan = _jsonMap(json['plan']);
    return CheckoutSession(
      reference: _text(json['reference']),
      authorizationUrl: _text(json['authorization_url']),
      successUrl: _text(json['success_url']),
      cancelUrl: _text(json['cancel_url']),
      amount: _number(json['amount']),
      currency: _text(json['currency'], fallback: 'NGN'),
      planName: _text(plan['name']),
    );
  }
}

@immutable
class CheckoutResult {
  const CheckoutResult({
    required this.successful,
    required this.pending,
    required this.status,
    required this.message,
    this.user,
  });

  final bool successful;
  final bool pending;
  final String status;
  final String message;
  final AppUser? user;

  factory CheckoutResult.fromJson(Map<String, dynamic> json) {
    final rawUser = json['user'];
    return CheckoutResult(
      successful: _boolean(json['successful']),
      pending: _boolean(json['pending']),
      status: _text(json['status']),
      message: _text(json['message'], fallback: 'Payment status unknown.'),
      user: rawUser is Map ? AppUser.fromJson(_jsonMap(rawUser)) : null,
    );
  }
}

@immutable
class PaymentTransaction {
  const PaymentTransaction({
    required this.id,
    required this.reference,
    required this.plan,
    required this.amount,
    required this.currency,
    required this.gateway,
    required this.status,
    required this.createdAt,
    required this.completedAt,
  });

  final int id;
  final String reference;
  final String plan;
  final double amount;
  final String currency;
  final String gateway;
  final String status;
  final DateTime? createdAt;
  final DateTime? completedAt;

  bool get isPaid => status == 'completed';

  String get statusLabel => switch (status) {
    'completed' => 'Paid',
    'pending' => 'Pending',
    'failed' => 'Failed',
    'cancelled' => 'Cancelled',
    'refunded' => 'Refunded',
    _ => status,
  };

  String get amountLabel {
    final parts = amount.toStringAsFixed(2).split('.');
    final whole = parts.first;
    final buffer = StringBuffer();
    for (var index = 0; index < whole.length; index++) {
      if (index > 0 && (whole.length - index) % 3 == 0) {
        buffer.write(',');
      }
      buffer.write(whole[index]);
    }
    return '$currency $buffer.${parts.last}';
  }

  factory PaymentTransaction.fromJson(Map<String, dynamic> json) {
    return PaymentTransaction(
      id: _integer(json['id']) ?? 0,
      reference: _text(json['reference']),
      plan: _text(json['plan'], fallback: 'Pro'),
      amount: _number(json['amount']),
      currency: _text(json['currency'], fallback: 'NGN'),
      gateway: _text(json['gateway']),
      status: _text(json['status'], fallback: 'pending'),
      createdAt: _date(json['created_at']),
      completedAt: _date(json['completed_at']),
    );
  }
}

class Plan {
  const Plan({
    required this.name,
    required this.slug,
    required this.description,
    required this.price,
    required this.currency,
    required this.period,
    required this.features,
    required this.maxSelections,
    required this.isDefault,
  });

  final String name;
  final String slug;
  final String description;
  final double price;
  final String currency;
  final String period;
  final Map<String, dynamic> features;
  final int maxSelections;
  final bool isDefault;

  factory Plan.fromJson(Map<String, dynamic> json) {
    return Plan(
      name: _text(json['name'], fallback: 'Plan'),
      slug: _text(json['slug']),
      description: _text(json['description']),
      price: _number(json['price']),
      currency: _text(json['currency'], fallback: 'NGN'),
      period: _text(json['period'], fallback: 'forever'),
      features: _jsonMap(json['features']),
      maxSelections: _integer(json['max_selections']) ?? 3,
      isDefault: _boolean(json['is_default']),
    );
  }

  bool get isFree => price <= 0;

  String get priceLabel =>
      isFree ? 'Free' : '$currency ${_numberFormat(price)} / $period';

  static String _numberFormat(double value) {
    final rounded = value.round().toString();
    final buffer = StringBuffer();
    for (var index = 0; index < rounded.length; index++) {
      if (index > 0 && (rounded.length - index) % 3 == 0) {
        buffer.write(',');
      }
      buffer.write(rounded[index]);
    }
    return buffer.toString();
  }
}

@immutable
class RemoteSlipSelection {
  const RemoteSlipSelection({
    required this.fixture,
    required this.league,
    required this.market,
    required this.outcome,
    required this.probability,
    required this.kickoffAt,
    this.result,
    this.resultLabel,
    this.homeScore,
    this.awayScore,
    this.fixtureStatusLabel,
    this.odds,
  });

  final String fixture;
  final String league;
  final String market;
  final String outcome;
  final double probability;
  final DateTime? kickoffAt;
  final String? result;
  final String? resultLabel;
  final int? homeScore;
  final int? awayScore;
  final String? fixtureStatusLabel;
  final double? odds;

  factory RemoteSlipSelection.fromJson(Map<String, dynamic> json) {
    final result = _text(json['result']);
    final resultLabel = _text(json['result_label']);
    final fixtureStatusLabel = _text(json['fixture_status_label']);
    return RemoteSlipSelection(
      fixture: _text(json['fixture'], fallback: 'Fixture'),
      league: _text(json['league']),
      market: _text(json['market']),
      outcome: _text(json['outcome']),
      probability: _number(json['probability']),
      kickoffAt: _date(json['kickoff_at']),
      result: result.isEmpty ? null : result,
      resultLabel: resultLabel.isEmpty ? null : resultLabel,
      homeScore: _integer(json['home_score']),
      awayScore: _integer(json['away_score']),
      fixtureStatusLabel: fixtureStatusLabel.isEmpty
          ? null
          : fixtureStatusLabel,
      odds: json['odds'] == null ? null : _number(json['odds']),
    );
  }

  bool get hasScore => homeScore != null && awayScore != null;
}

@immutable
class RemoteSlip {
  const RemoteSlip({
    required this.id,
    required this.shareToken,
    required this.shareUrl,
    required this.bookmaker,
    required this.stake,
    required this.selectionsCount,
    required this.combinedProbability,
    required this.fairOdds,
    required this.potentialReturn,
    this.totalOdds,
    required this.code,
    required this.codeStatus,
    required this.codeLabel,
    required this.codeMessage,
    required this.manualInstructions,
    required this.createdAt,
    required this.selections,
    this.status = 'draft',
    this.statusLabel = 'Draft',
    this.settledAt,
    this.kept = false,
    this.needsCelebration = false,
    this.isWon = false,
  });

  final int id;
  final String shareToken;
  final String shareUrl;
  final String bookmaker;
  final double stake;
  final int selectionsCount;
  final double combinedProbability;
  final double? fairOdds;
  final double? potentialReturn;
  final double? totalOdds;
  final String? code;
  final String codeStatus;
  final String codeLabel;
  final String? codeMessage;
  final String? manualInstructions;
  final DateTime? createdAt;
  final List<RemoteSlipSelection> selections;
  final String status;
  final String statusLabel;
  final DateTime? settledAt;
  final bool kept;
  final bool needsCelebration;
  final bool isWon;

  factory RemoteSlip.fromJson(Map<String, dynamic> json) {
    final bookmaker = _jsonMap(json['bookmaker']);
    final code = _text(json['code']);
    final codeMessage = _text(json['code_message']);
    final manualInstructions = _text(json['manual_instructions']);
    final status = _text(json['status'], fallback: 'draft');

    return RemoteSlip(
      id: _integer(json['id']) ?? 0,
      shareToken: _text(json['share_token']),
      shareUrl: _text(json['share_url']),
      bookmaker: _text(bookmaker['name'], fallback: 'Bookmaker'),
      stake: _number(json['stake']),
      selectionsCount: _integer(json['selections_count']) ?? 0,
      combinedProbability: _number(json['combined_probability']),
      fairOdds: json['fair_odds'] == null ? null : _number(json['fair_odds']),
      potentialReturn: json['potential_return'] == null
          ? null
          : _number(json['potential_return']),
      totalOdds: json['total_odds'] == null ? null : _number(json['total_odds']),
      code: code.isEmpty ? null : code,
      codeStatus: _text(json['code_status'], fallback: 'unavailable'),
      codeLabel: _text(json['code_label'], fallback: 'Not available'),
      codeMessage: codeMessage.isEmpty ? null : codeMessage,
      manualInstructions: manualInstructions.isEmpty
          ? null
          : manualInstructions,
      createdAt: _date(json['created_at']),
      selections: _listOf(json['selections'])
          .map(RemoteSlipSelection.fromJson)
          .toList(),
      status: status,
      statusLabel: _text(json['status_label'], fallback: 'Draft'),
      settledAt: _date(json['settled_at']),
      kept: _boolean(json['kept']),
      needsCelebration: _boolean(json['needs_celebration']),
      isWon: _boolean(json['is_won']) || status == 'won',
    );
  }

  RemoteSlip copyWith({
    bool? kept,
    bool? needsCelebration,
  }) {
    return RemoteSlip(
      id: id,
      shareToken: shareToken,
      shareUrl: shareUrl,
      bookmaker: bookmaker,
      stake: stake,
      selectionsCount: selectionsCount,
      combinedProbability: combinedProbability,
      fairOdds: fairOdds,
      potentialReturn: potentialReturn,
      totalOdds: totalOdds,
      code: code,
      codeStatus: codeStatus,
      codeLabel: codeLabel,
      codeMessage: codeMessage,
      manualInstructions: manualInstructions,
      createdAt: createdAt,
      selections: selections,
      status: status,
      statusLabel: statusLabel,
      settledAt: settledAt,
      kept: kept ?? this.kept,
      needsCelebration: needsCelebration ?? this.needsCelebration,
      isWon: isWon,
    );
  }

  bool get hasConfirmedCode =>
      codeStatus == 'confirmed' && (code ?? '').isNotEmpty;
}

/// One leg on the Keystone board: a goal market the model trusts most, after
/// the 0–0 risk screen. Locked legs carry no outcome or probability.
class KeystoneLeg {
  const KeystoneLeg({
    required this.predictionId,
    required this.fixtureId,
    required this.fixtureLabel,
    required this.leagueName,
    required this.marketName,
    required this.kickoff,
    this.outcomeLabel,
    this.probability,
    this.locked = false,
    this.canAdd = false,
    this.bookmakerListed = false,
    this.bookmakers = const <String>[],
    this.bookmakersChecked = 0,
    this.riskNotes = const <String>[],
  });

  /// Prediction behind the leg, used by the add-to-slip action.
  final String predictionId;
  final String fixtureId;
  final String fixtureLabel;
  final String leagueName;
  final String marketName;
  final DateTime kickoff;
  final String? outcomeLabel;

  /// 0–100, or null when the leg is locked.
  final double? probability;
  final bool locked;
  final bool canAdd;
  final bool bookmakerListed;

  /// Bookmakers that price this exact line, and how many were checked.
  final List<String> bookmakers;
  final int bookmakersChecked;
  final List<String> riskNotes;

  factory KeystoneLeg.fromJson(Map<String, dynamic> json) {
    return KeystoneLeg(
      predictionId: _text(json['prediction_id']),
      fixtureId: _text(json['fixture_id']),
      fixtureLabel: _text(json['fixture_label'], fallback: 'Fixture'),
      leagueName: _text(json['league_name']),
      marketName: _text(json['market_name'], fallback: 'Model pick'),
      kickoff: _date(json['kickoff_at']) ?? DateTime.now(),
      outcomeLabel: json['outcome_label'] == null
          ? null
          : _text(json['outcome_label']),
      probability: json['probability'] == null
          ? null
          : _number(json['probability']),
      locked: _boolean(json['locked']),
      canAdd: _boolean(json['can_add']),
      bookmakerListed: _boolean(json['bookmaker_listed']),
      bookmakers: _listOf(json['bookmakers'])
          .map((value) => _text(value))
          .where((slug) => slug.isNotEmpty)
          .toList(),
      bookmakersChecked: json['bookmakers_checked'] == null
          ? 0
          : _number(json['bookmakers_checked']).round(),
      riskNotes: _listOf(json['risk_notes'])
          .map((value) => _text(value))
          .where((note) => note.isNotEmpty)
          .toList(),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'prediction_id': predictionId,
    'fixture_id': fixtureId,
    'fixture_label': fixtureLabel,
    'league_name': leagueName,
    'market_name': marketName,
    'kickoff_at': kickoff.toIso8601String(),
    'outcome_label': outcomeLabel,
    'probability': probability,
    'locked': locked,
    'can_add': canAdd,
    'bookmaker_listed': bookmakerListed,
    'bookmakers': bookmakers,
    'bookmakers_checked': bookmakersChecked,
    'risk_notes': riskNotes,
  };
}

class KeystoneTicket {
  const KeystoneTicket({
    required this.key,
    required this.label,
    required this.size,
    required this.available,
    required this.locked,
    required this.legs,
    this.combinedProbability,
  });

  final String key;
  final String label;
  final int size;
  final bool available;
  final bool locked;
  final List<KeystoneLeg> legs;

  /// Combined chance of every leg winning. Honest multiplication, never a
  /// promise.
  final double? combinedProbability;

  factory KeystoneTicket.fromJson(Map<String, dynamic> json) {
    return KeystoneTicket(
      key: _text(json['key']),
      label: _text(json['label'], fallback: 'Keystone'),
      size: _number(json['size']).round(),
      available: _boolean(json['available']),
      locked: _boolean(json['locked']),
      combinedProbability: json['combined_probability'] == null
          ? null
          : _number(json['combined_probability']),
      legs: _listOf(json['legs']).map(KeystoneLeg.fromJson).toList(),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'key': key,
    'label': label,
    'size': size,
    'available': available,
    'locked': locked,
    'combined_probability': combinedProbability,
    'legs': legs.map((leg) => leg.toJson()).toList(),
  };
}

class KeystoneBoard {
  const KeystoneBoard({
    required this.tickets,
    this.hitRate,
    this.settled,
    this.wins,
    this.disclaimer = 'Probabilities, not guarantees.',
  });

  final List<KeystoneTicket> tickets;
  final double? hitRate;
  final int? settled;
  final int? wins;
  final String disclaimer;

  bool get isEmpty => tickets.every((ticket) => ticket.legs.isEmpty);
  bool get isLocked => tickets.any((ticket) => ticket.locked);

  factory KeystoneBoard.fromJson(Map<String, dynamic> json) {
    final record = _jsonMap(json['record']);
    return KeystoneBoard(
      tickets: _listOf(json['tickets']).map(KeystoneTicket.fromJson).toList(),
      hitRate: record['hit_rate'] == null ? null : _number(record['hit_rate']),
      settled: record['settled'] == null
          ? null
          : _number(record['settled']).round(),
      wins: record['wins'] == null ? null : _number(record['wins']).round(),
      disclaimer: _text(
        json['disclaimer'],
        fallback: 'Probabilities, not guarantees.',
      ),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'tickets': tickets.map((ticket) => ticket.toJson()).toList(),
    'record': <String, dynamic>{
      'hit_rate': hitRate,
      'settled': settled,
      'wins': wins,
    },
    'disclaimer': disclaimer,
  };
}

PreviousMatch? _previousMatch(Object? value, String side) {
  final map = _jsonMap(value);
  final entry = _jsonMap(map[side]);

  return entry.isEmpty ? null : PreviousMatch.fromJson(entry);
}
