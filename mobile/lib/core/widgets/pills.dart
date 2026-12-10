import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

class Pill extends StatelessWidget {
  const Pill({
    super.key,
    required this.label,
    required this.foreground,
    required this.background,
    this.border,
    this.dot,
    this.icon,
    this.compact = false,
  });

  final String label;
  final Color foreground;
  final Color background;
  final Color? border;
  final Color? dot;
  final IconData? icon;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: compact ? 7 : 9,
        vertical: compact ? 3 : 4.5,
      ),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(7),
        border: border == null ? null : Border.all(color: border!),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          if (dot != null) ...<Widget>[
            Container(
              height: 5,
              width: 5,
              decoration: BoxDecoration(color: dot, shape: BoxShape.circle),
            ),
            const SizedBox(width: 5),
          ],
          if (icon != null) ...<Widget>[
            Icon(icon, size: 10, color: foreground),
            const SizedBox(width: 4),
          ],
          Text(
            label.toUpperCase(),
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: compact ? 8.5 : 9,
              height: 1.1,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.65,
              color: foreground,
            ),
          ),
        ],
      ),
    );
  }
}

class ConfidencePill extends StatelessWidget {
  const ConfidencePill(this.confidence, {super.key, this.compact = false});

  final Confidence confidence;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final (foreground, background) = switch (confidence) {
      Confidence.high => (colors.brand, colors.brandSoft),
      Confidence.medium => (colors.amber, colors.amberSoft),
      Confidence.low => (colors.muted, colors.surfaceSunken),
    };
    return Pill(
      label: '${confidence.label} confidence',
      foreground: foreground,
      background: background,
      dot: foreground,
      compact: compact,
    );
  }
}

class StatusPill extends StatelessWidget {
  const StatusPill(this.status, {super.key, this.compact = false});

  final HistoryStatus status;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final (foreground, background) = switch (status) {
      HistoryStatus.won => (colors.brand, colors.brandSoft),
      HistoryStatus.lost => (colors.rose, colors.roseSoft),
      HistoryStatus.pending => (colors.amber, colors.amberSoft),
      HistoryStatus.void_ => (colors.muted, colors.surfaceSunken),
    };
    return Pill(
      label: status.label,
      foreground: foreground,
      background: background,
      compact: compact,
    );
  }
}

class LivePill extends StatefulWidget {
  const LivePill({super.key, this.label = 'Live'});

  final String label;

  @override
  State<LivePill> createState() => _LivePillState();
}

class _LivePillState extends State<LivePill>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1200),
  )..repeat(reverse: true);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: colors.roseSoft,
        borderRadius: BorderRadius.circular(7),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          FadeTransition(
            opacity: Tween<double>(begin: 0.35, end: 1).animate(_controller),
            child: Container(
              height: 5,
              width: 5,
              decoration: BoxDecoration(
                color: colors.rose,
                shape: BoxShape.circle,
              ),
            ),
          ),
          const SizedBox(width: 5),
          Text(
            widget.label.toUpperCase(),
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 9,
              height: 1.1,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.65,
              color: colors.rose,
            ),
          ),
        ],
      ),
    );
  }
}

/// A quiet uppercase label used inside dense data sections.
class MicroLabel extends StatelessWidget {
  const MicroLabel(this.text, {super.key, this.color});

  final String text;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Text(
      text.toUpperCase(),
      style: TextStyle(
        fontFamily: AppTheme.monoFamily,
        fontSize: 9,
        height: 1.2,
        fontWeight: FontWeight.w600,
        letterSpacing: 0.9,
        color: color ?? colors.muted,
      ),
    );
  }
}

/// Muted mono label with a coloured dot, used for model status.
class StatusDot extends StatelessWidget {
  const StatusDot({super.key, required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        Container(
          height: 6,
          width: 6,
          decoration: BoxDecoration(
            color: color,
            shape: BoxShape.circle,
            boxShadow: <BoxShadow>[
              BoxShadow(color: color.withValues(alpha: 0.4), blurRadius: 6),
            ],
          ),
        ),
        const SizedBox(width: 6),
        Text(
          label.toUpperCase(),
          style: TextStyle(
            fontFamily: AppTheme.monoFamily,
            fontSize: 9,
            fontWeight: FontWeight.w600,
            letterSpacing: 0.9,
            color: colors.muted,
          ),
        ),
      ],
    );
  }
}
