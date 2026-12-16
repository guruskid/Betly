import 'package:betly_mobile/app.dart';
import 'package:betly_mobile/core/storage/app_storage.dart';
import 'package:betly_mobile/data/app_exception.dart';
import 'package:betly_mobile/data/repository/app_repository.dart';
import 'package:betly_mobile/data/repository/demo_repository.dart';
import 'package:betly_mobile/data/sample_data.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';

import 'helpers/load_test_fonts.dart';

void main() {
  setUpAll(loadTestFonts);

  testWidgets('offline banner exposes retry and does not claim live data', (
    tester,
  ) async {
    final repository = _FlakyRepository();
    await tester.pumpWidget(
      BetlyApp(repository: repository, storage: _MemoryStorage()),
    );
    await tester.pump();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    expect(
      find.textContaining('Sample data — unable to connect'),
      findsOneWidget,
    );
    expect(find.text('SAMPLE DATA'), findsOneWidget);
    expect(find.text('LIVE DATA'), findsNothing);
    expect(find.text('No connection'), findsNothing);

    // Browsing stays available offline, but adding to the slip is locked.
    final lockedAdd = tester.widget<InkWell>(
      find
          .ancestor(of: find.text('Add').first, matching: find.byType(InkWell))
          .first,
    );
    expect(lockedAdd.onTap, isNull);
    expect(find.textContaining('Bet slip · '), findsNothing);

    await tester.tap(find.text('Retry'));
    await tester.pump();
    await tester.pump();

    expect(repository.calls, 2);
    expect(find.text('LIVE DATA'), findsOneWidget);
    expect(find.text('Retry'), findsNothing);

    await tester.tap(find.text('Add').first);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.textContaining('Bet slip · '), findsOneWidget);
  });

  testWidgets('a cached snapshot stays visible while offline', (tester) async {
    final storage = _MemoryStorage()
      ..storedBootstrap = BootstrapData(
        fixtures: SampleData.fixtureViews,
        history: SampleData.history,
        stats: SampleData.stats,
      ).toJson();
    await tester.pumpWidget(
      BetlyApp(repository: _OfflineRepository(), storage: storage),
    );
    await tester.pump();
    await tester.pump();

    expect(find.textContaining('Showing saved data'), findsOneWidget);
    expect(find.text('SAVED DATA'), findsOneWidget);
    expect(find.text('SAMPLE DATA'), findsNothing);
    expect(find.text('No connection'), findsNothing);
    expect(find.text('Retry'), findsOneWidget);
  });
}

class _FlakyRepository extends DemoAppRepository {
  int calls = 0;

  @override
  Future<BootstrapData> fetchBootstrap() async {
    calls++;
    if (calls == 1) {
      throw const AppException(
        'Unable to reach Betly. Check your connection and try again.',
        isNetworkError: true,
      );
    }

    return BootstrapData(
      fixtures: SampleData.fixtureViews,
      history: SampleData.history,
      stats: SampleData.stats,
      dataMode: 'live',
    );
  }
}

class _OfflineRepository extends DemoAppRepository {
  @override
  Future<BootstrapData> fetchBootstrap() async {
    throw const AppException('No network connection.', isNetworkError: true);
  }
}

class _MemoryStorage implements AppStorage {
  ThemeMode storedThemeMode = ThemeMode.system;
  String? storedUser;
  bool storedNotifications = true;
  List<String> storedBuilder = const <String>[];
  Set<String> storedSaved = <String>{};
  Set<String> storedRead = <String>{};
  Set<String> storedDismissedAnnouncements = <String>{};
  Map<String, dynamic>? storedBootstrap;
  String? storedSyncedAt;
  String? token;
  @override
  bool onboardingComplete = true;

  @override
  Future<void> load() async {}

  @override
  Future<void> setOnboardingComplete(bool value) async {
    onboardingComplete = value;
  }

  @override
  ThemeMode get themeMode => storedThemeMode;
  @override
  Future<void> setThemeMode(ThemeMode mode) async => storedThemeMode = mode;

  @override
  String? get userJson => storedUser;
  @override
  Future<void> setUserJson(String? value) async => storedUser = value;

  @override
  @override
  bool get notificationsEnabled => storedNotifications;
  @override
  Future<void> setNotificationsEnabled(bool value) async =>
      storedNotifications = value;

  @override
  List<String> get builderPredictionIds => storedBuilder;
  @override
  Future<void> setBuilderPredictionIds(List<String> ids) async =>
      storedBuilder = ids;

  @override
  Set<String> get savedPredictionIds => storedSaved;
  @override
  Future<void> setSavedPredictionIds(Set<String> ids) async =>
      storedSaved = ids;

  @override
  Set<String> get readNotificationIds => storedRead;
  @override
  Future<void> setReadNotificationIds(Set<String> ids) async =>
      storedRead = ids;

  @override
  Set<String> get dismissedAnnouncementIds => storedDismissedAnnouncements;
  @override
  Future<void> setDismissedAnnouncementIds(Set<String> ids) async =>
      storedDismissedAnnouncements = ids;

  @override
  Map<String, dynamic>? get cachedBootstrap => storedBootstrap;
  @override
  Future<void> setCachedBootstrap(Map<String, dynamic> value) async =>
      storedBootstrap = value;

  @override
  String? get lastSyncedAt => storedSyncedAt;
  @override
  Future<void> setLastSyncedAt(DateTime value) async =>
      storedSyncedAt = value.toIso8601String();

  @override
  Future<String?> readToken() async => token;
  @override
  Future<void> writeToken(String? token) async => this.token = token;
}
