import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/data_status_banner.dart';
import '../../core/widgets/filter_chip.dart';
import '../../core/widgets/live_now_button.dart';
import '../../core/widgets/pills.dart';
import '../../core/widgets/probability.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/team_badge.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import '../match/match_detail_screen.dart';

/// Dedicated scoreboard for matches that have already kicked off.
///
/// The prediction table only lists fixtures that have not started, so live
/// and half-time games are searched and followed here instead. Matches are
/// grouped by competition and each card carries the live clock, the score,
/// the elapsed-time bar and the pre-match model call.
class LiveScreen extends StatefulWidget {
  const LiveScreen({super.key, this.onClose});

  /// Set when the screen is pushed as a route instead of living in the tab
  /// shell. Renders a back button in the header.
  final VoidCallback? onClose;

  @override
  State<LiveScreen> createState() => _LiveScreenState();
}

class _LiveScreenState extends State<LiveScreen> {
  final TextEditingController _search = TextEditingController();
  String? _leagueKey;
  int _minGoals = 0;
  Timer? _refreshTimer;

  @override
  void initState() {
    super.initState();
    // A scoreboard opened from a link, notification or cold start should never
    // be blank: pull the lightweight live feed when bootstrap had nothing in
    // play, then poll while the board is open.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        return;
      }
      final state = AppScope.read(context);
      if (state.liveFixtures.isEmpty) {
        state.refreshLive();
      }
    });
    _refreshTimer = Timer.periodic(const Duration(seconds: 45), (_) {
      if (!mounted) {
        return;
      }
      final state = AppScope.of(context);
      if (state.liveFixtures.isNotEmpty) {
        state.refreshLive();
      }
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    _search.dispose();
    super.dispose();
  }

  List<FixtureView> _liveOnly(List<FixtureView> source) {
    // Only publish live matches that carry a reliable pre-match model call.
    return source
        .where((view) => view.fixture.isInPlay && view.topPick != null)
        .toList()
      ..sort((a, b) => a.fixture.kickoff.compareTo(b.fixture.kickoff));
  }

  List<FixtureView> _filtered(List<FixtureView> source) {
    final query = _search.text.trim().toLowerCase();
    return _liveOnly(source).where((view) {
      final fixture = view.fixture;

      final matchesQuery =
          query.isEmpty ||
          fixture.homeTeam.name.toLowerCase().contains(query) ||
          fixture.awayTeam.name.toLowerCase().contains(query) ||
          fixture.league.name.toLowerCase().contains(query) ||
          fixture.league.shortName.toLowerCase().contains(query) ||
          fixture.venue.toLowerCase().contains(query);

      final matchesLeague =
          _leagueKey == null || fixture.league.key == _leagueKey;

      final totalGoals = (fixture.homeScore ?? 0) + (fixture.awayScore ?? 0);

      return matchesQuery && matchesLeague && totalGoals >= _minGoals;
    }).toList();
  }

  List<_LeagueGroup> _grouped(List<FixtureView> views) {
    final buckets = <String, List<FixtureView>>{};
    for (final view in views) {
      buckets
          .putIfAbsent(view.fixture.league.key, () => <FixtureView>[])
          .add(view);
    }

    final groups =
        buckets.values
            .map(
              (group) => _LeagueGroup(
                league: group.first.fixture.league,
                views: group,
              ),
            )
            .toList()
          ..sort((a, b) => b.views.length.compareTo(a.views.length));

    return groups;
  }

  String? _selectedLeagueLabel(AppState state, List<FixtureView> live) {
    final key = _leagueKey;
    if (key == null) {
      return null;
    }
    for (final league in state.leagues) {
      if (league.key == key) {
        return league.name;
      }
    }
    for (final view in live) {
      if (view.fixture.league.key == key) {
        return view.fixture.league.name;
      }
    }
    return null;
  }

  void _openFixture(FixtureView view) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => MatchDetailScreen(view: view)),
    );
  }

  int _sheetCount(List<FixtureView> live, String? league, int minGoals) {
    return live.where((view) {
      final matchesLeague = league == null || view.fixture.league.key == league;
      final goals =
          (view.fixture.homeScore ?? 0) + (view.fixture.awayScore ?? 0);

      return matchesLeague && goals >= minGoals;
    }).length;
  }

  Future<void> _openFilters(List<FixtureView> all) async {
    final live = _liveOnly(all);
    final leagues = <String, String>{
      for (final view in live)
        view.fixture.league.key: view.fixture.league.name,
    };

    if (live.isEmpty) {
      return;
    }

    var league = _leagueKey;
    var minGoals = _minGoals;

    final result = await showModalBottomSheet<(String?, int)>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) {
        return StatefulBuilder(
          builder: (sheetContext, setSheetState) {
            final colors = sheetContext.colors;

            return SafeArea(
              child: ConstrainedBox(
                constraints: BoxConstraints(
                  maxHeight: MediaQuery.of(sheetContext).size.height * 0.8,
                ),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    Padding(
                      padding: const EdgeInsets.fromLTRB(20, 0, 20, 4),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          Text(
                            'Filter live matches',
                            style: Theme.of(sheetContext)
                                .textTheme
                                .headlineSmall
                                ?.copyWith(fontSize: 18),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            'Only competitions with a match in play right now.',
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 11,
                              color: colors.muted,
                            ),
                          ),
                        ],
                      ),
                    ),
                    Flexible(
                      child: ListView(
                        padding: const EdgeInsets.fromLTRB(20, 8, 20, 8),
                        children: <Widget>[
                          Text(
                            'Minimum goals so far',
                            style: TextStyle(
                              fontFamily: AppTheme.monoFamily,
                              fontSize: 9,
                              fontWeight: FontWeight.w700,
                              letterSpacing: 1,
                              color: colors.muted,
                            ),
                          ),
                          const SizedBox(height: 8),
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: <Widget>[
                              for (final floor in <int>[0, 1, 2, 3])
                                BetlyFilterChip(
                                  label: floor == 0 ? 'Any' : '$floor+',
                                  selected: minGoals == floor,
                                  onTap: () =>
                                      setSheetState(() => minGoals = floor),
                                ),
                            ],
                          ),
                          const SizedBox(height: 16),
                          Text(
                            'League',
                            style: TextStyle(
                              fontFamily: AppTheme.monoFamily,
                              fontSize: 9,
                              fontWeight: FontWeight.w700,
                              letterSpacing: 1,
                              color: colors.muted,
                            ),
                          ),
                          const SizedBox(height: 4),
                          _LeagueOption(
                            label: 'All live leagues',
                            count: live.length,
                            selected: league == null,
                            onTap: () => setSheetState(() => league = null),
                          ),
                          for (final entry in leagues.entries)
                            _LeagueOption(
                              label: entry.value,
                              count: live
                                  .where(
                                    (view) =>
                                        view.fixture.league.key == entry.key,
                                  )
                                  .length,
                              selected: league == entry.key,
                              onTap: () =>
                                  setSheetState(() => league = entry.key),
                            ),
                        ],
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(20, 8, 20, 12),
                      child: SizedBox(
                        width: double.infinity,
                        child: FilledButton(
                          onPressed: () =>
                              Navigator.of(sheetContext)
                                  .pop((league, minGoals)),
                          child: Text(
                            'Show ${_sheetCount(live, league, minGoals)} matches',
                          ),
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

    if (result == null || !mounted) {
      return;
    }

    setState(() {
      _leagueKey = result.$1;
      _minGoals = result.$2;
    });
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final live = _liveOnly(state.fixtures);
    final filtered = _filtered(state.fixtures);
    final groups = _grouped(filtered);
    final goals = live.fold<int>(
      0,
      (total, view) =>
          total + (view.fixture.homeScore ?? 0) + (view.fixture.awayScore ?? 0),
    );
    final selectedLeagueLabel = _selectedLeagueLabel(state, live);
    final halfTime = live
        .where((view) => view.fixture.status == FixtureStatus.halftime)
        .length;

    return RefreshIndicator(
      onRefresh: state.refresh,
      child: CustomScrollView(
        slivers: <Widget>[
          const SliverToBoxAdapter(child: DataStatusBanner(compact: true)),
          SliverToBoxAdapter(
            child: ScreenHeader(
              eyebrow: 'In play',
              title: 'Live',
              leading: widget.onClose == null
                  ? null
                  : HeaderIconButton(
                      icon: Icons.arrow_back_rounded,
                      tooltip: 'Back',
                      onTap: widget.onClose,
                    ),
              subtitle:
                  '${live.length} ${live.length == 1 ? 'match' : 'matches'} in play · '
                  '$goals ${goals == 1 ? 'goal' : 'goals'} · '
                  '$halfTime at half-time',
              trailing: HeaderIconButton(
                icon: Icons.tune_rounded,
                showDot: _leagueKey != null || _minGoals > 0,
                tooltip: 'Filter live matches',
                onTap: () => _openFilters(state.fixtures),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
              child: AppCard(
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 12,
                ),
                child: Row(
                  children: <Widget>[
                    _LiveStat(
                      value: '${live.length}',
                      label: 'Live now',
                      color: colors.rose,
                      showPulse: live.isNotEmpty,
                    ),
                    const _StatDivider(),
                    _LiveStat(
                      value: '$goals',
                      label: 'Goals',
                      color: colors.brand,
                    ),
                    const _StatDivider(),
                    _LiveStat(
                      value: '$halfTime',
                      label: 'Half-time',
                      color: colors.amber,
                    ),
                    const _StatDivider(),
                    _LiveStat(
                      value: '${groups.length}',
                      label: 'Leagues',
                      color: colors.sky,
                    ),
                  ],
                ),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
              child: TextField(
                controller: _search,
                onChanged: (_) => setState(() {}),
                textInputAction: TextInputAction.search,
                style: Theme.of(context).textTheme.bodyMedium
                    ?.copyWith(color: colors.ink, fontWeight: FontWeight.w500),
                decoration: InputDecoration(
                  hintText: 'Search a live team, league or venue',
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
          if (_leagueKey != null || _minGoals > 0)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                child: Row(
                  children: <Widget>[
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 5,
                      ),
                      decoration: BoxDecoration(
                        color: colors.brandSoft,
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: <Widget>[
                          Text(
                            <String>[
                              ?selectedLeagueLabel,
                              if (_minGoals > 0) '$_minGoals+ goals',
                            ].join(' · '),
                            style: TextStyle(
                              fontFamily: AppTheme.monoFamily,
                              fontSize: 9.5,
                              fontWeight: FontWeight.w600,
                              letterSpacing: 0.5,
                              color: colors.brand,
                            ),
                          ),
                          const SizedBox(width: 6),
                          GestureDetector(
                            onTap: () => setState(() {
                              _leagueKey = null;
                              _minGoals = 0;
                            }),
                            child: Icon(
                              Icons.close_rounded,
                              size: 13,
                              color: colors.brand,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const Spacer(),
                    Text(
                      'GROUPED BY LEAGUE',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8.5,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.6,
                        color: colors.faint,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          if (filtered.isEmpty)
            SliverFillRemaining(
              hasScrollBody: false,
              child: EmptyState(
                icon: Icons.sensors_off_rounded,
                title: _search.text.trim().isEmpty && _leagueKey == null
                    ? 'No matches in play'
                    : 'No live matches found',
                message: _search.text.trim().isEmpty && _leagueKey == null
                    ? 'Nothing is live right now. Upcoming fixtures stay on the '
                          'Predictions tab until they kick off, then they appear '
                          'here with a live clock and score.'
                    : 'Try a different team, league or venue, or clear the search.',
                actionLabel: _search.text.trim().isEmpty && _leagueKey == null
                    ? null
                    : 'Reset filters',
                onAction: () {
                  _search.clear();
                  setState(() => _leagueKey = null);
                },
              ),
            )
          else
            SliverList(
              delegate: SliverChildListDelegate(<Widget>[
                for (final group in groups) ...<Widget>[
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 20, 20, 9),
                    child: _LeagueHeader(
                      league: group.league,
                      count: group.views.length,
                    ),
                  ),
                  for (final view in group.views)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(20, 0, 20, 9),
                      child: _LiveMatchCard(
                        view: view,
                        onTap: () => _openFixture(view),
                      ),
                    ),
                ],
                Padding(
                  padding: const EdgeInsets.fromLTRB(20, 6, 20, 104),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Icon(
                        Icons.info_outline_rounded,
                        size: 13,
                        color: colors.faint,
                      ),
                      const SizedBox(width: 7),
                      Expanded(
                        child: Text(
                          'Live scores refresh when you pull down. Pre-match '
                          'picks stay visible for reference and cannot be added '
                          'to a slip once a match has kicked off.',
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
              ]),
            ),
        ],
      ),
    );
  }
}

class _LeagueGroup {
  const _LeagueGroup({required this.league, required this.views});

  final League league;
  final List<FixtureView> views;
}

class _LiveStat extends StatelessWidget {
  const _LiveStat({
    required this.value,
    required this.label,
    required this.color,
    this.showPulse = false,
  });

  final String value;
  final String label;
  final Color color;
  final bool showPulse;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            value,
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 20,
              height: 1,
              fontWeight: FontWeight.w700,
              letterSpacing: -0.6,
              color: color,
            ),
          ),
          const SizedBox(height: 4),
          Row(
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              if (showPulse) ...<Widget>[
                LivePulseDot(color: color, size: 5),
                const SizedBox(width: 4),
              ],
              Flexible(
                child: Text(
                  label.toUpperCase(),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 7.5,
                    fontWeight: FontWeight.w600,
                    letterSpacing: 0.7,
                    color: colors.muted,
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _StatDivider extends StatelessWidget {
  const _StatDivider();

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 26,
      width: 1,
      margin: const EdgeInsets.symmetric(horizontal: 10),
      color: context.colors.line,
    );
  }
}

class _LeagueHeader extends StatelessWidget {
  const _LeagueHeader({required this.league, required this.count});

  final League league;
  final int count;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      children: <Widget>[
        Container(
          height: 30,
          width: 30,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: colors.brandSoft,
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: colors.brand.withValues(alpha: 0.16)),
          ),
          child: Text(
            league.shortName.length > 3
                ? league.shortName.substring(0, 3)
                : league.shortName,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 8.5,
              fontWeight: FontWeight.w700,
              letterSpacing: 0.3,
              color: colors.brand,
            ),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                league.name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontFamily: AppTheme.displayFamily,
                  fontSize: 14,
                  fontWeight: FontWeight.w700,
                  letterSpacing: -0.3,
                  color: colors.ink,
                ),
              ),
              const SizedBox(height: 1),
              Text(
                league.country.toUpperCase(),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 8,
                  fontWeight: FontWeight.w500,
                  letterSpacing: 0.7,
                  color: colors.muted,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(width: 8),
        Row(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Container(
              height: 5,
              width: 5,
              decoration: BoxDecoration(
                color: colors.rose,
                shape: BoxShape.circle,
              ),
            ),
            const SizedBox(width: 5),
            Text(
              '$count LIVE',
              style: TextStyle(
                fontFamily: AppTheme.monoFamily,
                fontSize: 8.5,
                fontWeight: FontWeight.w700,
                letterSpacing: 0.5,
                color: colors.rose,
              ),
            ),
          ],
        ),
      ],
    );
  }
}

class _LiveMatchCard extends StatelessWidget {
  const _LiveMatchCard({required this.view, this.onTap});

  final FixtureView view;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final fixture = view.fixture;
    final pick = view.topPick;
    final homeScore = fixture.homeScore ?? 0;
    final awayScore = fixture.awayScore ?? 0;
    final homeLeads = homeScore > awayScore;
    final awayLeads = awayScore > homeScore;
    final isHalfTime = fixture.status == FixtureStatus.halftime;
    final minute = isHalfTime ? 45 : (fixture.minute ?? 0);
    final progress = (minute.clamp(0, 90) / 90).toDouble();
    final halfTimeScore =
        fixture.htHomeScore != null && fixture.htAwayScore != null
        ? '${fixture.htHomeScore} - ${fixture.htAwayScore}'
        : null;

    return AppCard(
      onTap: onTap,
      padding: EdgeInsets.zero,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 10, 14, 10),
            child: Row(
              children: <Widget>[
                LivePill(label: fixture.liveClockLabel ?? 'Live'),
                const SizedBox(width: 7),
                Expanded(
                  child: Text(
                    isHalfTime
                        ? 'Half-time break'
                        : fixture.remainingMinutes != null
                        ? "${fixture.remainingMinutes}' left"
                        : 'In play',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 9,
                      fontWeight: FontWeight.w600,
                      color: colors.rose,
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                if (view.hasAnalysis) ...<Widget>[
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 6,
                      vertical: 2.5,
                    ),
                    decoration: BoxDecoration(
                      color: colors.brandSoft,
                      borderRadius: BorderRadius.circular(6),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: <Widget>[
                        Icon(
                          Icons.auto_awesome_outlined,
                          size: 9,
                          color: colors.brand,
                        ),
                        const SizedBox(width: 3),
                        Text(
                          'AI',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 7.5,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 0.4,
                            color: colors.brand,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                ],
                Text(
                  'Started ${Fmt.clock(fixture.kickoff)}',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8.5,
                    fontWeight: FontWeight.w500,
                    color: colors.faint,
                  ),
                ),
              ],
            ),
          ),
          Container(height: 1, color: colors.line),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
            child: Column(
              children: <Widget>[
                _TeamScoreRow(
                  team: fixture.homeTeam,
                  score: homeScore,
                  leading: homeLeads,
                ),
                const SizedBox(height: 8),
                _TeamScoreRow(
                  team: fixture.awayTeam,
                  score: awayScore,
                  leading: awayLeads,
                ),
                const SizedBox(height: 12),
                ClipRRect(
                  borderRadius: BorderRadius.circular(3),
                  child: SizedBox(
                    height: 4,
                    child: Stack(
                      children: <Widget>[
                        Container(color: colors.surfaceSunken),
                        FractionallySizedBox(
                          widthFactor: progress,
                          alignment: Alignment.centerLeft,
                          child: Container(color: colors.rose),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 5),
                Row(
                  children: <Widget>[
                    Text(
                      "0'",
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 7.5,
                        color: colors.faint,
                      ),
                    ),
                    const Expanded(
                      child: Center(
                        child: Text(
                          "HT 45'",
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 7.5,
                          ),
                        ),
                      ),
                    ),
                    Text(
                      "90'",
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 7.5,
                        color: colors.faint,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 9),
                Row(
                  children: <Widget>[
                    Icon(Icons.place_outlined, size: 11, color: colors.faint),
                    const SizedBox(width: 4),
                    Expanded(
                      child: Text(
                        fixture.venue.isEmpty
                            ? fixture.league.name
                            : '${fixture.venue} · ${fixture.round}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 10,
                          color: colors.muted,
                        ),
                      ),
                    ),
                    if (halfTimeScore != null) ...<Widget>[
                      Text(
                        'HT $halfTimeScore',
                        style: TextStyle(
                          fontFamily: AppTheme.monoFamily,
                          fontSize: 8.5,
                          fontWeight: FontWeight.w600,
                          color: colors.inkSoft,
                        ),
                      ),
                    ],
                  ],
                ),
              ],
            ),
          ),
          Container(height: 1, color: colors.line),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 10, 14, 12),
            child: pick == null
                ? const _PendingPick()
                : Row(
                    children: <Widget>[
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: <Widget>[
                            Text(
                              'PRE-MATCH PICK · ${pick.shortMarketName.toUpperCase()}',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontFamily: AppTheme.monoFamily,
                                fontSize: 7.5,
                                fontWeight: FontWeight.w600,
                                letterSpacing: 0.6,
                                color: colors.muted,
                              ),
                            ),
                            const SizedBox(height: 3),
                            Text(
                              pick.outcomeLabel,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontFamily: AppTheme.bodyFamily,
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                                letterSpacing: -0.1,
                                color: colors.ink,
                              ),
                            ),
                            const SizedBox(height: 4),
                            Row(
                              children: <Widget>[
                                Container(
                                  height: 5,
                                  width: 5,
                                  decoration: BoxDecoration(
                                    color: _confidenceColor(colors, pick),
                                    shape: BoxShape.circle,
                                  ),
                                ),
                                const SizedBox(width: 5),
                                Text(
                                  '${pick.confidence.label} confidence',
                                  style: TextStyle(
                                    fontFamily: AppTheme.bodyFamily,
                                    fontSize: 9.5,
                                    color: colors.muted,
                                  ),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(width: 12),
                      SizedBox(
                        width: 62,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: <Widget>[
                            Text(
                              Fmt.percent(pick.probability, decimals: 1),
                              style: TextStyle(
                                fontFamily: AppTheme.displayFamily,
                                fontSize: 18,
                                height: 1,
                                fontWeight: FontWeight.w700,
                                letterSpacing: -0.5,
                                color: _confidenceColor(colors, pick),
                              ),
                            ),
                            const SizedBox(height: 5),
                            ProbabilityMeter(
                              value: pick.probability,
                              color: _confidenceColor(colors, pick),
                              height: 3,
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(width: 2),
                      Icon(
                        Icons.chevron_right_rounded,
                        size: 18,
                        color: colors.faint,
                      ),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

Color _confidenceColor(AppColors colors, Prediction pick) {
  return switch (pick.confidence) {
    Confidence.high => colors.brand,
    Confidence.medium => colors.amber,
    Confidence.low => colors.muted,
  };
}

class _TeamScoreRow extends StatelessWidget {
  const _TeamScoreRow({
    required this.team,
    required this.score,
    required this.leading,
  });

  final Team team;
  final int score;
  final bool leading;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      children: <Widget>[
        TeamBadge(
          teamName: team.shortName,
          logoUrl: team.logoUrl,
          assetSlug: clubSlug(team.name),
          size: BadgeSize.sm,
        ),
        const SizedBox(width: 9),
        Expanded(
          child: Text(
            team.name,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 13.5,
              height: 1.1,
              fontWeight: leading ? FontWeight.w700 : FontWeight.w600,
              letterSpacing: -0.2,
              color: leading ? colors.ink : colors.inkSoft,
            ),
          ),
        ),
        const SizedBox(width: 10),
        Container(
          height: 28,
          width: 30,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: leading ? colors.brandSoft : colors.surfaceSunken,
            borderRadius: BorderRadius.circular(7),
          ),
          child: Text(
            '$score',
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 15,
              height: 1,
              fontWeight: FontWeight.w700,
              color: leading ? colors.brand : colors.inkSoft,
            ),
          ),
        ),
      ],
    );
  }
}

class _PendingPick extends StatelessWidget {
  const _PendingPick();

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      children: <Widget>[
        Icon(Icons.schedule_rounded, size: 13, color: colors.faint),
        const SizedBox(width: 7),
        Expanded(
          child: Text(
            'No pre-match pick was published for this match. Open the analysis '
            'for the full market breakdown.',
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 10,
              height: 1.4,
              color: colors.muted,
            ),
          ),
        ),
      ],
    );
  }
}

class _LeagueOption extends StatelessWidget {
  const _LeagueOption({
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
