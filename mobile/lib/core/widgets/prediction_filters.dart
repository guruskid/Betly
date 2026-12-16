import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';

/// How the prediction lists are ordered.
enum PredictionSort {
  kickoff('Kick-off'),
  probability('Probability');

  const PredictionSort(this.label);

  final String label;
}

/// Everything the prediction lists can be filtered by.
@immutable
class PredictionFilters {
  const PredictionFilters({
    this.league,
    this.marketCode,
    this.confidence,
    this.minProbability = 0,
    this.sort = PredictionSort.probability,
  });

  /// Stable league key, e.g. league id or "name|country".
  final String? league;
  final String? marketCode;
  final Confidence? confidence;

  /// 0, 75, 85 or 90 — the model floor a pick must clear.
  final int minProbability;
  final PredictionSort sort;

  bool get isActive =>
      league != null ||
      marketCode != null ||
      confidence != null ||
      minProbability > 0 ||
      sort != PredictionSort.probability;

  static const Object _keep = Object();

  PredictionFilters copyWith({
    Object? league = _keep,
    Object? marketCode = _keep,
    Object? confidence = _keep,
    int? minProbability,
    PredictionSort? sort,
  }) {
    return PredictionFilters(
      league: identical(league, _keep) ? this.league : league as String?,
      marketCode: identical(marketCode, _keep)
          ? this.marketCode
          : marketCode as String?,
      confidence: identical(confidence, _keep)
          ? this.confidence
          : confidence as Confidence?,
      minProbability: minProbability ?? this.minProbability,
      sort: sort ?? this.sort,
    );
  }

  /// The pick a fixture shows for these filters: the chosen market when one is
  /// set, otherwise the model's best call.
  Prediction? pickFor(FixtureView view) {
    final code = marketCode;
    if (code == null) {
      return view.topPick;
    }
    Prediction? best;
    for (final pick in view.predictions) {
      if (pick.marketCode != code) {
        continue;
      }
      if (best == null || pick.probability > best.probability) {
        best = pick;
      }
    }
    return best;
  }

  bool matches(FixtureView view) {
    if (!view.fixture.isOpenForPredictions) {
      return false;
    }

    if (league != null && view.fixture.league.key != league) {
      return false;
    }

    final pick = pickFor(view);

    if (marketCode != null && pick == null) {
      return false;
    }

    if (confidence != null && pick?.confidence != confidence) {
      return false;
    }

    if (minProbability > 0 &&
        (pick == null || pick.probability < minProbability)) {
      return false;
    }

    return true;
  }
}
