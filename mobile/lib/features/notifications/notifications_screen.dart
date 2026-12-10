import 'package:material_ui/material_ui.dart';

import 'dart:async';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/filter_chip.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import '../account/login_screen.dart';
import '../match/match_detail_screen.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  bool _unreadOnly = false;

  Future<void> _open(BuildContext context, AppNotification notification) async {
    final state = AppScope.read(context);
    try {
      await state.markNotificationRead(notification.id);
    } on Object catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('$error')));
      }
      return;
    }
    if (!context.mounted) {
      return;
    }
    final fixtureId = notification.fixtureId;
    if (fixtureId == null) {
      return;
    }
    final view = state.fixtureById(fixtureId);
    if (view == null) {
      return;
    }
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => MatchDetailScreen(view: view)),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    if (!state.isSignedIn) {
      return Scaffold(
        body: SafeArea(
          child: Column(
            children: <Widget>[
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
                child: Row(
                  children: <Widget>[
                    HeaderIconButton(
                      icon: Icons.arrow_back_rounded,
                      tooltip: 'Back',
                      onTap: () => Navigator.of(context).pop(),
                    ),
                    const Spacer(),
                    Icon(
                      Icons.lock_outline_rounded,
                      size: 16,
                      color: context.colors.faint,
                    ),
                  ],
                ),
              ),
              const ScreenHeader(
                eyebrow: 'Inbox',
                title: 'Notifications',
                subtitle:
                    'Sign in to receive model picks, settlements and value alerts.',
                padding: EdgeInsets.fromLTRB(20, 20, 20, 0),
              ),
              Expanded(
                child: EmptyState(
                  icon: Icons.lock_outline_rounded,
                  title: 'Sign in for updates',
                  message:
                      'Your inbox is linked to your Betly account so picks and '
                      'settlements stay with your record on every device.',
                  actionLabel: 'Sign in',
                  onAction: () => Navigator.of(context).push(
                    MaterialPageRoute<void>(
                      builder: (_) => const LoginScreen(),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      );
    }

    final notifications = state.notifications.where((notification) {
      return !_unreadOnly || !notification.read;
    }).toList();
    final unread = state.unreadNotificationCount;

    return Scaffold(
      body: SafeArea(
        child: CustomScrollView(
          slivers: <Widget>[
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
                child: Row(
                  children: <Widget>[
                    HeaderIconButton(
                      icon: Icons.arrow_back_rounded,
                      onTap: () => Navigator.of(context).pop(),
                    ),
                    const Spacer(),
                    if (unread > 0)
                      TextButton(
                        onPressed: () {
                          unawaited(
                            state.markAllNotificationsRead().catchError((
                              Object error,
                            ) {
                              if (context.mounted) {
                                ScaffoldMessenger.of(context).showSnackBar(
                                  SnackBar(content: Text('$error')),
                                );
                              }
                            }),
                          );
                        },
                        child: const Text('Mark all read'),
                      ),
                  ],
                ),
              ),
            ),
            SliverToBoxAdapter(
              child: ScreenHeader(
                eyebrow: 'Inbox',
                title: 'Notifications',
                subtitle: unread == 0
                    ? 'Every pick, settlement and model update in one place.'
                    : '$unread unread update${unread == 1 ? '' : 's'} · picks, settlements and model news.',
                padding: const EdgeInsets.fromLTRB(20, 20, 20, 0),
              ),
            ),
            SliverToBoxAdapter(
              child: SizedBox(
                height: 50,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                  children: <Widget>[
                    BetlyFilterChip(
                      label: 'All',
                      count: state.notifications.length,
                      selected: !_unreadOnly,
                      onTap: () => setState(() => _unreadOnly = false),
                    ),
                    const SizedBox(width: 8),
                    BetlyFilterChip(
                      label: 'Unread',
                      count: unread,
                      selected: _unreadOnly,
                      onTap: () => setState(() => _unreadOnly = true),
                    ),
                  ],
                ),
              ),
            ),
            if (notifications.isEmpty)
              SliverFillRemaining(
                hasScrollBody: false,
                child: EmptyState(
                  icon: Icons.mark_email_read_outlined,
                  title: 'You are all caught up',
                  message:
                      'New model picks, settlement results and value alerts '
                      'will appear here.',
                  actionLabel: _unreadOnly ? 'Show all updates' : null,
                  onAction: _unreadOnly
                      ? () => setState(() => _unreadOnly = false)
                      : null,
                ),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(20, 16, 20, 26),
                sliver: SliverList.separated(
                  itemCount: notifications.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 8),
                  itemBuilder: (context, index) {
                    final notification = notifications[index];
                    return _NotificationCard(
                      notification: notification,
                      onTap: () => _open(context, notification),
                    );
                  },
                ),
              ),
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: <Widget>[
                    Icon(Icons.shield_outlined, size: 12, color: colors.faint),
                    const SizedBox(width: 6),
                    Text(
                      'Picks stay locked after kick-off. 18+',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8,
                        fontWeight: FontWeight.w500,
                        letterSpacing: 0.4,
                        color: colors.faint,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _NotificationCard extends StatelessWidget {
  const _NotificationCard({required this.notification, required this.onTap});

  final AppNotification notification;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final (icon, foreground) = _visual(notification.type, colors);
    final unread = !notification.read;
    final background = unread
        ? (isDark
              ? colors.brandSoft
              : Color.alphaBlend(
                  colors.brandSoft.withValues(alpha: 0.6),
                  colors.surface,
                ))
        : colors.surface;

    return AppCard(
      color: background,
      radius: 14,
      borderColor: unread
          ? colors.brand.withValues(alpha: isDark ? 0.4 : 0.26)
          : null,
      padding: const EdgeInsets.fromLTRB(12, 12, 12, 12),
      onTap: onTap,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Container(
            height: 34,
            width: 34,
            decoration: BoxDecoration(
              color: foreground.withValues(alpha: isDark ? 0.16 : 0.1),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(icon, size: 16, color: foreground),
          ),
          const SizedBox(width: 11),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        notification.title,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 12.5,
                          height: 1.35,
                          fontWeight: unread
                              ? FontWeight.w700
                              : FontWeight.w600,
                          letterSpacing: -0.15,
                          color: colors.ink,
                        ),
                      ),
                    ),
                    if (unread) ...<Widget>[
                      const SizedBox(width: 8),
                      Container(
                        margin: const EdgeInsets.only(top: 4),
                        height: 6,
                        width: 6,
                        decoration: BoxDecoration(
                          color: colors.brand,
                          shape: BoxShape.circle,
                        ),
                      ),
                    ],
                    if (notification.fixtureId != null)
                      Padding(
                        padding: const EdgeInsets.only(left: 4),
                        child: Icon(
                          Icons.chevron_right_rounded,
                          size: 15,
                          color: colors.faint,
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 3),
                Text(
                  notification.body,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 11,
                    height: 1.5,
                    color: colors.muted,
                  ),
                ),
                const SizedBox(height: 7),
                Row(
                  children: <Widget>[
                    Text(
                      notification.type.label.toUpperCase(),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 7.5,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.7,
                        color: foreground,
                      ),
                    ),
                    const SizedBox(width: 6),
                    Container(
                      height: 2.5,
                      width: 2.5,
                      decoration: BoxDecoration(
                        color: colors.faint,
                        shape: BoxShape.circle,
                      ),
                    ),
                    const SizedBox(width: 6),
                    Text(
                      Fmt.timeAgo(notification.createdAt),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8,
                        fontWeight: FontWeight.w500,
                        color: colors.faint,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  (IconData, Color) _visual(NotificationType type, AppColors colors) {
    return switch (type) {
      NotificationType.pick => (Icons.bolt_rounded, colors.brand),
      NotificationType.settlement => (Icons.verified_rounded, colors.sky),
      NotificationType.value => (Icons.trending_up_rounded, colors.amber),
      NotificationType.model => (Icons.auto_awesome_rounded, colors.brand),
      NotificationType.safety => (Icons.shield_outlined, colors.muted),
    };
  }
}
