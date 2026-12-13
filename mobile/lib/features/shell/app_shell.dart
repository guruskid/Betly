import 'package:flutter/rendering.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/widgets/bottom_nav.dart';
import '../../core/widgets/slip_fab.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import '../account/account_screen.dart';
import '../account/pricing_screen.dart';
import '../analyzer/analyzer_screen.dart';
import '../builder/builder_screen.dart';
import '../home/home_screen.dart';
import '../live/live_screen.dart';
import '../matches/matches_screen.dart';
import '../results/results_screen.dart';

class AppShell extends StatefulWidget {
  const AppShell({super.key});

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  int _index = 0;
  int? _shownAnnouncementId;
  String? _shownSessionNotice;
  bool _slipFabVisible = true;

  /// Hides the slip shortcut while the user scrolls down a list and brings it
  /// back as soon as they scroll up, so it never sits on top of the card being
  /// read.
  bool _onScroll(ScrollNotification notification) {
    if (notification is UserScrollNotification &&
        notification.direction != ScrollDirection.idle) {
      final visible = notification.direction == ScrollDirection.forward;
      if (visible != _slipFabVisible) {
        setState(() => _slipFabVisible = visible);
      }
    }

    return false;
  }

  Future<void> _showSessionNotice(String message) async {
    if (!mounted) {
      return;
    }
    final state = AppScope.read(context);
    await showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Signed out'),
        content: Text(message),
        actions: <Widget>[
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('Got it'),
          ),
        ],
      ),
    );
    await state.clearSessionNotice();
  }

  Future<void> _showAnnouncement(AppAnnouncement announcement) async {
    if (!mounted) {
      return;
    }
    final state = AppScope.read(context);
    await showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => AlertDialog(
        title: Text(announcement.title),
        content: Text(announcement.message),
        actions: <Widget>[
          if (announcement.actionLabel != null &&
              announcement.actionUrl != null)
            TextButton(
              onPressed: () {
                Navigator.of(dialogContext).pop();
                _openAnnouncementAction(announcement.actionUrl!);
              },
              child: Text(announcement.actionLabel!),
            ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('Got it'),
          ),
        ],
      ),
    );

    await state.dismissAnnouncement(announcement.id);
  }

  void _openAnnouncementAction(String url) {
    final path = Uri.tryParse(url)?.path ?? url;
    if (path.contains('pricing')) {
      Navigator.of(context)
          .push(MaterialPageRoute<void>(builder: (_) => const PricingScreen()));
      return;
    }
    if (path.contains('predictions')) {
      _select(1);
      return;
    }
    if (path.contains('live')) {
      _openLive();
      return;
    }
    if (path.contains('analyzer')) {
      _select(2);
      return;
    }
    if (path.contains('results')) {
      _select(3);
    }
  }

  void _openLive() {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (routeContext) => Scaffold(
          body: SafeArea(
            child: LiveScreen(onClose: () => Navigator.of(routeContext).pop()),
          ),
        ),
      ),
    );
  }

  void _select(int index) {
    if (_index == index) {
      return;
    }
    setState(() {
      _index = index;
      _slipFabVisible = true;
    });
  }

  void _openBuilder() {
    ScaffoldMessenger.of(context).hideCurrentSnackBar();
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (routeContext) => BuilderScreen(
          onClose: () => Navigator.of(routeContext).pop(),
          onBrowse: () {
            Navigator.of(routeContext).pop();
            _select(1);
          },
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);

    if (state.sessionNotice != null &&
        _shownSessionNotice != state.sessionNotice) {
      _shownSessionNotice = state.sessionNotice;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted && state.sessionNotice != null) {
          _showSessionNotice(state.sessionNotice!);
        }
      });
    }

    final announcement = state.announcements
        .cast<AppAnnouncement?>()
        .firstWhere(
          (item) =>
              item != null &&
              !state.dismissedAnnouncementIds.contains('${item.id}'),
          orElse: () => null,
        );
    if (announcement != null && _shownAnnouncementId != announcement.id) {
      _shownAnnouncementId = announcement.id;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          _showAnnouncement(announcement);
        }
      });
    }

    return PopScope(
      canPop: _index == 0,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop && _index != 0) {
          _select(0);
        }
      },
      child: Scaffold(
        body: SafeArea(
          bottom: false,
          child: NotificationListener<ScrollNotification>(
            onNotification: _onScroll,
            child: IndexedStack(
              index: _index,
              children: <Widget>[
                HomeScreen(
                  onOpenTab: _select,
                  onOpenBuilder: _openBuilder,
                  onOpenLive: _openLive,
                ),
                const MatchesScreen(),
                const AnalyzerScreen(embedded: true),
                const ResultsScreen(),
                const AccountScreen(),
              ],
            ),
          ),
        ),
        floatingActionButton: _index == 0 || _index == 2
            ? null
            : AnimatedSlide(
                offset: _slipFabVisible ? Offset.zero : const Offset(0, 0.35),
                duration: const Duration(milliseconds: 200),
                curve: Curves.easeOutCubic,
                child: AnimatedOpacity(
                  opacity: _slipFabVisible ? 1 : 0,
                  duration: const Duration(milliseconds: 160),
                  child: IgnorePointer(
                    ignoring: !_slipFabVisible,
                    child: SlipFab(
                      key: const Key('slip-fab'),
                      count: state.selections.length,
                      onPressed: _openBuilder,
                    ),
                  ),
                ),
              ),
        floatingActionButtonLocation: FloatingActionButtonLocation.endFloat,
        bottomNavigationBar: BetlyBottomNav(index: _index, onSelect: _select),
      ),
    );
  }
}
