import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/auth_prompt.dart';
import '../../core/widgets/bookmaker_option.dart';
import '../../core/widgets/filter_chip.dart';
import '../../core/widgets/fixture_crests.dart';
import '../../core/widgets/market_info_button.dart';
import '../../core/widgets/brand_band.dart';
import '../../core/widgets/pills.dart';
import '../../core/widgets/probability.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import 'create_slip_screen.dart';
import '../../data/app_exception.dart';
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
  static const List<double> _autoPickTargets = <double>[2, 5, 10, 20];

  int _tabIndex = 0;
  double _autoPickTarget = 2;
  String _autoPickDateFilter = 'today';
  bool _autoPicking = false;
  AutoPickResult? _autoPickResult;
  String? _autoPickError;
  int? _celebratedSlipId;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        return;
      }
      AppScope.read(context).loadSlips(force: true);
    });
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final selections = state.selections;
    final isBetSlipTab = _tabIndex == 0;
    final isAutoPickTab = _tabIndex == 1;
    final isHistoryTab = _tabIndex == 2;
    final pendingCelebration = state.pendingCelebration;

    if (pendingCelebration != null && _celebratedSlipId != pendingCelebration.id) {
      _celebratedSlipId = pendingCelebration.id;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          _showCelebrationDialog(context, pendingCelebration);
        }
      });
    }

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
                        if (isBetSlipTab && selections.isNotEmpty)
                          HeaderIconButton(
                            icon: Icons.delete_sweep_outlined,
                            tooltip: 'Clear slip',
                            onTap: () => _confirmClear(context, state),
                          ),
                      ],
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                    child: _BuilderTabs(
                      index: _tabIndex,
                      selectionCount: selections.length,
                      historyCount: state.slips.length,
                      onChanged: (index) => setState(() => _tabIndex = index),
                    ),
                  ),
                ],
              ),
            ),
            if (isBetSlipTab) ...<Widget>[
              SliverToBoxAdapter(
                child: ScreenHeader(
                  eyebrow: 'Your selections',
                  title: 'Bet slip',
                  subtitle: selections.isEmpty
                      ? 'One market per fixture. Combined with transparent pricing.'
                      : '${selections.length} selection${selections.length == 1 ? '' : 's'} · combined probability below',
                  padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                ),
              ),
              if (selections.isEmpty)
                SliverToBoxAdapter(child: _EmptySlip(onBrowse: widget.onBrowse))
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
                const SliverToBoxAdapter(child: SizedBox(height: 24)),
              ],
            ] else if (isAutoPickTab) ...<Widget>[
              SliverToBoxAdapter(
                child: ScreenHeader(
                  eyebrow: 'Smart builder',
                  title: 'Auto-pick',
                  subtitle:
                      'Choose a target total odds and match day. The system '
                      'fills your slip with the strongest calls up to '
                      '${state.maxSelections} picks for review.',
                  padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                ),
              ),
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                  child: _buildAutoPickCard(context, state),
                ),
              ),
              const SliverToBoxAdapter(child: SizedBox(height: 24)),
            ] else ...<Widget>[
              SliverToBoxAdapter(
                child: ScreenHeader(
                  eyebrow: 'Saved slips',
                  title: 'Slip history',
                  subtitle: state.slips.isEmpty
                      ? 'Created slips and their booking codes will appear here.'
                      : 'Your last ${state.slips.length} saved ${state.slips.length == 1 ? 'slip' : 'slips'}',
                  padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                ),
              ),
              if (!state.isSignedIn)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                    child: AppCard(
                      padding: const EdgeInsets.all(16),
                      child: Text(
                        'Sign in to save slips and keep their booking codes and status here.',
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 10.5,
                          height: 1.5,
                          color: colors.muted,
                        ),
                      ),
                    ),
                  ),
                )
              else if (state.slipsLoading && state.slips.isEmpty)
                const SliverToBoxAdapter(
                  child: Padding(
                    padding: EdgeInsets.all(22),
                    child: Center(
                      child: SizedBox(
                        height: 20,
                        width: 20,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      ),
                    ),
                  ),
                )
              else if (state.slips.isEmpty)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                    child: AppCard(
                      padding: const EdgeInsets.all(16),
                      child: Text(
                        'No saved slips yet. Create one and it will stay here with its code and status.',
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 10.5,
                          height: 1.5,
                          color: colors.muted,
                        ),
                      ),
                    ),
                  ),
                )
              else
                SliverPadding(
                  padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                  sliver: SliverList.separated(
                    itemCount: state.slips.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 8),
                    itemBuilder: (context, index) {
                      final slip = state.slips[index];
                      return _SlipHistoryCard(
                        slip: slip,
                        onTap: () => _showSlipHistory(context, slip),
                      );
                    },
                  ),
                ),
              const SliverToBoxAdapter(child: SizedBox(height: 40)),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildAutoPickCard(BuildContext context, AppState state) {
    final colors = context.colors;

    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Container(
                height: 34,
                width: 34,
                decoration: BoxDecoration(
                  color: colors.brandSoft,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(
                  Icons.auto_awesome_rounded,
                  size: 16,
                  color: colors.brand,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Build a slip from the strongest calls for the odds and match '
                  'day you choose. Auto-pick replaces your current selections.',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 10.5,
                    height: 1.45,
                    color: colors.muted,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 13),
          const MicroLabel('Target total odds'),
          const SizedBox(height: 7),
          Wrap(
            spacing: 7,
            runSpacing: 7,
            children: <Widget>[
              for (final target in _autoPickTargets)
                Builder(
                  builder: (context) {
                    final locked =
                        target > state.maxAutoPickTargetOdds + 0.0001;
                    final selected = !locked && _autoPickTarget == target;
                    return BetlyFilterChip(
                      label: locked
                          ? '${target.toStringAsFixed(2)} · Pro'
                          : target.toStringAsFixed(2),
                      selected: selected,
                      onTap: () {
                        if (locked) {
                          _showAutoPickUpgrade(state);
                        } else {
                          setState(() => _autoPickTarget = target);
                        }
                      },
                    );
                  },
                ),
            ],
          ),
          const SizedBox(height: 13),
          const MicroLabel('Match date'),
          const SizedBox(height: 7),
          Wrap(
            spacing: 7,
            runSpacing: 7,
            children: <Widget>[
              for (final entry in <String, String>{
                'today': 'Today',
                'tomorrow': 'Tomorrow',
                'weekend': 'Weekend',
              }.entries)
                BetlyFilterChip(
                  label: entry.value,
                  selected: _autoPickDateFilter == entry.key,
                  onTap: () => setState(() => _autoPickDateFilter = entry.key),
                ),
            ],
          ),
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              onPressed: _autoPicking ? null : _runAutoPick,
              icon: _autoPicking
                  ? SizedBox(
                      height: 15,
                      width: 15,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: colors.onBrand,
                      ),
                    )
                  : const Icon(Icons.auto_awesome_rounded, size: 16),
              label: Text(
                _autoPicking ? 'Finding picks…' : 'Auto-pick my slip',
              ),
            ),
          ),
          if (_autoPickError != null) ...<Widget>[
            const SizedBox(height: 10),
            Text(
              _autoPickError!,
              style: TextStyle(
                fontFamily: AppTheme.bodyFamily,
                fontSize: 10.5,
                height: 1.4,
                color: colors.rose,
              ),
            ),
          ],
          if (_autoPickResult != null && _autoPickError == null) ...<Widget>[
            const SizedBox(height: 10),
            InfoBanner(
              message: _autoPickResult!.message,
              icon: _autoPickResult!.reached
                  ? Icons.check_circle_outline_rounded
                  : Icons.info_outline_rounded,
              tone: _autoPickResult!.reached ? InfoTone.brand : InfoTone.amber,
            ),
          ],
          const SizedBox(height: 10),
          Text(
            'Uses bookmaker odds when available, otherwise model fair odds.',
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 9.5,
              height: 1.4,
              color: colors.faint,
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _showAutoPickUpgrade(AppState state) async {
    await showPlanPrompt(
      context,
      message:
          'Auto-pick targets above '
          '${state.maxAutoPickTargetOdds.toStringAsFixed(2)} are part of Pro. '
          'Upgrade to unlock 5.00, 10.00 and 20.00 odds and up to 20 selections.',
    );
  }

  Future<void> _runAutoPick() async {
    if (_autoPicking) {
      return;
    }
    final state = AppScope.read(context);
    setState(() {
      _autoPicking = true;
      _autoPickError = null;
      _autoPickResult = null;
    });
    try {
      final result = await state.autoPick(
        targetOdds: _autoPickTarget,
        dateFilter: _autoPickDateFilter,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        if (result.selections.isEmpty) {
          _autoPickError = result.message;
        } else {
          _autoPickResult = result;
        }
      });
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text(result.message),
            duration: const Duration(milliseconds: 3200),
          ),
        );
    } on AppException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _autoPickError = error.message);
      if (error.statusCode == 403) {
        await showPlanPrompt(context, message: error.message);
      } else {
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text(error.message)));
      }
    } catch (_) {
      if (!mounted) {
        return;
      }
      const message =
          'Auto-pick could not build a slip right now. Please try again.';
      setState(() => _autoPickError = message);
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(const SnackBar(content: Text(message)));
    } finally {
      if (mounted) {
        setState(() => _autoPicking = false);
      }
    }
  }

  Future<void> _showCelebrationDialog(
    BuildContext context,
    RemoteSlip slip,
  ) async {
    final view = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (context) => Dialog(
        backgroundColor: Colors.transparent,
        elevation: 0,
        child: TweenAnimationBuilder<double>(
          tween: Tween<double>(begin: 0.72, end: 1),
          duration: const Duration(milliseconds: 520),
          curve: Curves.easeOutBack,
          builder: (context, scale, child) =>
              Transform.scale(scale: scale, child: child),
          child: Container(
            padding: const EdgeInsets.fromLTRB(22, 26, 22, 20),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(26),
              gradient: const LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: <Color>[Color(0xFF173224), Color(0xFF0C120E)],
              ),
              border: Border.all(color: const Color(0x66F5C451)),
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                Container(
                  height: 92,
                  width: 92,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: const Color(0xFFF5C451).withValues(alpha: 0.16),
                    border: Border.all(
                      color: const Color(0xFFF5C451).withValues(alpha: 0.45),
                    ),
                  ),
                  child: const Icon(
                    Icons.emoji_events_rounded,
                    size: 52,
                    color: Color(0xFFF5C451),
                  ),
                ),
                const SizedBox(height: 16),
                const Text(
                  'ALL SELECTIONS WON',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 9,
                    fontWeight: FontWeight.w700,
                    letterSpacing: 1.4,
                    color: Color(0xFFF5C451),
                  ),
                ),
                const SizedBox(height: 6),
                Text(
                  'Congratulations!',
                  style: Theme.of(context).textTheme.headlineMedium?.copyWith(
                    color: Colors.white,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  'Your ${slip.bookmaker} slip #${slip.id} won every leg.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 12.5,
                    height: 1.45,
                    color: Color(0xFFCBD5D0),
                  ),
                ),
                const SizedBox(height: 18),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton.icon(
                    onPressed: () => Navigator.of(context).pop(true),
                    icon: const Icon(Icons.emoji_events_rounded, size: 18),
                    label: const Text('View winning slip'),
                  ),
                ),
                const SizedBox(height: 8),
                SizedBox(
                  width: double.infinity,
                  child: TextButton(
                    onPressed: () => Navigator.of(context).pop(false),
                    child: const Text('Keep celebrating'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );

    if (!mounted) {
      return;
    }
    final state = AppScope.read(context);
    await state.acknowledgeCelebration(slip);
    if (!mounted) {
      return;
    }
    if (view == true) {
      await _showSlipHistory(context, slip);
    }
  }

  Future<void> _showSlipHistory(BuildContext context, RemoteSlip slip) async {
    final colors = context.colors;
    final state = AppScope.read(context);
    var current = slip;

    await showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (sheetContext) => StatefulBuilder(
        builder: (context, setSheetState) {
          final bookmaker = _bookmakerFor(current.bookmaker);
          return SafeArea(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(22, 0, 22, 18),
              child: ConstrainedBox(
                constraints: BoxConstraints(
                  maxHeight: MediaQuery.of(context).size.height * 0.78,
                ),
                child: SingleChildScrollView(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Row(
                        children: <Widget>[
                          if (bookmaker != null)
                            BookmakerLogo(bookmaker: bookmaker, size: 36)
                          else
                            Icon(
                              Icons.receipt_long_outlined,
                              color: colors.brand,
                            ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: <Widget>[
                                Text(
                                  '${current.bookmaker} slip',
                                  style: Theme.of(
                                    context,
                                  ).textTheme.headlineSmall,
                                ),
                                Text(
                                  '${current.selectionsCount} selection${current.selectionsCount == 1 ? '' : 's'}'
                                  '${current.createdAt != null ? ' · ${Fmt.shortDate(current.createdAt!)}' : ''}'
                                  '${current.kept ? ' · Kept' : ''}',
                                  style: TextStyle(
                                    fontFamily: AppTheme.bodyFamily,
                                    fontSize: 10.5,
                                    color: colors.muted,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          Pill(
                            label: current.statusLabel,
                            foreground: current.isWon
                                ? colors.brand
                                : current.status == 'lost'
                                ? colors.rose
                                : current.hasConfirmedCode
                                ? colors.brand
                                : colors.amber,
                            background: current.isWon
                                ? colors.brandSoft
                                : current.status == 'lost'
                                ? colors.roseSoft
                                : current.hasConfirmedCode
                                ? colors.brandSoft
                                : colors.amberSoft,
                            compact: true,
                          ),
                        ],
                      ),
                      if (current.hasConfirmedCode) ...<Widget>[
                        const SizedBox(height: 16),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.symmetric(
                            horizontal: 16,
                            vertical: 14,
                          ),
                          decoration: BoxDecoration(
                            color: colors.brandSoft,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(
                              color: colors.brand.withValues(alpha: 0.28),
                            ),
                          ),
                          child: Row(
                            children: <Widget>[
                              Expanded(
                                child: Text(
                                  current.code!,
                                  style: TextStyle(
                                    fontFamily: AppTheme.monoFamily,
                                    fontSize: 22,
                                    fontWeight: FontWeight.w700,
                                    letterSpacing: 2,
                                    color: colors.ink,
                                  ),
                                ),
                              ),
                              IconButton(
                                tooltip: 'Copy code',
                                onPressed: () async {
                                  await Clipboard.setData(
                                    ClipboardData(text: current.code!),
                                  );
                                  if (context.mounted) {
                                    ScaffoldMessenger.of(context).showSnackBar(
                                      const SnackBar(
                                        content: Text('Booking code copied.'),
                                      ),
                                    );
                                  }
                                },
                                icon: Icon(
                                  Icons.copy_rounded,
                                  size: 18,
                                  color: colors.brand,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ] else if (current.codeMessage != null) ...<Widget>[
                        const SizedBox(height: 12),
                        Text(
                          current.codeMessage!,
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 11,
                            height: 1.5,
                            color: colors.muted,
                          ),
                        ),
                      ],
                      const SizedBox(height: 18),
                      Text(
                        'SELECTIONS & RESULTS',
                        style: TextStyle(
                          fontFamily: AppTheme.monoFamily,
                          fontSize: 8.5,
                          fontWeight: FontWeight.w600,
                          letterSpacing: 1,
                          color: colors.muted,
                        ),
                      ),
                      const SizedBox(height: 8),
                      if (current.selections.isEmpty)
                        Text(
                          'Selection details are not available for this older slip.',
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 10.5,
                            color: colors.faint,
                          ),
                        )
                      else
                        for (final selection in current.selections)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 12),
                            child: Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: <Widget>[
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: <Widget>[
                                      Text(
                                        selection.fixture,
                                        style: TextStyle(
                                          fontFamily: AppTheme.bodyFamily,
                                          fontSize: 11.5,
                                          fontWeight: FontWeight.w600,
                                          color: colors.ink,
                                        ),
                                      ),
                                      Text(
                                        '${selection.market}: ${selection.outcome}',
                                        style: TextStyle(
                                          fontFamily: AppTheme.bodyFamily,
                                          fontSize: 10,
                                          color: colors.muted,
                                        ),
                                      ),
                                      if (selection.resultLabel != null ||
                                          selection.hasScore)
                                        Padding(
                                          padding: const EdgeInsets.only(top: 4),
                                          child: Text(
                                            <String>[
                                              if (selection.hasScore)
                                                '${selection.homeScore} - ${selection.awayScore}',
                                              if (selection.resultLabel != null)
                                                selection.resultLabel!,
                                              if (selection.fixtureStatusLabel !=
                                                  null)
                                                selection.fixtureStatusLabel!,
                                            ].join(' · '),
                                            style: TextStyle(
                                              fontFamily: AppTheme.monoFamily,
                                              fontSize: 9.5,
                                              fontWeight: FontWeight.w600,
                                              color:
                                                  selection.result == 'won'
                                                  ? colors.brand
                                                  : selection.result == 'lost'
                                                  ? colors.rose
                                                  : colors.muted,
                                            ),
                                          ),
                                        ),
                                    ],
                                  ),
                                ),
                                Text(
                                  '${selection.probability.toStringAsFixed(1)}%',
                                  style: TextStyle(
                                    fontFamily: AppTheme.monoFamily,
                                    fontSize: 10,
                                    fontWeight: FontWeight.w600,
                                    color: colors.brand,
                                  ),
                                ),
                              ],
                            ),
                          ),
                      const SizedBox(height: 8),
                      Row(
                        children: <Widget>[
                          if (!current.kept)
                            Expanded(
                              child: OutlinedButton.icon(
                                onPressed: () async {
                                  try {
                                    final updated = await state.keepSlip(
                                      current,
                                    );
                                    setSheetState(() => current = updated);
                                  } catch (error) {
                                    if (context.mounted) {
                                      ScaffoldMessenger.of(
                                        context,
                                      ).showSnackBar(
                                        SnackBar(
                                          content: Text(
                                            error is AppException
                                                ? error.message
                                                : 'Could not keep this slip.',
                                          ),
                                        ),
                                      );
                                    }
                                  }
                                },
                                icon: const Icon(
                                  Icons.bookmark_add_outlined,
                                  size: 17,
                                ),
                                label: const Text('Keep slip'),
                              ),
                            ),
                          if (!current.kept) const SizedBox(width: 10),
                          Expanded(
                            child: OutlinedButton.icon(
                              style: OutlinedButton.styleFrom(
                                foregroundColor: colors.rose,
                                side: BorderSide(
                                  color: colors.rose.withValues(alpha: 0.4),
                                ),
                              ),
                              onPressed: () async {
                                final confirmed = await showDialog<bool>(
                                  context: context,
                                  builder: (dialogContext) => AlertDialog(
                                    title: const Text('Delete this slip?'),
                                    content: const Text(
                                      'This permanently removes the slip and its selections. It cannot be undone.',
                                    ),
                                    actions: <Widget>[
                                      TextButton(
                                        onPressed: () =>
                                            Navigator.of(dialogContext).pop(false),
                                        child: const Text('Keep'),
                                      ),
                                      FilledButton(
                                        onPressed: () =>
                                            Navigator.of(dialogContext).pop(true),
                                        child: const Text('Delete'),
                                      ),
                                    ],
                                  ),
                                );
                                if (confirmed != true) {
                                  return;
                                }
                                try {
                                  await state.deleteSlip(current);
                                  if (sheetContext.mounted) {
                                    Navigator.of(sheetContext).pop();
                                  }
                                  if (context.mounted) {
                                    ScaffoldMessenger.of(context).showSnackBar(
                                      const SnackBar(
                                        content: Text('Slip deleted.'),
                                      ),
                                    );
                                  }
                                } catch (error) {
                                  if (context.mounted) {
                                    ScaffoldMessenger.of(context).showSnackBar(
                                      SnackBar(
                                        content: Text(
                                          error is AppException
                                              ? error.message
                                              : 'Could not delete this slip.',
                                        ),
                                      ),
                                    );
                                  }
                                }
                              },
                              icon: const Icon(Icons.delete_outline_rounded, size: 17),
                              label: const Text('Delete'),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            ),
          );
        },
      ),
    );
  }

  Bookmaker? _bookmakerFor(String name) {
    for (final bookmaker in Bookmaker.values) {
      if (bookmaker.label.toLowerCase() == name.toLowerCase()) {
        return bookmaker;
      }
    }
    return null;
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

class _BuilderTabs extends StatelessWidget {
  const _BuilderTabs({
    required this.index,
    required this.selectionCount,
    required this.historyCount,
    required this.onChanged,
  });

  final int index;
  final int selectionCount;
  final int historyCount;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: colors.surfaceMuted,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: colors.line),
      ),
      child: Row(
        children: <Widget>[
          Expanded(
            child: _BuilderTab(
              label: 'Bet slip',
              icon: Icons.receipt_long_outlined,
              count: selectionCount,
              selected: index == 0,
              onTap: () => onChanged(0),
            ),
          ),
          const SizedBox(width: 4),
          Expanded(
            child: _BuilderTab(
              label: 'Auto-pick',
              icon: Icons.auto_awesome_rounded,
              selected: index == 1,
              onTap: () => onChanged(1),
            ),
          ),
          const SizedBox(width: 4),
          Expanded(
            child: _BuilderTab(
              label: 'Slip history',
              icon: Icons.history_rounded,
              count: historyCount,
              selected: index == 2,
              onTap: () => onChanged(2),
            ),
          ),
        ],
      ),
    );
  }
}

class _BuilderTab extends StatelessWidget {
  const _BuilderTab({
    required this.label,
    required this.icon,
    required this.selected,
    required this.onTap,
    this.count,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;
  final int? count;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final foreground = selected ? colors.onBrand : colors.muted;
    final badgeCount = count ?? 0;
    return Material(
      color: selected ? colors.brand : Colors.transparent,
      borderRadius: BorderRadius.circular(9),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(9),
        child: SizedBox(
          height: 38,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 4),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: <Widget>[
                Icon(icon, size: 14, color: foreground),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 11.5,
                      fontWeight: FontWeight.w700,
                      color: foreground,
                    ),
                  ),
                ),
                if (badgeCount > 0) ...<Widget>[
                  const SizedBox(width: 5),
                  Container(
                    key: ValueKey<String>('builder-tab-count-$label'),
                    constraints: const BoxConstraints(minWidth: 16),
                    height: 16,
                    padding: const EdgeInsets.symmetric(horizontal: 4),
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: selected ? colors.onBrand : colors.brandSoft,
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Text(
                      badgeCount > 99 ? '99+' : '$badgeCount',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8.5,
                        height: 1,
                        fontWeight: FontWeight.w700,
                        color: colors.brand,
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _SlipHistoryCard extends StatelessWidget {
  const _SlipHistoryCard({required this.slip, required this.onTap});

  final RemoteSlip slip;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final bookmaker = _bookmakerForLabel(slip.bookmaker);

    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: AppCard(
        padding: const EdgeInsets.all(13),
        child: Row(
          children: <Widget>[
            if (bookmaker != null)
              BookmakerLogo(bookmaker: bookmaker, size: 32)
            else
              Container(
                height: 32,
                width: 32,
                decoration: BoxDecoration(
                  color: colors.brandSoft,
                  borderRadius: BorderRadius.circular(9),
                ),
                child: Icon(
                  Icons.receipt_long_outlined,
                  size: 16,
                  color: colors.brand,
                ),
              ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Row(
                    children: <Widget>[
                      Flexible(
                        child: Text(
                          slip.bookmaker,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 12.5,
                            fontWeight: FontWeight.w700,
                            color: colors.ink,
                          ),
                        ),
                      ),
                      const SizedBox(width: 6),
                      Text(
                        '${slip.selectionsCount} pick${slip.selectionsCount == 1 ? '' : 's'}',
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 9.5,
                          color: colors.muted,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 3),
                  Text(
                    <String>[
                      if (slip.statusLabel.isNotEmpty) slip.statusLabel,
                      if (slip.kept) 'Kept',
                      if (slip.hasConfirmedCode) 'Code ${slip.code}',
                    ].join(' · '),
                    style: TextStyle(
                      fontFamily: slip.hasConfirmedCode
                          ? AppTheme.monoFamily
                          : AppTheme.bodyFamily,
                      fontSize: 10,
                      fontWeight: FontWeight.w600,
                      color: slip.isWon
                          ? colors.brand
                          : slip.hasConfirmedCode
                          ? colors.brand
                          : colors.muted,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: <Widget>[
                Text(
                  slip.createdAt != null ? Fmt.shortDate(slip.createdAt!) : '',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9,
                    color: colors.faint,
                  ),
                ),
                const SizedBox(height: 3),
                Icon(
                  Icons.chevron_right_rounded,
                  size: 17,
                  color: colors.faint,
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

Bookmaker? _bookmakerForLabel(String name) {
  for (final bookmaker in Bookmaker.values) {
    if (bookmaker.label.toLowerCase() == name.toLowerCase()) {
      return bookmaker;
    }
  }
  return null;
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
                Row(
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        '${pick.marketName} · ${pick.outcomeLabel}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 11,
                          color: colors.muted,
                        ),
                      ),
                    ),
                    MarketInfoButton(pick: pick, size: 12),
                  ],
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
