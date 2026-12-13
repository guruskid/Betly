import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';
import 'filter_chip.dart';

/// How the prediction lists are ordered.
enum PredictionSort {
  kickoff('Kick-off'),
  probability('Probability');

  const PredictionSort(this.label);

  final String label;
}

/// Everything the prediction lists can be filtered by. One object so the desk
/// and the predictions tab behave identically.
@immutable
class PredictionFilters {
  const PredictionFilters({
    this.league,
    this.marketCode,
    this.confidence,
    this.minProbability = 0,
    this.sort = PredictionSort.probability,
  });

  /// League short name, e.g. "EPL".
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
    for (final pick in view.predictions) {
      if (pick.marketCode == code) {
        return pick;
      }
    }
    return null;
  }

  bool matches(FixtureView view) {
    if (!view.fixture.isOpenForPredictions) {
      return false;
    }

    if (league != null && view.fixture.league.shortName != league) {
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

/// Bottom sheet used by the desk and the predictions tab.
///
/// The callers pass the leagues and markets present in the current feed, so the
/// sheet never offers a filter that would empty the list.
Future<PredictionFilters?> showPredictionFilterSheet(
  BuildContext context, {
  required PredictionFilters initial,
  required Map<String, String> leagues,
  required Map<String, String> markets,
  required int Function(PredictionFilters filters) countFor,
}) {
  return showModalBottomSheet<PredictionFilters>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (sheetContext) {
      var draft = initial;

      return StatefulBuilder(
        builder: (sheetContext, setSheetState) {
          final colors = sheetContext.colors;

          void apply(PredictionFilters next) =>
              setSheetState(() => draft = next);

          Widget section(String title, List<Widget> children) {
            return Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Padding(
                  padding: const EdgeInsets.only(bottom: 8, top: 16),
                  child: Text(
                    title,
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 9,
                      fontWeight: FontWeight.w700,
                      letterSpacing: 1.1,
                      color: colors.muted,
                    ),
                  ),
                ),
                ...children,
              ],
            );
          }

          return SafeArea(
            child: ConstrainedBox(
              constraints: BoxConstraints(
                maxHeight: MediaQuery.of(sheetContext).size.height * 0.85,
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 0, 12, 0),
                    child: Row(
                      children: <Widget>[
                        Expanded(
                          child: Text(
                            'Filters',
                            style: Theme.of(sheetContext)
                                .textTheme
                                .headlineSmall
                                ?.copyWith(fontSize: 19),
                          ),
                        ),
                        TextButton(
                          onPressed: () => apply(const PredictionFilters()),
                          child: const Text('Reset'),
                        ),
                        IconButton(
                          onPressed: () =>
                              Navigator.of(sheetContext).pop(draft),
                          icon: const Icon(Icons.close_rounded, size: 20),
                          tooltip: 'Done',
                        ),
                      ],
                    ),
                  ),
                  Flexible(
                    child: ListView(
                      padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
                      children: <Widget>[
                        section('Market', <Widget>[
                          _FilterRow(
                            label: 'All markets',
                            count: countFor(draft.copyWith(marketCode: null)),
                            selected: draft.marketCode == null,
                            onTap: () =>
                                apply(draft.copyWith(marketCode: null)),
                          ),
                          for (final entry in markets.entries)
                            _FilterRow(
                              label: entry.value,
                              count: countFor(
                                draft.copyWith(marketCode: entry.key),
                              ),
                              selected: draft.marketCode == entry.key,
                              onTap: () =>
                                  apply(draft.copyWith(marketCode: entry.key)),
                            ),
                        ]),
                        section('Minimum model probability', <Widget>[
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: <Widget>[
                              for (final floor in <int>[0, 75, 85, 90])
                                BetlyFilterChip(
                                  label: floor == 0 ? 'Any' : '$floor%+',
                                  selected: draft.minProbability == floor,
                                  onTap: () => apply(
                                    draft.copyWith(minProbability: floor),
                                  ),
                                ),
                            ],
                          ),
                        ]),
                        section('Confidence', <Widget>[
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: <Widget>[
                              for (final entry in <Confidence?>[
                                null,
                                Confidence.high,
                                Confidence.medium,
                                Confidence.low,
                              ])
                                BetlyFilterChip(
                                  label: switch (entry) {
                                    null => 'Any',
                                    Confidence.high => 'High',
                                    Confidence.medium => 'Medium',
                                    Confidence.low => 'Low',
                                  },
                                  selected: draft.confidence == entry,
                                  onTap: () =>
                                      apply(draft.copyWith(confidence: entry)),
                                ),
                            ],
                          ),
                        ]),
                        section('League', <Widget>[
                          _FilterRow(
                            label: 'All leagues',
                            count: countFor(draft.copyWith(league: null)),
                            selected: draft.league == null,
                            onTap: () => apply(draft.copyWith(league: null)),
                          ),
                          for (final entry in leagues.entries)
                            _FilterRow(
                              label: entry.value,
                              count: countFor(
                                draft.copyWith(league: entry.key),
                              ),
                              selected: draft.league == entry.key,
                              onTap: () =>
                                  apply(draft.copyWith(league: entry.key)),
                            ),
                        ]),
                        section('Sort by', <Widget>[
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: <Widget>[
                              for (final mode in PredictionSort.values)
                                BetlyFilterChip(
                                  label: mode.label,
                                  selected: draft.sort == mode,
                                  onTap: () =>
                                      apply(draft.copyWith(sort: mode)),
                                ),
                            ],
                          ),
                        ]),
                      ],
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 8, 20, 12),
                    child: SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                        onPressed: () => Navigator.of(sheetContext).pop(draft),
                        child: Text('Show ${countFor(draft)} fixtures'),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      );
    },
  );
}

/// A removable chip describing one active filter.
class ActiveFilterChip extends StatelessWidget {
  const ActiveFilterChip({
    super.key,
    required this.label,
    required this.onClear,
  });

  final String label;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: colors.brandSoft,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          Text(
            label,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 9.5,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.4,
              color: colors.brand,
            ),
          ),
          const SizedBox(width: 6),
          GestureDetector(
            onTap: onClear,
            child: Icon(Icons.close_rounded, size: 13, color: colors.brand),
          ),
        ],
      ),
    );
  }
}

class _FilterRow extends StatelessWidget {
  const _FilterRow({
    required this.label,
    required this.count,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final int count;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(10),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 9, horizontal: 4),
        child: Row(
          children: <Widget>[
            Expanded(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 13,
                  fontWeight: selected ? FontWeight.w600 : FontWeight.w500,
                  color: colors.ink,
                ),
              ),
            ),
            Text(
              '$count',
              style: TextStyle(
                fontFamily: AppTheme.monoFamily,
                fontSize: 10,
                color: colors.muted,
              ),
            ),
            const SizedBox(width: 10),
            Container(
              height: 18,
              width: 18,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: selected ? colors.brand : Colors.transparent,
                border: Border.all(
                  color: selected ? colors.brand : colors.lineStrong,
                ),
              ),
              child: selected
                  ? Icon(Icons.check_rounded, size: 11, color: colors.onBrand)
                  : null,
            ),
          ],
        ),
      ),
    );
  }
}
