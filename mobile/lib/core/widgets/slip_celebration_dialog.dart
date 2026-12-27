import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../theme/app_theme.dart';

/// Clean, moderate trophy celebration shown for a winning slip.
class SlipCelebrationDialog extends StatelessWidget {
  const SlipCelebrationDialog({super.key, required this.slip});

  final RemoteSlip slip;

  @override
  Widget build(BuildContext context) {
    final preview = slip.selections.take(2).toList();
    final total = slip.selectionsCount > slip.selections.length
        ? slip.selectionsCount
        : slip.selections.length;
    final extra = total - preview.length;

    return Dialog(
      backgroundColor: Colors.transparent,
      elevation: 0,
      insetPadding: const EdgeInsets.symmetric(horizontal: 36, vertical: 28),
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 300, maxHeight: 620),
        child: TweenAnimationBuilder<double>(
        tween: Tween<double>(begin: 0.94, end: 1),
        duration: const Duration(milliseconds: 420),
        curve: Curves.easeOutCubic,
        builder: (context, scale, child) => Transform.scale(
          scale: scale,
          child: Opacity(opacity: scale.clamp(0.0, 1.0), child: child),
        ),
        child: Container(
          clipBehavior: Clip.antiAlias,
          decoration: BoxDecoration(
            color: const Color(0xFFFBFCF9),
            borderRadius: BorderRadius.circular(28),
            border: Border.all(color: const Color(0x1F000000)),
            boxShadow: const <BoxShadow>[
              BoxShadow(
                color: Color(0x66000000),
                blurRadius: 44,
                offset: Offset(0, 20),
              ),
            ],
          ),
          child: Stack(
            children: <Widget>[
              const Positioned.fill(
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: RadialGradient(
                      center: Alignment(0, -1.25),
                      radius: 1.1,
                      colors: <Color>[Color(0x2B1F7A4D), Color(0x00FBFCF9)],
                    ),
                  ),
                ),
              ),
              SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    Align(
                      alignment: Alignment.topRight,
                      child: InkWell(
                        borderRadius: BorderRadius.circular(99),
                        onTap: () => Navigator.of(context).pop(false),
                        child: const Padding(
                          padding: EdgeInsets.all(4),
                          child: Icon(
                            Icons.close_rounded,
                            size: 18,
                            color: Color(0xFF85897D),
                          ),
                        ),
                      ),
                    ),
                    const _TrophyBadge(),
                    const SizedBox(height: 6),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 11,
                        vertical: 5,
                      ),
                      decoration: BoxDecoration(
                        color: const Color(0xFFEDF4EE),
                        borderRadius: BorderRadius.circular(999),
                        border: Border.all(
                          color: const Color(0x1F1F7A4D),
                        ),
                      ),
                      child: const Row(
                        mainAxisSize: MainAxisSize.min,
                        children: <Widget>[
                          Icon(
                            Icons.check_circle_rounded,
                            size: 13,
                            color: Color(0xFF1D7047),
                          ),
                          SizedBox(width: 5),
                          Text(
                            'WINNING SLIP',
                            style: TextStyle(
                              fontFamily: AppTheme.monoFamily,
                              fontSize: 8.5,
                              fontWeight: FontWeight.w700,
                              letterSpacing: 1.5,
                              color: Color(0xFF1D7047),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 10),
                    const Text(
                      'Slip won!',
                      style: TextStyle(
                        fontFamily: AppTheme.displayFamily,
                        fontSize: 30,
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.8,
                        height: 1.05,
                        color: Color(0xFF1C1E19),
                      ),
                    ),
                    const SizedBox(height: 7),
                    Text(
                      'Every selection on your ${slip.bookmaker} slip landed. Nicely called.',
                      textAlign: TextAlign.center,
                      style: const TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 12.5,
                        height: 1.5,
                        color: Color(0xFF6F7367),
                      ),
                    ),
                    if (preview.isNotEmpty) ...<Widget>[
                      const SizedBox(height: 16),
                      Container(
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(16),
                          border: Border.all(color: const Color(0xFFE3E9E2)),
                        ),
                        child: Column(
                          children: <Widget>[
                            for (var i = 0; i < preview.length; i++)
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 13,
                                  vertical: 11,
                                ),
                                decoration: BoxDecoration(
                                  border: i < preview.length - 1
                                      ? const Border(
                                          bottom: BorderSide(
                                            color: Color(0xFFEEF2ED),
                                          ),
                                        )
                                      : null,
                                ),
                                child: Row(
                                  children: <Widget>[
                                    Container(
                                      width: 26,
                                      height: 26,
                                      decoration: const BoxDecoration(
                                        color: Color(0xFFEDF4EE),
                                        shape: BoxShape.circle,
                                      ),
                                      child: const Icon(
                                        Icons.check_rounded,
                                        size: 15,
                                        color: Color(0xFF1D7047),
                                      ),
                                    ),
                                    const SizedBox(width: 10),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: <Widget>[
                                          Text(
                                            preview[i].fixture,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(
                                              fontFamily: AppTheme.bodyFamily,
                                              fontSize: 11.5,
                                              fontWeight: FontWeight.w600,
                                              color: Color(0xFF1C1E19),
                                            ),
                                          ),
                                          Text(
                                            preview[i].outcome,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(
                                              fontFamily: AppTheme.bodyFamily,
                                              fontSize: 10,
                                              color: Color(0xFF6F7367),
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                    if (preview[i].odds != null)
                                      Text(
                                        preview[i].odds!.toStringAsFixed(2),
                                        style: const TextStyle(
                                          fontFamily: AppTheme.monoFamily,
                                          fontSize: 10,
                                          fontWeight: FontWeight.w600,
                                          color: Color(0xFF6F7367),
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                            if (extra > 0)
                              Container(
                                width: double.infinity,
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 12,
                                  vertical: 8,
                                ),
                                decoration: const BoxDecoration(
                                  color: Color(0xFFF8FAF7),
                                  border: Border(
                                    top: BorderSide(color: Color(0xFFEEF2ED)),
                                  ),
                                ),
                                child: Text(
                                  '+$extra more winning legs',
                                  textAlign: TextAlign.center,
                                  style: const TextStyle(
                                    fontFamily: AppTheme.monoFamily,
                                    fontSize: 8.5,
                                    fontWeight: FontWeight.w700,
                                    letterSpacing: 0.8,
                                    color: Color(0xFF6F7367),
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                    ],
                    const SizedBox(height: 12),
                    Row(
                      children: <Widget>[
                        Expanded(
                          child: _MetricTile(
                            label: 'TOTAL ODDS',
                            value: slip.totalOdds != null
                                ? slip.totalOdds!.toStringAsFixed(2)
                                : '—',
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: _MetricTile(
                            label: 'LEGS WON',
                            value:
                                '${slip.selectionsCount}/${slip.selectionsCount}',
                            green: true,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 16),
                    SizedBox(
                      width: double.infinity,
                      height: 48,
                      child: FilledButton.icon(
                        style: FilledButton.styleFrom(
                          backgroundColor: const Color(0xFF1F7A4D),
                          foregroundColor: const Color(0xFFF7F5EE),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(14),
                          ),
                        ),
                        onPressed: () => Navigator.of(context).pop(true),
                        icon: const Icon(Icons.emoji_events_rounded, size: 18),
                        label: const Text(
                          'View winning slip',
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 13,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(height: 6),
                    SizedBox(
                      width: double.infinity,
                      height: 44,
                      child: TextButton(
                        onPressed: () => Navigator.of(context).pop(false),
                        child: const Text(
                          'Nice, keep it',
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 12.5,
                            fontWeight: FontWeight.w600,
                            color: Color(0xFF464A40),
                          ),
                        ),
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

class _TrophyBadge extends StatelessWidget {
  const _TrophyBadge();

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 148,
      height: 148,
      child: Stack(
        alignment: Alignment.center,
        children: <Widget>[
          Container(
            width: 148,
            height: 148,
            decoration: const BoxDecoration(
              color: Color(0x141F7A4D),
              shape: BoxShape.circle,
            ),
          ),
          Container(
            width: 130,
            height: 130,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              border: Border.all(color: const Color(0x261F7A4D)),
            ),
          ),
          Container(
            width: 114,
            height: 114,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              border: Border.all(color: const Color(0x1F1F7A4D)),
            ),
          ),
          Container(
            width: 92,
            height: 92,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: const LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: <Color>[Color(0xFF237F54), Color(0xFF15553A)],
              ),
              border: Border.all(color: Colors.white, width: 4),
              boxShadow: const <BoxShadow>[
                BoxShadow(
                  color: Color(0x421F7A4D),
                  blurRadius: 24,
                  offset: Offset(0, 12),
                ),
              ],
            ),
            child: const Icon(
              Icons.emoji_events_rounded,
              size: 48,
              color: Color(0xFFF5D78A),
            ),
          ),
          const Positioned(
            left: 8,
            top: 18,
            child: _ConfettiDot(color: Color(0xFFE9B949), size: 8),
          ),
          const Positioned(
            right: 10,
            top: 30,
            child: _ConfettiDot(color: Color(0xFF57B585), size: 5),
          ),
          const Positioned(
            left: 18,
            bottom: 15,
            child: _ConfettiDot(color: Color(0xFF8CC4D9), size: 4),
          ),
        ],
      ),
    );
  }
}

class _ConfettiDot extends StatelessWidget {
  const _ConfettiDot({required this.color, required this.size});

  final Color color;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Transform.rotate(
      angle: 0.45,
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.8),
          borderRadius: BorderRadius.circular(2),
        ),
      ),
    );
  }
}

class _MetricTile extends StatelessWidget {
  const _MetricTile({
    required this.label,
    required this.value,
    this.green = false,
  });

  final String label;
  final String value;
  final bool green;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: const Color(0xFFE3E9E2)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            label,
            style: const TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 7.5,
              fontWeight: FontWeight.w700,
              letterSpacing: 1,
              color: Color(0xFF85897D),
            ),
          ),
          const SizedBox(height: 4),
          Text(
            value,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 17,
              fontWeight: FontWeight.w700,
              color: green
                  ? const Color(0xFF1D7047)
                  : const Color(0xFF1C1E19),
            ),
          ),
        ],
      ),
    );
  }
}
