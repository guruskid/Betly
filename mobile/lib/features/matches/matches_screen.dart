import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/data_status_banner.dart';
import '../../core/widgets/auth_prompt.dart';
import '../../core/widgets/filter_chip.dart';
import '../../core/widgets/fixture_tile.dart';
import '../../core/widgets/membership_banner.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import '../builder/builder_screen.dart';
import '../match/match_detail_screen.dart';

enum _DateFilter {
  all('All'),
  today('Today'),
  tomorrow('Tomorrow'),
  weekend('Weekend');

  const _DateFilter(this.label);

  final String label;
}

enum _SortMode {
  kickoff('Kick-off'),
  probability('Top probability');

  const _SortMode(this.label);

  final String label;
}

class MatchesScreen extends StatefulWidget {
  const MatchesScreen({super.key});

  @override
  State<MatchesScreen> createState() => _MatchesScreenState();
}

class _MatchesScreenState extends State<MatchesScreen> {
  final TextEditingController _search = TextEditingController();
  _DateFilter _dateFilter = _DateFilter.all;
  String? _leagueShortName;
  String? _marketCode;
  Confidence? _confidence;
  _SortMode _sort = _SortMode.kickoff;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  bool get _hasFilters =>
      _leagueShortName != null ||
      _marketCode != null ||
      _confidence != null ||
      _dateFilter != _DateFilter.all ||
      _search.text.trim().isNotEmpty;

  /// The pick shown for a fixture: the chosen market's prediction when a
  /// market filter is on, otherwise the model's overall best call.
  Prediction? _pickFor(FixtureView view) {
    final code = _marketCode;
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

  List<FixtureView> _filtered(List<FixtureView> source) {
    final query = _search.text.trim().toLowerCase();
    final filtered = source.where((view) {
      final fixture = view.fixture;

      // Started games live on the dedicated Live tab, never in the
      // prediction table.
      if (!fixture.isOpenForPredictions) {
        return false;
      }

      final matchesQuery =
          query.isEmpty ||
          fixture.homeTeam.name.toLowerCase().contains(query) ||
          fixture.awayTeam.name.toLowerCase().contains(query) ||
          fixture.league.name.toLowerCase().contains(query) ||
          fixture.league.shortName.toLowerCase().contains(query);

      final matchesLeague =
          _leagueShortName == null ||
          fixture.league.shortName == _leagueShortName;

      final matchesDate = switch (_dateFilter) {
        _DateFilter.all => true,
        _DateFilter.today => fixture.isToday,
        _DateFilter.tomorrow => fixture.isTomorrow,
        _DateFilter.weekend => fixture.isWeekend,
      };

      final pick = _pickFor(view);

      if (_marketCode != null && pick == null) {
        return false;
      }

      final matchesConfidence =
          _confidence == null || pick?.confidence == _confidence;

      return matchesQuery && matchesLeague && matchesDate && matchesConfidence;
    }).toList();

    return switch (_sort) {
      _SortMode.kickoff =>
        filtered
          ..sort((a, b) => a.fixture.kickoff.compareTo(b.fixture.kickoff)),
      _SortMode.probability =>
        filtered..sort((a, b) {
          final left = _pickFor(a)?.probability ?? 0;
          final right = _pickFor(b)?.probability ?? 0;
          final byProbability = right.compareTo(left);
          return byProbability != 0
              ? byProbability
              : a.fixture.kickoff.compareTo(b.fixture.kickoff);
        }),
    };
  }

  /// Markets present in the current feed, with how many fixtures carry a
  /// model call for each. Built from the loaded data so the list never
  /// advertises a market the feed cannot show.
  Map<String, String> _availableMarkets(List<FixtureView> source) {
    final markets = <String, String>{};
    for (final view in source) {
      if (!view.fixture.isOpenForPredictions) {
        continue;
      }
      for (final pick in view.predictions) {
        markets.putIfAbsent(pick.marketCode, () => pick.marketName);
      }
    }
    return markets;
  }

  /// Resets every filter. Callers wrap this in `setState` so the sheet and
  /// the list refresh together.
  void _clearFilterValues() {
    _leagueShortName = null;
    _marketCode = null;
    _confidence = null;
    _sort = _SortMode.kickoff;
    _dateFilter = _DateFilter.all;
    _search.clear();
  }

  int get _matchCount => _filtered(AppScope.read(context).fixtures).length;

  String? _marketCodeName(List<FixtureView> source) {
    final code = _marketCode;
    if (code == null) {
      return null;
    }
    for (final view in source) {
      for (final pick in view.predictions) {
        if (pick.marketCode == code) {
          return pick.marketName;
        }
      }
    }
    return null;
  }

  void _addToSlip(FixtureView view, Prediction pick) {
    final state = AppScope.read(context);
    if (!state.isFixtureInSlip(view.fixture.id) &&
        state.selections.length >= state.maxSelections) {
      showPlanPrompt(
        context,
        message:
            'The ${state.isPro ? 'current' : 'free'} plan allows '
            '${state.maxSelections} slip selections. Upgrade to add more.',
      );
      return;
    }
    final alreadyInSlip = state.isFixtureInSlip(view.fixture.id);
    final changed = alreadyInSlip
        ? state.selectMarket(view.fixture, pick)
        : state.addSelection(view.fixture, pick);

    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            alreadyInSlip
                ? 'Swapped to ${pick.outcomeLabel} · ${state.selections.length} in slip'
                : changed
                ? '${pick.outcomeLabel} added · ${state.selections.length} in slip'
                : 'One market per fixture — open the analysis to change the pick.',
          ),
          action: SnackBarAction(
            label: 'View slip',
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (routeContext) => BuilderScreen(
                  onClose: () => Navigator.of(routeContext).pop(),
                  onBrowse: () => Navigator.of(routeContext).pop(),
                ),
              ),
            ),
          ),
          duration: const Duration(milliseconds: 2600),
        ),
      );
  }

  void _openFixture(FixtureView view) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => MatchDetailScreen(view: view)),
    );
  }

  Future<void> _openFilters(List<FixtureView> all) async {
    final leagues = <String, String>{
      for (final view in all)
        if (view.fixture.isOpenForPredictions)
          view.fixture.league.shortName: view.fixture.league.name,
    };
    final markets = _availableMarkets(all);

    int countForLeague(String? shortName) => all
        .where(
          (view) =>
              view.fixture.isOpenForPredictions &&
              (shortName == null || view.fixture.league.shortName == shortName),
        )
        .length;

    int countForMarket(String? code) => all
        .where(
          (view) =>
              view.fixture.isOpenForPredictions &&
              (code == null ||
                  view.predictions.any((pick) => pick.marketCode == code)),
        )
        .length;

    if (!mounted) {
      return;
    }

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) {
        return StatefulBuilder(
          builder: (sheetContext, setSheetState) {
            final colors = sheetContext.colors;
            void apply(VoidCallback change) {
              setSheetState(change);
              setState(change);
            }

            Widget section(String title, List<Widget> children) {
              return Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Padding(
                    padding: const EdgeInsets.only(bottom: 6, top: 14),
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
                  maxHeight: MediaQuery.of(sheetContext).size.height * 0.82,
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
                            onPressed: () => apply(_clearFilterValues),
                            child: const Text('Reset'),
                          ),
                          IconButton(
                            onPressed: () => Navigator.of(sheetContext).pop(),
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
                            _FilterOption(
                              label: 'All markets',
                              count: countForMarket(null),
                              selected: _marketCode == null,
                              onTap: () => apply(() => _marketCode = null),
                            ),
                            for (final entry in markets.entries)
                              _FilterOption(
                                label: entry.value,
                                count: countForMarket(entry.key),
                                selected: _marketCode == entry.key,
                                onTap: () =>
                                    apply(() => _marketCode = entry.key),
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
                                    selected: _confidence == entry,
                                    onTap: () =>
                                        apply(() => _confidence = entry),
                                  ),
                              ],
                            ),
                          ]),
                          section('League', <Widget>[
                            _FilterOption(
                              label: 'All leagues',
                              count: countForLeague(null),
                              selected: _leagueShortName == null,
                              onTap: () => apply(() => _leagueShortName = null),
                            ),
                            for (final entry in leagues.entries)
                              _FilterOption(
                                label: entry.value,
                                count: countForLeague(entry.key),
                                selected: _leagueShortName == entry.key,
                                onTap: () =>
                                    apply(() => _leagueShortName = entry.key),
                              ),
                          ]),
                          section('Sort by', <Widget>[
                            Wrap(
                              spacing: 8,
                              runSpacing: 8,
                              children: <Widget>[
                                for (final mode in _SortMode.values)
                                  BetlyFilterChip(
                                    label: mode.label,
                                    selected: _sort == mode,
                                    onTap: () => apply(() => _sort = mode),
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
                          onPressed: () => Navigator.of(sheetContext).pop(),
                          child: Text('Show $_matchCount fixtures'),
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

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final filtered = _filtered(state.fixtures);

    return RefreshIndicator(
      onRefresh: state.refresh,
      child: CustomScrollView(
        slivers: <Widget>[
          const SliverToBoxAdapter(child: DataStatusBanner(compact: true)),
          const SliverToBoxAdapter(child: MembershipBanner()),
          SliverToBoxAdapter(
            child: ScreenHeader(
              eyebrow: 'All upcoming fixtures',
              title: 'Predictions',
              subtitle:
                  '${filtered.length} of ${state.fixtures.length} fixtures · '
                  '${state.dataMode == 'live'
                      ? 'live data'
                      : state.dataMode == 'cached'
                      ? 'saved data'
                      : 'demo data'}',
              trailing: HeaderIconButton(
                icon: Icons.tune_rounded,
                showDot: _hasFilters,
                tooltip: 'Filter fixtures',
                onTap: () => _openFilters(state.fixtures),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
              child: TextField(
                controller: _search,
                onChanged: (_) => setState(() {}),
                textInputAction: TextInputAction.search,
                style: Theme.of(context).textTheme.bodyMedium
                    ?.copyWith(color: colors.ink, fontWeight: FontWeight.w500),
                decoration: InputDecoration(
                  hintText: 'Search team or league',
                  prefixIcon: const Icon(Icons.search_rounded, size: 19),
                  suffixIcon: _search.text.isEmpty
                      ? null
                      : IconButton(
                          icon: const Icon(Icons.close_rounded, size: 17),
                          onPressed: () {
                            _search.clear();
                            setState(() {});
                          },
                        ),
                ),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: SizedBox(
              height: 52,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                itemCount: _DateFilter.values.length,
                separatorBuilder: (_, _) => const SizedBox(width: 8),
                itemBuilder: (context, index) {
                  final filter = _DateFilter.values[index];
                  return BetlyFilterChip(
                    label: filter.label,
                    selected: _dateFilter == filter,
                    onTap: () => setState(() => _dateFilter = filter),
                  );
                },
              ),
            ),
          ),
          if (_leagueShortName != null ||
              _marketCode != null ||
              _confidence != null ||
              _sort != _SortMode.kickoff)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                child: Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: <Widget>[
                    if (_marketCode != null)
                      _ActiveFilterChip(
                        label: _marketCodeName(state.fixtures) ?? _marketCode!,
                        onClear: () => setState(() => _marketCode = null),
                      ),
                    if (_leagueShortName != null)
                      _ActiveFilterChip(
                        label: _leagueShortName!,
                        onClear: () => setState(() => _leagueShortName = null),
                      ),
                    if (_confidence != null)
                      _ActiveFilterChip(
                        label: switch (_confidence!) {
                          Confidence.high => 'High confidence',
                          Confidence.medium => 'Medium confidence',
                          Confidence.low => 'Low confidence',
                        },
                        onClear: () => setState(() => _confidence = null),
                      ),
                    if (_sort != _SortMode.kickoff)
                      _ActiveFilterChip(
                        label: _sort.label,
                        onClear: () =>
                            setState(() => _sort = _SortMode.kickoff),
                      ),
                    Text(
                      _sort == _SortMode.probability
                          ? 'Sorted by probability'
                          : 'Sorted by kick-off',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8.5,
                        color: colors.faint,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          if (filtered.isEmpty)
            const SliverFillRemaining(
              hasScrollBody: false,
              child: EmptyState(
                icon: Icons.search_off_rounded,
                title: 'No fixtures found',
                message:
                    'Try a different team, league or date window. The card updates '
                    'as soon as predictions settle.',
              ),
            )
          else
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 104),
              sliver: SliverList.separated(
                itemCount: filtered.length,
                separatorBuilder: (_, _) => const SizedBox(height: 10),
                itemBuilder: (context, index) {
                  final view = filtered[index];
                  final previous = index == 0 ? null : filtered[index - 1];
                  final showDayLabel =
                      previous == null ||
                      !_sameDay(previous.fixture.kickoff, view.fixture.kickoff);
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      if (showDayLabel) ...<Widget>[
                        Padding(
                          padding: EdgeInsets.only(
                            top: index == 0 ? 0 : 10,
                            bottom: 9,
                          ),
                          child: Row(
                            children: <Widget>[
                              Text(
                                _dayLabel(view.fixture.kickoff),
                                style: TextStyle(
                                  fontFamily: AppTheme.monoFamily,
                                  fontSize: 9,
                                  fontWeight: FontWeight.w600,
                                  letterSpacing: 1,
                                  color: colors.muted,
                                ),
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Container(height: 1, color: colors.line),
                              ),
                            ],
                          ),
                        ),
                      ] else
                        const SizedBox(height: 0),
                      Builder(
                        builder: (context) {
                          final pick = _pickFor(view);
                          return FixtureTile(
                            view: view,
                            pick: pick,
                            showDay: false,
                            inSlip: state.isFixtureInSlip(view.fixture.id),
                            onAdd: pick == null
                                ? null
                                : () => _addToSlip(view, pick),
                            onTap: () => _openFixture(view),
                          );
                        },
                      ),
                    ],
                  );
                },
              ),
            ),
        ],
      ),
    );
  }

  bool _sameDay(DateTime a, DateTime b) =>
      a.year == b.year && a.month == b.month && a.day == b.day;

  String _dayLabel(DateTime date) {
    final fixtureView = DateTime.now();
    if (_sameDay(date, fixtureView)) {
      return 'TODAY · ${Fmt.shortDate(date).toUpperCase()}';
    }
    final tomorrow = fixtureView.add(const Duration(days: 1));
    if (_sameDay(date, tomorrow)) {
      return 'TOMORROW · ${Fmt.shortDate(date).toUpperCase()}';
    }
    return Fmt.shortDate(date).toUpperCase();
  }
}

class _FilterOption extends StatelessWidget {
  const _FilterOption({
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
        padding: const EdgeInsets.symmetric(vertical: 11, horizontal: 4),
        child: Row(
          children: <Widget>[
            Expanded(
              child: Text(
                label,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 14,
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

class _ActiveFilterChip extends StatelessWidget {
  const _ActiveFilterChip({required this.label, required this.onClear});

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
