import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

class TrendSparkline extends StatelessWidget {
  const TrendSparkline({
    super.key,
    required this.points,
    this.height = 44,
    this.color,
  });

  final List<double> points;
  final double height;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final lineColor = color ?? colors.brand;
    return SizedBox(
      height: height,
      width: double.infinity,
      child: CustomPaint(
        painter: _SparklinePainter(
          points: points,
          lineColor: lineColor,
          areaColor: lineColor.withValues(alpha: 0.14),
          dotColor: Theme.of(context).brightness == Brightness.dark
              ? colors.accent
              : lineColor,
          surfaceColor: colors.surface,
        ),
      ),
    );
  }
}

class _SparklinePainter extends CustomPainter {
  _SparklinePainter({
    required this.points,
    required this.lineColor,
    required this.areaColor,
    required this.dotColor,
    required this.surfaceColor,
  });

  final List<double> points;
  final Color lineColor;
  final Color areaColor;
  final Color dotColor;
  final Color surfaceColor;

  @override
  void paint(Canvas canvas, Size size) {
    if (points.length < 2) {
      return;
    }
    const padding = 4.0;
    final minValue = points.reduce((a, b) => a < b ? a : b) - 3;
    final maxValue = points.reduce((a, b) => a > b ? a : b) + 3;
    final range = (maxValue - minValue).abs() < 0.01
        ? 1.0
        : maxValue - minValue;

    final offsets = <Offset>[];
    for (var i = 0; i < points.length; i++) {
      final x =
          padding + (size.width - padding * 2) * (i / (points.length - 1));
      final normalized = (points[i] - minValue) / range;
      final y =
          size.height - padding - normalized * (size.height - padding * 2);
      offsets.add(Offset(x, y));
    }

    final line = Path()..moveTo(offsets.first.dx, offsets.first.dy);
    for (var i = 1; i < offsets.length; i++) {
      final previous = offsets[i - 1];
      final current = offsets[i];
      final controlX = (previous.dx + current.dx) / 2;
      line.cubicTo(
        controlX,
        previous.dy,
        controlX,
        current.dy,
        current.dx,
        current.dy,
      );
    }

    final area = Path.from(line)
      ..lineTo(offsets.last.dx, size.height)
      ..lineTo(offsets.first.dx, size.height)
      ..close();

    canvas.drawPath(
      area,
      Paint()
        ..shader = LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: <Color>[areaColor, areaColor.withValues(alpha: 0)],
        ).createShader(Rect.fromLTWH(0, 0, size.width, size.height)),
    );

    canvas.drawPath(
      line,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2
        ..strokeCap = StrokeCap.round
        ..color = lineColor,
    );

    final last = offsets.last;
    canvas.drawCircle(last, 4.5, Paint()..color = surfaceColor);
    canvas.drawCircle(last, 3, Paint()..color = dotColor);
  }

  @override
  bool shouldRepaint(covariant _SparklinePainter oldDelegate) =>
      oldDelegate.points != points || oldDelegate.lineColor != lineColor;
}

class FormGuide extends StatelessWidget {
  const FormGuide({super.key, required this.form, this.size = 18});

  final String form;
  final double size;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final results = form
        .split(' ')
        .where((result) => result.isNotEmpty)
        .toList();
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        for (var index = 0; index < results.length; index++) ...<Widget>[
          if (index > 0) const SizedBox(width: 3),
          Container(
            height: size,
            width: size,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: switch (results[index]) {
                'W' => colors.brandSoft,
                'L' => colors.roseSoft,
                _ => colors.amberSoft,
              },
              borderRadius: BorderRadius.circular(size * 0.3),
            ),
            child: Text(
              results[index],
              style: TextStyle(
                fontFamily: AppTheme.monoFamily,
                fontSize: size * 0.5,
                fontWeight: FontWeight.w600,
                height: 1,
                color: switch (results[index]) {
                  'W' => colors.brand,
                  'L' => colors.rose,
                  _ => colors.amber,
                },
              ),
            ),
          ),
        ],
      ],
    );
  }
}
