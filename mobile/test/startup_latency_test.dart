import 'dart:async';

import 'package:betly_mobile/core/config/api_config_service.dart';
import 'package:betly_mobile/core/storage/app_storage.dart';
import 'package:betly_mobile/data/models.dart';
import 'package:betly_mobile/data/repository/app_repository.dart';
import 'package:betly_mobile/data/repository/demo_repository.dart';
import 'package:betly_mobile/data/sample_data.dart';
import 'package:betly_mobile/state/app_state.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('api config resolve points at production and drops stale cached URLs',
      () async {
    SharedPreferences.setMockInitialValues(<String, Object>{
      'betly.api.baseUrl': 'http://10.0.2.2:8000/api/v1/mobile',
    });
    final client = MockClient((request) async {
      throw http.ClientException('offline', request.url);
    });

    final resolved = await ApiConfigService.resolve(
      client: client,
    ).timeout(const Duration(seconds: 1));

    expect(resolved, 'https://betly.ng/api/v1/mobile');
    final preferences = await SharedPreferences.getInstance();
    expect(preferences.getString('betly.api.baseUrl'), isNull);
    await Future<void>.delayed(Duration.zero);
  });

  test('login returns before account sync and the feed refresh finish',
      () async {
    final repository = _DeferredAuthRepository();
    final state = AppState(
      repository: repository,
      storage: MemoryAppStorage(),
      autoInitialize: false,
    );
    addTearDown(state.dispose);

    final result = await state
        .login('member@example.test', 'Password1234')
        .timeout(const Duration(seconds: 1));

    expect(result.token, 'token-1');
    expect(state.isSignedIn, isTrue);
    expect(state.userEmail, 'member@example.test');

    repository.completeSync();
    await Future<void>.delayed(Duration.zero);
  });

  test('bootstrap is exposed before authenticated reads finish', () async {
    final storage = MemoryAppStorage();
    await storage.writeToken('token-1');
    final repository = _DeferredAuthRepository();
    final state = AppState(
      repository: repository,
      storage: storage,
      autoInitialize: false,
    );
    addTearDown(state.dispose);

    await state.load().timeout(const Duration(seconds: 1));

    expect(state.hasLoaded, isTrue);
    expect(state.isLoading, isFalse);
    expect(state.fixtures, isNotEmpty);
    expect(repository.startedAuthenticatedReads, 3);

    repository.completeSync();
    await Future<void>.delayed(Duration.zero);
  });
}

class _DeferredAuthRepository extends DemoAppRepository {
  final Completer<AppUser?> _user = Completer<AppUser?>();
  final Completer<List<AppNotification>> _notifications =
      Completer<List<AppNotification>>();
  final Completer<List<String>> _saved = Completer<List<String>>();

  int startedAuthenticatedReads = 0;

  @override
  Future<BootstrapData> fetchBootstrap() async => BootstrapData(
    fixtures: SampleData.fixtureViews,
    history: SampleData.history,
    stats: SampleData.stats,
    dataMode: 'live',
  );

  @override
  Future<AuthResult> login(String email, String password) async => AuthResult(
    token: 'token-1',
    user: AppUser(id: '1', name: 'Member', email: email),
  );

  @override
  Future<AppUser?> currentUser() {
    startedAuthenticatedReads++;
    return _user.future;
  }

  @override
  Future<List<AppNotification>> fetchNotifications() {
    startedAuthenticatedReads++;
    return _notifications.future;
  }

  @override
  Future<List<String>> fetchSavedPredictionIds() {
    startedAuthenticatedReads++;
    return _saved.future;
  }

  void completeSync() {
    if (!_user.isCompleted) {
      _user.complete(
        const AppUser(
          id: '1',
          name: 'Member',
          email: 'member@example.test',
          pro: true,
        ),
      );
    }
    if (!_notifications.isCompleted) {
      _notifications.complete(const <AppNotification>[]);
    }
    if (!_saved.isCompleted) {
      _saved.complete(const <String>[]);
    }
  }
}
