import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// A consistent editorial page header used by every root tab.
class ScreenHeader extends StatelessWidget {
  const ScreenHeader({
    super.key,
    required this.eyebrow,
    required this.title,
    this.subtitle,
    this.trailing,
    this.leading,
    this.padding = const EdgeInsets.fromLTRB(20, 10, 20, 0),
  });

  final String eyebrow;
  final String title;
  final String? subtitle;
  final Widget? trailing;
  final Widget? leading;
  final EdgeInsetsGeometry padding;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;
    return Padding(
      padding: padding,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          if (leading != null) ...<Widget>[leading!, const SizedBox(width: 12)],
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  eyebrow.toUpperCase(),
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 9,
                    fontWeight: FontWeight.w600,
                    letterSpacing: 1.3,
                    color: colors.muted,
                  ),
                ),
                const SizedBox(height: 6),
                Text(title, style: text.displaySmall?.copyWith(fontSize: 27)),
                if (subtitle != null) ...<Widget>[
                  const SizedBox(height: 5),
                  Text(
                    subtitle!,
                    style: text.bodySmall?.copyWith(
                      fontSize: 12.5,
                      color: colors.muted,
                      height: 1.45,
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (trailing != null) ...<Widget>[
            const SizedBox(width: 12),
            trailing!,
          ],
        ],
      ),
    );
  }
}

class HeaderIconButton extends StatelessWidget {
  const HeaderIconButton({
    super.key,
    required this.icon,
    this.onTap,
    this.showDot = false,
    this.tooltip,
  });

  final IconData icon;
  final VoidCallback? onTap;
  final bool showDot;
  final String? tooltip;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final button = Material(
      color: colors.surface,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          height: 40,
          width: 40,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: colors.line),
          ),
          child: Stack(
            alignment: Alignment.center,
            children: <Widget>[
              Icon(icon, size: 18, color: colors.ink),
              if (showDot)
                Positioned(
                  right: 11,
                  top: 11,
                  child: Container(
                    height: 6,
                    width: 6,
                    decoration: BoxDecoration(
                      color: colors.rose,
                      shape: BoxShape.circle,
                      border: Border.all(color: colors.surface, width: 1.2),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
    if (tooltip == null) {
      return button;
    }
    return Tooltip(message: tooltip!, child: button);
  }
}

class InfoBanner extends StatelessWidget {
  const InfoBanner({
    super.key,
    required this.message,
    this.icon = Icons.shield_outlined,
    this.tone = InfoTone.neutral,
  });

  final String message;
  final IconData icon;
  final InfoTone tone;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final (background, foreground) = switch (tone) {
      InfoTone.neutral => (colors.surfaceMuted, colors.muted),
      InfoTone.brand => (colors.brandSoft, colors.brand),
      InfoTone.amber => (colors.amberSoft, colors.amber),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: foreground.withValues(alpha: 0.16)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Icon(icon, size: 15, color: foreground),
          const SizedBox(width: 9),
          Expanded(
            child: Text(
              message,
              style: TextStyle(
                fontFamily: AppTheme.bodyFamily,
                fontSize: 11.5,
                height: 1.45,
                color: foreground,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

enum InfoTone { neutral, brand, amber }

class DotDivider extends StatelessWidget {
  const DotDivider({super.key, this.spacing = 6});

  final double spacing;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        Container(
          height: 3,
          width: 3,
          decoration: BoxDecoration(
            color: colors.faint,
            shape: BoxShape.circle,
          ),
        ),
        SizedBox(width: spacing),
        Container(
          height: 3,
          width: 3,
          decoration: BoxDecoration(
            color: colors.faint,
            shape: BoxShape.circle,
          ),
        ),
        SizedBox(width: spacing),
        Container(
          height: 3,
          width: 3,
          decoration: BoxDecoration(
            color: colors.faint,
            shape: BoxShape.circle,
          ),
        ),
      ],
    );
  }
}
