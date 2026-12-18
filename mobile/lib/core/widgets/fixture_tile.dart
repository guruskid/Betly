import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../../state/app_state.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';
import '../utils/formatters.dart';
import 'app_card.dart';
import 'pills.dart';
import 'probability.dart';
import 'team_badge.dart';

class FixtureTile extends StatelessWidget {
  const FixtureTile({
    super.key,
    required this.view,
    this.onTap,
    this.onAdd,
    this.inSlip = false,
    this.showStatus = true,
    this.showDay = true,
    this.pick,
  });

  final FixtureView view;

  /// Overrides the default best pick, so a market filter can show the
  /// prediction for the chosen market instead of the overall top call.
  final Prediction? pick;
  final VoidCallback? onTap;
  final VoidCallback? onAdd;
  final bool inSlip;
  final bool showStatus;
  final bool showDay;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;
    final offline = AppScope.of(context).connectionLost;
    final fixture = view.fixture;
    final pick = this.pick ?? view.topPick;
    final showScore =
        fixture.hasScore &&
        (fixture.status.isLive || fixture.status.isFinished);
    final confidenceColor = pick == null
        ? colors.muted
        : switch (pick.confidence) {
            Confidence.high => colors.brand,
            Confidence.medium => colors.amber,
            Confidence.low => colors.muted,
          };

    return AppCard(
      onTap: onTap,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 13),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Text(
                fixture.league.shortName,
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 9,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 0.8,
                  color: colors.muted,
                ),
              ),
              if (showDay) ...<Widget>[
                const SizedBox(width: 6),
                Container(
                  height: 2.5,
                  width: 2.5,
                  decoration: BoxDecoration(
                    color: colors.faint,
                    shape: BoxShape.circle,
                  ),
                ),
                const SizedBox(width: 6),
                Text(
                  fixture.isToday ? 'Today' : Fmt.weekday(fixture.kickoff),
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 9,
                    fontWeight: FontWeight.w500,
                    letterSpacing: 0.3,
                    color: colors.faint,
                  ),
                ),
              ],
              if (view.hasAnalysis) ...<Widget>[
                const SizedBox(width: 6),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 5,
                    vertical: 2,
                  ),
                  decoration: BoxDecoration(
                    color: colors.brandSoft,
                    borderRadius: BorderRadius.circular(5),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      Icon(
                        Icons.auto_awesome_outlined,
                        size: 8,
                        color: colors.brand,
                      ),
                      const SizedBox(width: 2),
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
              ],
              const Spacer(),
              if (showStatus && fixture.status.isLive)
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    LivePill(label: fixture.liveClockLabel ?? 'Live'),
                    if (fixture.remainingMinutes != null) ...<Widget>[
                      const SizedBox(width: 5),
                      Text(
                        "${fixture.remainingMinutes}' left",
                        style: TextStyle(
                          fontFamily: AppTheme.monoFamily,
                          fontSize: 8.5,
                          fontWeight: FontWeight.w600,
                          color: colors.rose,
                        ),
                      ),
                    ],
                  ],
                )
              else if (showStatus && fixture.status.isFinished)
                Text(
                  'FT',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 10,
                    fontWeight: FontWeight.w600,
                    letterSpacing: 0.2,
                    color: colors.inkSoft,
                  ),
                )
              else
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: <Widget>[
                    Text(
                      Fmt.clock(fixture.kickoff),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 10,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.2,
                        color: colors.inkSoft,
                      ),
                    ),
                    const SizedBox(height: 1),
                    Text(
                      Fmt.relativeToNow(fixture.kickoff),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8,
                        fontWeight: FontWeight.w500,
                        color: colors.faint,
                      ),
                    ),
                  ],
                ),
              if (onAdd != null) ...<Widget>[
                const SizedBox(width: 8),
                _SlipAddButton(added: inSlip, locked: offline, onTap: onAdd),
              ],
            ],
          ),
          const SizedBox(height: 11),
          Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: <Widget>[
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    _TeamLine(
                      team: fixture.homeTeam,
                      score: showScore ? fixture.homeScore : null,
                    ),
                    const SizedBox(height: 7),
                    _TeamLine(
                      team: fixture.awayTeam,
                      score: showScore ? fixture.awayScore : null,
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 14),
              SizedBox(
                width: 88,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: <Widget>[
                    if (pick != null) ...<Widget>[
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.baseline,
                        textBaseline: TextBaseline.alphabetic,
                        children: <Widget>[
                          Text(
                            pick.probability.toStringAsFixed(0),
                            style: TextStyle(
                              fontFamily: AppTheme.displayFamily,
                              fontSize: 21,
                              height: 1,
                              fontWeight: FontWeight.w700,
                              letterSpacing: -0.8,
                              color: confidenceColor,
                            ),
                          ),
                          Text(
                            '%',
                            style: TextStyle(
                              fontFamily: AppTheme.monoFamily,
                              fontSize: 9,
                              fontWeight: FontWeight.w600,
                              color: confidenceColor.withValues(alpha: 0.75),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 3),
                      Text(
                        _compactPick(pick, fixture),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        textAlign: TextAlign.right,
                        style: text.bodySmall?.copyWith(
                          fontSize: 10.5,
                          fontWeight: FontWeight.w600,
                          color: colors.inkSoft,
                          letterSpacing: 0,
                        ),
                      ),
                      if (pick.odds != null) ...<Widget>[
                        const SizedBox(height: 2),
                        Text(
                          _pickOddsLine(pick),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          textAlign: TextAlign.right,
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 8,
                            fontWeight: FontWeight.w600,
                            color: pick.hasValue ? colors.brand : colors.muted,
                          ),
                        ),
                      ],
                      const SizedBox(height: 7),
                      ProbabilityMeter(
                        value: pick.probability,
                        color: confidenceColor,
                        height: 4,
                      ),
                    ] else
                      Text(
                        'Awaiting model',
                        style: text.bodySmall?.copyWith(color: colors.faint),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

String _pickOddsLine(Prediction pick) {
  final odds = pick.odds == null ? '' : 'Odds ${pick.odds!.toStringAsFixed(2)}';
  if (pick.valueEdge == null) {
    return odds;
  }
  final sign = pick.valueEdge! > 0 ? '+' : '';
  return '$odds · $sign${pick.valueEdge!.toStringAsFixed(1)}%';
}

String _compactPick(Prediction pick, Fixture fixture) {
  var outcome = pick.outcomeLabel;

  if (pick.marketCode.startsWith('over_under_')) {
    final line = pick.marketCode.split('_').skip(2).join('.');
    final side = outcome.toLowerCase().startsWith('over') ? 'Over' : 'Under';
    return 'O/U $line · $side';
  }
  if (pick.marketCode == 'btts') {
    final lower = outcome.toLowerCase();
    return 'BTTS · ${lower.contains('no') ? 'No' : 'Yes'}';
  }
  if (pick.marketCode == 'correct_score') {
    return 'CS · $outcome';
  }
  outcome = outcome.replaceAll(' at Half-time', '');

  for (final team in <Team>[fixture.homeTeam, fixture.awayTeam]) {
    if (outcome.startsWith(team.name)) {
      outcome = outcome.replaceFirst(team.name, team.shortName);
    }
  }

  return '${pick.shortMarketName} · $outcome';
}

class _SlipAddButton extends StatelessWidget {
  const _SlipAddButton({required this.added, this.locked = false, this.onTap});

  final bool added;
  final bool locked;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final disabled = locked && !added;
    final foreground = disabled ? colors.faint : colors.brand;
    return Semantics(
      button: !disabled,
      enabled: !disabled,
      label: disabled
          ? 'Add is locked while offline'
          : added
          ? 'Added to slip'
          : 'Add to slip',
      child: Material(
        color: disabled ? colors.surfaceMuted : colors.brandSoft,
        borderRadius: BorderRadius.circular(8),
        child: InkWell(
          onTap: added || disabled ? null : onTap,
          borderRadius: BorderRadius.circular(8),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 4),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(8),
              border: Border.all(
                color: disabled
                    ? colors.line
                    : colors.brand.withValues(alpha: added ? 0.4 : 0.22),
              ),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                Icon(
                  added
                      ? Icons.check_rounded
                      : (locked
                            ? Icons.lock_outline_rounded
                            : Icons.add_rounded),
                  size: 11,
                  color: foreground,
                ),
                const SizedBox(width: 3),
                Text(
                  added ? 'Added' : 'Add',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9.5,
                    height: 1.1,
                    fontWeight: FontWeight.w600,
                    color: foreground,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _TeamLine extends StatelessWidget {
  const _TeamLine({required this.team, this.score});

  final Team team;
  final int? score;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      children: <Widget>[
        TeamBadge(
          teamName: team.shortName,
          logoUrl: team.logoUrl,
          assetSlug: clubSlug(team.name),
          size: BadgeSize.xs,
        ),
        const SizedBox(width: 8),
        Flexible(
          child: Text(
            team.name,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 13.5,
              height: 1.1,
              fontWeight: FontWeight.w600,
              letterSpacing: -0.2,
              color: colors.ink,
            ),
          ),
        ),
        if (score != null) ...<Widget>[
          const SizedBox(width: 8),
          Text(
            '$score',
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 15,
              height: 1,
              fontWeight: FontWeight.w700,
              color: colors.ink,
            ),
          ),
        ],
      ],
    );
  }
}
