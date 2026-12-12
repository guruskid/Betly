import 'package:material_ui/material_ui.dart';

import '../theme/app_colors.dart';

/// Header shortcut for the live scoreboard.
///
/// It sits beside the notification bell and pulses while at least one match
/// is in play, so the app shows that there is something happening right now
/// without adding another permanent bottom tab.
class LiveNowButton extends StatefulWidget {
  const LiveNowButton({
    super.key,
    required this.liveCount,
    required this.onTap,
  });

  final int liveCount;
  final VoidCallback onTap;

  @override
  State<LiveNowButton> createState() => _LiveNowButtonState();
}

class _LiveNowButtonState extends State<LiveNowButton>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 950),
  );

  @override
  void initState() {
    super.initState();
    _syncAnimation();
  }

  @override
  void didUpdateWidget(covariant LiveNowButton oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.liveCount != widget.liveCount) {
      _syncAnimation();
    }
  }

  void _syncAnimation() {
    if (widget.liveCount > 0) {
      if (!_controller.isAnimating) {
        _controller.repeat(reverse: true);
      }
    } else {
      _controller
        ..stop()
        ..value = 0;
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final isLive = widget.liveCount > 0;
    final accent = colors.rose;

    final button = Material(
      color: isLive ? accent.withValues(alpha: 0.10) : colors.surface,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        onTap: widget.onTap,
        borderRadius: BorderRadius.circular(12),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 220),
          height: 40,
          width: 40,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: isLive ? accent.withValues(alpha: 0.45) : colors.line,
            ),
          ),
          child: Stack(
            alignment: Alignment.center,
            children: <Widget>[
              Icon(
                Icons.sensors_rounded,
                size: 18,
                color: isLive ? accent : colors.ink,
              ),
              if (isLive)
                Positioned(
                  right: 10,
                  top: 10,
                  child: FadeTransition(
                    opacity: Tween<double>(begin: 0.25, end: 1).animate(
                      CurvedAnimation(
                        parent: _controller,
                        curve: Curves.easeInOut,
                      ),
                    ),
                    child: Container(
                      height: 7,
                      width: 7,
                      decoration: BoxDecoration(
                        color: accent,
                        shape: BoxShape.circle,
                        border: Border.all(color: colors.surface, width: 1.2),
                        boxShadow: <BoxShadow>[
                          BoxShadow(
                            color: accent.withValues(alpha: 0.5),
                            blurRadius: 6,
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );

    return Semantics(
      button: true,
      label: isLive
          ? 'Live matches, ${widget.liveCount} in play'
          : 'Live matches, nothing in play',
      child: Tooltip(
        message: isLive
            ? '${widget.liveCount} ${widget.liveCount == 1 ? 'match' : 'matches'} live'
            : 'Live scores',
        child: ExcludeSemantics(child: button),
      ),
    );
  }
}

/// Blinking "LIVE" dot used above the live scoreboard.
class LivePulseDot extends StatefulWidget {
  const LivePulseDot({super.key, this.color, this.size = 7});

  final Color? color;
  final double size;

  @override
  State<LivePulseDot> createState() => _LivePulseDotState();
}

class _LivePulseDotState extends State<LivePulseDot>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 900),
  )..repeat(reverse: true);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final color = widget.color ?? context.colors.rose;

    return FadeTransition(
      opacity: Tween<double>(begin: 0.3, end: 1).animate(
        CurvedAnimation(parent: _controller, curve: Curves.easeInOut),
      ),
      child: Container(
        height: widget.size,
        width: widget.size,
        decoration: BoxDecoration(
          color: color,
          shape: BoxShape.circle,
          boxShadow: <BoxShadow>[
            BoxShadow(color: color.withValues(alpha: 0.55), blurRadius: 6),
          ],
        ),
      ),
    );
  }
}
