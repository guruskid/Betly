import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

class BetlyBottomNav extends StatelessWidget {
  const BetlyBottomNav({
    super.key,
    required this.index,
    required this.onSelect,
  });

  final int index;
  final ValueChanged<int> onSelect;

  static const _items = <({String label, IconData icon, IconData activeIcon})>[
    (label: 'Today', icon: Icons.bolt_outlined, activeIcon: Icons.bolt_rounded),
    (
      label: 'Predictions',
      icon: Icons.sports_soccer_outlined,
      activeIcon: Icons.sports_soccer,
    ),
    (
      label: 'Live',
      icon: Icons.sensors_outlined,
      activeIcon: Icons.sensors,
    ),
    (
      label: 'Analyzer',
      icon: Icons.science_outlined,
      activeIcon: Icons.science,
    ),
    (
      label: 'Results',
      icon: Icons.verified_outlined,
      activeIcon: Icons.verified,
    ),
    (
      label: 'You',
      icon: Icons.person_outline_rounded,
      activeIcon: Icons.person_rounded,
    ),
  ];

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final bottomInset = MediaQuery.paddingOf(context).bottom;

    return Padding(
      padding: EdgeInsets.fromLTRB(
        12,
        0,
        12,
        bottomInset > 0 ? bottomInset : 12,
      ),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: colors.surface,
          borderRadius: BorderRadius.circular(22),
          border: Border.all(color: colors.line),
          boxShadow: <BoxShadow>[
            BoxShadow(
              color: colors.shadow.withValues(alpha: 0.1),
              blurRadius: 26,
              offset: const Offset(0, 10),
            ),
          ],
        ),
        child: Material(
          color: Colors.transparent,
          borderRadius: BorderRadius.circular(22),
          clipBehavior: Clip.antiAlias,
          child: Padding(
            padding: const EdgeInsets.all(6),
            child: Row(
              children: <Widget>[
                for (var itemIndex = 0; itemIndex < _items.length; itemIndex++)
                  Expanded(
                    child: _NavItem(
                      label: _items[itemIndex].label,
                      icon: _items[itemIndex].icon,
                      activeIcon: _items[itemIndex].activeIcon,
                      active: index == itemIndex,
                      onTap: () => onSelect(itemIndex),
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

class _NavItem extends StatelessWidget {
  const _NavItem({
    required this.label,
    required this.icon,
    required this.activeIcon,
    required this.active,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final IconData activeIcon;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final foreground = active ? colors.brand : colors.muted;

    return Semantics(
      button: true,
      selected: active,
      label: '$label tab${active ? ', selected' : ''}',
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 50),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 220),
            curve: Curves.easeOutCubic,
            padding: const EdgeInsets.symmetric(vertical: 7, horizontal: 2),
            decoration: BoxDecoration(
              color: active ? colors.brandSoft : Colors.transparent,
              borderRadius: BorderRadius.circular(16),
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                Icon(active ? activeIcon : icon, size: 21, color: foreground),
                const SizedBox(height: 3),
                Flexible(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 9.5,
                      height: 1.1,
                      fontWeight: active ? FontWeight.w700 : FontWeight.w500,
                      letterSpacing: 0.1,
                      color: foreground,
                    ),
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
