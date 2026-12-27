import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// Small info icon that opens an explanation of a prediction market.
class MarketInfoButton extends StatelessWidget {
  const MarketInfoButton({super.key, required this.pick, this.size = 13});

  final Prediction pick;
  final double size;

  Future<void> _show(BuildContext context) async {
    final description = pick.marketDescription.trim().isNotEmpty
        ? pick.marketDescription.trim()
        : 'Model probabilities for ${pick.marketName}. Odds and settlement follow the bookmaker rules for this market.';

    await showDialog<void>(
      context: context,
      builder: (dialogContext) {
        final colors = dialogContext.colors;
        return AlertDialog(
          backgroundColor: colors.surface,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(18),
          ),
          titlePadding: const EdgeInsets.fromLTRB(18, 16, 10, 0),
          contentPadding: const EdgeInsets.fromLTRB(18, 10, 18, 18),
          title: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      pick.category.label.toUpperCase(),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 9,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 1,
                        color: colors.brand,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      pick.marketName,
                      style: TextStyle(
                        fontFamily: AppTheme.displayFamily,
                        fontSize: 16,
                        fontWeight: FontWeight.w700,
                        color: colors.ink,
                      ),
                    ),
                  ],
                ),
              ),
              IconButton(
                padding: EdgeInsets.zero,
                constraints: const BoxConstraints(minWidth: 32, minHeight: 32),
                onPressed: () => Navigator.of(dialogContext).pop(),
                tooltip: 'Close',
                icon: Icon(Icons.close_rounded, size: 18, color: colors.muted),
              ),
            ],
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                description,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 12,
                  height: 1.5,
                  color: colors.inkSoft,
                ),
              ),
              const SizedBox(height: 12),
              Text(
                'Probability is a model estimate, not a guarantee. Odds and settlement follow the bookmaker rules.',
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 10,
                  height: 1.45,
                  color: colors.faint,
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Semantics(
      button: true,
      label: 'About ${pick.marketName}',
      child: Material(
        color: Colors.transparent,
        child: InkResponse(
          onTap: () => _show(context),
          radius: 16,
          child: Padding(
            padding: const EdgeInsets.all(3),
            child: Icon(
              Icons.info_outline_rounded,
              size: size,
              color: colors.muted,
            ),
          ),
        ),
      ),
    );
  }
}
