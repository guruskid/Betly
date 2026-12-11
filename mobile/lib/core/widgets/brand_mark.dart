import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// The Betly monogram — a rounded stem paired with a solid green orb.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 40});

  /// Height of the mark. The width follows the original 3352 × 2661 artwork.
  final double size;

  static const double _aspectRatio = 3352 / 2661;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return SizedBox(
      height: size,
      width: size * _aspectRatio,
      child: CustomPaint(
        painter: _BrandMarkPainter(stem: colors.brandDeep, orb: colors.brand),
      ),
    );
  }
}

class _BrandMarkPainter extends CustomPainter {
  const _BrandMarkPainter({required this.stem, required this.orb});

  final Color stem;
  final Color orb;

  /// Design-space dimensions of the exported artwork.
  static const double _designWidth = 3352;
  static const double _designHeight = 2661;
  static const double _cornerRadius = 627;

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / _designWidth);

    final stemPath = Path()
      ..moveTo(0, 0)
      ..lineTo(504, 0)
      ..arcToPoint(
        const Offset(1131, 627),
        radius: const Radius.circular(_cornerRadius),
      )
      ..lineTo(1131, _designHeight)
      ..lineTo(627, _designHeight)
      ..arcToPoint(
        const Offset(0, 2034),
        radius: const Radius.circular(_cornerRadius),
      )
      ..close();

    canvas.drawPath(stemPath, Paint()..color = stem);
    canvas.drawCircle(const Offset(2341, 1650), 1011, Paint()..color = orb);
  }

  @override
  bool shouldRepaint(_BrandMarkPainter oldDelegate) {
    return oldDelegate.stem != stem || oldDelegate.orb != orb;
  }
}

class BrandLockup extends StatelessWidget {
  const BrandLockup({super.key, this.size = 34, this.showTagline = false});

  final double size;
  final bool showTagline;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        BrandMark(size: size),
        const SizedBox(width: 10),
        Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(
              'Betly',
              style: TextStyle(
                fontFamily: AppTheme.displayFamily,
                fontSize: size * 0.62,
                fontWeight: FontWeight.w700,
                letterSpacing: -0.9,
                height: 1,
                color: colors.ink,
                decoration: TextDecoration.none,
              ),
            ),
            if (showTagline) ...<Widget>[
              const SizedBox(height: 3),
              Text(
                'FOOTBALL INTELLIGENCE',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 7.5,
                  fontWeight: FontWeight.w500,
                  letterSpacing: 1.1,
                  color: colors.muted,
                  decoration: TextDecoration.none,
                ),
              ),
            ],
          ],
        ),
      ],
    );
  }
}
