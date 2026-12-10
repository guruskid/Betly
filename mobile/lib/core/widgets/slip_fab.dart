import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// The slip builder lives outside the tab bar: a floating right-hand action
/// that stays available while browsing.
class SlipFab extends StatelessWidget {
  const SlipFab({super.key, required this.count, required this.onPressed});

  final int count;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return Semantics(
      button: true,
      label: 'Open slip builder with $count selection${count == 1 ? '' : 's'}',
      child: DecoratedBox(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(18),
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: <Color>[colors.brandDeep, colors.brand],
          ),
          border: Border.all(
            color: Colors.white.withValues(alpha: isDark ? 0.08 : 0.16),
          ),
          boxShadow: <BoxShadow>[
            BoxShadow(
              color: colors.brandDeep.withValues(alpha: isDark ? 0.4 : 0.28),
              blurRadius: 22,
              offset: const Offset(0, 10),
            ),
          ],
        ),
        child: Material(
          type: MaterialType.transparency,
          borderRadius: BorderRadius.circular(18),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onPressed,
            child: SizedBox(
              height: 56,
              width: 56,
              child: Stack(
                clipBehavior: Clip.none,
                alignment: Alignment.center,
                children: <Widget>[
                  const Icon(
                    Icons.receipt_long_rounded,
                    size: 22,
                    color: Color(0xFFF6F4EC),
                  ),
                  if (count > 0)
                    Positioned(
                      top: 7,
                      right: 7,
                      child: Container(
                        constraints: const BoxConstraints(minWidth: 18),
                        height: 18,
                        padding: const EdgeInsets.symmetric(horizontal: 4),
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          color: const Color(0xFFF6F4EC),
                          borderRadius: BorderRadius.circular(9),
                          border: Border.all(
                            color: colors.brandDeep,
                            width: 1.5,
                          ),
                        ),
                        child: AnimatedSwitcher(
                          duration: const Duration(milliseconds: 180),
                          child: Text(
                            count > 9 ? '9+' : '$count',
                            key: ValueKey<int>(count),
                            style: TextStyle(
                              fontFamily: AppTheme.monoFamily,
                              fontSize: 8.5,
                              height: 1,
                              fontWeight: FontWeight.w700,
                              color: colors.brandDeep,
                            ),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
