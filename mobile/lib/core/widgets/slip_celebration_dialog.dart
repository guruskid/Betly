import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../theme/app_theme.dart';

/// Premium trophy celebration shown once when an accumulator settles as won.
class SlipCelebrationDialog extends StatelessWidget {
  const SlipCelebrationDialog({super.key, required this.slip});

  final RemoteSlip slip;

  @override
  Widget build(BuildContext context) {
    return Dialog(
      backgroundColor: Colors.transparent,
      elevation: 0,
      insetPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 24),
      child: TweenAnimationBuilder<double>(
        tween: Tween<double>(begin: 0.86, end: 1),
        duration: const Duration(milliseconds: 560),
        curve: Curves.easeOutBack,
        builder: (context, scale, child) {
          return Opacity(
            opacity: scale.clamp(0.0, 1.0),
            child: Transform.scale(scale: scale, child: child),
          );
        },
        child: ClipRRect(
          borderRadius: BorderRadius.circular(30),
          child: Container(
            decoration: BoxDecoration(
              color: const Color(0xFF0B1712),
              borderRadius: BorderRadius.circular(30),
              border: Border.all(
                color: const Color(0xFFF5C451).withValues(alpha: 0.28),
              ),
              boxShadow: const <BoxShadow>[
                BoxShadow(
                  color: Color(0x99000000),
                  blurRadius: 50,
                  offset: Offset(0, 24),
                ),
              ],
            ),
            child: Stack(
              children: <Widget>[
                const Positioned.fill(child: _CelebrationBackdrop()),
                Padding(
                  padding: const EdgeInsets.fromLTRB(22, 26, 22, 22),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      const _TrophyMedallion(),
                      const SizedBox(height: 18),
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 5,
                        ),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(999),
                          color: const Color(0xFFF5C451).withValues(alpha: 0.1),
                          border: Border.all(
                            color: const Color(0xFFF5C451).withValues(alpha: 0.28),
                          ),
                        ),
                        child: const Row(
                          mainAxisSize: MainAxisSize.min,
                          children: <Widget>[
                            _GoldDot(),
                            SizedBox(width: 6),
                            Text(
                              'WINNING SLIP',
                              style: TextStyle(
                                fontFamily: AppTheme.monoFamily,
                                fontSize: 8.5,
                                fontWeight: FontWeight.w700,
                                letterSpacing: 1.8,
                                color: Color(0xFFF5C451),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 10),
                      const Text(
                        'Every leg landed.',
                        textAlign: TextAlign.center,
                        style: TextStyle(
                          fontFamily: AppTheme.displayFamily,
                          fontSize: 30,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.8,
                          height: 1.05,
                          color: Colors.white,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        'Your ${slip.bookmaker} slip is a winner — all selections settled in your favour.',
                        textAlign: TextAlign.center,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 12.5,
                          height: 1.5,
                          color: Colors.white.withValues(alpha: 0.72),
                        ),
                      ),
                      const SizedBox(height: 18),
                      Container(
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: Colors.white.withValues(alpha: 0.04),
                          borderRadius: BorderRadius.circular(18),
                          border: Border.all(
                            color: Colors.white.withValues(alpha: 0.08),
                          ),
                        ),
                        child: Row(
                          children: <Widget>[
                            Expanded(
                              child: _StatTile(
                                label: 'SLIP',
                                value: '#${slip.id}',
                              ),
                            ),
                            const SizedBox(width: 8),
                            Expanded(
                              child: _StatTile(
                                label: 'TOTAL ODDS',
                                value: slip.totalOdds != null
                                    ? slip.totalOdds!.toStringAsFixed(2)
                                    : '—',
                                gold: true,
                              ),
                            ),
                            const SizedBox(width: 8),
                            Expanded(
                              child: _StatTile(
                                label: 'LEGS WON',
                                value:
                                    '${slip.selectionsCount}/${slip.selectionsCount}',
                                green: true,
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 18),
                      SizedBox(
                        width: double.infinity,
                        height: 48,
                        child: DecoratedBox(
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(14),
                            gradient: const LinearGradient(
                              begin: Alignment.topCenter,
                              end: Alignment.bottomCenter,
                              colors: <Color>[
                                Color(0xFFF9DD8A),
                                Color(0xFFF5C451),
                              ],
                            ),
                            boxShadow: <BoxShadow>[
                              BoxShadow(
                                color: const Color(
                                  0xFFF5C451,
                                ).withValues(alpha: 0.22),
                                blurRadius: 20,
                                offset: const Offset(0, 8),
                              ),
                            ],
                          ),
                          child: Material(
                            color: Colors.transparent,
                            child: InkWell(
                              borderRadius: BorderRadius.circular(14),
                              onTap: () => Navigator.of(context).pop(true),
                              child: const Row(
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: <Widget>[
                                  Icon(
                                    Icons.emoji_events_rounded,
                                    size: 19,
                                    color: Color(0xFF2A1D06),
                                  ),
                                  SizedBox(width: 8),
                                  Text(
                                    'View winning slip',
                                    style: TextStyle(
                                      fontFamily: AppTheme.bodyFamily,
                                      fontSize: 13,
                                      fontWeight: FontWeight.w700,
                                      color: Color(0xFF2A1D06),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(height: 8),
                      SizedBox(
                        width: double.infinity,
                        height: 46,
                        child: OutlinedButton(
                          onPressed: () => Navigator.of(context).pop(false),
                          style: OutlinedButton.styleFrom(
                            foregroundColor: Colors.white.withValues(
                              alpha: 0.85,
                            ),
                            side: BorderSide(
                              color: Colors.white.withValues(alpha: 0.15),
                            ),
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(14),
                            ),
                          ),
                          child: const Text(
                            'Keep celebrating',
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(height: 10),
                      Text(
                        'All legs settled as won or void.',
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 9.5,
                          color: Colors.white.withValues(alpha: 0.35),
                        ),
                      ),
                    ],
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

class _CelebrationBackdrop extends StatelessWidget {
  const _CelebrationBackdrop();

  @override
  Widget build(BuildContext context) {
    return Stack(
      children: <Widget>[
        const DecoratedBox(
          decoration: BoxDecoration(
            gradient: RadialGradient(
              center: Alignment(0, -1.15),
              radius: 1.1,
              colors: <Color>[Color(0x40F5C451), Color(0x000B1712)],
            ),
          ),
          child: SizedBox.expand(),
        ),
        const Positioned(
          right: -60,
          bottom: -70,
          child: DecoratedBox(
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: RadialGradient(
                colors: <Color>[Color(0x2E57B585), Color(0x000B1712)],
              ),
            ),
            child: SizedBox(width: 210, height: 210),
          ),
        ),
        for (final piece in const <(double, double, Color, double)>[
          (-0.88, -0.72, Color(0xFFF5C451), -0.5),
          (-0.55, -0.86, Color(0xFF57B585), 0.7),
          (0.65, -0.78, Color(0xFFF08A7C), 0.4),
          (0.88, -0.35, Color(0xFFF5C451), -0.8),
          (-0.92, 0.1, Color(0xFF8CC4D9), 0.9),
          (0.9, 0.42, Color(0xFF57B585), -0.3),
        ])
          Align(
            alignment: Alignment(piece.$1, piece.$2),
            child: Transform.rotate(
              angle: piece.$4,
              child: Container(
                width: 5,
                height: 11,
                decoration: BoxDecoration(
                  color: piece.$3.withValues(alpha: 0.55),
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
            ),
          ),
      ],
    );
  }
}

class _TrophyMedallion extends StatelessWidget {
  const _TrophyMedallion();

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 122,
      height: 122,
      child: Stack(
        alignment: Alignment.center,
        children: <Widget>[
          DecoratedBox(
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: RadialGradient(
                colors: <Color>[
                  const Color(0xFFF5C451).withValues(alpha: 0.34),
                  const Color(0x0DF5C451),
                ],
              ),
            ),
            child: const SizedBox(width: 122, height: 122),
          ),
          Container(
            width: 104,
            height: 104,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              border: Border.all(
                color: const Color(0xFFF5C451).withValues(alpha: 0.22),
              ),
            ),
          ),
          Container(
            width: 78,
            height: 78,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(22),
              gradient: const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: <Color>[
                  Color(0xFFFBE7A8),
                  Color(0xFFF5C451),
                  Color(0xFFE3A72E),
                ],
              ),
              boxShadow: <BoxShadow>[
                BoxShadow(
                  color: const Color(0xFFF5C451).withValues(alpha: 0.34),
                  blurRadius: 26,
                  offset: const Offset(0, 12),
                ),
              ],
            ),
            child: const Icon(
              Icons.emoji_events_rounded,
              size: 44,
              color: Color(0xFF33240A),
            ),
          ),
          const Positioned(
            left: 11,
            top: 17,
            child: _Spark(color: Color(0xFFF8DC88), size: 7),
          ),
          const Positioned(
            right: 14,
            top: 29,
            child: _Spark(color: Color(0xFF7ED0A3), size: 5),
          ),
          const Positioned(
            left: 24,
            bottom: 15,
            child: _Spark(color: Color(0xFFF5C451), size: 4),
          ),
        ],
      ),
    );
  }
}

class _Spark extends StatelessWidget {
  const _Spark({required this.color, required this.size});

  final Color color;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: color,
        borderRadius: BorderRadius.circular(99),
        boxShadow: <BoxShadow>[
          BoxShadow(
            color: color.withValues(alpha: 0.7),
            blurRadius: size * 2,
          ),
        ],
      ),
    );
  }
}

class _GoldDot extends StatelessWidget {
  const _GoldDot();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 5,
      height: 5,
      decoration: const BoxDecoration(
        color: Color(0xFFF5C451),
        shape: BoxShape.circle,
      ),
    );
  }
}

class _StatTile extends StatelessWidget {
  const _StatTile({
    required this.label,
    required this.value,
    this.gold = false,
    this.green = false,
  });

  final String label;
  final String value;
  final bool gold;
  final bool green;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
      decoration: BoxDecoration(
        color: Colors.black.withValues(alpha: 0.22),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            label,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 7.5,
              fontWeight: FontWeight.w700,
              letterSpacing: 1,
              color: Colors.white.withValues(alpha: 0.4),
            ),
          ),
          const SizedBox(height: 4),
          Text(
            value,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 13,
              fontWeight: FontWeight.w700,
              color: gold
                  ? const Color(0xFFF8DC88)
                  : green
                  ? const Color(0xFF7ED0A3)
                  : Colors.white,
            ),
          ),
        ],
      ),
    );
  }
}
