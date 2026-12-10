import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// The deep forest brand band used for the desk header and key actions.
class BrandBand extends StatelessWidget {
  const BrandBand({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(16),
    this.radius = 16,
    this.flushTop = false,
  });

  final Widget child;
  final EdgeInsetsGeometry padding;
  final double radius;
  final bool flushTop;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final borderRadius = BorderRadius.vertical(
      top: Radius.circular(flushTop ? 0 : radius),
      bottom: Radius.circular(radius),
    );
    return Container(
      decoration: BoxDecoration(
        borderRadius: borderRadius,
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: <Color>[
            colors.brandDeep,
            Color.lerp(colors.brandDeep, colors.brand, isDark ? 0.22 : 0.38)!,
            colors.brandDeep,
          ],
          stops: const <double>[0, 0.55, 1],
        ),
        boxShadow: isDark
            ? null
            : <BoxShadow>[
                BoxShadow(
                  color: colors.brandDeep.withValues(alpha: 0.12),
                  blurRadius: 24,
                  offset: const Offset(0, 8),
                ),
              ],
      ),
      child: ClipRRect(
        borderRadius: borderRadius,
        child: Stack(
          children: <Widget>[
            Positioned.fill(
              child: CustomPaint(
                painter: _BandTexturePainter(
                  glowColor: colors.accent.withValues(alpha: 0.14),
                  dotColor: Colors.white.withValues(alpha: 0.055),
                ),
              ),
            ),
            Padding(padding: padding, child: child),
          ],
        ),
      ),
    );
  }
}

class _BandTexturePainter extends CustomPainter {
  _BandTexturePainter({required this.glowColor, required this.dotColor});

  final Color glowColor;
  final Color dotColor;

  @override
  void paint(Canvas canvas, Size size) {
    final glow = Paint()
      ..shader =
          RadialGradient(
            colors: <Color>[glowColor, glowColor.withValues(alpha: 0)],
          ).createShader(
            Rect.fromCircle(
              center: Offset(size.width * 0.92, -size.height * 0.15),
              radius: size.width * 0.65,
            ),
          );
    canvas.drawRect(Rect.fromLTWH(0, 0, size.width, size.height), glow);

    final dot = Paint()..color = dotColor;
    const spacing = 16.0;
    for (var x = 8.0; x < size.width; x += spacing) {
      for (var y = 8.0; y < size.height; y += spacing) {
        canvas.drawCircle(Offset(x, y), 0.8, dot);
      }
    }
  }

  @override
  bool shouldRepaint(covariant _BandTexturePainter oldDelegate) =>
      oldDelegate.glowColor != glowColor || oldDelegate.dotColor != dotColor;
}

class BrandButton extends StatelessWidget {
  const BrandButton({
    super.key,
    required this.label,
    this.onPressed,
    this.icon = Icons.arrow_forward_rounded,
    this.light = true,
    this.expanded = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final IconData icon;
  final bool light;
  final bool expanded;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final child = Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        Text(
          label,
          style: TextStyle(
            fontFamily: AppTheme.bodyFamily,
            fontSize: 12.5,
            fontWeight: FontWeight.w600,
            letterSpacing: 0,
            color: light ? colors.brandDeep : colors.onBrand,
          ),
        ),
        const SizedBox(width: 7),
        Icon(icon, size: 14, color: light ? colors.brandDeep : colors.onBrand),
      ],
    );

    final content = Material(
      color: light
          ? const Color(0xFFF6F5EF)
          : colors.brand.withValues(alpha: 0.35),
      borderRadius: BorderRadius.circular(11),
      child: InkWell(
        onTap: onPressed,
        borderRadius: BorderRadius.circular(11),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
          child: child,
        ),
      ),
    );

    return expanded
        ? SizedBox(width: double.infinity, child: content)
        : content;
  }
}
