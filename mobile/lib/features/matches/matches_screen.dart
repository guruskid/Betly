import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/data_status_banner.dart';
import '../../core/widgets/auth_prompt.dart';
import '../../core/widgets/filter_chip.dart';
import '../../core/widgets/prediction_filters.dart';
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

class MatchesScreen extends StatefulWidget {
  const MatchesScreen({super.key});

  @override
  State<MatchesScreen> createState() => _MatchesScreenState();
}

class _MatchesScreenState extends State<MatchesScreen> {
  final TextEditingController _search = TextEditingController();
  _DateFilter _dateFilter = _DateFilter.all;
  PredictionFilters _filters = const PredictionFilters(
    sort: PredictionSort.kickoff,
  );

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  bool get _hasFilters =>
      _filters.isActive ||
      _dateFilter != _DateFilter.all ||
      _search.text.trim().isNotEmpty;

  /// The pick shown for a fixture: the chosen market's prediction when a
  /// market filter is on, otherwise the model's overall best call.
  Prediction? _pickFor(FixtureView view) => _filters.pickFor(view);

  List<FixtureView> _filtered(List<FixtureView> source) {
    final query = _search.text.trim().toLowerCase();

    final filtered = source.where((view) {
      final fixture = view.fixture;

      // Matches without reliable model data are not published on the board.
      if (view.topPick == null) {
        return false;
      }

      if (!_filters.matches(view)) {
        return false;
      }

      final matchesQuery =
          query.isEmpty ||
          fixture.homeTeam.name.toLowerCase().contains(query) ||
          fixture.awayTeam.name.toLowerCase().contains(query) ||
          fixture.league.name.toLowerCase().contains(query) ||
          fixture.league.shortName.toLowerCase().contains(query);

      if (!matchesQuery) {
        return false;
      }

      return switch (_dateFilter) {
        _DateFilter.all => true,
        _DateFilter.today => fixture.isToday,
        _DateFilter.tomorrow => fixture.isTomorrow,
        _DateFilter.weekend => fixture.isWeekend,
      };
    }).toList();

    return filtered..sort((a, b) {
      if (_filters.sort == PredictionSort.probability) {
        final byProbability = (_filters.pickFor(b)?.probability ?? 0).compareTo(
          _filters.pickFor(a)?.probability ?? 0,
        );

        if (byProbability != 0) {
          return byProbability;
        }
      }

      return a.fixture.kickoff.compareTo(b.fixture.kickoff);
    });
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

  String? _marketName(String? code) {
    if (code == null) {
      return null;
    }
    for (final entry in _availableMarkets(
      AppScope.read(context).fixtures,
    ).entries) {
      if (entry.key == code) {
        return entry.value;
      }
    }
    return code;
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

    final result = await showPredictionFilterSheet(
      context,
      initial: _filters,
      leagues: leagues,
      markets: markets,
      countFor: (filters) => all.where(filters.matches).length,
    );

    if (result == null || !mounted) {
      return;
    }

    setState(() => _filters = result);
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
          if (_filters.isActive)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                child: Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: <Widget>[
                    if (_filters.marketCode != null)
                      ActiveFilterChip(
                        label:
                            _marketName(_filters.marketCode) ??
                            _filters.marketCode!,
                        onClear: () => setState(
                          () => _filters = _filters.copyWith(marketCode: null),
                        ),
                      ),
                    if (_filters.league != null)
                      ActiveFilterChip(
                        label: _filters.league!,
                        onClear: () => setState(
                          () => _filters = _filters.copyWith(league: null),
                        ),
                      ),
                    if (_filters.confidence != null)
                      ActiveFilterChip(
                        label: switch (_filters.confidence!) {
                          Confidence.high => 'High confidence',
                          Confidence.medium => 'Medium confidence',
                          Confidence.low => 'Low confidence',
                        },
                        onClear: () => setState(
                          () => _filters = _filters.copyWith(confidence: null),
                        ),
                      ),
                    if (_filters.minProbability > 0)
                      ActiveFilterChip(
                        label: '${_filters.minProbability}%+ model',
                        onClear: () => setState(
                          () => _filters = _filters.copyWith(minProbability: 0),
                        ),
                      ),
                    if (_filters.sort == PredictionSort.kickoff)
                      ActiveFilterChip(
                        label: 'Kick-off order',
                        onClear: () => setState(
                          () => _filters = _filters.copyWith(
                            sort: PredictionSort.probability,
                          ),
                        ),
                      ),
                    Text(
                      _filters.sort == PredictionSort.probability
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
