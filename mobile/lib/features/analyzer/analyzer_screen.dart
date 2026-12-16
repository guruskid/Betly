import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/brand_band.dart';
import '../../core/widgets/bookmaker_option.dart';
import '../../core/widgets/brand_mark.dart';
import '../../core/widgets/pills.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import '../../data/models.dart';
import '../../data/sample_data.dart';
import '../../data/app_exception.dart';
import '../../state/app_state.dart';

class AnalyzerScreen extends StatefulWidget {
  const AnalyzerScreen({super.key, this.embedded = false});

  /// When true the screen is a root tab and omits the back/brand chrome.
  final bool embedded;

  @override
  State<AnalyzerScreen> createState() => _AnalyzerScreenState();
}

class _AnalyzerScreenState extends State<AnalyzerScreen> {
  final TextEditingController _code = TextEditingController();
  Bookmaker _bookmaker = Bookmaker.bet9ja;
  SlipAnalysis? _analysis;
  bool _loading = false;
  bool _showAllSuggestions = false;

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  Future<void> _analyze() async {
    final code = _code.text.trim();
    if (code.length < 4) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            content: Text('Enter a booking code to analyse.'),
            duration: Duration(milliseconds: 1600),
          ),
        );
      return;
    }
    FocusScope.of(context).unfocus();
    setState(() {
      _loading = true;
      _analysis = null;
      _showAllSuggestions = false;
    });
    try {
      final analysis = await AppScope.read(context)
          .analyzeSlipForCurrentMode(_bookmaker, code);
      if (!mounted) {
        return;
      }
      setState(() {
        _loading = false;
        _analysis = analysis;
      });
    } on AppException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _loading = false);
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text(error.message),
            duration: const Duration(milliseconds: 2800),
          ),
        );
      return;
    }
    await Future<void>.delayed(Duration.zero);
    if (!mounted) {
      return;
    }
  }

  void _useSample() {
    _code.text = SampleData.sampleCodes[_bookmaker] ?? '';
    _analyze();
  }

  Future<void> _clearAnalysis() async {
    if (_loading) {
      return;
    }
    setState(() {
      _analysis = null;
      _code.clear();
      _showAllSuggestions = false;
    });
  }

  void _addSuggestion(LegSuggestion suggestion) {
    if (!suggestion.canAdd) {
      _showMessage('That match is no longer open for builder selections.');
      return;
    }

    final state = AppScope.of(context);
    if (state.connectionLost) {
      _showMessage('Connect to the internet to add picks to your slip.');
      return;
    }

    if (state.selections.length >= state.maxSelections) {
      _showMessage(
        'Your current plan allows ${state.maxSelections} selections. '
        'Upgrade to add more.',
      );
      return;
    }

    final added = state.addSelection(suggestion.fixture, suggestion.prediction);

    _showMessage(
      added
          ? '${suggestion.outcomeLabel} added · '
                '${state.selections.length} in your slip'
          : 'One market per fixture — remove the existing pick first.',
    );
  }

  void _showMessage(String message) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(message),
          duration: const Duration(milliseconds: 2000),
        ),
      );
  }

  void _selectBookmaker(Bookmaker bookmaker) {
    if (_bookmaker == bookmaker) {
      return;
    }
    setState(() {
      _bookmaker = bookmaker;
      _analysis = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final analysis = _analysis;

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _clearAnalysis,
          child: CustomScrollView(
            slivers: <Widget>[
              if (!widget.embedded)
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
                child: Padding(
                  padding: EdgeInsets.fromLTRB(
                    20,
                    widget.embedded ? 10 : 16,
                    20,
                    0,
                  ),
                  child: BrandBand(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          'BET-CODE ANALYZER',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 8.5,
                            fontWeight: FontWeight.w600,
                            letterSpacing: 1.2,
                            color: const Color(0xFFF6F4EC)
                                .withValues(alpha: 0.5),
                          ),
                        ),
                        const SizedBox(height: 7),
                        Text(
                          'Check a code. See every leg.',
                          style: TextStyle(
                            fontFamily: AppTheme.displayFamily,
                            fontSize: 22,
                            height: 1.1,
                            fontWeight: FontWeight.w700,
                            letterSpacing: -0.9,
                            color: const Color(0xFFF6F4EC),
                          ),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          'Paste a Bet9ja, BetKing or SportyBet booking code. '
                          'Every leg is graded against the model and the '
                          'bookmaker price.',
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 10.5,
                            height: 1.5,
                            color: const Color(0xFFF6F4EC)
                                .withValues(alpha: 0.58),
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
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          'BOOKMAKER',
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
                            for (
                              var index = 0;
                              index < Bookmaker.values.length;
                              index++
                            ) ...<Widget>[
                              Expanded(
                                child: BookmakerOption(
                                  bookmaker: Bookmaker.values[index],
                                  selected:
                                      _bookmaker == Bookmaker.values[index],
                                  onTap: () =>
                                      _selectBookmaker(Bookmaker.values[index]),
                                ),
                              ),
                              if (index < Bookmaker.values.length - 1)
                                const SizedBox(width: 7),
                            ],
                          ],
                        ),
                        const SizedBox(height: 14),
                        Text(
                          'BOOKING CODE',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 8.5,
                            fontWeight: FontWeight.w600,
                            letterSpacing: 1,
                            color: colors.muted,
                          ),
                        ),
                        const SizedBox(height: 8),
                        TextField(
                          key: const Key('analyzer-code'),
                          controller: _code,
                          textInputAction: TextInputAction.search,
                          textCapitalization: TextCapitalization.characters,
                          onSubmitted: (_) => _analyze(),
                          inputFormatters: <TextInputFormatter>[
                            FilteringTextInputFormatter.allow(
                              RegExp('[a-zA-Z0-9-]'),
                            ),
                            LengthLimitingTextInputFormatter(20),
                          ],
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 15,
                            fontWeight: FontWeight.w600,
                            letterSpacing: 1.6,
                            color: colors.ink,
                          ),
                          decoration: InputDecoration(
                            hintText:
                                'e.g. ${SampleData.sampleCodes[_bookmaker]}',
                            prefixIcon: const Icon(
                              Icons.confirmation_number_outlined,
                              size: 18,
                            ),
                            suffixIcon: _code.text.isEmpty
                                ? null
                                : IconButton(
                                    icon: const Icon(
                                      Icons.close_rounded,
                                      size: 16,
                                    ),
                                    onPressed: () {
                                      _code.clear();
                                      setState(() {});
                                    },
                                  ),
                          ),
                          onChanged: (_) => setState(() {}),
                        ),
                        const SizedBox(height: 8),
                        Row(
                          children: <Widget>[
                            Icon(
                              Icons.info_outline_rounded,
                              size: 12,
                              color: colors.faint,
                            ),
                            const SizedBox(width: 5),
                            Expanded(
                              child: Text(
                                AppScope.of(context).dataMode == 'live'
                                    ? 'Live lookup — the bookmaker must expose authorised code data.'
                                    : 'Offline/demo mode — sample analysis is used and clearly labelled.',
                                style: TextStyle(
                                  fontFamily: AppTheme.bodyFamily,
                                  fontSize: 9.5,
                                  height: 1.4,
                                  color: colors.faint,
                                ),
                              ),
                            ),
                            GestureDetector(
                              onTap: _useSample,
                              child: Text(
                                'Use ${_bookmaker.monogram} sample',
                                style: TextStyle(
                                  fontFamily: AppTheme.bodyFamily,
                                  fontSize: 9.5,
                                  fontWeight: FontWeight.w600,
                                  color: colors.brand,
                                ),
                              ),
                            ),
                            if (analysis != null) ...<Widget>[
                              const SizedBox(width: 12),
                              GestureDetector(
                                onTap: _clearAnalysis,
                                child: Text(
                                  'Clear',
                                  style: TextStyle(
                                    fontFamily: AppTheme.bodyFamily,
                                    fontSize: 9.5,
                                    fontWeight: FontWeight.w600,
                                    color: colors.muted,
                                  ),
                                ),
                              ),
                            ],
                          ],
                        ),
                        const SizedBox(height: 12),
                        SizedBox(
                          width: double.infinity,
                          child: FilledButton.icon(
                            key: const Key('analyze-code'),
                            onPressed: _loading ? null : _analyze,
                            icon: _loading
                                ? const SizedBox(
                                    height: 13,
                                    width: 13,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                      color: Colors.white,
                                    ),
                                  )
                                : const Icon(
                                    Icons.auto_awesome_rounded,
                                    size: 16,
                                  ),
                            label: Text(
                              _loading ? 'Reading the slip' : 'Analyze code',
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              if (_loading)
                const SliverToBoxAdapter(
                  child: Padding(
                    padding: EdgeInsets.fromLTRB(20, 12, 20, 0),
                    child: _AnalyzingCard(),
                  ),
                )
              else if (analysis != null)
                ..._resultSlivers(context, analysis)
              else
                ..._emptySlivers(context),
              const SliverToBoxAdapter(child: SizedBox(height: 30)),
            ],
          ),
        ),
      ),
    );
  }

  List<Widget> _resultSlivers(BuildContext context, SlipAnalysis analysis) {
    final suggestions = _showAllSuggestions
        ? analysis.suggestions
        : analysis.suggestions.take(4).toList();
    final changes = analysis.suggestions
        .where((suggestion) => !suggestion.isCurrent)
        .length;

    return <Widget>[
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
          child: _VerdictCard(analysis: analysis),
        ),
      ),
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
          child: AppCard(
            padding: const EdgeInsets.fromLTRB(14, 13, 14, 8),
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
                            'What the model suggests',
                            style: Theme.of(context).textTheme.titleSmall
                                ?.copyWith(fontSize: 13),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            'The best model market for each game. A high '
                            'probability is still not a guarantee.',
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 9.5,
                              height: 1.4,
                              color: context.colors.muted,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    Pill(
                      label: changes == 0 ? 'All agree' : '$changes to change',
                      foreground: changes == 0
                          ? context.colors.brand
                          : context.colors.amber,
                      background: changes == 0
                          ? context.colors.brandSoft
                          : context.colors.amberSoft,
                      compact: true,
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                for (
                  var index = 0;
                  index < suggestions.length;
                  index++
                ) ...<Widget>[
                  _SuggestionRow(
                    suggestion: suggestions[index],
                    inSlip: AppScope.of(context)
                        .isFixtureInSlip(suggestions[index].fixture.id),
                    onAdd: () => _addSuggestion(suggestions[index]),
                  ),
                  if (index < suggestions.length - 1)
                    Divider(height: 1, color: context.colors.line),
                ],
                if (analysis.suggestions.length > 4)
                  Align(
                    alignment: Alignment.center,
                    child: TextButton(
                      onPressed: () => setState(
                        () => _showAllSuggestions = !_showAllSuggestions,
                      ),
                      child: Text(
                        _showAllSuggestions
                            ? 'Show fewer'
                            : 'Show all ${analysis.suggestions.length} games',
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
      if (analysis.flags.isNotEmpty)
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
            child: AppCard(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Row(
                    children: <Widget>[
                      Icon(
                        Icons.warning_amber_rounded,
                        size: 14,
                        color: context.colors.amber,
                      ),
                      const SizedBox(width: 7),
                      Text(
                        'What stands out',
                        style: Theme.of(context).textTheme.titleSmall
                            ?.copyWith(fontSize: 13),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  for (final flag in analysis.flags)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 7),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: Container(
                              height: 4,
                              width: 4,
                              decoration: BoxDecoration(
                                color: context.colors.amber,
                                shape: BoxShape.circle,
                              ),
                            ),
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              flag,
                              style: TextStyle(
                                fontFamily: AppTheme.bodyFamily,
                                fontSize: 10.5,
                                height: 1.5,
                                color: context.colors.muted,
                              ),
                            ),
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
          padding: const EdgeInsets.fromLTRB(20, 18, 20, 0),
          child: SectionHeader(
            title: 'Every leg',
            subtitle: 'Model versus the bookmaker-implied chance',
          ),
        ),
      ),
      SliverPadding(
        padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
        sliver: SliverList.separated(
          itemCount: analysis.legs.length,
          separatorBuilder: (_, _) => const SizedBox(height: 8),
          itemBuilder: (context, index) =>
              _LegCard(index: index + 1, leg: analysis.legs[index]),
        ),
      ),
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
          child: InfoBanner(
            tone: InfoTone.amber,
            icon: Icons.science_outlined,
            message:
                'Demo lookup. This build grades a sample ${analysis.bookmaker.label} '
                'slip; it does not fetch the real code. A live lookup requires the '
                'bookmaker API.',
          ),
        ),
      ),
      const SliverToBoxAdapter(
        child: Padding(
          padding: EdgeInsets.fromLTRB(20, 8, 20, 0),
          child: InfoBanner(
            message:
                'Combining probabilities assumes independent legs; correlated '
                'picks can reduce the true chance. 18+ · probabilities are not '
                'guarantees.',
          ),
        ),
      ),
    ];
  }

  List<Widget> _emptySlivers(BuildContext context) {
    final colors = context.colors;
    return <Widget>[
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
          child: AppCard(
            padding: const EdgeInsets.all(15),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Icon(
                      Icons.document_scanner_outlined,
                      size: 16,
                      color: colors.brand,
                    ),
                    const SizedBox(width: 7),
                    Text(
                      'How it works',
                      style: Theme.of(context).textTheme.titleSmall
                          ?.copyWith(fontSize: 13),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                for (var index = 0; index < 3; index++) ...<Widget>[
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Container(
                        height: 22,
                        width: 24,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          color: colors.surfaceMuted,
                          borderRadius: BorderRadius.circular(7),
                          border: Border.all(color: colors.line),
                        ),
                        child: Text(
                          '0${index + 1}',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 8,
                            fontWeight: FontWeight.w600,
                            color: colors.brand,
                          ),
                        ),
                      ),
                      const SizedBox(width: 9),
                      Expanded(
                        child: Text(
                          <String>[
                            'Choose the bookmaker and paste the booking code.',
                            'Betly resolves every game on the slip.',
                            'Each leg is graded against the model and the bookmaker price.',
                          ][index],
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 11,
                            height: 1.5,
                            color: colors.inkSoft,
                          ),
                        ),
                      ),
                    ],
                  ),
                  if (index < 2)
                    Padding(
                      padding: const EdgeInsets.only(
                        left: 11,
                        top: 4,
                        bottom: 4,
                      ),
                      child: Container(
                        height: 10,
                        width: 1,
                        color: colors.line,
                      ),
                    ),
                ],
              ],
            ),
          ),
        ),
      ),
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
          child: AppCard(
            padding: const EdgeInsets.all(15),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  'What the numbers mean',
                  style: Theme.of(context).textTheme.titleSmall
                      ?.copyWith(fontSize: 13),
                ),
                const SizedBox(height: 8),
                for (final row in <(String, String)>[
                  ('Model', 'Betly’s probability for that leg.'),
                  (
                    'Confidence',
                    'The model’s relative confidence in the available data.',
                  ),
                ])
                  Padding(
                    padding: const EdgeInsets.only(bottom: 5),
                    child: Text.rich(
                      TextSpan(
                        children: <InlineSpan>[
                          TextSpan(
                            text: '${row.$1}  ',
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              color: colors.inkSoft,
                            ),
                          ),
                          TextSpan(text: row.$2),
                        ],
                      ),
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 10.5,
                        height: 1.5,
                        color: colors.muted,
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
      const SliverToBoxAdapter(
        child: Padding(
          padding: EdgeInsets.fromLTRB(20, 10, 20, 0),
          child: InfoBanner(
            icon: Icons.shield_outlined,
            message:
                'This demo grades sample slips. No booking code is sent to a '
                'bookmaker and no code is invented.',
          ),
        ),
      ),
    ];
  }
}

class _VerdictCard extends StatelessWidget {
  const _VerdictCard({required this.analysis});

  final SlipAnalysis analysis;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final gradeColor = switch (analysis.grade) {
      SlipGrade.strong => colors.brand,
      SlipGrade.moderate => colors.amber,
      SlipGrade.risky => colors.rose,
      SlipGrade.longShot => colors.rose,
    };
    final gradeSurface = switch (analysis.grade) {
      SlipGrade.strong => colors.brandSoft,
      SlipGrade.moderate => colors.amberSoft,
      SlipGrade.risky => colors.roseSoft,
      SlipGrade.longShot => colors.roseSoft,
    };

    return AppCard(
      padding: const EdgeInsets.fromLTRB(15, 14, 15, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Text(
                'MODEL VERDICT',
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
                label: analysis.grade.label,
                foreground: gradeColor,
                background: gradeSurface,
                compact: true,
              ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: <Widget>[
              Text(
                _formatProbability(analysis.overallProbability),
                style: TextStyle(
                  fontFamily: AppTheme.displayFamily,
                  fontSize: 34,
                  height: 0.95,
                  fontWeight: FontWeight.w700,
                  letterSpacing: -1.6,
                  color: colors.ink,
                ),
              ),
              const Spacer(),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: <Widget>[
                  Text(
                    '${analysis.bookmaker.label} · ${analysis.legs.length} legs',
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 10,
                      fontWeight: FontWeight.w600,
                      color: colors.inkSoft,
                    ),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    'CODE ${analysis.code}',
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 8,
                      fontWeight: FontWeight.w500,
                      letterSpacing: 0.4,
                      color: colors.faint,
                    ),
                  ),
                ],
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            'Combined model probability of the full slip landing',
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 9.5,
              color: colors.muted,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            analysis.grade.note,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 10.5,
              height: 1.5,
              color: colors.muted,
            ),
          ),
          const SizedBox(height: 12),
          Container(height: 1, color: colors.line),
          const SizedBox(height: 11),
          Row(
            children: <Widget>[
              _VerdictMetric(value: '${analysis.legs.length}', label: 'Legs'),
              _VerdictDivider(),
              _VerdictMetric(
                value: '${analysis.averageLeg.toStringAsFixed(1)}%',
                label: 'Average leg',
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _VerdictMetric extends StatelessWidget {
  const _VerdictMetric({required this.value, required this.label});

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
              fontSize: 13,
              height: 1,
              fontWeight: FontWeight.w600,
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
              fontSize: 6.8,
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

class _VerdictDivider extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Container(
      height: 20,
      width: 1,
      margin: const EdgeInsets.symmetric(horizontal: 8),
      color: context.colors.line,
    );
  }
}

class _SuggestionRow extends StatelessWidget {
  const _SuggestionRow({
    required this.suggestion,
    required this.inSlip,
    required this.onAdd,
  });

  final LegSuggestion suggestion;
  final bool inSlip;
  final VoidCallback onAdd;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final offline = AppScope.of(context).connectionLost;
    final strengthColor = switch (suggestion.strength) {
      LegStrength.strong => colors.brand,
      LegStrength.lean => colors.sky,
      LegStrength.weak => colors.amber,
      LegStrength.drop => colors.rose,
    };

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 9),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Flexible(
                      child: Text(
                        suggestion.fixtureLabel,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 11.5,
                          fontWeight: FontWeight.w600,
                          color: colors.ink,
                        ),
                      ),
                    ),
                    if (suggestion.isCurrent) ...<Widget>[
                      const SizedBox(width: 5),
                      Pill(
                        label: 'Your pick',
                        foreground: colors.brand,
                        background: colors.brandSoft,
                        compact: true,
                      ),
                    ],
                  ],
                ),
                const SizedBox(height: 2),
                Text(
                  '${suggestion.marketName} · ${suggestion.outcomeLabel}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 10,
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
              Text(
                _formatProbability(suggestion.probability),
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                  color: strengthColor,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                suggestion.isCurrent
                    ? 'CURRENT'
                    : 'WAS ${suggestion.currentProbability.toStringAsFixed(0)}%',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 7,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 0.3,
                  color: colors.faint,
                ),
              ),
            ],
          ),
          const SizedBox(width: 8),
          if (!suggestion.canAdd)
            Text(
              'Closed',
              style: TextStyle(
                fontFamily: AppTheme.bodyFamily,
                fontSize: 9,
                color: colors.faint,
              ),
            )
          else if (inSlip)
            Row(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                Icon(Icons.check_circle_rounded, size: 15, color: colors.brand),
                const SizedBox(width: 3),
                Text(
                  'Added',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9,
                    fontWeight: FontWeight.w700,
                    color: colors.brand,
                  ),
                ),
              ],
            )
          else
            OutlinedButton.icon(
              onPressed: offline ? null : onAdd,
              icon: Icon(
                offline ? Icons.lock_outline_rounded : Icons.add_rounded,
                size: 13,
              ),
              label: const Text('Add'),
              style: OutlinedButton.styleFrom(
                foregroundColor: colors.brand,
                disabledForegroundColor: colors.faint,
                backgroundColor: offline
                    ? colors.surfaceMuted
                    : colors.brandSoft,
                disabledBackgroundColor: colors.surfaceMuted,
                side: BorderSide(
                  color: offline
                      ? colors.line
                      : colors.brand.withValues(alpha: 0.22),
                ),
                padding: const EdgeInsets.symmetric(horizontal: 7),
                minimumSize: const Size(0, 28),
                tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                textStyle: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 9,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _LegCard extends StatelessWidget {
  const _LegCard({required this.index, required this.leg});

  final int index;
  final SlipLeg leg;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final strengthColor = switch (leg.strength) {
      LegStrength.strong => colors.brand,
      LegStrength.lean => colors.sky,
      LegStrength.weak => colors.amber,
      LegStrength.drop => colors.rose,
    };

    return AppCard(
      padding: const EdgeInsets.fromLTRB(13, 11, 13, 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                index.toString().padLeft(2, '0'),
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 9,
                  fontWeight: FontWeight.w600,
                  color: colors.faint,
                ),
              ),
              const SizedBox(width: 9),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      leg.fixtureLabel,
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
                    Text(
                      '${leg.marketName} · ${leg.outcomeLabel}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 10,
                        color: colors.muted,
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
                    _formatProbability(leg.probability),
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 11.5,
                      fontWeight: FontWeight.w700,
                      color: strengthColor,
                    ),
                  ),
                  const SizedBox(height: 3),
                  Pill(
                    label: leg.strength.label,
                    foreground: strengthColor,
                    background: strengthColor.withValues(alpha: 0.1),
                    compact: true,
                  ),
                ],
              ),
            ],
          ),
          const SizedBox(height: 9),
          Container(height: 1, color: colors.line),
          const SizedBox(height: 8),
          Row(
            children: <Widget>[
              _LegMetric(
                label: 'Model',
                value: '${leg.probability.toStringAsFixed(0)}%',
                color: strengthColor,
              ),
              _LegMetric(
                label: 'Confidence',
                value: leg.confidence.label,
                color: colors.inkSoft,
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _LegMetric extends StatelessWidget {
  const _LegMetric({
    required this.label,
    required this.value,
    required this.color,
  });

  final String label;
  final String value;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Row(
        children: <Widget>[
          Text(
            label.toUpperCase(),
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 6.8,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.5,
              color: context.colors.faint,
            ),
          ),
          const SizedBox(width: 4),
          Text(
            value,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 9,
              fontWeight: FontWeight.w600,
              color: color,
            ),
          ),
        ],
      ),
    );
  }
}

class _AnalyzingCard extends StatelessWidget {
  const _AnalyzingCard();

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return AppCard(
      padding: const EdgeInsets.all(15),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              SizedBox(
                height: 16,
                width: 16,
                child: CircularProgressIndicator(
                  strokeWidth: 2,
                  color: colors.brand,
                ),
              ),
              const SizedBox(width: 9),
              Text(
                'Reading the booking code',
                style: Theme.of(context).textTheme.titleSmall
                    ?.copyWith(fontSize: 12.5),
              ),
            ],
          ),
          const SizedBox(height: 10),
          ClipRRect(
            borderRadius: BorderRadius.circular(3),
            child: LinearProgressIndicator(
              minHeight: 3,
              backgroundColor: colors.surfaceSunken,
              color: colors.brand,
            ),
          ),
        ],
      ),
    );
  }
}

String _formatProbability(double value) {
  if (value > 0 && value < 0.1) {
    return '<0.1%';
  }
  return '${value.toStringAsFixed(1)}%';
}
