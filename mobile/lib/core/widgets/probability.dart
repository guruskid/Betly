import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';
import '../utils/formatters.dart';

class ProbabilityRing extends StatelessWidget {
  const ProbabilityRing({
    super.key,
    required this.value,
    this.size = 88,
    this.strokeWidth = 6,
    this.color,
    this.label,
    this.showPercent = true,
  });

  final double value;
  final double size;
  final double strokeWidth;
  final Color? color;
  final String? label;
  final bool showPercent;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final ringColor = color ?? (isDark ? colors.accent : colors.brand);

    return SizedBox(
      height: size,
      width: size,
      child: TweenAnimationBuilder<double>(
        tween: Tween<double>(begin: 0, end: value.clamp(0, 100)),
        duration: const Duration(milliseconds: 900),
        curve: Curves.easeOutCubic,
        builder: (context, animatedValue, child) {
          return CustomPaint(
            painter: _RingPainter(
              value: animatedValue,
              trackColor: colors.surfaceSunken,
              color: ringColor,
              strokeWidth: strokeWidth,
            ),
            child: Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  Text(
                    Fmt.percent(animatedValue),
                    style: TextStyle(
                      fontFamily: AppTheme.displayFamily,
                      fontSize: size * 0.25,
                      fontWeight: FontWeight.w700,
                      letterSpacing: -0.8,
                      height: 1,
                      color: colors.ink,
                    ),
                  ),
                  if (label != null) ...<Widget>[
                    const SizedBox(height: 4),
                    Text(
                      label!.toUpperCase(),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: size * 0.085,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.8,
                        color: colors.muted,
                        height: 1,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

class _RingPainter extends CustomPainter {
  _RingPainter({
    required this.value,
    required this.trackColor,
    required this.color,
    required this.strokeWidth,
  });

  final double value;
  final Color trackColor;
  final Color color;
  final double strokeWidth;

  @override
  void paint(Canvas canvas, Size size) {
    final center = size.center(Offset.zero);
    final radius = (size.shortestSide - strokeWidth) / 2;

    final track = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = strokeWidth
      ..strokeCap = StrokeCap.round
      ..color = trackColor;
    canvas.drawCircle(center, radius, track);

    final arc = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = strokeWidth
      ..strokeCap = StrokeCap.round
      ..color = color;
    final sweep = (value.clamp(0, 100) / 100) * math.pi * 2;
    canvas.drawArc(
      Rect.fromCircle(center: center, radius: radius),
      -math.pi / 2,
      sweep,
      false,
      arc,
    );
  }

  @override
  bool shouldRepaint(covariant _RingPainter oldDelegate) =>
      oldDelegate.value != value ||
      oldDelegate.color != color ||
      oldDelegate.trackColor != trackColor;
}

class ProbabilityMeter extends StatelessWidget {
  const ProbabilityMeter({
    super.key,
    required this.value,
    this.color,
    this.height = 5,
    this.animate = true,
  });

  final double value;
  final Color? color;
  final double height;
  final bool animate;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final barColor = color ?? colors.brand;

    return ClipRRect(
      borderRadius: BorderRadius.circular(height),
      child: Container(
        height: height,
        color: colors.surfaceSunken,
        child: TweenAnimationBuilder<double>(
          tween: Tween<double>(
            begin: animate ? 0 : value,
            end: value.clamp(0, 100),
          ),
          duration: const Duration(milliseconds: 850),
          curve: Curves.easeOutCubic,
          builder: (context, animatedValue, child) {
            return FractionallySizedBox(
              alignment: Alignment.centerLeft,
              widthFactor: (animatedValue / 100).clamp(0, 1),
              child: DecoratedBox(
                decoration: BoxDecoration(
                  color: barColor,
                  borderRadius: BorderRadius.circular(height),
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}
