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
import '../../core/widgets/sport_tabs.dart';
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
  String _sport = 'football';
  PredictionFilters _filters = const PredictionFilters(
    sort: PredictionSort.kickoff,
  );

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  /// The pick shown for a fixture: the chosen market's prediction when a
  /// market filter is on, otherwise the model's overall best call.
  Prediction? _pickFor(FixtureView view) => _filters.pickFor(view);

  List<FixtureView> _filtered(List<FixtureView> source) {
    final query = _search.text.trim().toLowerCase();

    final filtered = source.where((view) {
      final fixture = view.fixture;

      if (fixture.sport != _sport) {
        return false;
      }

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

  String _leagueLabel(League league) => league.country.isEmpty
      ? league.name
      : '${league.name} (${league.country})';

  Map<String, String> _availableLeagues(List<FixtureView> source) {
    final leagues = <String, String>{};
    for (final league in AppScope.read(context).leagues) {
      if (league.sport == _sport) {
        leagues[league.key] = _leagueLabel(league);
      }
    }
    for (final view in source) {
      if (view.fixture.sport != _sport || !view.fixture.isOpenForPredictions) {
        continue;
      }
      final league = view.fixture.league;
      leagues.putIfAbsent(league.key, () => _leagueLabel(league));
    }
    return leagues;
  }

  /// The full active market catalogue from the server, topped up with any
  /// market code found in the loaded feed.
  Map<String, String> _availableMarkets(List<FixtureView> source) {
    final catalog = AppScope.read(context).markets;
    final markets = <String, String>{
      for (final market
          in (catalog.isEmpty ? defaultPredictionMarkets : catalog))
        market.code: market.name,
    };
    for (final view in source) {
      if (view.fixture.sport != _sport || !view.fixture.isOpenForPredictions) {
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
    if (state.connectionLost) {
      return;
    }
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

  Future<void> _pickLeague(List<FixtureView> all) async {
    final scoped = all.where((view) => view.fixture.sport == _sport).toList();
    final leagues = _availableLeagues(scoped);
    final entries = <_OptionEntry>[
      _OptionEntry(
        value: '',
        label: 'All leagues',
        count: scoped.where(_filters.copyWith(league: null).matches).length,
      ),
      for (final entry in leagues.entries)
        _OptionEntry(
          value: entry.key,
          label: entry.value,
          count: scoped
              .where(_filters.copyWith(league: entry.key).matches)
              .length,
        ),
    ];

    final result = await _showOptionPicker(
      title: 'League',
      options: entries,
      selected: _filters.league ?? '',
    );

    if (result == null || !mounted) {
      return;
    }

    setState(() {
      _filters = _filters.copyWith(league: result.isEmpty ? null : result);
    });
  }

  Future<void> _pickMarket(List<FixtureView> all) async {
    final scoped = all.where((view) => view.fixture.sport == _sport).toList();
    final markets = _availableMarkets(scoped);
    final entries = <_OptionEntry>[
      _OptionEntry(
        value: '',
        label: 'All markets',
        count: scoped.where(_filters.copyWith(marketCode: null).matches).length,
      ),
      for (final entry in markets.entries)
        _OptionEntry(
          value: entry.key,
          label: entry.value,
          count: scoped
              .where(_filters.copyWith(marketCode: entry.key).matches)
              .length,
        ),
    ];

    final result = await _showOptionPicker(
      title: 'Market',
      options: entries,
      selected: _filters.marketCode ?? '',
    );

    if (result == null || !mounted) {
      return;
    }

    setState(() {
      _filters = _filters.copyWith(marketCode: result.isEmpty ? null : result);
    });
  }

  Future<void> _pickConfidence(List<FixtureView> all) async {
    final scoped = all.where((view) => view.fixture.sport == _sport).toList();
    final entries = <_OptionEntry>[
      _OptionEntry(
        value: '',
        label: 'Any confidence',
        count: scoped.where(_filters.copyWith(confidence: null).matches).length,
      ),
      for (final confidence in Confidence.values)
        _OptionEntry(
          value: confidence.name,
          label: switch (confidence) {
            Confidence.high => 'High confidence',
            Confidence.medium => 'Medium confidence',
            Confidence.low => 'Low confidence',
          },
          count: scoped
              .where(_filters.copyWith(confidence: confidence).matches)
              .length,
        ),
    ];

    final result = await _showOptionPicker(
      title: 'Confidence',
      options: entries,
      selected: _filters.confidence?.name ?? '',
    );

    if (result == null || !mounted) {
      return;
    }

    setState(() {
      _filters = _filters.copyWith(
        confidence: result.isEmpty
            ? null
            : Confidence.values.firstWhere((item) => item.name == result),
      );
    });
  }

  Future<void> _pickMinProbability(List<FixtureView> all) async {
    final scoped = all.where((view) => view.fixture.sport == _sport).toList();
    const floors = <int>[0, 75, 85, 90];
    final entries = <_OptionEntry>[
      for (final floor in floors)
        _OptionEntry(
          value: '$floor',
          label: floor == 0 ? 'Any probability' : '$floor%+',
          count: scoped
              .where(_filters.copyWith(minProbability: floor).matches)
              .length,
        ),
    ];

    final result = await _showOptionPicker(
      title: 'Minimum model probability',
      options: entries,
      selected: '${_filters.minProbability}',
    );

    if (result == null || !mounted) {
      return;
    }

    setState(() {
      _filters = _filters.copyWith(minProbability: int.parse(result));
    });
  }

  Future<String?> _showOptionPicker({
    required String title,
    required List<_OptionEntry> options,
    required String selected,
  }) {
    return showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) {
        final colors = sheetContext.colors;

        return SafeArea(
          child: ConstrainedBox(
            constraints: BoxConstraints(
              maxHeight: MediaQuery.of(sheetContext).size.height * 0.65,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Padding(
                  padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
                  child: Text(
                    title,
                    style: Theme.of(sheetContext).textTheme.headlineSmall
                        ?.copyWith(fontSize: 18),
                  ),
                ),
                Flexible(
                  child: ListView.separated(
                    padding: const EdgeInsets.fromLTRB(20, 0, 20, 12),
                    itemCount: options.length,
                    separatorBuilder: (_, _) =>
                        Container(height: 1, color: colors.line),
                    itemBuilder: (context, index) {
                      final option = options[index];
                      final isSelected = option.value == selected;
                      return InkWell(
                        onTap: () =>
                            Navigator.of(sheetContext).pop(option.value),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(
                            vertical: 12,
                            horizontal: 2,
                          ),
                          child: Row(
                            children: <Widget>[
                              Expanded(
                                child: Text(
                                  option.label,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontFamily: AppTheme.bodyFamily,
                                    fontSize: 13,
                                    fontWeight: isSelected
                                        ? FontWeight.w600
                                        : FontWeight.w500,
                                    color: colors.ink,
                                  ),
                                ),
                              ),
                              Text(
                                '${option.count}',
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
                                  color: isSelected
                                      ? colors.brand
                                      : Colors.transparent,
                                  border: Border.all(
                                    color: isSelected
                                        ? colors.brand
                                        : colors.lineStrong,
                                  ),
                                ),
                                child: isSelected
                                    ? Icon(
                                        Icons.check_rounded,
                                        size: 11,
                                        color: colors.onBrand,
                                      )
                                    : null,
                              ),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    if (state.sports.isNotEmpty &&
        !state.sports.any((sport) => sport.key == _sport)) {
      _sport = state.sports.first.key;
    }
    final filtered = _filtered(state.fixtures);
    final leagueLabel = _filters.league == null
        ? 'All leagues'
        : (_availableLeagues(state.fixtures)[_filters.league] ??
              _filters.league!);
    final marketLabel = _marketName(_filters.marketCode) ?? 'All markets';
    final confidenceLabel = switch (_filters.confidence) {
      null => 'Confidence',
      Confidence.high => 'High confidence',
      Confidence.medium => 'Medium confidence',
      Confidence.low => 'Low confidence',
    };
    final probabilityLabel = _filters.minProbability == 0
        ? 'Min %'
        : '${_filters.minProbability}%+';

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
            child: BetlySportTabs(
              sports: state.sports,
              active: _sport,
              padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
              onSelect: (sport) => setState(() {
                _sport = sport;
                _filters = _filters.copyWith(league: null);
              }),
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
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
              child: SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Row(
                  children: <Widget>[
                    _SelectorButton(
                      label: leagueLabel,
                      active: _filters.league != null,
                      onTap: () => _pickLeague(state.fixtures),
                    ),
                    const SizedBox(width: 6),
                    _SelectorButton(
                      label: marketLabel,
                      active: _filters.marketCode != null,
                      onTap: () => _pickMarket(state.fixtures),
                    ),
                    const SizedBox(width: 6),
                    _SelectorButton(
                      label: confidenceLabel,
                      active: _filters.confidence != null,
                      onTap: () => _pickConfidence(state.fixtures),
                    ),
                    const SizedBox(width: 6),
                    _SelectorButton(
                      label: probabilityLabel,
                      active: _filters.minProbability > 0,
                      onTap: () => _pickMinProbability(state.fixtures),
                    ),
                  ],
                ),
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

class _OptionEntry {
  const _OptionEntry({
    required this.value,
    required this.label,
    required this.count,
  });

  final String value;
  final String label;
  final int count;
}

class _SelectorButton extends StatelessWidget {
  const _SelectorButton({
    required this.label,
    required this.active,
    required this.onTap,
  });

  final String label;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Material(
      color: active ? colors.brandSoft : colors.surface,
      borderRadius: BorderRadius.circular(10),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(10),
        child: Container(
          height: 36,
          constraints: const BoxConstraints(maxWidth: 176),
          padding: const EdgeInsets.symmetric(horizontal: 8),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(10),
            border: Border.all(
              color: active ? colors.brand.withValues(alpha: 0.4) : colors.line,
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              Flexible(
                child: Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 10,
                    fontWeight: FontWeight.w600,
                    color: active ? colors.brand : colors.inkSoft,
                  ),
                ),
              ),
              const SizedBox(width: 1),
              Icon(
                Icons.keyboard_arrow_down_rounded,
                size: 14,
                color: active ? colors.brand : colors.muted,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
