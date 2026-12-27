import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/bookmaker_support.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/auth_prompt.dart';
import '../../core/widgets/bookmaker_option.dart';
import '../../core/widgets/fixture_crests.dart';
import '../../core/widgets/market_info_button.dart';
import '../../core/widgets/brand_mark.dart';
import '../../core/widgets/pills.dart';
import '../../core/widgets/screen_header.dart';
import '../../data/app_exception.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';

class CreateSlipScreen extends StatefulWidget {
  const CreateSlipScreen({super.key});

  @override
  State<CreateSlipScreen> createState() => _CreateSlipScreenState();
}

class _CreateSlipScreenState extends State<CreateSlipScreen> {
  Bookmaker _bookmaker = Bookmaker.bet9ja;
  bool _submitted = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        return;
      }
      final selections = AppScope.read(context).selections;
      final alternatives = bookmakersSupporting(selections);

      if (alternatives.isNotEmpty &&
          !selections.every(
            (selection) => bookmakerSupportsSelection(_bookmaker, selection),
          )) {
        setState(() => _bookmaker = alternatives.first);
      }
    });
  }
  bool _requesting = false;
  RemoteSlip? _remote;
  String? _requestError;
  List<BuilderSelection>? _selectionSnapshot;

  Future<void> _generate() async {
    FocusScope.of(context).unfocus();
    final state = AppScope.read(context);
    final selections = List<BuilderSelection>.from(state.selections);
    if (!state.isSignedIn) {
      await showSignInPrompt(
        context,
        title: 'Sign in to create this slip',
        message:
            'Your selections stay on this device. Sign in to request a code, '
            'save the slip and keep your record linked to your account.',
      );
      return;
    }
    if (state.selections.length > state.maxSelections) {
      await showPlanPrompt(
        context,
        message:
            'The ${state.planName} plan allows up to ${state.maxSelections} '
            'selections. Remove some picks or upgrade to Pro for up to 20.',
      );
      return;
    }
    setState(() {
      _requesting = true;
      _requestError = null;
    });

    try {
      final slip = await state.createSlip(_bookmaker);
      if (!mounted) {
        return;
      }
      setState(() {
        _selectionSnapshot = selections;
        _remote = slip;
        _submitted = true;
      });
    } on AppException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _requestError = error.message;
        _submitted = true;
      });
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() {
        _requestError = 'The slip could not be created right now.';
        _submitted = true;
      });
    } finally {
      if (mounted) {
        setState(() => _requesting = false);
      }
    }
  }

  Future<void> _retry() async {
    final remote = _remote;

    if (remote == null) {
      return;
    }

    setState(() {
      _requesting = true;
      _requestError = null;
    });

    try {
      final slip = await AppScope.read(context).retrySlipCode(remote);
      if (!mounted) {
        return;
      }
      setState(() {
        _remote = slip;
        _submitted = true;
      });
    } on AppException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _requestError = error.message);
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() => _requestError = 'The code request could not be retried.');
    } finally {
      if (mounted) {
        setState(() => _requesting = false);
      }
    }
  }

  Future<void> _openChangeBookmaker() async {
    final selections = _selectionSnapshot ?? AppScope.read(context).selections;
    if (selections.isEmpty) {
      return;
    }
    final alternatives = bookmakersSupporting(
      selections,
    ).where((bookmaker) => bookmaker != _bookmaker).toList();

    if (alternatives.isEmpty) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            content: Text(
              'No other bookmaker can create a direct code for these selections.',
            ),
            duration: Duration(milliseconds: 2200),
          ),
        );
      return;
    }

    final selected = await showModalBottomSheet<Bookmaker>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) {
        final colors = sheetContext.colors;
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(22, 0, 22, 18),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  'Change bookmaker',
                  style: Theme.of(sheetContext).textTheme.headlineSmall,
                ),
                const SizedBox(height: 6),
                Text(
                  'Only bookmakers that can create a real code for every '
                  'selection are shown.',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 11,
                    height: 1.45,
                    color: colors.muted,
                  ),
                ),
                const SizedBox(height: 12),
                for (final alternative in alternatives)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: SizedBox(
                      width: double.infinity,
                      child: FilledButton.icon(
                        onPressed: () =>
                            Navigator.of(sheetContext).pop(alternative),
                        icon: const Icon(
                          Icons.verified_user_outlined,
                          size: 16,
                        ),
                        label: Text('Use ${alternative.label} · real code'),
                      ),
                    ),
                  ),
                const SizedBox(height: 4),
                SizedBox(
                  width: double.infinity,
                  child: TextButton(
                    onPressed: () => Navigator.of(sheetContext).pop(),
                    child: Text('Keep ${_bookmaker.label}'),
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );

    if (selected == null || !mounted) {
      return;
    }

    await _switchBookmaker(selected, selections);
  }

  Future<void> _switchBookmaker(
    Bookmaker bookmaker,
    List<BuilderSelection> selections,
  ) async {
    setState(() {
      _requesting = true;
      _requestError = null;
    });

    try {
      final slip = await AppScope.read(
        context,
      ).createSlipForSelections(bookmaker, selections);
      if (!mounted) {
        return;
      }
      setState(() {
        _bookmaker = bookmaker;
        _selectionSnapshot = selections;
        _remote = slip;
        _submitted = true;
      });
    } on AppException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _requestError = error.message);
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() => _requestError = 'The bookmaker could not be changed.');
    } finally {
      if (mounted) {
        setState(() => _requesting = false);
      }
    }
  }

  Future<void> _copy(AppState state, {bool codeOnly = false}) async {
    final buffer = StringBuffer();
    final selections = _selectionSnapshot ?? state.selections;
    if (codeOnly && _remote?.hasConfirmedCode == true) {
      buffer.write(_remote!.code);
    } else {
      buffer
        ..writeln('Betly slip · ${_bookmaker.label}')
        ..writeln(
          'Combined probability: ${(_remote?.combinedProbability ?? state.combinedProbability).toStringAsFixed(1)}%',
        );
      if (_remote?.hasConfirmedCode == true) {
        buffer.writeln('Code: ${_remote!.code}');
      }
      if (_remote?.shareUrl.isNotEmpty == true) {
        buffer.writeln('Slip: ${_remote!.shareUrl}');
      }
      buffer.writeln();
      for (var index = 0; index < selections.length; index++) {
        final selection = selections[index];
        buffer.writeln(
          '${index + 1}. ${selection.fixture.label} | '
          '${selection.prediction.marketName} · ${selection.prediction.outcomeLabel} | '
          '${selection.probability.toStringAsFixed(0)}%',
        );
      }
    }

    await Clipboard.setData(ClipboardData(text: buffer.toString()));
    if (!mounted) {
      return;
    }
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(codeOnly ? 'Code copied' : 'Slip copied'),
          duration: const Duration(milliseconds: 1500),
        ),
      );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final selections = _selectionSnapshot ?? state.selections;
    final blockers = directBookingBlockers(_bookmaker, selections);

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: CustomScrollView(
          slivers: <Widget>[
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
                child: Row(
                  children: <Widget>[
                    HeaderIconButton(
                      icon: Icons.arrow_back_rounded,
                      tooltip: 'Back',
                      onTap: () => Navigator.of(context).pop(),
                    ),
                    const Spacer(),
                    const BrandLockup(size: 30),
                  ],
                ),
              ),
            ),
            SliverToBoxAdapter(
              child: ScreenHeader(
                eyebrow: _submitted ? 'Ready for ${_bookmaker.label}' : 'Checkout',
                title: _submitted ? 'Slip ready' : 'Create slip',
                subtitle: _submitted
                    ? 'Review the slip, then open ${_bookmaker.label}, enter your own stake and place it.'
                    : blockers.isNotEmpty
                    ? 'No single bookmaker can create a code for every pick. Remove an unsupported pick to continue.'
                    : 'Choose the bookmaker and request the code. You will enter your stake on the bookmaker site.',
                padding: const EdgeInsets.fromLTRB(20, 18, 20, 0),
              ),
            ),
            if (_submitted)
              ..._readySlivers(context, state, selections)
            else
              ..._formSlivers(context, state, selections),
            const SliverToBoxAdapter(child: SizedBox(height: 30)),
          ],
        ),
      ),
      bottomNavigationBar: _CheckoutBar(
        submitted: _submitted,
        requesting: _requesting,
        bookmaker: _bookmaker,
        manualOnly: blockers.isNotEmpty,
        onGenerate: selections.isEmpty || blockers.isNotEmpty ? null : _generate,
        onDone: () => Navigator.of(context).pop(),
        onCopy: () => _copy(state),
      ),
    );
  }

  List<Widget> _formSlivers(
    BuildContext context,
    AppState state,
    List<BuilderSelection> selections,
  ) {
    final colors = context.colors;
    final fairOdds = state.combinedProbability > 0
        ? 100 / state.combinedProbability
        : 0.0;
    final blockers = directBookingBlockers(_bookmaker, selections);
    final directBookmakers = bookmakersSupporting(selections);
    final selectableBookmakers = directBookmakers;
    return <Widget>[
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
          child: AppCard(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Text(
                      'YOUR SLIP',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8.5,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 1,
                        color: colors.muted,
                      ),
                    ),
                    const Spacer(),
                    Pill(
                      label: '${selections.length} selections',
                      foreground: colors.brand,
                      background: colors.brandSoft,
                      compact: true,
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: <Widget>[
                    Text(
                      state.combinedProbability.toStringAsFixed(1),
                      style: TextStyle(
                        fontFamily: AppTheme.displayFamily,
                        fontSize: 26,
                        height: 0.95,
                        fontWeight: FontWeight.w700,
                        letterSpacing: -1.1,
                        color: colors.ink,
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.only(left: 2, bottom: 4),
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
                    const Spacer(),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: <Widget>[
                        Text(
                          fairOdds.toStringAsFixed(2),
                          style: TextStyle(
                            fontFamily: AppTheme.displayFamily,
                            fontSize: 16,
                            height: 1,
                            fontWeight: FontWeight.w600,
                            color: colors.ink,
                          ),
                        ),
                        const SizedBox(height: 3),
                        Text(
                          'FAIR ODDS',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 7,
                            fontWeight: FontWeight.w600,
                            letterSpacing: 0.6,
                            color: colors.faint,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
                const SizedBox(height: 4),
                Text(
                  'Combined model probability',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9.5,
                    color: colors.muted,
                  ),
                ),
                const SizedBox(height: 8),
                Container(height: 1, color: colors.line),
                const SizedBox(height: 8),
                Row(
                  children: <Widget>[
                    for (final selection in selections.take(3))
                      Padding(
                        padding: const EdgeInsets.only(right: 4),
                        child: FixtureCrests(fixture: selection.fixture),
                      ),
                    if (selections.length > 3)
                      Text(
                        '+${selections.length - 3}',
                        style: TextStyle(
                          fontFamily: AppTheme.monoFamily,
                          fontSize: 9,
                          fontWeight: FontWeight.w600,
                          color: colors.faint,
                        ),
                      ),
                    const Spacer(),
                    Text(
                      '${selections.length} selections',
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
        ),
      ),
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
          child: AppCard(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  'CHOOSE BOOKMAKER',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8.5,
                    fontWeight: FontWeight.w600,
                    letterSpacing: 1,
                    color: colors.muted,
                  ),
                ),
                const SizedBox(height: 8),
                Row(
                  children: <Widget>[
                    for (var index = 0;
                        index < selectableBookmakers.length;
                        index++) ...<Widget>[
                      Expanded(
                        child: BookmakerOption(
                          bookmaker: selectableBookmakers[index],
                          selected: _bookmaker == selectableBookmakers[index],
                          onTap: () => setState(
                            () => _bookmaker = selectableBookmakers[index],
                          ),
                        ),
                      ),
                      if (index < selectableBookmakers.length - 1)
                        const SizedBox(width: 7),
                    ],
                  ],
                ),
                const SizedBox(height: 10),
                Text(
                  'The code is requested and verified automatically when you '
                  'create the slip. Only bookmakers that can create a real code '
                  'for every selection are shown.',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9.5,
                    height: 1.4,
                    color: colors.faint,
                  ),
                ),
                if (blockers.isNotEmpty) ...<Widget>[
                  const SizedBox(height: 10),
                  InfoBanner(
                    tone: InfoTone.amber,
                    icon: Icons.info_outline_rounded,
                    message:
                        'No bookmaker can automatically create this slip: '
                        '${blockers.join(', ')}. Remove an unsupported pick.',
                  ),
                ],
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
                'A booking code is displayed only after the selected bookmaker '
                'confirms it. This build never invents a code.',
          ),
        ),
      ),
    ];
  }

  List<Widget> _readySlivers(
    BuildContext context,
    AppState state,
    List<BuilderSelection> selections,
  ) {
    final colors = context.colors;
    final accent = bookmakerAccent(_bookmaker, colors);
    final remote = _remote;
    final confirmed = remote?.hasConfirmedCode == true;
    final retryable = !confirmed
        && remote != null
        && (remote.codeStatus != 'manual'
            || (remote.codeMessage ?? '').contains('45 days away'));

    return <Widget>[
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
          child: AppCard(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Container(
                      height: 34,
                      width: 34,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: accent.withValues(alpha: 0.12),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: BookmakerLogo(bookmaker: _bookmaker, size: 34),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          Text(
                            _bookmaker.label,
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                              color: colors.ink,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            '${selections.length} selections',
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 10,
                              color: colors.muted,
                            ),
                          ),
                        ],
                      ),
                    ),
                    Pill(
                      label: remote?.codeLabel ?? 'Request failed',
                      foreground: confirmed
                          ? colors.brand
                          : _requestError != null
                          ? colors.rose
                          : colors.amber,
                      background: confirmed
                          ? colors.brandSoft
                          : _requestError != null
                          ? colors.roseSoft
                          : colors.amberSoft,
                      compact: true,
                    ),
                  ],
                ),
                const SizedBox(height: 16),
                if (confirmed) ...<Widget>[
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.symmetric(
                      horizontal: 16,
                      vertical: 18,
                    ),
                    decoration: BoxDecoration(
                      color: colors.brandSoft,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(
                        color: colors.brand.withValues(alpha: 0.28),
                      ),
                    ),
                    child: Column(
                      children: <Widget>[
                        Text(
                          'BOOKING CODE',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 8.5,
                            fontWeight: FontWeight.w600,
                            letterSpacing: 1.2,
                            color: colors.brand,
                          ),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          remote!.code!,
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 26,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 2.4,
                            color: colors.ink,
                          ),
                        ),
                        const SizedBox(height: 8),
                        TextButton.icon(
                          onPressed: () => _copy(state, codeOnly: true),
                          icon: const Icon(Icons.copy_rounded, size: 14),
                          label: const Text('Copy code'),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 10),
                  Text(
                    'Confirmed by ${remote.bookmaker}. Open ${_bookmaker.label} and load the code to stake.',
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 10.5,
                      height: 1.5,
                      color: colors.muted,
                    ),
                  ),
                ] else ...<Widget>[
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.symmetric(vertical: 20),
                    decoration: BoxDecoration(
                      color: colors.surfaceMuted,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: colors.lineStrong),
                    ),
                    child: Column(
                      children: <Widget>[
                        Icon(
                          _requestError != null
                              ? Icons.cloud_off_outlined
                              : Icons.lock_clock_outlined,
                          size: 22,
                          color: _requestError != null ? colors.rose : colors.muted,
                        ),
                        const SizedBox(height: 8),
                        Text(
                          remote == null
                              ? 'CODE PENDING'
                              : remote.codeLabel.toUpperCase(),
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 9,
                            fontWeight: FontWeight.w600,
                            letterSpacing: 1.2,
                            color: _requestError != null
                                ? colors.rose
                                : colors.muted,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          _requestError ??
                              (remote?.codeMessage ??
                                  'Awaiting ${_bookmaker.label} confirmation'),
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 11,
                            height: 1.45,
                            color: colors.faint,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),
                  InfoBanner(
                    tone: _requestError != null
                        ? InfoTone.amber
                        : InfoTone.neutral,
                    icon: Icons.shield_outlined,
                    message: remote?.manualInstructions ??
                        (_requestError != null
                            ? 'The server could not create a code. Check that the Betly API is reachable and you are signed in.'
                            : 'Betly only displays a code confirmed by the bookmaker API. This build does not invent one.'),
                  ),
                  if (remote?.shareUrl.isNotEmpty == true) ...<Widget>[
                    const SizedBox(height: 10),
                    Text(
                      'Your Betly slip is saved. Share it or open it on the website.',
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 10,
                        height: 1.45,
                        color: colors.muted,
                      ),
                    ),
                  ],
                ],
                const SizedBox(height: 6),
                Align(
                  alignment: Alignment.centerLeft,
                  child: Row(
                    children: <Widget>[
                      if (retryable)
                        TextButton.icon(
                          onPressed: _requesting ? null : _retry,
                          icon: _requesting
                              ? const SizedBox(
                                  height: 13,
                                  width: 13,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 1.8,
                                  ),
                                )
                              : const Icon(Icons.refresh_rounded, size: 15),
                          label: const Text('Try again'),
                        ),
                      TextButton(
                        onPressed: _requesting ? null : _openChangeBookmaker,
                        child: const Text('Change bookmaker'),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
          child: AppCard(
            padding: const EdgeInsets.all(14),
            child: Column(
              children: <Widget>[
                _SummaryRow(
                  label: 'Combined probability',
                  value:
                      '${(remote?.combinedProbability ?? state.combinedProbability).toStringAsFixed(1)}%',
                ),
                const SizedBox(height: 9),
                _SummaryRow(
                  label: 'Selections',
                  value: selections.length.toString(),
                ),
                const SizedBox(height: 9),
                _SummaryRow(
                  label: 'Fair odds',
                  value:
                      (remote?.fairOdds ??
                              (state.combinedProbability > 0
                                  ? 100 / state.combinedProbability
                                  : 0))
                          .toStringAsFixed(2),
                  highlight: true,
                ),
              ],
            ),
          ),
        ),
      ),
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 18, 20, 0),
          child: Text(
            'SELECTIONS',
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 8.5,
              fontWeight: FontWeight.w600,
              letterSpacing: 1,
              color: colors.muted,
            ),
          ),
        ),
      ),
      SliverPadding(
        padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
        sliver: SliverList.separated(
          itemCount: selections.length,
          separatorBuilder: (_, _) => const SizedBox(height: 8),
          itemBuilder: (context, index) {
            final selection = selections[index];
            return AppCard(
              padding: const EdgeInsets.fromLTRB(13, 11, 13, 11),
              radius: 13,
              child: Row(
                children: <Widget>[
                  Text(
                    (index + 1).toString().padLeft(2, '0'),
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 9,
                      fontWeight: FontWeight.w600,
                      color: colors.faint,
                    ),
                  ),
                  const SizedBox(width: 9),
                  FixtureCrests(fixture: selection.fixture),
                  const SizedBox(width: 7),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          selection.fixture.label,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 11.5,
                            fontWeight: FontWeight.w600,
                            color: colors.ink,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Row(
                          children: <Widget>[
                            Expanded(
                              child: Text(
                                '${selection.prediction.marketName} · ${selection.prediction.outcomeLabel}',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  fontFamily: AppTheme.bodyFamily,
                                  fontSize: 10,
                                  color: colors.muted,
                                ),
                              ),
                            ),
                            MarketInfoButton(
                              pick: selection.prediction,
                              size: 12,
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                  Text(
                    '${selection.probability.toStringAsFixed(0)}%',
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 10,
                      fontWeight: FontWeight.w600,
                      color: accent,
                    ),
                  ),
                ],
              ),
            );
          },
        ),
      ),
      const SliverToBoxAdapter(
        child: Padding(
          padding: EdgeInsets.fromLTRB(20, 12, 20, 0),
          child: InfoBanner(
            message:
                'Probabilities are estimates, not guarantees. 18+ · Bet only '
                'what you can afford to lose.',
          ),
        ),
      ),
    ];
  }
}

class _CheckoutBar extends StatelessWidget {
  const _CheckoutBar({
    required this.submitted,
    required this.requesting,
    required this.bookmaker,
    required this.manualOnly,
    required this.onGenerate,
    required this.onDone,
    required this.onCopy,
  });

  final bool submitted;
  final bool requesting;
  final Bookmaker bookmaker;
  final bool manualOnly;
  final VoidCallback? onGenerate;
  final VoidCallback onDone;
  final VoidCallback onCopy;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Container(
      decoration: BoxDecoration(
        color: colors.surface,
        border: Border(top: BorderSide(color: colors.line)),
      ),
      child: SafeArea(
        top: false,
        minimum: const EdgeInsets.fromLTRB(16, 10, 16, 10),
        child: submitted
            ? Row(
                children: <Widget>[
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: onCopy,
                      icon: const Icon(Icons.copy_rounded, size: 15),
                      label: const Text('Copy'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    flex: 2,
                    child: FilledButton(
                      onPressed: onDone,
                      child: const Text('Back to bet slip'),
                    ),
                  ),
                ],
              )
            : FilledButton.icon(
                key: const Key('generate-code'),
                onPressed: requesting ? null : onGenerate,
                icon: requesting
                    ? const SizedBox(
                        height: 14,
                        width: 14,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: Colors.white,
                        ),
                      )
                    : const Icon(
                        Icons.confirmation_number_outlined,
                        size: 17,
                      ),
                label: Text(
                  requesting
                      ? 'Requesting code'
                      : manualOnly
                      ? 'No bookmaker available'
                      : 'Generate ${bookmaker.label} code',
                ),
              ),
      ),
    );
  }
}

class _SummaryRow extends StatelessWidget {
  const _SummaryRow({
    required this.label,
    required this.value,
    this.highlight = false,
  });

  final String label;
  final String value;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      children: <Widget>[
        Text(
          label,
          style: TextStyle(
            fontFamily: AppTheme.bodyFamily,
            fontSize: 11,
            color: colors.muted,
          ),
        ),
        const Spacer(),
        Text(
          value,
          style: TextStyle(
            fontFamily: AppTheme.displayFamily,
            fontSize: 13,
            fontWeight: FontWeight.w600,
            color: highlight ? colors.brand : colors.ink,
          ),
        ),
      ],
    );
  }
}
