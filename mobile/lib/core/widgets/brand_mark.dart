import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// The Betly monogram — a squared crest with a serif-flavoured B.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 40});

  final double size;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Container(
      height: size,
      width: size,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(size * 0.26),
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: <Color>[colors.brandDeep, colors.brand],
        ),
        border: Border.all(color: colors.brand.withValues(alpha: 0.35)),
        boxShadow: <BoxShadow>[
          BoxShadow(
            color: colors.brandDeep.withValues(alpha: 0.24),
            blurRadius: size * 0.5,
            offset: Offset(0, size * 0.12),
          ),
        ],
      ),
      alignment: Alignment.center,
      child: Text(
        'B',
        style: TextStyle(
          fontFamily: AppTheme.displayFamily,
          fontWeight: FontWeight.w700,
          fontSize: size * 0.52,
          height: 1,
          color: colors.onBrand,
        ),
      ),
    );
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
                ),
              ),
            ],
          ],
        ),
      ],
    );
  }
}
