import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';
import '../../data/models.dart';

String sportLabelForKey(String sport) {
  return switch (sport) {
    'football' => 'Football',
    'basketball' => 'Basketball',
    'tennis' => 'Tennis',
    'rugby' => 'Rugby',
    'ice_hockey' => 'Ice Hockey',
    'cricket' => 'Cricket',
    _ => 'Sport',
  };
}

IconData sportIconData(String sport) {
  return switch (sport) {
    'football' => Icons.sports_soccer_rounded,
    'basketball' => Icons.sports_basketball_rounded,
    'tennis' => Icons.sports_tennis_rounded,
    'rugby' => Icons.sports_rugby_rounded,
    'ice_hockey' => Icons.sports_hockey_rounded,
    'cricket' => Icons.sports_cricket_rounded,
    _ => Icons.sports_rounded,
  };
}

/// Scrollable segmented sport switcher used on list screens.
class BetlySportTabs extends StatelessWidget {
  const BetlySportTabs({
    super.key,
    required this.sports,
    required this.active,
    required this.onSelect,
    this.padding = const EdgeInsets.fromLTRB(20, 14, 20, 0),
  });

  final List<SportOption> sports;
  final String active;
  final ValueChanged<String> onSelect;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: padding,
      child: Container(
        padding: const EdgeInsets.all(4),
        decoration: BoxDecoration(
          color: colors.surfaceSunken,
          borderRadius: BorderRadius.circular(15),
          border: Border.all(color: colors.line),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            for (final sport in sports)
              Padding(
                padding: EdgeInsets.only(right: sport == sports.last ? 0 : 3),
                child: _SportTab(
                  sport: sport,
                  selected: sport.key == active,
                  onTap: () => onSelect(sport.key),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _SportTab extends StatelessWidget {
  const _SportTab({
    required this.sport,
    required this.selected,
    required this.onTap,
  });

  final SportOption sport;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final foreground = selected ? colors.onBrand : colors.inkSoft;
    return Material(
      color: selected ? colors.brand : Colors.transparent,
      borderRadius: BorderRadius.circular(11),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(11),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 200),
          curve: Curves.easeOutCubic,
          padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 8),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(11),
            boxShadow: selected
                ? <BoxShadow>[
                    BoxShadow(
                      color: colors.brand.withValues(alpha: 0.28),
                      blurRadius: 12,
                      offset: const Offset(0, 4),
                    ),
                  ]
                : const <BoxShadow>[],
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              Container(
                height: 24,
                width: 24,
                decoration: BoxDecoration(
                  color: selected
                      ? Colors.white.withValues(alpha: 0.16)
                      : colors.surface,
                  borderRadius: BorderRadius.circular(8),
                  border: selected ? null : Border.all(color: colors.line),
                ),
                alignment: Alignment.center,
                child: Icon(
                  sportIconData(sport.key),
                  size: 14,
                  color: selected ? colors.onBrand : colors.brand,
                ),
              ),
              const SizedBox(width: 7),
              Text(
                sport.label,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 11,
                  fontWeight: FontWeight.w700,
                  letterSpacing: -0.1,
                  color: foreground,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
