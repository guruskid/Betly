import 'package:material_ui/material_ui.dart';

import '../../state/app_state.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

class DataStatusBanner extends StatelessWidget {
  const DataStatusBanner({super.key, this.compact = false});

  final bool compact;

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final isDemo = state.dataMode == 'demo';
    final isCached = state.dataMode == 'cached';
    final hasError = state.hasError;
    if (!isDemo && !isCached && !hasError) {
      return const SizedBox.shrink();
    }
    final color = hasError || isCached ? colors.amber : colors.brand;
    final title = hasError
        ? isDemo
              ? 'Sample data — unable to connect'
              : isCached
              ? 'Showing saved data'
              : 'Sync issue'
        : 'Sample data';
    final message =
        state.errorMessage ??
        'This public preview uses sample predictions, not live results.';
    if (compact) {
      return Container(
        margin: const EdgeInsets.fromLTRB(20, 10, 20, 0),
        padding: const EdgeInsets.fromLTRB(12, 7, 6, 7),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(11),
          border: Border.all(color: color.withValues(alpha: 0.2)),
        ),
        child: Row(
          children: <Widget>[
            Icon(
              isCached || hasError
                  ? Icons.cloud_off_rounded
                  : Icons.info_outline_rounded,
              size: 14,
              color: color,
            ),
            const SizedBox(width: 7),
            Expanded(
              child: Text(
                '$title · $message',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 10,
                  color: colors.muted,
                ),
              ),
            ),
            TextButton(
              onPressed: state.isRefreshing ? null : state.retry,
              style: TextButton.styleFrom(
                visualDensity: VisualDensity.compact,
                padding: const EdgeInsets.symmetric(horizontal: 8),
                minimumSize: const Size(0, 30),
              ),
              child: Text(state.isRefreshing ? '…' : 'Retry'),
            ),
          ],
        ),
      );
    }

    return Semantics(
      liveRegion: true,
      child: Container(
        margin: EdgeInsets.fromLTRB(20, compact ? 10 : 12, 20, compact ? 0 : 4),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.1),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: color.withValues(alpha: 0.24)),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.only(top: 1),
              child: Icon(
                isCached || hasError
                    ? Icons.cloud_off_rounded
                    : Icons.info_outline_rounded,
                size: 16,
                color: color,
              ),
            ),
            const SizedBox(width: 9),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(
                    title,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 11.5,
                      fontWeight: FontWeight.w700,
                      color: colors.ink,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    message,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 10.5,
                      height: 1.35,
                      color: colors.muted,
                    ),
                  ),
                ],
              ),
            ),
            Semantics(
              button: true,
              label: state.isRefreshing ? 'Retrying' : 'Retry',
              child: TextButton(
                onPressed: state.isRefreshing ? null : state.retry,
                child: Text(state.isRefreshing ? '…' : 'Retry'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
