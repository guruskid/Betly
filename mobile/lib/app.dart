import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import 'core/config/app_config.dart';
import 'core/storage/app_storage.dart';
import 'core/theme/app_theme.dart';
import 'core/widgets/branded_loading_screen.dart';
import 'data/api/api_client.dart';
import 'data/api/api_repository.dart';
import 'data/repository/app_repository.dart';
import 'features/onboarding/onboarding_screen.dart';
import 'features/shell/app_shell.dart';
import 'state/app_state.dart';

class BetlyApp extends StatefulWidget {
  const BetlyApp({super.key, this.repository, this.storage});

  final AppRepository? repository;
  final AppStorage? storage;

  @override
  State<BetlyApp> createState() => _BetlyAppState();
}

class _BetlyAppState extends State<BetlyApp> {
  late final AppState _state;

  @override
  void initState() {
    super.initState();
    final repository =
        widget.repository ??
        ApiAppRepository(
          ApiClient(
            baseUrl: AppConfig.apiBaseUrl,
            onNetworkFailure: (error) =>
                _state.markConnectionLost(error.message),
          ),
        );
    _state = AppState(
      repository: repository,
      storage:
          widget.storage ??
          (widget.repository != null ? MemoryAppStorage() : null),
    );
  }

  @override
  void dispose() {
    _state.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScope(
      state: _state,
      child: ListenableBuilder(
        listenable: _state,
        builder: (context, child) {
          return MaterialApp(
            title: 'Betly',
            debugShowCheckedModeBanner: false,
            theme: AppTheme.light(),
            darkTheme: AppTheme.dark(),
            themeMode: _state.themeMode,
            themeAnimationDuration: const Duration(milliseconds: 280),
            themeAnimationCurve: Curves.easeOutCubic,
            builder: (context, child) {
              final isDark = Theme.of(context).brightness == Brightness.dark;
              return AnnotatedRegion<SystemUiOverlayStyle>(
                value: isDark
                    ? SystemUiOverlayStyle.light
                    : SystemUiOverlayStyle.dark,
                child: child ?? const SizedBox.shrink(),
              );
            },
            home: const AppGate(),
          );
        },
      ),
    );
  }
}

class AppGate extends StatelessWidget {
  const AppGate({super.key});

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final Widget screen;
    final String key;

    if (!state.hasLoaded) {
      screen = const BrandedLoadingScreen();
      key = 'splash';
    } else if (!state.onboardingComplete) {
      screen = const OnboardingScreen();
      key = 'onboarding';
    } else {
      screen = const AppShell();
      key = 'shell';
    }

    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 320),
      switchInCurve: Curves.easeOutCubic,
      switchOutCurve: Curves.easeInCubic,
      child: KeyedSubtree(key: ValueKey<String>(key), child: screen),
    );
  }
}
