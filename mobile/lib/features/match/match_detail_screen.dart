import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/ai_review_card.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/auth_prompt.dart';
import '../../core/widgets/brand_band.dart';
import '../../core/widgets/pills.dart';
import '../../core/widgets/probability.dart';
import '../../core/widgets/market_info_button.dart';
import '../../core/widgets/membership_banner.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/sparkline.dart';
import '../../core/widgets/team_badge.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import '../builder/builder_screen.dart';

class MatchDetailScreen extends StatefulWidget {
  const MatchDetailScreen({super.key, required this.view});

  final FixtureView view;

  @override
  State<MatchDetailScreen> createState() => _MatchDetailScreenState();
}

class _MatchDetailScreenState extends State<MatchDetailScreen> {
  late FixtureView _view;

  @override
  void initState() {
    super.initState();
    _view = widget.view;
    _loadDetail();
  }

  Future<void> _loadDetail() async {
    final fresh = await AppScope.read(context)
        .loadFixtureDetail(widget.view.fixture.id);
    if (!mounted || fresh == null) {
      return;
    }
    setState(() => _view = fresh);
  }

  @override
  Widget build(BuildContext context) {
    final view = _view;
    final state = AppScope.of(context);
    final colors = context.colors;
    final pick = view.topPick;

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        body: CustomScrollView(
          slivers: <Widget>[
            SliverToBoxAdapter(
              child: _DetailHeader(
                view: view,
                saved: pick != null && state.isSaved(pick),
                onBack: () => Navigator.of(context).pop(),
                onSave: pick == null
                    ? null
                    : () => _toggleSaved(context, state, pick),
              ),
            ),
            SliverPadding(
              padding: EdgeInsets.fromLTRB(
                20,
                16,
                20,
                view.fixture.status.isFinished ? 28 : 110,
              ),
              sliver: SliverList.list(
                children: <Widget>[
                  if (view.fixture.status.isFinished &&
                      view.fixture.hasScore) ...<Widget>[
                    _ResultSummaryCard(view: view),
                    const SizedBox(height: 18),
                  ],
                  if (pick != null) _ModelLeanCard(pick: pick),
                  if (pick != null) const SizedBox(height: 18),
                  AiReviewPanel(
                    fixtureId: view.fixture.id,
                    initial: view.analysis,
                  ),
                  const SizedBox(height: 18),
                  if (!state.isPro) ...<Widget>[
                    const MembershipBanner(detail: true),
                    const SizedBox(height: 10),
                  ],
                  _SectionTitle(
                    title: view.fixture.status.isFinished
                        ? 'Full match result'
                        : 'Probability board',
                    trailing:
                        '${view.categories.length} markets · ${view.predictions.length} outcomes',
                  ),
                  const SizedBox(height: 4),
                  Text(
                    view.fixture.status.isFinished
                        ? 'How every published market call for this match settled.'
                        : 'Tap Add beside any market to build your slip. '
                              'Choosing another market swaps the selection for this match.',
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 10,
                      height: 1.45,
                      color: colors.muted,
                    ),
                  ),
                  const SizedBox(height: 10),
                  for (final category in view.categories)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 10),
                      child: _MarketBoard(view: view, category: category),
                    ),
                  if (pick != null) ...<Widget>[
                    const SizedBox(height: 8),
                    _SectionTitle(
                      title: 'Why the model leans this way',
                      trailing: state.dataMode == 'live'
                          ? 'v2.4 · synced'
                          : 'v2.4 · ${state.dataMode == 'cached' ? 'saved' : 'sample'}',
                    ),
                    const SizedBox(height: 10),
                    AppCard(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          Row(
                            children: <Widget>[
                              Container(
                                height: 30,
                                width: 30,
                                decoration: BoxDecoration(
                                  color: colors.brandSoft,
                                  borderRadius: BorderRadius.circular(9),
                                ),
                                child: Icon(
                                  Icons.auto_awesome_outlined,
                                  size: 15,
                                  color: colors.brand,
                                ),
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Text(
                                  pick.outcomeLabel,
                                  style: Theme.of(context).textTheme.titleSmall
                                      ?.copyWith(fontSize: 13.5),
                                ),
                              ),
                              ConfidencePill(pick.confidence, compact: true),
                            ],
                          ),
                          const SizedBox(height: 12),
                          Text(
                            pick.explanation,
                            style: Theme.of(context).textTheme.bodyMedium
                                ?.copyWith(
                                  fontSize: 13,
                                  height: 1.6,
                                  color: colors.inkSoft,
                                ),
                          ),
                          const SizedBox(height: 14),
                          Container(height: 1, color: colors.line),
                          const SizedBox(height: 12),
                          Row(
                            children: <Widget>[
                              Icon(
                                Icons.info_outline_rounded,
                                size: 13,
                                color: colors.faint,
                              ),
                              const SizedBox(width: 6),
                              Expanded(
                                child: Text(
                                  'Statistical model output, not a guarantee. '
                                  'Settlement excludes void outcomes.',
                                  style: TextStyle(
                                    fontFamily: AppTheme.bodyFamily,
                                    fontSize: 10,
                                    height: 1.4,
                                    color: colors.faint,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                  const SizedBox(height: 20),
                  _SectionTitle(
                    title: 'Form guide',
                    trailing: 'Last five matches',
                  ),
                  const SizedBox(height: 10),
                  _FormCard(view: view),
                  const SizedBox(height: 20),
                  _SectionTitle(
                    title: 'Head to head',
                    trailing: view.fixture.headToHead.isEmpty
                        ? 'No meetings'
                        : 'Last ${view.fixture.headToHead.length} meetings',
                  ),
                  const SizedBox(height: 10),
                  _HeadToHeadCard(view: view),
                  const SizedBox(height: 20),
                  _SectionTitle(title: 'Match information'),
                  const SizedBox(height: 10),
                  _MatchInfoCard(view: view),
                  const SizedBox(height: 18),
                  InfoBanner(
                    tone: InfoTone.amber,
                    icon: Icons.campaign_outlined,
                    message:
                        'Predictions are probabilistic. No result is certain. '
                        'If betting stops being fun, take a break — 18+.',
                  ),
                ],
              ),
            ),
          ],
        ),
        bottomNavigationBar: view.fixture.status.isFinished
            ? null
            : _DetailActionBar(view: view),
      ),
    );
  }
}

void _openBetSlip(BuildContext context) {
  ScaffoldMessenger.of(context).hideCurrentSnackBar();
  Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (routeContext) => BuilderScreen(
        onClose: () => Navigator.of(routeContext).pop(),
        onBrowse: () => Navigator.of(routeContext).pop(),
      ),
    ),
  );
}

void _addOrSwap(
  BuildContext context,
  AppState state,
  Fixture fixture,
  Prediction pick,
) {
  if (!pick.directBookable && !state.isSelected(pick)) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        const SnackBar(
          content: Text('This market is not available from the bookmaker.'),
          duration: Duration(milliseconds: 1800),
        ),
      );
    return;
  }
  if (state.connectionLost && !state.isSelected(pick)) {
    return;
  }
  if (!fixture.isOpenForPredictions) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        const SnackBar(
          content: Text('This match is starting. Picks are locked.'),
          duration: Duration(milliseconds: 1800),
        ),
      );
    return;
  }

  if (state.isSelected(pick)) {
    state.removeSelection(pick);
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        const SnackBar(
          content: Text('Removed from your slip'),
          duration: Duration(milliseconds: 1500),
        ),
      );
    return;
  }

  if (!state.isFixtureInSlip(fixture.id) &&
      state.selections.length >= state.maxSelections) {
    showPlanPrompt(
      context,
      message:
          'The ${state.isPro ? 'current' : 'free'} plan allows '
          '${state.maxSelections} slip selections. Upgrade to add more.',
    );
    return;
  }

  final replaced = state.selectMarket(fixture, pick);
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Text(
          replaced
              ? 'Market changed · ${pick.outcomeLabel} · ${state.selections.length} in slip'
              : '${pick.outcomeLabel} added · ${state.selections.length} in slip',
        ),
        action: SnackBarAction(
          label: 'View slip',
          onPressed: () => _openBetSlip(context),
        ),
        duration: const Duration(milliseconds: 2200),
      ),
    );
}

class _DetailHeader extends StatelessWidget {
  const _DetailHeader({
    required this.view,
    required this.saved,
    required this.onBack,
    required this.onSave,
  });

  final FixtureView view;
  final bool saved;
  final VoidCallback onBack;
  final VoidCallback? onSave;

  @override
  Widget build(BuildContext context) {
    final fixture = view.fixture;
    final topInset = MediaQuery.paddingOf(context).top;

    return BrandBand(
      radius: 28,
      flushTop: true,
      padding: EdgeInsets.fromLTRB(18, topInset + 10, 18, 22),
      child: Column(
        children: <Widget>[
          Row(
            children: <Widget>[
              _HeaderButton(
                icon: Icons.arrow_back_rounded,
                onTap: onBack,
                tooltip: 'Back',
              ),
              const Spacer(),
              _HeaderButton(
                icon: saved
                    ? Icons.bookmark_rounded
                    : Icons.bookmark_border_rounded,
                onTap: onSave,
                tooltip: 'Save prediction',
              ),
            ],
          ),
          const SizedBox(height: 18),
          Row(
            children: <Widget>[
              _GlassLabel(
                '${fixture.league.shortName} · ${fixture.round}'.toUpperCase(),
              ),
              const Spacer(),
              if (fixture.status.isLive)
                const LivePill()
              else
                _GlassLabel(
                  fixture.isToday
                      ? 'TODAY'
                      : Fmt.weekday(fixture.kickoff).toUpperCase(),
                ),
            ],
          ),
          const SizedBox(height: 22),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Expanded(
                child: _HeroTeam(
                  name: fixture.homeTeam.name,
                  shortName: fixture.homeTeam.shortName,
                  logoUrl: fixture.homeTeam.logoUrl,
                  subtitle: 'HOME',
                ),
              ),
              SizedBox(
                width: 92,
                child: Column(
                  children: <Widget>[
                    Text(
                      fixture.hasScore
                          ? '${fixture.homeScore} – ${fixture.awayScore}'
                          : Fmt.clock(fixture.kickoff),
                      style: TextStyle(
                        fontFamily: AppTheme.displayFamily,
                        fontSize: fixture.hasScore ? 24 : 20,
                        fontWeight: FontWeight.w700,
                        letterSpacing: -0.8,
                        height: 1,
                        color: const Color(0xFFF6F4EC),
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      fixture.status.isLive
                          ? '${fixture.liveClockLabel ?? 'LIVE'}'
                                '${fixture.remainingMinutes != null ? ' · ${fixture.remainingMinutes} MIN LEFT' : ''}'
                          : fixture.hasScore
                          ? fixture.status.label.toUpperCase()
                          : fixture.isToday
                          ? 'KICK-OFF TODAY'
                          : 'KICK-OFF',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 7.5,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 1,
                        color: fixture.status.isLive
                            ? const Color(0xFFF0B7B0)
                            : const Color(0xFFF6F4EC).withValues(alpha: 0.45),
                      ),
                    ),
                    if (fixture.status.isFinished &&
                        fixture.halfTimeScoreline != null) ...<Widget>[
                      const SizedBox(height: 4),
                      Text(
                        'HT ${fixture.halfTimeScoreline!}',
                        style: TextStyle(
                          fontFamily: AppTheme.monoFamily,
                          fontSize: 7.5,
                          fontWeight: FontWeight.w600,
                          letterSpacing: 0.8,
                          color: const Color(0xFFF6F4EC).withValues(
                            alpha: 0.42,
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              Expanded(
                child: _HeroTeam(
                  name: fixture.awayTeam.name,
                  shortName: fixture.awayTeam.shortName,
                  logoUrl: fixture.awayTeam.logoUrl,
                  subtitle: 'AWAY',
                ),
              ),
            ],
          ),
          const SizedBox(height: 22),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.06),
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: Colors.white.withValues(alpha: 0.08)),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                Icon(
                  Icons.place_outlined,
                  size: 12,
                  color: const Color(0xFFF6F4EC).withValues(alpha: 0.55),
                ),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    '${fixture.venue} · ${Fmt.longDate(fixture.kickoff)}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 10.5,
                      color: const Color(0xFFF6F4EC).withValues(alpha: 0.55),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _HeaderButton extends StatelessWidget {
  const _HeaderButton({required this.icon, this.onTap, this.tooltip});

  final IconData icon;
  final VoidCallback? onTap;
  final String? tooltip;

  @override
  Widget build(BuildContext context) {
    final button = Material(
      color: Colors.white.withValues(alpha: 0.08),
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          height: 38,
          width: 38,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: Colors.white.withValues(alpha: 0.12)),
          ),
          child: Icon(icon, size: 18, color: const Color(0xFFF6F4EC)),
        ),
      ),
    );
    if (tooltip == null) {
      return button;
    }
    return Tooltip(message: tooltip!, child: button);
  }
}

class _GlassLabel extends StatelessWidget {
  const _GlassLabel(this.label);

  final String label;

  @override
  Widget build(BuildContext context) {
    return Text(
      label,
      style: TextStyle(
        fontFamily: AppTheme.monoFamily,
        fontSize: 8.5,
        fontWeight: FontWeight.w600,
        letterSpacing: 0.9,
        color: const Color(0xFFF6F4EC).withValues(alpha: 0.52),
      ),
    );
  }
}

class _HeroTeam extends StatelessWidget {
  const _HeroTeam({
    required this.name,
    required this.shortName,
    required this.logoUrl,
    required this.subtitle,
  });

  final String name;
  final String shortName;
  final String? logoUrl;
  final String subtitle;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: <Widget>[
        TeamBadge(
          teamName: shortName,
          logoUrl: logoUrl,
          assetSlug: clubSlug(name),
          size: BadgeSize.xl,
        ),
        const SizedBox(height: 10),
        Text(
          name,
          maxLines: 2,
          textAlign: TextAlign.center,
          overflow: TextOverflow.ellipsis,
          style: TextStyle(
            fontFamily: AppTheme.bodyFamily,
            fontSize: 13,
            height: 1.2,
            fontWeight: FontWeight.w600,
            color: const Color(0xFFF6F4EC),
          ),
        ),
        const SizedBox(height: 4),
        Text(
          subtitle,
          style: TextStyle(
            fontFamily: AppTheme.monoFamily,
            fontSize: 7.5,
            fontWeight: FontWeight.w600,
            letterSpacing: 1.2,
            color: const Color(0xFFF6F4EC).withValues(alpha: 0.38),
          ),
        ),
      ],
    );
  }
}

class _ResultSummaryCard extends StatelessWidget {
  const _ResultSummaryCard({required this.view});

  final FixtureView view;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final fixture = view.fixture;
    final settled = view.predictions
        .where(
          (pick) =>
              pick.resultStatus != null &&
              pick.resultStatus != HistoryStatus.pending,
        )
        .toList();
    final won = settled
        .where((pick) => pick.resultStatus == HistoryStatus.won)
        .length;

    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      'FULL-TIME RESULT',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 9,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 1.1,
                        color: colors.muted,
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      fixture.resultLabel ?? fixture.status.label,
                      style: Theme.of(context).textTheme.headlineSmall
                          ?.copyWith(fontSize: 20, letterSpacing: -0.5),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      fixture.halfTimeScoreline == null
                          ? 'Final score after 90 minutes'
                          : 'Half-time ${fixture.halfTimeScoreline}',
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 10.5,
                        color: colors.muted,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: <Widget>[
                  Text(
                    '${fixture.homeScore} – ${fixture.awayScore}',
                    style: TextStyle(
                      fontFamily: AppTheme.displayFamily,
                      fontSize: 28,
                      height: 1,
                      fontWeight: FontWeight.w700,
                      letterSpacing: -1,
                      color: colors.ink,
                    ),
                  ),
                  const SizedBox(height: 5),
                  Text(
                    'FINAL SCORE',
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 7.5,
                      fontWeight: FontWeight.w600,
                      letterSpacing: 0.8,
                      color: colors.faint,
                    ),
                  ),
                ],
              ),
            ],
          ),
          if (settled.isNotEmpty) ...<Widget>[
            const SizedBox(height: 14),
            Container(height: 1, color: colors.line),
            const SizedBox(height: 12),
            Row(
              children: <Widget>[
                Text(
                  'MODEL CALLS SETTLED',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8,
                    fontWeight: FontWeight.w600,
                    letterSpacing: 0.8,
                    color: colors.muted,
                  ),
                ),
                const Spacer(),
                Text(
                  '$won / ${settled.length}',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                    color: colors.ink,
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _ModelLeanCard extends StatelessWidget {
  const _ModelLeanCard({required this.pick});

  final Prediction pick;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;
    final accent = switch (pick.confidence) {
      Confidence.high => colors.brand,
      Confidence.medium => colors.amber,
      Confidence.low => colors.muted,
    };

    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      'MODEL LEAN',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 9,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 1.1,
                        color: colors.muted,
                      ),
                    ),
                    const SizedBox(height: 7),
                    Text(
                      pick.outcomeLabel,
                      style: text.headlineSmall?.copyWith(
                        fontSize: 21,
                        letterSpacing: -0.6,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Row(
                      children: <Widget>[
                        Flexible(
                          child: Text(
                            pick.marketName,
                            style: text.bodySmall?.copyWith(color: colors.muted),
                          ),
                        ),
                        const SizedBox(width: 2),
                        MarketInfoButton(pick: pick),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 6,
                      runSpacing: 6,
                      children: <Widget>[
                        ConfidencePill(pick.confidence, compact: true),
                        if (pick.resultStatus != null)
                          StatusPill(pick.resultStatus!, compact: true),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              ProbabilityRing(
                value: pick.probability,
                size: 78,
                strokeWidth: 6,
                color: accent,
                label: 'model',
              ),
            ],
          ),
          const SizedBox(height: 16),
          Container(height: 1, color: colors.line),
          const SizedBox(height: 14),
          Row(
            children: <Widget>[
              _LeanMetric(
                label: 'Probability',
                value: Fmt.percent(pick.probability),
              ),
              if (pick.odds != null) ...<Widget>[
                _LeanDivider(color: colors.line),
                _LeanMetric(
                  label: 'Best odds',
                  value: pick.odds!.toStringAsFixed(2),
                ),
                if (pick.valueEdge != null) ...<Widget>[
                  _LeanDivider(color: colors.line),
                  _LeanMetric(
                    label: 'Edge',
                    value:
                        '${pick.valueEdge! > 0 ? '+' : ''}${pick.valueEdge!.toStringAsFixed(1)}%',
                    accent: pick.hasValue ? colors.brand : null,
                  ),
                ],
              ] else ...<Widget>[
                _LeanDivider(color: colors.line),
                _LeanMetric(
                  label: 'Confidence',
                  value: pick.confidence.label,
                  accent: colors.brand,
                ),
              ],
            ],
          ),
          const SizedBox(height: 14),
          ProbabilityMeter(value: pick.probability, color: accent),
        ],
      ),
    );
  }
}

class _LeanMetric extends StatelessWidget {
  const _LeanMetric({required this.label, required this.value, this.accent});

  final String label;
  final String value;
  final Color? accent;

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
              fontSize: 17,
              height: 1,
              fontWeight: FontWeight.w600,
              letterSpacing: -0.5,
              color: accent ?? colors.ink,
            ),
          ),
          const SizedBox(height: 5),
          Text(
            label.toUpperCase(),
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 8,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.8,
              color: colors.faint,
            ),
          ),
        ],
      ),
    );
  }
}

class _LeanDivider extends StatelessWidget {
  const _LeanDivider({required this.color});

  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 26,
      width: 1,
      margin: const EdgeInsets.symmetric(horizontal: 12),
      color: color,
    );
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle({required this.title, this.trailing});

  final String title;
  final String? trailing;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      children: <Widget>[
        Expanded(
          child: Text(
            title,
            style: Theme.of(context).textTheme.headlineSmall
                ?.copyWith(fontSize: 16, letterSpacing: -0.4),
          ),
        ),
        if (trailing != null)
          Text(
            trailing!,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 8,
              fontWeight: FontWeight.w500,
              color: colors.faint,
            ),
          ),
      ],
    );
  }
}

class _MarketBoard extends StatelessWidget {
  const _MarketBoard({required this.view, required this.category});

  final FixtureView view;
  final MarketCategory category;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;
    final state = AppScope.of(context);
    final picks = view.byCategory(category);

    return AppCard(
      padding: const EdgeInsets.all(15),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Expanded(
                child: Text(
                  category.label,
                  style: text.titleSmall?.copyWith(
                    fontSize: 12.5,
                    letterSpacing: -0.2,
                  ),
                ),
              ),
              Text(
                'PICK · PROB',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 7.5,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 0.8,
                  color: colors.faint,
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          for (var index = 0; index < picks.length; index++) ...<Widget>[
            if (index > 0) ...[
              const SizedBox(height: 12),
              Container(height: 1, color: colors.line.withValues(alpha: 0.7)),
              const SizedBox(height: 12),
            ] else
              const SizedBox(height: 8),
            _MarketRow(
              pick: picks[index],
              selected: state.isSelected(picks[index]),
              enabled:
                  view.fixture.isOpenForPredictions && !state.connectionLost,
              settled: view.fixture.status.isFinished,
              onTap: () =>
                  _addOrSwap(context, state, view.fixture, picks[index]),
            ),
          ],
        ],
      ),
    );
  }
}

class _MarketRow extends StatelessWidget {
  const _MarketRow({
    required this.pick,
    required this.selected,
    required this.enabled,
    required this.settled,
    required this.onTap,
  });

  final Prediction pick;
  final bool selected;
  final bool enabled;
  final bool settled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final accent = switch (pick.confidence) {
      Confidence.high => colors.brand,
      Confidence.medium => colors.amber,
      Confidence.low => colors.faint,
    };
    String? oddsLabel;
    if (pick.odds != null) {
      oddsLabel = 'Odds ${pick.odds!.toStringAsFixed(2)}';
      if (pick.valueEdge != null) {
        final sign = pick.valueEdge! > 0 ? '+' : '';
        oddsLabel =
            '$oddsLabel · $sign${pick.valueEdge!.toStringAsFixed(1)}%';
      }
    }

    return Row(
      children: <Widget>[
        SizedBox(
          width: 110,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Flexible(
                    child: Text(
                      pick.outcomeLabel,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 12.5,
                        height: 1.25,
                        fontWeight: pick.recommended
                            ? FontWeight.w700
                            : FontWeight.w500,
                        color: colors.ink,
                      ),
                    ),
                  ),
                  MarketInfoButton(pick: pick, size: 12),
                ],
              ),
              if (oddsLabel != null && !settled) ...<Widget>[
                const SizedBox(height: 2),
                Text(
                  oddsLabel,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8,
                    fontWeight: FontWeight.w600,
                    color: pick.hasValue ? colors.brand : colors.muted,
                  ),
                ),
              ],
              if (pick.actualOutcome != null) ...<Widget>[
                const SizedBox(height: 2),
                Text(
                  'Actual: ${pick.actualOutcome}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 8.5,
                    color: colors.muted,
                  ),
                ),
              ],
            ],
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: ProbabilityMeter(
            value: pick.probability,
            color: accent,
            height: 4,
          ),
        ),
        const SizedBox(width: 8),
        SizedBox(
          width: 40,
          child: Text(
            Fmt.percent(pick.probability),
            textAlign: TextAlign.right,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 11,
              height: 1.1,
              fontWeight: FontWeight.w600,
              color: colors.ink,
            ),
          ),
        ),
        const SizedBox(width: 7),
        if (settled && pick.resultStatus != null)
          StatusPill(pick.resultStatus!, compact: true)
        else if (!pick.directBookable && !selected)
          Text(
            'Manual only',
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 8.5,
              fontWeight: FontWeight.w600,
              color: colors.faint,
            ),
          )
        else
          _MarketAddButton(
            key: ValueKey<String>('market-add-${pick.id}'),
            selected: selected,
            enabled: enabled && (pick.directBookable || selected),
            onTap: onTap,
          ),
      ],
    );
  }
}

class _MarketAddButton extends StatelessWidget {
  const _MarketAddButton({
    super.key,
    required this.selected,
    required this.onTap,
    this.enabled = true,
  });

  final bool selected;
  final bool enabled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final foreground = enabled
        ? (selected ? colors.onBrand : colors.brand)
        : colors.faint;

    return Semantics(
      button: enabled,
      enabled: enabled,
      label: !enabled
          ? 'Add is locked'
          : selected
          ? 'Remove this market from the slip'
          : 'Add this market to the slip',
      child: Material(
        color: !enabled
            ? colors.surfaceMuted
            : (selected ? colors.brand : colors.brandSoft),
        borderRadius: BorderRadius.circular(8),
        child: InkWell(
          onTap: enabled ? onTap : null,
          borderRadius: BorderRadius.circular(8),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(8),
              border: Border.all(
                color: !enabled
                    ? colors.line
                    : (selected
                          ? colors.brand
                          : colors.brand.withValues(alpha: 0.25)),
              ),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                Icon(
                  !enabled
                      ? Icons.lock_outline_rounded
                      : (selected ? Icons.check_rounded : Icons.add_rounded),
                  size: 13,
                  color: foreground,
                ),
                const SizedBox(width: 3),
                Text(
                  !enabled ? 'Locked' : (selected ? 'Added' : 'Add'),
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9.5,
                    height: 1.1,
                    fontWeight: FontWeight.w700,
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

class _FormCard extends StatelessWidget {
  const _FormCard({required this.view});

  final FixtureView view;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return AppCard(
      padding: const EdgeInsets.all(15),
      child: Column(
        children: <Widget>[
          _FormRow(team: view.fixture.homeTeam),
          const SizedBox(height: 13),
          Container(height: 1, color: colors.line),
          const SizedBox(height: 13),
          _FormRow(team: view.fixture.awayTeam),
        ],
      ),
    );
  }
}

class _FormRow extends StatelessWidget {
  const _FormRow({required this.team});

  final Team team;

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
        const SizedBox(width: 10),
        Expanded(
          child: Text(
            team.name,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: colors.ink,
            ),
          ),
        ),
        FormGuide(form: team.form),
      ],
    );
  }
}

class _HeadToHeadCard extends StatelessWidget {
  const _HeadToHeadCard({required this.view});

  final FixtureView view;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final meetings = view.fixture.headToHead;
    final hasPrevious =
        view.fixture.previousHome != null || view.fixture.previousAway != null;

    if (meetings.isEmpty && !hasPrevious) {
      return AppCard(
        padding: const EdgeInsets.all(16),
        child: Text(
          'No previous meetings in the dataset yet.',
          textAlign: TextAlign.center,
          style: TextStyle(
            fontFamily: AppTheme.bodyFamily,
            fontSize: 11,
            color: colors.muted,
          ),
        ),
      );
    }

    var homeWins = 0;
    var draws = 0;
    var awayWins = 0;

    for (final meeting in meetings) {
      if (meeting.homeScore == meeting.awayScore) {
        draws++;
        continue;
      }

      final homeScoredMore = meeting.homeScore > meeting.awayScore;
      if (homeScoredMore == meeting.homeIsCurrentHome) {
        homeWins++;
      } else {
        awayWins++;
      }
    }

    final total = meetings.length;
    final previousRows = <(String, String, PreviousMatch?)>[
      ('Home', view.fixture.homeTeam.shortName, view.fixture.previousHome),
      ('Away', view.fixture.awayTeam.shortName, view.fixture.previousAway),
    ];

    Color resultColor(String? result) => switch (result) {
      'W' => colors.brand,
      'D' => colors.amber,
      'L' => colors.rose,
      _ => colors.muted,
    };

    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        children: <Widget>[
          if (meetings.isNotEmpty) ...<Widget>[
            Row(
              children: <Widget>[
                _H2HStat(
                  value: '$homeWins',
                  label: '${view.fixture.homeTeam.shortName} wins',
                  color: colors.brand,
                ),
                _H2HStat(
                  value: '$draws',
                  label: 'Draws',
                  color: colors.muted,
                  alignCenter: true,
                ),
                _H2HStat(
                  value: '$awayWins',
                  label: '${view.fixture.awayTeam.shortName} wins',
                  color: colors.sky,
                  alignEnd: true,
                ),
              ],
            ),
            const SizedBox(height: 14),
            ClipRRect(
              borderRadius: BorderRadius.circular(4),
              child: SizedBox(
                height: 6,
                child: Row(
                  children: <Widget>[
                    Expanded(
                      flex: (homeWins / total * 100).round(),
                      child: ColoredBox(color: colors.brand),
                    ),
                    Expanded(
                      flex: (draws / total * 100).round(),
                      child: ColoredBox(color: colors.lineStrong),
                    ),
                    Expanded(
                      flex: (awayWins / total * 100).round(),
                      child: ColoredBox(color: colors.sky),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 14),
            for (final meeting in meetings.take(5)) ...<Widget>[
              Row(
                children: <Widget>[
                  SizedBox(
                    width: 48,
                    child: Text(
                      Fmt.shortDate(meeting.kickoff),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8,
                        color: colors.faint,
                      ),
                    ),
                  ),
                  Expanded(
                    child: Text(
                      '${meeting.homeTeam} vs ${meeting.awayTeam}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 9.5,
                        color: colors.muted,
                      ),
                    ),
                  ),
                  const SizedBox(width: 6),
                  Text(
                    '${meeting.homeScore}–${meeting.awayScore}',
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 9.5,
                      fontWeight: FontWeight.w700,
                      color: colors.inkSoft,
                    ),
                  ),
                ],
              ),
              if (meeting != meetings.take(5).last)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 6),
                  child: Divider(height: 1, color: colors.line),
                ),
            ],
            const SizedBox(height: 10),
            Text(
              'Across $total competitive meetings in the dataset.',
              style: TextStyle(
                fontFamily: AppTheme.bodyFamily,
                fontSize: 10,
                color: colors.faint,
              ),
            ),
          ],
          if (hasPrevious) ...<Widget>[
            if (meetings.isNotEmpty) ...<Widget>[
              const SizedBox(height: 12),
              Divider(height: 1, color: colors.line),
            ],
            const SizedBox(height: 12),
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                'LAST MATCH PLAYED',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 8,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 0.8,
                  color: colors.muted,
                ),
              ),
            ),
            const SizedBox(height: 8),
            for (final (side, team, match) in previousRows)
              if (match != null) ...<Widget>[
                Row(
                  children: <Widget>[
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          Text(
                            '${match.homeTeam} vs ${match.awayTeam}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 10,
                              fontWeight: FontWeight.w600,
                              color: colors.inkSoft,
                            ),
                          ),
                          const SizedBox(height: 1),
                          Text(
                            '${Fmt.shortDate(match.kickoff)} · $side club ($team)',
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 8.5,
                              color: colors.faint,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      '${match.homeScore}–${match.awayScore}',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 10,
                        fontWeight: FontWeight.w700,
                        color: colors.ink,
                      ),
                    ),
                    if (match.result != null) ...<Widget>[
                      const SizedBox(width: 6),
                      Container(
                        height: 18,
                        width: 18,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          color: resultColor(match.result)
                              .withValues(alpha: 0.14),
                          borderRadius: BorderRadius.circular(4),
                        ),
                        child: Text(
                          match.result!,
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 9,
                            fontWeight: FontWeight.w700,
                            color: resultColor(match.result),
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
                const SizedBox(height: 8),
              ],
          ],
        ],
      ),
    );
  }
}

class _H2HStat extends StatelessWidget {
  const _H2HStat({
    required this.value,
    required this.label,
    required this.color,
    this.alignCenter = false,
    this.alignEnd = false,
  });

  final String value;
  final String label;
  final Color color;
  final bool alignCenter;
  final bool alignEnd;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Expanded(
      child: Column(
        crossAxisAlignment: alignCenter
            ? CrossAxisAlignment.center
            : alignEnd
            ? CrossAxisAlignment.end
            : CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            value,
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 20,
              height: 1,
              fontWeight: FontWeight.w700,
              color: color,
            ),
          ),
          const SizedBox(height: 5),
          Text(
            label.toUpperCase(),
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 7.5,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.4,
              color: colors.faint,
            ),
          ),
        ],
      ),
    );
  }
}

class _MatchInfoCard extends StatelessWidget {
  const _MatchInfoCard({required this.view});

  final FixtureView view;

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final fixture = view.fixture;
    final rows = <(String, String)>[
      ('Competition', fixture.league.name),
      ('Round', fixture.round),
      (
        'Kick-off',
        '${Fmt.shortDate(fixture.kickoff)} · ${Fmt.clock(fixture.kickoff)}',
      ),
      ('Venue', fixture.venue),
      ('Model', 'Betly v2.4 · ${view.predictions.length} markets'),
      (
        'Data',
        state.dataMode == 'live'
            ? 'Live Betly snapshot'
            : state.dataMode == 'cached'
            ? 'Saved offline snapshot'
            : 'Demo dataset · not live',
      ),
    ];

    return AppCard(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      child: Column(
        children: <Widget>[
          for (var index = 0; index < rows.length; index++) ...<Widget>[
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  SizedBox(
                    width: 92,
                    child: Text(
                      rows[index].$1.toUpperCase(),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.7,
                        color: colors.faint,
                      ),
                    ),
                  ),
                  Expanded(
                    child: Text(
                      rows[index].$2,
                      textAlign: TextAlign.right,
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 12,
                        height: 1.35,
                        fontWeight: FontWeight.w500,
                        color: colors.inkSoft,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            if (index < rows.length - 1)
              Container(height: 1, color: colors.line),
          ],
        ],
      ),
    );
  }
}

class _DetailActionBar extends StatelessWidget {
  const _DetailActionBar({required this.view});

  final FixtureView view;

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final pick = view.topPick;
    final inSlip = pick != null && state.isSelected(pick);
    final open = view.fixture.isOpenForPredictions;
    final addLockedOffline = state.connectionLost && !inSlip;
    final canAct = pick != null && open && !addLockedOffline;

    return Container(
      decoration: BoxDecoration(
        color: colors.surface,
        border: Border(top: BorderSide(color: colors.line)),
      ),
      child: SafeArea(
        top: false,
        minimum: const EdgeInsets.fromLTRB(16, 11, 16, 11),
        child: Row(
          children: <Widget>[
            Expanded(
              child: FilledButton.icon(
                onPressed: canAct
                    ? () => _addOrSwap(context, state, view.fixture, pick)
                    : null,
                style: inSlip
                    ? FilledButton.styleFrom(
                        backgroundColor: colors.brandSoft,
                        foregroundColor: colors.brand,
                      )
                    : null,
                icon: Icon(
                  !open || addLockedOffline
                      ? Icons.lock_outline_rounded
                      : (inSlip ? Icons.check_rounded : Icons.add_rounded),
                  size: 18,
                ),
                label: Text(
                  !open
                      ? 'Kick-off too close · picks locked'
                      : addLockedOffline
                      ? 'Offline · Add locked'
                      : (inSlip ? 'In your slip · Remove' : 'Add to slip'),
                ),
              ),
            ),
            const SizedBox(width: 10),
            Container(
              height: 52,
              width: 52,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: colors.lineStrong),
              ),
              child: IconButton(
                onPressed: pick == null
                    ? null
                    : () => _toggleSaved(context, state, pick),
                icon: Icon(
                  pick != null && state.isSaved(pick)
                      ? Icons.bookmark_rounded
                      : Icons.bookmark_border_rounded,
                  color: pick != null && state.isSaved(pick)
                      ? colors.brand
                      : colors.inkSoft,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

Future<void> _toggleSaved(
  BuildContext context,
  AppState state,
  Prediction prediction,
) async {
  if (!state.isSignedIn) {
    await showSignInPrompt(
      context,
      message: 'Sign in to save predictions to your personal record.',
    );
    return;
  }
  try {
    await state.toggleSaved(prediction);
    if (!context.mounted) {
      return;
    }
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            state.isSaved(prediction)
                ? 'Saved to your predictions'
                : 'Removed from saved',
          ),
          duration: const Duration(milliseconds: 1500),
        ),
      );
  } on Object catch (error) {
    if (context.mounted) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text('$error')));
    }
  }
}
