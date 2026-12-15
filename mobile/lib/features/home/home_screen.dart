import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/brand_band.dart';
import '../../core/widgets/brand_mark.dart';
import '../../core/widgets/data_status_banner.dart';
import '../../core/widgets/filter_chip.dart';
import '../../core/widgets/auth_prompt.dart';
import '../../core/widgets/fixture_tile.dart';
import '../../core/widgets/keystone_card.dart';
import '../../core/widgets/prediction_filters.dart';
import '../../core/widgets/live_now_button.dart';
import '../../core/widgets/membership_banner.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import '../match/match_detail_screen.dart';
import '../notifications/notifications_screen.dart';

enum _DeskFilter {
  all('All'),
  today('Today'),
  tomorrow('Tomorrow'),
  weekend('Weekend');

  const _DeskFilter(this.label);

  final String label;
}

class HomeScreen extends StatefulWidget {
  const HomeScreen({
    super.key,
    required this.onOpenTab,
    required this.onOpenBuilder,
    required this.onOpenLive,
  });

  final ValueChanged<int> onOpenTab;
  final VoidCallback onOpenBuilder;
  final VoidCallback onOpenLive;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  final TextEditingController _search = TextEditingController();
  _DeskFilter _filter = _DeskFilter.all;
  PredictionFilters _filters = const PredictionFilters();
  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  List<FixtureView> _filtered(List<FixtureView> source) {
    final query = _search.text.trim().toLowerCase();

    final fixtures = source.where((view) {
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

      return switch (_filter) {
        _DeskFilter.all => true,
        _DeskFilter.today => fixture.isToday,
        _DeskFilter.tomorrow => fixture.isTomorrow,
        _DeskFilter.weekend => fixture.isWeekend,
      };
    }).toList();

    fixtures.sort((a, b) {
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

    return fixtures;
  }

  /// Markets present in the loaded feed, so the sheet never offers a filter
  /// that would empty the desk.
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

  Future<void> _openFilters(List<FixtureView> all) async {
    final leagues = <String, String>{
      for (final view in all)
        if (view.fixture.isOpenForPredictions)
          view.fixture.league.shortName: view.fixture.league.name,
    };

    final result = await showPredictionFilterSheet(
      context,
      initial: _filters,
      leagues: leagues,
      markets: _availableMarkets(all),
      countFor: (filters) => all.where(filters.matches).length,
    );

    if (result == null || !mounted) {
      return;
    }

    setState(() => _filters = result);
  }

  String? _marketName(String? code) {
    if (code == null) {
      return null;
    }

    for (final view in AppScope.read(context).fixtures) {
      for (final pick in view.predictions) {
        if (pick.marketCode == code) {
          return pick.marketName;
        }
      }
    }

    return code;
  }

  /// Adds a Keystone leg to the slip from the desk card.
  void _addKeystonePick(String predictionId) {
    final state = AppScope.read(context);
    Prediction? pick;
    FixtureView? view;

    for (final candidate in state.fixtures) {
      for (final prediction in candidate.predictions) {
        if (prediction.id == predictionId) {
          pick = prediction;
          view = candidate;
          break;
        }
      }
      if (pick != null) {
        break;
      }
    }

    if (pick == null || view == null) {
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

    final added = state.isFixtureInSlip(view.fixture.id)
        ? state.selectMarket(view.fixture, pick)
        : state.addSelection(view.fixture, pick);

    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            added
                ? '${pick.outcomeLabel} added · ${state.selections.length} in slip'
                : 'That pick is already in your slip.',
          ),
          duration: const Duration(milliseconds: 2200),
        ),
      );
  }

  void _openFixture(FixtureView view) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => MatchDetailScreen(view: view)),
    );
  }

  void _addToSlip(FixtureView view) {
    final state = AppScope.read(context);
    final pick = view.topPick;
    if (pick == null) {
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
    final added = state.addSelection(view.fixture, pick);
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            added
                ? '${pick.outcomeLabel} added · ${state.selections.length} in slip'
                : 'One market per fixture — open the analysis to change the pick.',
          ),
          action: added
              ? SnackBarAction(
                  label: 'View slip',
                  textColor: context.colors.accent,
                  onPressed: widget.onOpenBuilder,
                )
              : null,
          duration: const Duration(milliseconds: 2200),
        ),
      );
  }

  void _openNotifications() {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => const NotificationsScreen()),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final fixtures = _filtered(state.fixtures);
    final stats = state.stats;
    final unread = state.unreadNotificationCount;

    final content = RefreshIndicator(
      onRefresh: state.refresh,
      child: ListView(
        padding: const EdgeInsets.only(top: 8, bottom: 104),
        children: <Widget>[
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            child: Row(
              children: <Widget>[
                const BrandLockup(size: 30, showTagline: true),
                const Spacer(),
                LiveNowButton(
                  liveCount: state.liveFixtures.length,
                  onTap: widget.onOpenLive,
                ),
                const SizedBox(width: 8),
                HeaderIconButton(
                  icon: Icons.tune_rounded,
                  showDot: _filters.isActive,
                  tooltip: 'Filter predictions',
                  onTap: () => _openFilters(state.fixtures),
                ),
                const SizedBox(width: 8),
                HeaderIconButton(
                  icon: Icons.notifications_none_rounded,
                  showDot: unread > 0,
                  tooltip: 'Notifications',
                  onTap: _openNotifications,
                ),
              ],
            ),
          ),
          const DataStatusBanner(compact: true),
          const MembershipBanner(),
          const SizedBox(height: 14),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            child: BrandBand(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Row(
                    children: <Widget>[
                      Text(
                        Fmt.fullDate(DateTime.now()).toUpperCase(),
                        style: TextStyle(
                          fontFamily: AppTheme.monoFamily,
                          fontSize: 8.5,
                          fontWeight: FontWeight.w600,
                          letterSpacing: 0.9,
                          color: const Color(0xFFF6F4EC)
                              .withValues(alpha: 0.52),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Container(
                        height: 2.5,
                        width: 2.5,
                        decoration: BoxDecoration(
                          color: const Color(0xFFF6F4EC)
                              .withValues(alpha: 0.28),
                          shape: BoxShape.circle,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Text(
                        state.dataMode == 'live'
                            ? 'LIVE DATA'
                            : state.dataMode == 'cached'
                            ? 'SAVED DATA'
                            : 'SAMPLE DATA',
                        style: TextStyle(
                          fontFamily: AppTheme.monoFamily,
                          fontSize: 8.5,
                          fontWeight: FontWeight.w600,
                          letterSpacing: 0.9,
                          color: const Color(0xFFE4C98F),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: <Widget>[
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: <Widget>[
                            Text(
                              'Prediction desk',
                              style: TextStyle(
                                fontFamily: AppTheme.displayFamily,
                                fontSize: 21,
                                height: 1.05,
                                fontWeight: FontWeight.w700,
                                letterSpacing: -0.7,
                                color: const Color(0xFFF6F4EC),
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              '${fixtures.length} fixtures · strongest first',
                              style: TextStyle(
                                fontFamily: AppTheme.bodyFamily,
                                fontSize: 10.5,
                                color: const Color(0xFFF6F4EC)
                                    .withValues(alpha: 0.55),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(width: 10),
                      BrandButton(
                        label: state.selections.isEmpty
                            ? 'Bet slip'
                            : 'Bet slip · ${state.selections.length}',
                        icon: Icons.receipt_long_outlined,
                        onPressed: widget.onOpenBuilder,
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Container(
                    height: 1,
                    color: Colors.white.withValues(alpha: 0.1),
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: <Widget>[
                      _DeskStat(
                        value: '${stats.accuracy.toStringAsFixed(1)}%',
                        label: 'Accuracy',
                      ),
                      _DeskDivider(),
                      _DeskStat(
                        value: Fmt.count(stats.settled),
                        label: 'Settled',
                      ),
                      _DeskDivider(),
                      _DeskStat(
                        value: Fmt.count(stats.pending),
                        label: 'Pending',
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
          if (state.keystone != null && !state.keystone!.isEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
              child: KeystoneCard(
                board: state.keystone!,
                isInSlip: (predictionId) => state.selections.any(
                  (selection) => selection.prediction.id == predictionId,
                ),
                onAdd: _addKeystonePick,
                onLocked: () => showPlanPrompt(
                  context,
                  message:
                      'Keystone uses goal markets, which are part of Pro. '
                      'Upgrade to see the picks and their combined chance.',
                ),
                onOpenFixture: (fixtureId) {
                  FixtureView? view;
                  for (final candidate in state.fixtures) {
                    if (candidate.fixture.id == fixtureId) {
                      view = candidate;
                      break;
                    }
                  }
                  if (view != null) {
                    _openFixture(view);
                  }
                },
              ),
            ),
          const SizedBox(height: 16),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            child: TextField(
              controller: _search,
              onChanged: (_) => setState(() {}),
              textInputAction: TextInputAction.search,
              style: Theme.of(context).textTheme.bodyMedium
                  ?.copyWith(color: colors.ink, fontWeight: FontWeight.w500),
              decoration: InputDecoration(
                hintText: 'Search team or league',
                prefixIcon: const Icon(Icons.search_rounded, size: 18),
                suffixIcon: _search.text.isEmpty
                    ? null
                    : IconButton(
                        icon: const Icon(Icons.close_rounded, size: 16),
                        onPressed: () {
                          _search.clear();
                          setState(() {});
                        },
                      ),
              ),
            ),
          ),
          SizedBox(
            height: 51,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.fromLTRB(20, 11, 20, 0),
              itemCount: _DeskFilter.values.length,
              separatorBuilder: (_, _) => const SizedBox(width: 7),
              itemBuilder: (context, index) {
                final filter = _DeskFilter.values[index];
                return BetlyFilterChip(
                  label: filter.label,
                  selected: _filter == filter,
                  onTap: () => setState(() => _filter = filter),
                );
              },
            ),
          ),
          if (_filters.isActive)
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
              child: Wrap(
                spacing: 8,
                runSpacing: 8,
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
                ],
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 14, 20, 9),
            child: Row(
              children: <Widget>[
                Text(
                  '${fixtures.length} MATCH${fixtures.length == 1 ? '' : 'ES'} · '
                  '${_filters.sort == PredictionSort.probability ? 'STRONGEST FIRST' : 'BY KICK-OFF'}',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8.5,
                    fontWeight: FontWeight.w600,
                    letterSpacing: 0.8,
                    color: colors.muted,
                  ),
                ),
                const Spacer(),
                GestureDetector(
                  onTap: () => widget.onOpenTab(1),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      Text(
                        'All predictions',
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: colors.brand,
                        ),
                      ),
                      const SizedBox(width: 2),
                      Icon(
                        Icons.arrow_forward_rounded,
                        size: 12,
                        color: colors.brand,
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          if (fixtures.isEmpty)
            EmptyState(
              icon: Icons.search_off_rounded,
              title: 'No fixtures found',
              message:
                  'Try a different team, league or date window. The desk updates '
                  'as soon as the model publishes picks.',
              actionLabel: 'Reset filters',
              onAction: () {
                _search.clear();
                setState(() => _filter = _DeskFilter.all);
              },
            )
          else
            for (final view in fixtures)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
                child: FixtureTile(
                  view: view,
                  showDay: false,
                  inSlip: state.isFixtureInSlip(view.fixture.id),
                  onAdd: view.topPick == null ? null : () => _addToSlip(view),
                  onTap: () => _openFixture(view),
                ),
              ),
          const SizedBox(height: 10),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Icon(Icons.shield_outlined, size: 13, color: colors.faint),
                const SizedBox(width: 7),
                Expanded(
                  child: Text(
                    'Probabilities are estimates, not guarantees. The published '
                    'record is settled publicly. 18+ · BeGambleAware.',
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 10,
                      height: 1.5,
                      color: colors.faint,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );

    return content;
  }
}

class _DeskStat extends StatelessWidget {
  const _DeskStat({required this.value, required this.label});

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            value,
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 16,
              height: 1,
              fontWeight: FontWeight.w600,
              letterSpacing: -0.5,
              color: const Color(0xFFF6F4EC),
            ),
          ),
          const SizedBox(height: 4),
          Text(
            label.toUpperCase(),
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 7.5,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.8,
              color: const Color(0xFFF6F4EC).withValues(alpha: 0.45),
            ),
          ),
        ],
      ),
    );
  }
}

class _DeskDivider extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Container(
      height: 22,
      width: 1,
      margin: const EdgeInsets.symmetric(horizontal: 14),
      color: Colors.white.withValues(alpha: 0.12),
    );
  }
}
