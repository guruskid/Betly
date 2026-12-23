import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/data_status_banner.dart';
import '../../core/widgets/sport_tabs.dart';
import '../../core/widgets/pills.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/sparkline.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import '../match/match_detail_screen.dart';

class ResultsScreen extends StatefulWidget {
  const ResultsScreen({super.key});

  @override
  State<ResultsScreen> createState() => _ResultsScreenState();
}

class _ResultsScreenState extends State<ResultsScreen> {
  HistoryStatus? _status;
  String _sport = 'football';

  Future<void> _openRecord(HistoryRecord record) async {
    if (!record.hasFixtureLink) {
      return;
    }
    final view = await AppScope.read(context)
        .loadFixtureDetail(record.fixtureId!);
    if (!mounted) {
      return;
    }
    if (view == null) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            content: Text('Could not load this match result right now.'),
          ),
        );
      return;
    }
    await Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => MatchDetailScreen(view: view)),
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
    final stats = state.stats;
    final sportHistory = state.history
        .where((record) => record.sport == _sport)
        .toList();
    final records = sportHistory
        .where((record) => _status == null || record.status == _status)
        .toList();
    final decided = sportHistory
        .where(
          (record) =>
              record.status == HistoryStatus.won ||
              record.status == HistoryStatus.lost,
        )
        .toList();
    final wins = decided
        .where((record) => record.status == HistoryStatus.won)
        .length;
    final accuracy = decided.isEmpty ? 0.0 : (wins / decided.length) * 100;
    final streakSource = List<HistoryRecord>.of(sportHistory)
      ..sort(
        (a, b) =>
            (b.settledAt ?? b.kickoff).compareTo(a.settledAt ?? a.kickoff),
      );
    var winStreak = 0;
    for (final record in streakSource) {
      if (record.status == HistoryStatus.won) {
        winStreak++;
      } else if (record.status == HistoryStatus.lost) {
        break;
      }
    }
    final trend = stats.weeklyAccuracy;
    final trendDelta = trend.length < 2 ? 0.0 : trend.last - trend.first;

    return RefreshIndicator(
      onRefresh: state.refresh,
      child: CustomScrollView(
        slivers: <Widget>[
          const SliverToBoxAdapter(child: DataStatusBanner(compact: true)),
          const SliverToBoxAdapter(
            child: ScreenHeader(
              eyebrow: 'Track record',
              title: 'Results',
              subtitle: 'Every published pick is locked at kick-off and settled publicly.',
            ),
          ),
          SliverToBoxAdapter(
            child: BetlySportTabs(
              sports: state.sports,
              active: _sport,
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
              onSelect: (sport) => setState(() {
                _sport = sport;
                _status = null;
              }),
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
              child: AppCard(
                padding: const EdgeInsets.fromLTRB(15, 14, 15, 12),
                child: Column(
                  children: <Widget>[
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: <Widget>[
                              Text(
                                'SETTLED ACCURACY',
                                style: TextStyle(
                                  fontFamily: AppTheme.monoFamily,
                                  fontSize: 8.5,
                                  fontWeight: FontWeight.w600,
                                  letterSpacing: 1,
                                  color: colors.muted,
                                ),
                              ),
                              const SizedBox(height: 6),
                              Row(
                                crossAxisAlignment: CrossAxisAlignment.baseline,
                                textBaseline: TextBaseline.alphabetic,
                                children: <Widget>[
                                  Text(
                                    accuracy.toStringAsFixed(1),
                                    style: TextStyle(
                                      fontFamily: AppTheme.displayFamily,
                                      fontSize: 28,
                                      height: 0.95,
                                      fontWeight: FontWeight.w700,
                                      letterSpacing: -1.2,
                                      color: colors.ink,
                                    ),
                                  ),
                                  Padding(
                                    padding: const EdgeInsets.only(
                                      left: 2,
                                      bottom: 3,
                                    ),
                                    child: Text(
                                      '%',
                                      style: TextStyle(
                                        fontFamily: AppTheme.monoFamily,
                                        fontSize: 11,
                                        fontWeight: FontWeight.w600,
                                        color: colors.muted,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 4),
                              Text(
                                'All markets · void excluded',
                                style: TextStyle(
                                  fontFamily: AppTheme.bodyFamily,
                                  fontSize: 9.5,
                                  color: colors.muted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 10),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: <Widget>[
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 7,
                                vertical: 3,
                              ),
                              decoration: BoxDecoration(
                                color: colors.brandSoft,
                                borderRadius: BorderRadius.circular(6),
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: <Widget>[
                                  Icon(
                                    Icons.trending_up_rounded,
                                    size: 10,
                                    color: colors.brand,
                                  ),
                                  const SizedBox(width: 3),
                                  Text(
                                    '${trendDelta >= 0 ? '+' : ''}'
                                    '${trendDelta.toStringAsFixed(1)} PTS',
                                    style: TextStyle(
                                      fontFamily: AppTheme.monoFamily,
                                      fontSize: 7.5,
                                      fontWeight: FontWeight.w600,
                                      color: colors.brand,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(height: 6),
                            SizedBox(
                              width: 94,
                              height: 32,
                              child: TrendSparkline(
                                points: stats.weeklyAccuracy,
                                height: 32,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Container(height: 1, color: colors.line),
                    const SizedBox(height: 10),
                    Row(
                      children: <Widget>[
                        _MiniStat(
                          value: Fmt.count(decided.length),
                          label: 'Settled',
                        ),
                        _MiniDivider(),
                        _MiniStat(
                          value: Fmt.count(stats.pending),
                          label: 'Pending',
                        ),
                        _MiniDivider(),
                        _MiniStat(value: '$winStreak', label: 'Win streak'),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 20, 20, 0),
              child: _StatusFilter(
                selected: _status,
                history: sportHistory,
                onSelect: (status) => setState(() => _status = status),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 20, 20, 10),
              child: SectionHeader(
                title: _status == null
                    ? 'Recent settlements'
                    : '${_status!.label} picks',
                subtitle:
                    '${records.length} record${records.length == 1 ? '' : 's'} shown',
              ),
            ),
          ),
          if (records.isEmpty)
            const SliverToBoxAdapter(
              child: EmptyState(
                icon: Icons.history_rounded,
                title: 'No records in this filter',
                message: 'Switch the status filter to see other settled picks.',
              ),
            )
          else
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(20, 0, 20, 104),
              sliver: SliverList.separated(
                itemCount: records.length,
                separatorBuilder: (_, _) => const SizedBox(height: 8),
                itemBuilder: (context, index) {
                  final record = records[index];
                  return _HistoryCard(
                    record: record,
                    onTap: record.hasFixtureLink
                        ? () => _openRecord(record)
                        : null,
                  );
                },
              ),
            ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
              child: InfoBanner(
                message: state.dataMode == 'live'
                    ? 'This record is synchronized from Betly. Accuracy is not a '
                          'forecast of future results and excludes void outcomes.'
                    : 'This record is from ${state.dataMode == 'cached' ? 'your saved snapshot' : 'the transparent demo dataset'}. '
                          'Accuracy is not a forecast of future results and excludes void outcomes.',
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _MiniStat extends StatelessWidget {
  const _MiniStat({required this.value, required this.label});

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            value,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 14,
              height: 1,
              fontWeight: FontWeight.w600,
              letterSpacing: -0.4,
              color: colors.ink,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            label.toUpperCase(),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 7.5,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.6,
              color: colors.faint,
            ),
          ),
        ],
      ),
    );
  }
}

class _MiniDivider extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Container(
      height: 20,
      width: 1,
      margin: const EdgeInsets.symmetric(horizontal: 12),
      color: context.colors.line,
    );
  }
}

class _StatusFilter extends StatelessWidget {
  const _StatusFilter({
    required this.selected,
    required this.history,
    required this.onSelect,
  });

  final HistoryStatus? selected;
  final List<HistoryRecord> history;
  final ValueChanged<HistoryStatus?> onSelect;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final options = <(String, HistoryStatus?)>[
      ('All', null),
      ('Won', HistoryStatus.won),
      ('Lost', HistoryStatus.lost),
      ('Void', HistoryStatus.void_),
    ];

    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: colors.surfaceSunken,
        borderRadius: BorderRadius.circular(13),
      ),
      child: Row(
        children: <Widget>[
          for (final option in options)
            Expanded(
              child: _StatusSegment(
                label: option.$1,
                count: option.$2 == null
                    ? history.length
                    : history
                          .where((record) => record.status == option.$2)
                          .length,
                selected: selected == option.$2,
                onTap: () => onSelect(option.$2),
              ),
            ),
        ],
      ),
    );
  }
}

class _StatusSegment extends StatelessWidget {
  const _StatusSegment({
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
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 4),
        decoration: BoxDecoration(
          color: selected ? colors.surface : Colors.transparent,
          borderRadius: BorderRadius.circular(10),
          boxShadow:
              selected && Theme.of(context).brightness == Brightness.light
              ? <BoxShadow>[
                  BoxShadow(
                    color: colors.shadow.withValues(alpha: 0.08),
                    blurRadius: 8,
                    offset: const Offset(0, 2),
                  ),
                ]
              : null,
          border: selected ? Border.all(color: colors.line) : null,
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: <Widget>[
            Flexible(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 11.5,
                  fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                  color: selected ? colors.ink : colors.muted,
                ),
              ),
            ),
            const SizedBox(width: 4),
            Text(
              '$count',
              style: TextStyle(
                fontFamily: AppTheme.monoFamily,
                fontSize: 8.5,
                fontWeight: FontWeight.w600,
                color: selected ? colors.brand : colors.faint,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _HistoryCard extends StatelessWidget {
  const _HistoryCard({required this.record, this.onTap});

  final HistoryRecord record;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final statusColor = switch (record.status) {
      HistoryStatus.won => colors.brand,
      HistoryStatus.lost => colors.rose,
      HistoryStatus.pending => colors.amber,
      HistoryStatus.void_ => colors.faint,
    };

    return AppCard(
      onTap: onTap,
      padding: const EdgeInsets.fromLTRB(13, 12, 13, 12),
      radius: 15,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Container(
            width: 3,
            height: 47,
            margin: const EdgeInsets.only(top: 2),
            decoration: BoxDecoration(
              color: statusColor,
              borderRadius: BorderRadius.circular(3),
            ),
          ),
          const SizedBox(width: 11),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Text(
                      '${Fmt.shortDate(record.kickoff).toUpperCase()} · ${Fmt.clock(record.kickoff)}',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.7,
                        color: colors.faint,
                      ),
                    ),
                    const SizedBox(width: 6),
                    Flexible(
                      child: Text(
                        record.leagueName,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 9.5,
                          color: colors.muted,
                        ),
                      ),
                    ),
                    const Spacer(),
                    StatusPill(record.status, compact: true),
                  ],
                ),
                const SizedBox(height: 6),
                Row(
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        record.fixtureLabel,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 12.5,
                          fontWeight: FontWeight.w600,
                          letterSpacing: -0.2,
                          color: colors.ink,
                        ),
                      ),
                    ),
                    if (record.hasScore) ...<Widget>[
                      const SizedBox(width: 8),
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 6,
                          vertical: 2,
                        ),
                        decoration: BoxDecoration(
                          color: colors.surfaceMuted,
                          borderRadius: BorderRadius.circular(5),
                        ),
                        child: Text(
                          '${record.homeScore}–${record.awayScore}',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 9.5,
                            fontWeight: FontWeight.w700,
                            color: colors.ink,
                          ),
                        ),
                      ),
                    ],
                    if (onTap != null) ...<Widget>[
                      const SizedBox(width: 4),
                      Icon(
                        Icons.chevron_right_rounded,
                        size: 16,
                        color: colors.faint,
                      ),
                    ],
                  ],
                ),
                const SizedBox(height: 3),
                Row(
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        '${record.marketName} · ${record.outcomeLabel}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 10.5,
                          color: colors.muted,
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      Fmt.percent(record.probability),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 9.5,
                        fontWeight: FontWeight.w600,
                        color: colors.inkSoft,
                      ),
                    ),
                  ],
                ),
                if (record.actualOutcome != null) ...<Widget>[
                  const SizedBox(height: 3),
                  Text(
                    'Actual: ${record.actualOutcome}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 9.5,
                      color: colors.faint,
                    ),
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
