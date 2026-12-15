import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../../state/app_state.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';
import 'app_card.dart';

/// Displays the Qwen/Deterministic review attached to a fixture.
///
/// This never calculates or changes a probability; it only renders the
/// validated prose and evidence summary produced by the engine.
class AiReviewCard extends StatelessWidget {
  const AiReviewCard({super.key, required this.analysis});

  final AiAnalysis analysis;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final badgeColor = analysis.isQwen ? colors.brand : colors.inkSoft;
    final badgeSurface = analysis.isQwen
        ? colors.brandSoft
        : colors.surfaceSunken;

    return AppCard(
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
                  'AI review',
                  style: Theme.of(
                    context,
                  ).textTheme.titleSmall?.copyWith(fontSize: 13.5),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: badgeSurface,
                  borderRadius: BorderRadius.circular(7),
                ),
                child: Text(
                  analysis.badgeLabel.toUpperCase(),
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8,
                    fontWeight: FontWeight.w600,
                    letterSpacing: 0.6,
                    color: badgeColor,
                  ),
                ),
              ),
            ],
          ),
          if (analysis.recommendedReview) ...<Widget>[
            const SizedBox(height: 9),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
              decoration: BoxDecoration(
                color: colors.amberSoft,
                borderRadius: BorderRadius.circular(7),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  Icon(Icons.flag_outlined, size: 12, color: colors.amber),
                  const SizedBox(width: 5),
                  Text(
                    'Manual review recommended',
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 10,
                      fontWeight: FontWeight.w600,
                      color: colors.amber,
                    ),
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 11),
          if (analysis.summary.isNotEmpty)
            Text(
              analysis.summary,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                fontSize: 13,
                height: 1.55,
                color: colors.inkSoft,
              ),
            ),
          if (analysis.teamHome.isNotEmpty || analysis.teamAway.isNotEmpty) ...<Widget>[
            const SizedBox(height: 12),
            Container(height: 1, color: colors.line),
            const SizedBox(height: 10),
            if (analysis.teamHome.isNotEmpty)
              _ReviewLine(label: 'Home', text: analysis.teamHome),
            if (analysis.teamAway.isNotEmpty) ...<Widget>[
              const SizedBox(height: 6),
              _ReviewLine(label: 'Away', text: analysis.teamAway),
            ],
          ],
          if (analysis.marketNotes.isNotEmpty) ...<Widget>[
            const SizedBox(height: 12),
            Container(height: 1, color: colors.line),
            const SizedBox(height: 10),
            for (final note in analysis.marketNotes.take(3)) ...<Widget>[
              _ReviewLine(label: note.marketName, text: note.assessment),
              const SizedBox(height: 6),
            ],
          ],
          if (analysis.modelDisagreement.isNotEmpty) ...<Widget>[
            const SizedBox(height: 6),
            Container(height: 1, color: colors.line),
            const SizedBox(height: 10),
            for (final item in analysis.modelDisagreement.take(2)) ...<Widget>[
              _ReviewLine(label: 'Models differ', text: item),
              const SizedBox(height: 6),
            ],
          ],
          if (analysis.riskItems.isNotEmpty) ...<Widget>[
            const SizedBox(height: 4),
            Container(height: 1, color: colors.line),
            const SizedBox(height: 10),
            for (final item in analysis.riskItems.take(2)) ...<Widget>[
              _ReviewLine(label: 'Watch', text: item),
              const SizedBox(height: 6),
            ],
          ],
          if (analysis.missingInformation.isNotEmpty) ...<Widget>[
            const SizedBox(height: 4),
            Text(
              'Missing: ${analysis.missingInformation.take(3).join(' · ')}',
              style: TextStyle(
                fontFamily: AppTheme.bodyFamily,
                fontSize: 10,
                height: 1.4,
                color: colors.faint,
              ),
            ),
          ],
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Icon(Icons.info_outline_rounded, size: 12, color: colors.faint),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  'AI review of model output · not a separate prediction',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8,
                    height: 1.4,
                    letterSpacing: 0.3,
                    color: colors.faint,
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

class _ReviewLine extends StatelessWidget {
  const _ReviewLine({required this.label, required this.text});

  final String label;
  final String text;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        SizedBox(
          width: 86,
          child: Text(
            label,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 11,
              height: 1.45,
              fontWeight: FontWeight.w600,
              color: colors.ink,
            ),
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: Text(
            text,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 11,
              height: 1.45,
              color: colors.muted,
            ),
          ),
        ),
      ],
    );
  }
}

/// Loads (or shows) the AI review for a fixture. If no stored review exists
/// yet, the server queues one and returns a pending status; the card explains
/// that and lets the visitor check again.
class AiReviewPanel extends StatefulWidget {
  const AiReviewPanel({super.key, required this.fixtureId, this.initial});

  final String fixtureId;
  final AiAnalysis? initial;

  @override
  State<AiReviewPanel> createState() => _AiReviewPanelState();
}

class _AiReviewPanelState extends State<AiReviewPanel> {
  AiAnalysis? _analysis;
  bool _loading = false;
  bool _loaded = false;

  @override
  void initState() {
    super.initState();
    _analysis = widget.initial;
    if (_analysis == null || !_analysis!.hasContent) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    }
  }

  Future<void> _load() async {
    if (_loading || !mounted) {
      return;
    }
    setState(() => _loading = true);
    final result = await AppScope.read(context).loadFixtureAnalysis(widget.fixtureId);
    if (!mounted) {
      return;
    }
    setState(() {
      _loading = false;
      _loaded = true;
      if (result != null) {
        _analysis = result;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final analysis = _analysis;
    if (analysis != null && analysis.hasContent) {
      return AiReviewCard(analysis: analysis);
    }

    final pending = analysis != null ? analysis.isPending : !_loaded;
    return AppCard(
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
                  'AI review',
                  style: Theme.of(
                    context,
                  ).textTheme.titleSmall?.copyWith(fontSize: 13.5),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: colors.surfaceSunken,
                  borderRadius: BorderRadius.circular(7),
                ),
                child: Text(
                  pending ? 'PREPARING' : 'UNAVAILABLE',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8,
                    fontWeight: FontWeight.w600,
                    letterSpacing: 0.6,
                    color: colors.muted,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            pending
                ? 'The AI review for this match is being prepared. '
                      'Probabilities above come from the mathematical model.'
                : 'No AI review is available for this match right now.',
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
              fontSize: 12.5,
              height: 1.5,
              color: colors.muted,
            ),
          ),
          const SizedBox(height: 10),
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
              onPressed: _loading ? null : _load,
              icon: _loading
                  ? const SizedBox(
                      height: 12,
                      width: 12,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.refresh_rounded, size: 14),
              label: Text(_loading ? 'Checking…' : 'Check again'),
            ),
          ),
        ],
      ),
    );
  }
}
