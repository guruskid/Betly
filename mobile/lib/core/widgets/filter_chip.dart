import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// Compact pill filter used across the desk, predictions and inbox.
class BetlyFilterChip extends StatelessWidget {
  const BetlyFilterChip({
    super.key,
    required this.label,
    required this.selected,
    required this.onTap,
    this.count,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;
  final int? count;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Material(
      color: selected ? colors.brand : colors.surface,
      borderRadius: BorderRadius.circular(9),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(9),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(9),
            border: Border.all(color: selected ? colors.brand : colors.line),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              Text(
                label,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                  color: selected ? colors.onBrand : colors.inkSoft,
                ),
              ),
              if (count != null) ...<Widget>[
                const SizedBox(width: 5),
                Text(
                  '$count',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8.5,
                    fontWeight: FontWeight.w600,
                    color: selected
                        ? colors.onBrand.withValues(alpha: 0.7)
                        : colors.faint,
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
