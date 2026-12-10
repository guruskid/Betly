import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/fixture_crests.dart';
import '../../core/widgets/brand_band.dart';
import '../../core/widgets/pills.dart';
import '../../core/widgets/probability.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import 'create_slip_screen.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';

class BuilderScreen extends StatefulWidget {
  const BuilderScreen({super.key, this.onClose, this.onBrowse});

  final VoidCallback? onClose;
  final VoidCallback? onBrowse;

  @override
  State<BuilderScreen> createState() => _BuilderScreenState();
}

class _BuilderScreenState extends State<BuilderScreen> {
  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final selections = state.selections;

    return Scaffold(
      body: SafeArea(
        child: CustomScrollView(
          slivers: <Widget>[
            SliverToBoxAdapter(
              child: Column(
                children: <Widget>[
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
                    child: Row(
                      children: <Widget>[
                        if (widget.onClose != null)
                          HeaderIconButton(
                            icon: Icons.arrow_back_rounded,
                            tooltip: 'Back',
                            onTap: widget.onClose,
                          ),
                        const Spacer(),
                        if (selections.isNotEmpty)
                          HeaderIconButton(
                            icon: Icons.delete_sweep_outlined,
                            tooltip: 'Clear slip',
                            onTap: () => _confirmClear(context, state),
                          ),
                      ],
                    ),
                  ),
                  ScreenHeader(
                    eyebrow: 'Your selections',
                    title: 'Bet slip',
                    subtitle: selections.isEmpty
                        ? 'One market per fixture. Combined with transparent pricing.'
                        : '${selections.length} selection${selections.length == 1 ? '' : 's'} · combined probability below',
                    padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                  ),
                ],
              ),
            ),
            if (selections.isEmpty)
              SliverFillRemaining(
                hasScrollBody: false,
                child: _EmptySlip(onBrowse: widget.onBrowse),
              )
            else ...<Widget>[
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                  child: BrandBand(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Row(
                          children: <Widget>[
                            Text(
                              'COMBINED PROBABILITY',
                              style: TextStyle(
                                fontFamily: AppTheme.monoFamily,
                                fontSize: 8,
                                fontWeight: FontWeight.w600,
                                letterSpacing: 1,
                                color: const Color(0xFFF6F4EC)
                                    .withValues(alpha: 0.52),
                              ),
                            ),
                            const Spacer(),
                            Text(
                              '${selections.length} PICKS',
                              style: TextStyle(
                                fontFamily: AppTheme.monoFamily,
                                fontSize: 8,
                                fontWeight: FontWeight.w600,
                                letterSpacing: 1,
                                color: const Color(0xFFE4C98F),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 6),
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: <Widget>[
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: <Widget>[
                                  Row(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.baseline,
                                    textBaseline: TextBaseline.alphabetic,
                                    children: <Widget>[
                                      Text(
                                        state.combinedProbability
                                            .toStringAsFixed(1),
                                        style: TextStyle(
                                          fontFamily: AppTheme.displayFamily,
                                          fontSize: 30,
                                          height: 0.95,
                                          fontWeight: FontWeight.w700,
                                          letterSpacing: -1.4,
                                          color: const Color(0xFFF6F4EC),
                                        ),
                                      ),
                                      Text(
                                        '%',
                                        style: TextStyle(
                                          fontFamily: AppTheme.monoFamily,
                                          fontSize: 10,
                                          fontWeight: FontWeight.w600,
                                          color: const Color(0xFFF6F4EC)
                                              .withValues(alpha: 0.65),
                                        ),
                                      ),
                                      const SizedBox(width: 8),
                                      Text(
                                        '1 in ${_oneIn(state.combinedProbability)}',
                                        style: TextStyle(
                                          fontFamily: AppTheme.monoFamily,
                                          fontSize: 8.5,
                                          fontWeight: FontWeight.w500,
                                          color: const Color(0xFFF6F4EC)
                                              .withValues(alpha: 0.48),
                                        ),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    '${selections.length} selections · '
                                    '${(selections.map((item) => item.probability).reduce((a, b) => a + b) / selections.length).toStringAsFixed(1)}% average',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                      fontFamily: AppTheme.bodyFamily,
                                      fontSize: 9.5,
                                      color: const Color(0xFFF6F4EC)
                                          .withValues(alpha: 0.55),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(width: 10),
                            BrandButton(
                              label: 'Create slip',
                              icon: Icons.arrow_outward_rounded,
                              onPressed: () => _openCheckout(context),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 22, 20, 0),
                  child: SectionHeader(
                    title: 'Selections',
                    subtitle: 'One market per fixture · tap × to remove',
                  ),
                ),
              ),
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                sliver: SliverList.separated(
                  itemCount: selections.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 9),
                  itemBuilder: (context, index) {
                    final selection = selections[index];
                    return _SelectionCard(
                      selection: selection,
                      onRemove: () =>
                          state.removeSelection(selection.prediction),
                    );
                  },
                ),
              ),
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 18, 20, 0),
                  child: AppCard(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Row(
                          children: <Widget>[
                            Icon(
                              Icons.calculate_outlined,
                              size: 15,
                              color: colors.brand,
                            ),
                            const SizedBox(width: 7),
                            Text(
                              'How this slip is calculated',
                              style: Theme.of(context).textTheme.titleSmall
                                  ?.copyWith(fontSize: 12.5),
                            ),
                          ],
                        ),
                        const SizedBox(height: 9),
                        Text(
                          'Each percentage is an independent model probability. '
                          'Multiplying them gives ${state.combinedProbability.toStringAsFixed(1)}%. '
                          'Choose a bookmaker after reviewing the selections. '
                          'Enter your stake only on the bookmaker’s own website.',
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 11.5,
                            height: 1.55,
                            color: colors.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              const SliverToBoxAdapter(
                child: Padding(
                  padding: EdgeInsets.fromLTRB(20, 12, 20, 0),
                  child: InfoBanner(
                    icon: Icons.shield_outlined,
                    message:
                        'A booking code is shown only when an authorised bookmaker '
                        'API confirms it. This demo never invents one.',
                  ),
                ),
              ),
              const SliverToBoxAdapter(child: SizedBox(height: 40)),
            ],
          ],
        ),
      ),
    );
  }

  void _openCheckout(BuildContext context) {
    Navigator.of(
      context,
    ).push(MaterialPageRoute<void>(builder: (_) => const CreateSlipScreen()));
  }

  int _oneIn(double probability) {
    if (probability <= 0) {
      return 0;
    }
    return (100 / probability).round();
  }

  Future<void> _confirmClear(BuildContext context, AppState state) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) {
        return AlertDialog(
          title: const Text('Clear slip?'),
          content: const Text(
            'This removes every selection from the builder. Saved predictions '
            'are not affected.',
          ),
          actions: <Widget>[
            TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: const Text('Keep'),
            ),
            FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: const Text('Clear'),
            ),
          ],
        );
      },
    );
    if (confirmed ?? false) {
      state.clearBuilder();
    }
  }
}

class _EmptySlip extends StatelessWidget {
  const _EmptySlip({this.onBrowse});

  final VoidCallback? onBrowse;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 28),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: <Widget>[
          Container(
            height: 52,
            width: 52,
            decoration: BoxDecoration(
              color: colors.brandSoft,
              borderRadius: BorderRadius.circular(15),
            ),
            child: Icon(Icons.layers_outlined, size: 22, color: colors.brand),
          ),
          const SizedBox(height: 14),
          Text('Your slip is empty', style: text.titleMedium),
          const SizedBox(height: 6),
          Text(
            'Pick a match, add one of its model picks, then choose a bookmaker.',
            textAlign: TextAlign.center,
            style: text.bodySmall?.copyWith(
              fontSize: 11.5,
              height: 1.5,
              color: colors.muted,
            ),
          ),
          const SizedBox(height: 18),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            decoration: BoxDecoration(
              color: colors.surfaceMuted,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: colors.line),
            ),
            child: Column(
              children: <Widget>[
                for (var index = 0; index < 3; index++) ...<Widget>[
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 5),
                    child: Row(
                      children: <Widget>[
                        Container(
                          height: 20,
                          width: 20,
                          alignment: Alignment.center,
                          decoration: BoxDecoration(
                            color: colors.brandSoft,
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: Text(
                            '${index + 1}',
                            style: TextStyle(
                              fontFamily: AppTheme.monoFamily,
                              fontSize: 8.5,
                              fontWeight: FontWeight.w600,
                              color: colors.brand,
                            ),
                          ),
                        ),
                        const SizedBox(width: 9),
                        Expanded(
                          child: Text(
                            <String>[
                              'Choose a match',
                              'Add a prediction',
                              'Choose a bookmaker',
                            ][index],
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 11.5,
                              color: colors.inkSoft,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                  if (index < 2)
                    Divider(
                      height: 1,
                      color: colors.line.withValues(alpha: 0.7),
                    ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 18),
          FilledButton(
            onPressed: onBrowse,
            child: const Text('Browse fixtures'),
          ),
        ],
      ),
    );
  }
}

class _SelectionCard extends StatelessWidget {
  const _SelectionCard({required this.selection, required this.onRemove});

  final BuilderSelection selection;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final pick = selection.prediction;
    final fixture = selection.fixture;
    final accent = switch (pick.confidence) {
      Confidence.high => colors.brand,
      Confidence.medium => colors.amber,
      Confidence.low => colors.muted,
    };

    return AppCard(
      padding: const EdgeInsets.fromLTRB(13, 10, 8, 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Text(
                      '${fixture.league.shortName} · ${Fmt.clock(fixture.kickoff)}',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8.5,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.7,
                        color: colors.muted,
                      ),
                    ),
                    const SizedBox(width: 8),
                    ConfidencePill(pick.confidence, compact: true),
                  ],
                ),
                const SizedBox(height: 7),
                Row(
                  children: <Widget>[
                    FixtureCrests(fixture: fixture),
                    const SizedBox(width: 7),
                    Expanded(
                      child: Text(
                        fixture.label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 13,
                          fontWeight: FontWeight.w600,
                          letterSpacing: -0.2,
                          color: colors.ink,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 3),
                Text(
                  '${pick.marketName} · ${pick.outcomeLabel}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 11,
                    color: colors.muted,
                  ),
                ),
                const SizedBox(height: 9),
                Row(
                  children: <Widget>[
                    SizedBox(
                      width: 52,
                      child: Text(
                        Fmt.percent(pick.probability),
                        style: TextStyle(
                          fontFamily: AppTheme.monoFamily,
                          fontSize: 10,
                          fontWeight: FontWeight.w600,
                          color: accent,
                        ),
                      ),
                    ),
                    Expanded(
                      child: ProbabilityMeter(
                        value: pick.probability,
                        color: accent,
                        height: 4,
                        animate: false,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          IconButton(
            onPressed: onRemove,
            tooltip: 'Remove selection',
            icon: Icon(Icons.close_rounded, size: 16, color: colors.faint),
          ),
        ],
      ),
    );
  }
}
