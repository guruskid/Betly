import 'dart:async';
import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../core/notifications/push_notifications.dart';
import '../core/storage/app_storage.dart';
import '../data/app_exception.dart';
import '../data/models.dart';
import '../data/repository/app_repository.dart';
import '../data/repository/demo_repository.dart';
import '../data/sample_data.dart';

class AppState extends ChangeNotifier {
  AppState({
    AppRepository? repository,
    AppStorage? storage,
    bool autoInitialize = true,
  }) : _repository = repository ?? DemoAppRepository(),
       _storage = storage ?? PersistentAppStorage(),
       _usesDemoRepository =
           repository == null || repository.runtimeType == DemoAppRepository {
    _fixtures = List<FixtureView>.of(SampleData.fixtureViews);
    _leagues = List<League>.of(SampleData.leagues);
    _sports = List<SportOption>.of(SampleData.sports);
    _markets = List<MarketOption>.of(SampleData.markets);
    _history = List<HistoryRecord>.of(SampleData.history);
    _notifications = List<AppNotification>.of(SampleData.notifications);
    if (_usesDemoRepository) {
      _userName = 'Ada Okonkwo';
      _userEmail = 'ada@betly.app';
      _isPro = true;
      _planName = 'Pro';
    }
    if (!_usesDemoRepository) {
      _pushTokens = PushNotifications.instance.tokens.listen((token) {
        if (_token != null) {
          unawaited(_registerPushToken(token));
        }
      });
    }
    if (autoInitialize) {
      unawaited(load());
    }
  }

  final AppRepository _repository;
  final AppStorage _storage;
  final bool _usesDemoRepository;

  bool _connectionLost = false;
  bool _isLoading = false;
  bool _hasLoaded = false;
  bool _isRefreshing = false;
  bool _authenticatedDataLoading = false;
  bool _disposed = false;
  bool _storageLoaded = false;
  String? _token;
  StreamSubscription<String>? _pushTokens;
  bool _rememberSignIn = true;
  List<FixtureView> _fixtures = const <FixtureView>[];
  List<League> _leagues = const <League>[];
  List<SportOption> _sports = const <SportOption>[];
  List<MarketOption> _markets = const <MarketOption>[];
  List<HistoryRecord> _history = const <HistoryRecord>[];
  List<AppNotification> _notifications = const <AppNotification>[];
  List<AppAnnouncement> _announcements = const <AppAnnouncement>[];
  ModelStats _stats = SampleData.stats;
  final List<BuilderSelection> _selections = <BuilderSelection>[];
  final Set<String> _savedPredictionIds = <String>{};
  final Set<String> _readNotificationIds = <String>{};
  final Set<String> _dismissedAnnouncementIds = <String>{};
  List<RemoteSlip> _slips = const <RemoteSlip>[];
  bool _slipsLoading = false;

  ThemeMode _themeMode = ThemeMode.light;
  String? _userName;
  String? _userEmail;
  String _username = '';
  String _timezone = 'Africa/Lagos';
  bool _isPro = false;
  String _planName = 'Free';
  bool _autoRenew = false;
  bool _cancelAtPeriodEnd = false;
  String? _planEndsAt;
  bool _onboardingComplete = true;
  List<Plan> _plans = const <Plan>[];
  bool _plansLoading = false;
  bool _notificationsEnabled = true;
  String _dataMode = 'demo';
  String? _errorMessage;
  String? _sessionNotice;
  DateTime? _lastSyncedAt;

  bool get isLoading => _isLoading;
  bool get hasLoaded => _hasLoaded;
  bool get isRefreshing => _isRefreshing;
  bool get onboardingComplete => _onboardingComplete;
  List<Plan> get plans => List<Plan>.unmodifiable(_plans);
  bool get plansLoading => _plansLoading;
  bool get hasError => _errorMessage != null;
  String? get errorMessage => _errorMessage;

  /// True after a transport/network failure. The shell locks every control
  /// until a retry succeeds so the user must restore connectivity first.
  bool get connectionLost => _connectionLost;

  void markConnectionLost(String message) {
    if (_disposed || _connectionLost) {
      return;
    }
    _connectionLost = true;
    _errorMessage = message;
    _notify();
  }

  String? get sessionNotice => _sessionNotice;
  String get dataMode => _dataMode;
  DateTime? get lastSyncedAt => _lastSyncedAt;
  bool get hasAuthenticatedToken => _token != null;
  List<FixtureView> get fixtures => List<FixtureView>.unmodifiable(_fixtures);
  List<League> get leagues => List<League>.unmodifiable(_leagues);
  List<SportOption> get sports => List<SportOption>.unmodifiable(_sports);
  String get defaultSport => _sports.isEmpty ? 'football' : _sports.first.key;
  List<MarketOption> get markets => List<MarketOption>.unmodifiable(_markets);

  /// Matches currently in play, used by the header live indicator and the
  /// dedicated scoreboard.
  List<FixtureView> get liveFixtures => List<FixtureView>.unmodifiable(
    _fixtures.where((view) => view.fixture.isInPlay),
  );
  List<HistoryRecord> get history => List<HistoryRecord>.unmodifiable(_history);
  ModelStats get stats => _stats;
  List<AppNotification> get notifications =>
      List<AppNotification>.unmodifiable(_notifications);
  int get unreadNotificationCount =>
      _notifications.where((notification) => !notification.read).length;
  List<BuilderSelection> get selections =>
      List<BuilderSelection>.unmodifiable(_selections);
  ThemeMode get themeMode => _themeMode;
  String? get userName => _userName;
  String? get userEmail => _userEmail;
  String get username => _username;
  String get timezone => _timezone;
  bool get isSignedIn =>
      _userEmail != null && (_usesDemoRepository || _token != null);
  bool get isPro => _isPro;
  List<RemoteSlip> get slips => List<RemoteSlip>.unmodifiable(_slips);
  bool get slipsLoading => _slipsLoading;
  String get planName => isSignedIn ? _planName : 'Guest';
  bool get autoRenew => _autoRenew;
  bool get cancelAtPeriodEnd => _cancelAtPeriodEnd;
  String? get planEndsAt => _planEndsAt;
  int get maxSelections => isPro ? 20 : 3;
  double get maxAutoPickTargetOdds => isPro ? 50 : 3;
  bool get notificationsEnabled => _notificationsEnabled;
  List<AppAnnouncement> get announcements =>
      List<AppAnnouncement>.unmodifiable(_announcements);
  Set<String> get dismissedAnnouncementIds =>
      Set<String>.unmodifiable(_dismissedAnnouncementIds);

  double get combinedProbability {
    if (_selections.isEmpty) {
      return 0;
    }
    return _selections.fold<double>(
          1,
          (carry, selection) => carry * (selection.probability / 100),
        ) *
        100;
  }

  Future<void> load({bool refreshAuthenticated = true}) async {
    if (_isRefreshing) {
      return;
    }
    _isRefreshing = true;
    _errorMessage = null;
    _isLoading = !_hasLoaded;
    _notify();

    await _loadLocalState();
    if (_disposed) {
      return;
    }

    if (_usesDemoRepository) {
      final data = await _repository.fetchBootstrap();
      _applyBootstrap(data);
      _dataMode = 'demo';
      _connectionLost = false;
      _hasLoaded = true;
      _isLoading = false;
      _isRefreshing = false;
      _notify();
      return;
    }

    // A cached snapshot is already usable; show it immediately instead of
    // holding the loading screen through the network round-trip.
    if (!_hasLoaded && _dataMode == 'cached') {
      _hasLoaded = true;
      _isLoading = false;
      _notify();
    }

    try {
      final data = await _repository.fetchBootstrap();
      if (_disposed) {
        return;
      }
      _applyBootstrap(data, replace: true);
      _dataMode = data.dataMode;
      _connectionLost = false;
      _errorMessage = null;
      _lastSyncedAt = DateTime.now();
      if (!_hasLoaded || _isLoading) {
        _hasLoaded = true;
        _isLoading = false;
        _notify();
      }
      await _persistBootstrap(data);
      if (_disposed) {
        return;
      }
      if (refreshAuthenticated) {
        unawaited(_loadAuthenticatedData());
      }
    } on AppException catch (error) {
      if (_disposed) {
        return;
      }
      if (error.sessionRevoked) {
        await _handleRevokedSession(error.message);
      }
      if (error.isNetworkError && !error.sessionRevoked) {
        _connectionLost = true;
      }
      _errorMessage = error.sessionRevoked ? null : error.message;
      if (!error.sessionRevoked && _dataMode != 'cached') {
        _dataMode = 'demo';
      }
    } catch (_) {
      if (_disposed) {
        return;
      }
      _connectionLost = true;
      _errorMessage = 'Betly could not refresh your data. Please try again.';
      _dataMode = 'cached';
    } finally {
      if (!_disposed) {
        _isLoading = false;
        _hasLoaded = true;
        _isRefreshing = false;
        _notify();
      }
    }
  }

  Future<void> refresh() => load();
  Future<void> retry() => load();

  /// Cheap poll used by the live board. It replaces the in-play fixtures
  /// without reloading the whole bootstrap payload, and drops matches that
  /// have finished so a stale score never lingers on the board.
  Future<void> refreshLive() async {
    if (_disposed || _usesDemoRepository) {
      return;
    }

    try {
      final live = await _repository.fetchLiveFixtures();
      if (_disposed) {
        return;
      }

      final liveIds = live.map((view) => view.fixture.id).toSet();
      _fixtures = <FixtureView>[
        ...live,
        ..._fixtures.where(
          (view) =>
              !view.fixture.isInPlay && !liveIds.contains(view.fixture.id),
        ),
      ];
      _refreshSelectionFixtures();
      _lastSyncedAt = DateTime.now();
      _connectionLost = false;
      _notify();
    } catch (error) {
      if (error is AppException && error.isNetworkError) {
        markConnectionLost(error.message);
      }
      // Keep the last known scores; the next poll or pull-to-refresh retries.
    }
  }

  FixtureView? fixtureById(String id) {
    for (final view in _fixtures) {
      if (view.fixture.id == id) {
        return view;
      }
    }
    return null;
  }

  /// Loads the richer match-detail payload (head-to-head, previous matches)
  /// that the lightweight bootstrap list omits.
  Future<FixtureView?> loadFixtureDetail(String fixtureId) async {
    if (_disposed) {
      return null;
    }
    try {
      return await _repository.fetchFixture(fixtureId);
    } catch (error) {
      if (error is AppException && error.isNetworkError) {
        markConnectionLost(error.message);
      }
      return null;
    }
  }

  /// Loads the AI review for one fixture (stored review, or queues one on the
  /// server) and caches it on the in-memory fixture view.
  Future<AiAnalysis?> loadFixtureAnalysis(String fixtureId) async {
    if (_disposed) {
      return null;
    }
    try {
      final analysis = await _repository.fetchFixtureAnalysis(fixtureId);
      if (analysis == null || _disposed) {
        return analysis;
      }
      final index = _fixtures.indexWhere(
        (view) => view.fixture.id == fixtureId,
      );
      if (index >= 0) {
        final updated = List<FixtureView>.of(_fixtures);
        final view = updated[index];
        updated[index] = view.copyWith(
          analysis: analysis,
          hasAnalysis: view.hasAnalysis || analysis.hasContent,
        );
        _fixtures = updated;
        _refreshSelectionFixtures();
        _notify();
      }
      return analysis;
    } catch (_) {
      return null;
    }
  }

  Future<void> _loadLocalState() async {
    if (_storageLoaded) {
      return;
    }
    try {
      await _storage.load().timeout(const Duration(seconds: 4));
      _storageLoaded = true;
      _themeMode = _storage.themeMode;
      _onboardingComplete = _usesDemoRepository
          ? true
          : _storage.onboardingComplete;
      _notificationsEnabled = _storage.notificationsEnabled;
      _savedPredictionIds
        ..clear()
        ..addAll(_storage.savedPredictionIds);
      _readNotificationIds.addAll(_storage.readNotificationIds);
      _dismissedAnnouncementIds.addAll(_storage.dismissedAnnouncementIds);
      final userJson = _storage.userJson;
      if (userJson != null) {
        final decoded = jsonDecode(userJson);
        if (decoded is Map<String, dynamic>) {
          _applyUser(AppUser.fromJson(decoded));
        } else if (decoded is Map) {
          _applyUser(
            AppUser.fromJson(
              decoded.map((key, value) => MapEntry('$key', value)),
            ),
          );
        }
      }
      _token = await _readStoredToken();
      _repository.setAccessToken(_token);
      final synced = DateTime.tryParse(_storage.lastSyncedAt ?? '');
      if (synced != null) {
        _lastSyncedAt = synced.toLocal();
      }
      final cached = _storage.cachedBootstrap;
      if (!_usesDemoRepository && cached != null) {
        _applyBootstrap(BootstrapData.fromJson(cached), replace: true);
        _dataMode = 'cached';
      }
      _restoreSelections(_storage.builderPredictionIds);
      _applyNotificationReadState();
      _notify();
    } catch (_) {
      // Storage is an enhancement: private browsing or a platform plugin failure
      // must not prevent the demo or network client from rendering.
    }
  }

  Future<String?> _readStoredToken() async {
    try {
      return await _storage.readToken().timeout(const Duration(seconds: 4));
    } catch (_) {
      return null;
    }
  }

  Future<void> _persistBootstrap(BootstrapData data) async {
    if (!_storageLoaded) {
      return;
    }
    await _storage.setCachedBootstrap(data.toJson());
    await _storage.setLastSyncedAt(_lastSyncedAt ?? DateTime.now());
  }

  KeystoneBoard? _keystone;

  /// Today's Keystone board: the goal calls the model trusts most, with the
  /// combined probability of the 1, 3 and 5-leg tickets.
  KeystoneBoard? get keystone => _keystone;

  void _applyBootstrap(BootstrapData data, {bool replace = false}) {
    if (replace || data.keystone != null) {
      _keystone = data.keystone;
    }
    if (replace || data.fixtures.isNotEmpty) {
      _fixtures = List<FixtureView>.of(data.fixtures);
      _refreshSelectionFixtures();
    }
    if (replace || data.leagues.isNotEmpty) {
      _leagues = List<League>.of(data.leagues);
    }
    if (replace || data.sports.isNotEmpty) {
      _sports = List<SportOption>.of(data.sports);
    }
    if (replace || data.markets.isNotEmpty) {
      _markets = List<MarketOption>.of(data.markets);
    }
    if (replace || data.history.isNotEmpty) {
      _history = List<HistoryRecord>.of(data.history);
    }
    if (replace ||
        data.stats.weeklyAccuracy.isNotEmpty ||
        data.stats.settled > 0) {
      _stats = data.stats;
    }
    if (replace || data.notifications.isNotEmpty) {
      _notifications = List<AppNotification>.of(data.notifications);
    }
    if (replace || data.announcements.isNotEmpty) {
      _announcements = List<AppAnnouncement>.of(data.announcements);
    }
    if (replace || data.savedPredictionIds.isNotEmpty) {
      _savedPredictionIds
        ..clear()
        ..addAll(data.savedPredictionIds);
    }
    _applyNotificationReadState();
  }

  Future<(T?, AppException?)> _settle<T>(Future<T> future) async {
    try {
      return (await future, null);
    } on AppException catch (error) {
      return (null, error);
    } catch (_) {
      return (null, null);
    }
  }

  Future<void> _loadAuthenticatedData() async {
    final token = _token;
    if (token == null || _usesDemoRepository || _authenticatedDataLoading) {
      return;
    }
    _authenticatedDataLoading = true;

    try {
      // These reads are independent, so run them together instead of paying
      // three sequential round-trips before the account data appears.
      final userFuture = _settle<AppUser?>(_repository.currentUser());
      final notificationsFuture = _settle<List<AppNotification>>(
        _repository.fetchNotifications(),
      );
      final savedFuture = _settle<List<String>>(
        _repository.fetchSavedPredictionIds(),
      );
      final userResult = await userFuture;
      final notificationsResult = await notificationsFuture;
      final savedResult = await savedFuture;

      if (_disposed || _token != token) {
        return;
      }

      AppException? revoked;
      for (final error in <AppException?>[
        userResult.$2,
        notificationsResult.$2,
        savedResult.$2,
      ]) {
        if (error != null && error.sessionRevoked) {
          revoked = error;
          break;
        }
      }
      if (revoked != null) {
        await _handleRevokedSession(revoked.message);

        return;
      }

      var changed = false;
      final user = userResult.$1;
      if (user != null) {
        _applyUser(user);
        changed = true;
        try {
          await _storage.setUserJson(jsonEncode(user.toJson()));
        } catch (_) {
          // The in-memory session remains valid when persistence fails.
        }
      }

      final notifications = notificationsResult.$1;
      if (notifications != null && notifications.isNotEmpty) {
        _notifications = notifications;
        _applyNotificationReadState();
        changed = true;
      }

      final ids = savedResult.$1;
      if (ids != null) {
        _savedPredictionIds
          ..clear()
          ..addAll(ids);
        changed = true;
        try {
          await _storage.setSavedPredictionIds(_savedPredictionIds);
        } catch (_) {
          // Keep the in-memory saved picks if the local write fails.
        }
      }

      if (changed && !_disposed) {
        _notify();
      }

      unawaited(_syncPushToken());
    } finally {
      _authenticatedDataLoading = false;
    }
  }

  Future<void> _handleRevokedSession(String message) async {
    _token = null;
    _repository.setAccessToken(null);
    _userName = null;
    _userEmail = null;
    _username = '';
    _isPro = false;
    _planName = 'Free';
    _autoRenew = false;
    _cancelAtPeriodEnd = false;
    _planEndsAt = null;
    _slips = const <RemoteSlip>[];
    _sessionNotice = message;

    try {
      await _storage.writeToken(null);
      await _storage.setUserJson(null);
    } catch (_) {
      // The popup still appears even when secure storage is unavailable.
    }

    _notify();
  }

  Future<void> clearSessionNotice() async {
    _sessionNotice = null;
    _notify();
  }

  Future<void> _syncPushToken() async {
    if (_token == null || _usesDemoRepository || !_notificationsEnabled) {
      return;
    }
    try {
      final token = await PushNotifications.instance.currentToken().timeout(
        const Duration(seconds: 5),
      );
      if (token != null && token.isNotEmpty && _token != null && !_disposed) {
        await _registerPushToken(token);
      }
    } catch (_) {
      // Push registration must never block sign-in or browsing.
    }
  }

  Future<void> _unregisterPushToken() async {
    if (_token == null || _usesDemoRepository) {
      return;
    }
    final token = PushNotifications.instance.token;
    if (token == null || token.isEmpty) {
      return;
    }
    try {
      await _repository.unregisterPushToken(token);
    } catch (_) {
      // Token cleanup is retried the next time the user toggles push off.
    }
  }

  Future<void> _registerPushToken(String token) async {
    if (_token == null || _usesDemoRepository) {
      return;
    }
    try {
      await _repository.registerPushToken(
        token,
        platform: PushNotifications.instance.platform,
      );
    } catch (_) {
      // Push registration must never block sign-in or browsing.
    }
  }

  Future<AuthResult> login(
    String email,
    String password, {
    bool remember = true,
  }) async {
    _rememberSignIn = remember;
    final result = await _repository.login(email, password);
    if (!result.twoFactorRequired) {
      await _completeAuthentication(result);
    }
    return result;
  }

  Future<AuthResult> register({
    required String name,
    required String email,
    required String password,
    String timezone = 'Africa/Lagos',
  }) async {
    final result = await _repository.register(
      name: name,
      email: email,
      password: password,
      timezone: timezone,
    );
    await _completeAuthentication(result);
    return result;
  }

  Future<AuthResult> verifyTwoFactor(String challengeId, String code) async {
    final result = await _repository.verifyTwoFactor(challengeId, code);
    await _completeAuthentication(result);
    return result;
  }

  Future<void> _completeAuthentication(AuthResult result) async {
    final token = result.token;
    final user = result.user;
    if (token == null || user == null) {
      throw const AppException('Sign-in did not return a valid session.');
    }
    _token = token;
    _repository.setAccessToken(token);
    _applyUser(user);
    try {
      if (_rememberSignIn) {
        await Future.wait<void>([
          _storage.writeToken(token),
          _storage.setUserJson(jsonEncode(user.toJson())),
        ]).timeout(const Duration(seconds: 4));
      } else {
        await Future.wait<void>([
          _storage.writeToken(null),
          _storage.setUserJson(null),
        ]).timeout(const Duration(seconds: 4));
      }
    } catch (_) {
      // Authentication remains valid for the current process.
    }
    if (_disposed) {
      return;
    }
    _notify();

    // Don't hold the login button on the profile, inbox, saved picks and feed
    // refresh. They sync after the session is already usable.
    unawaited(_refreshAfterAuthentication());
  }

  Future<void> _refreshAfterAuthentication() async {
    await load(refreshAuthenticated: false);
    if (_disposed || _token == null) {
      return;
    }
    await _loadAuthenticatedData();
  }

  Future<void> signOut() async {
    try {
      await _unregisterPushToken();
      if (_token != null && !_usesDemoRepository) {
        await _repository.logout();
      }
    } on AppException catch (error) {
      _errorMessage = error.message;
    } finally {
      _token = null;
      _repository.setAccessToken(null);
      _userName = null;
      _userEmail = null;
      _isPro = false;
      _planName = 'Free';
      _autoRenew = false;
      _cancelAtPeriodEnd = false;
      _planEndsAt = null;
      _slips = const <RemoteSlip>[];
      try {
        await _storage.writeToken(null);
        await _storage.setUserJson(null);
      } catch (_) {
        // Local sign-out must still succeed when secure storage is unavailable.
      }
      _notify();
      await load();
    }
  }

  Future<void> updateProfile({
    required String name,
    required String email,
    required String username,
    required String timezone,
  }) async {
    final user = await _repository.updateProfile(
      name: name,
      email: email,
      username: username,
      timezone: timezone,
    );
    _applyUser(user);
    await _storage.setUserJson(jsonEncode(user.toJson()));
    _notify();
  }

  Future<void> updatePassword({
    required String currentPassword,
    required String password,
  }) => _repository.updatePassword(
    currentPassword: currentPassword,
    password: password,
  );

  Future<void> deleteAccount({required String currentPassword}) async {
    await _repository.deleteAccount(
      currentPassword: currentPassword,
      confirmation: 'DELETE',
    );
    _token = null;
    _repository.setAccessToken(null);
    _userName = null;
    _userEmail = null;
    _isPro = false;
    _planName = 'Free';
    _autoRenew = false;
    _cancelAtPeriodEnd = false;
    _planEndsAt = null;
    await _storage.writeToken(null);
    await _storage.setUserJson(null);
    _notify();
  }

  void signIn({String? name, String? email, bool pro = true}) {
    _userName = name ?? 'Ada Okonkwo';
    _userEmail = email ?? 'ada@betly.app';
    _isPro = pro;
    _persistUser();
    _notify();
  }

  void _applyUser(AppUser user) {
    _userName = user.name;
    _userEmail = user.email;
    _username = user.username;
    _timezone = user.timezone;
    _isPro = user.pro;
    _planName = user.planName.isNotEmpty
        ? user.planName
        : (user.pro ? 'Pro' : 'Free');
    _autoRenew = user.autoRenew;
    _cancelAtPeriodEnd = user.cancelAtPeriodEnd;
    _planEndsAt = user.planEndsAt;
    if (!_usesDemoRepository && user.pushEnabled != null) {
      _notificationsEnabled = user.pushEnabled!;
    }
  }

  Future<void> completeOnboarding() async {
    if (_onboardingComplete) {
      return;
    }
    _onboardingComplete = true;
    _notify();
    if (_storageLoaded) {
      await _storage.setOnboardingComplete(true);
    }
  }

  void _persistUser() {
    if (_userEmail == null) {
      return;
    }
    unawaited(
      _storage
          .setUserJson(
            jsonEncode(
              AppUser(
                id: '',
                name: _userName ?? 'Betly member',
                email: _userEmail!,
                pro: _isPro,
              ).toJson(),
            ),
          )
          .catchError((_) {}),
    );
  }

  bool isSelected(Prediction prediction) =>
      _selections.any((selection) => selection.prediction.id == prediction.id);

  bool isFixtureInSlip(String fixtureId) =>
      _selections.any((selection) => selection.fixture.id == fixtureId);

  /// Chooses a market for a fixture, replacing any existing market from the
  /// same match. Returns true when an existing selection was swapped out.
  bool selectMarket(Fixture fixture, Prediction prediction) {
    if (isSelected(prediction) || !_canAddFixture(fixture)) {
      return false;
    }
    final replaced = isFixtureInSlip(fixture.id);
    _selections.removeWhere((selection) => selection.fixture.id == fixture.id);
    _selections.add(BuilderSelection(fixture: fixture, prediction: prediction));
    _persistSelections();
    _notify();
    return replaced;
  }

  bool addSelection(Fixture fixture, Prediction prediction) {
    if (!_canAddFixture(fixture) || isFixtureInSlip(fixture.id)) {
      return false;
    }
    _selections.add(BuilderSelection(fixture: fixture, prediction: prediction));
    _persistSelections();
    _notify();
    return true;
  }

  /// Pre-match picks only. A live or already started match can never enter
  /// the slip because the bookmaker codes are built from pre-match markets.
  bool _canAddFixture(Fixture fixture) => fixture.isOpenForPredictions;

  /// Drops selections whose match has started while the app was open or
  /// closed, and refreshes the stored fixture snapshots so the slip shows the
  /// current status.
  void _refreshSelectionFixtures() {
    if (_selections.isEmpty) {
      return;
    }

    final byId = <String, Fixture>{
      for (final view in _fixtures) view.fixture.id: view.fixture,
    };
    final next = <BuilderSelection>[];
    var changed = false;

    for (final selection in _selections) {
      final current = byId[selection.fixture.id] ?? selection.fixture;

      if (!current.isOpenForPredictions) {
        changed = true;
        continue;
      }

      if (!identical(current, selection.fixture)) {
        changed = true;
      }

      next.add(
        BuilderSelection(fixture: current, prediction: selection.prediction),
      );
    }

    if (!changed) {
      return;
    }

    _selections
      ..clear()
      ..addAll(next);
    _persistSelections();
    _notify();
  }

  void removeSelection(Prediction prediction) {
    _selections.removeWhere(
      (selection) => selection.prediction.id == prediction.id,
    );
    _persistSelections();
    _notify();
  }

  void removeFixture(String fixtureId) {
    _selections.removeWhere((selection) => selection.fixture.id == fixtureId);
    _persistSelections();
    _notify();
  }

  void clearBuilder() {
    _selections.clear();
    _persistSelections();
    _notify();
  }

  /// Builds a slip for a target total odds and match day, replacing current
  /// selections only when the system finds at least one pick. The user can
  /// still remove individual legs before creating a bookmaker slip.
  Future<AutoPickResult> autoPick({
    required double targetOdds,
    required String dateFilter,
  }) async {
    if (targetOdds > maxAutoPickTargetOdds + 0.0001) {
      throw AppException(
        'Target total odds above ${maxAutoPickTargetOdds.toStringAsFixed(2)} '
        'are part of Pro. Upgrade to unlock 5, 10 and 20 odds and up to 20 selections.',
        statusCode: 403,
      );
    }
    final result = await _repository.fetchAutoPick(
      targetOdds: targetOdds,
      dateFilter: dateFilter,
      maxSelections: maxSelections,
    );
    if (_disposed) {
      return result;
    }
    final valid = result.selections
        .where((selection) => selection.fixture.isOpenForPredictions)
        .take(maxSelections)
        .toList();
    if (valid.isNotEmpty) {
      _selections
        ..clear()
        ..addAll(valid);
      _persistSelections();
      _notify();
    }
    return result;
  }

  void _restoreSelections(List<String> ids) {
    _selections.clear();
    for (final view in _fixtures) {
      if (!view.fixture.isOpenForPredictions) {
        continue;
      }
      for (final prediction in view.predictions) {
        if (ids.contains(prediction.id)) {
          _selections.add(
            BuilderSelection(fixture: view.fixture, prediction: prediction),
          );
          break;
        }
      }
    }
  }

  void _persistSelections() {
    if (!_storageLoaded) {
      return;
    }
    unawaited(
      _storage
          .setBuilderPredictionIds(
            _selections.map((item) => item.prediction.id).toList(),
          )
          .catchError((_) {}),
    );
  }

  AppNotification? notificationById(String id) {
    for (final notification in _notifications) {
      if (notification.id == id) {
        return notification;
      }
    }
    return null;
  }

  Future<void> markNotificationRead(String id) async {
    final index = _notifications.indexWhere(
      (notification) => notification.id == id,
    );
    if (index == -1 || _notifications[index].read) {
      return;
    }
    final previous = _notifications;
    _setNotificationRead(index, true);
    _readNotificationIds.add(id);
    await _persistReadIds();
    if (_token == null || _usesDemoRepository) {
      return;
    }
    try {
      await _repository.markNotificationRead(id);
    } catch (error) {
      _notifications = previous;
      _readNotificationIds.remove(id);
      await _persistReadIds();
      _notify();
      if (error is AppException) {
        _errorMessage = error.message;
        rethrow;
      }
      throw const AppException('Could not update the notification.');
    }
  }

  Future<void> markAllNotificationsRead() async {
    final previous = _notifications;
    final ids = _notifications
        .where((item) => !item.read)
        .map((item) => item.id);
    if (ids.isEmpty) {
      return;
    }
    _notifications = _notifications
        .map((item) => item.copyWith(read: true))
        .toList();
    _readNotificationIds.addAll(ids);
    await _persistReadIds();
    if (_token == null || _usesDemoRepository) {
      return;
    }
    try {
      await _repository.markAllNotificationsRead();
    } catch (error) {
      _notifications = previous;
      for (final id in ids) {
        _readNotificationIds.remove(id);
      }
      await _persistReadIds();
      _notify();
      if (error is AppException) {
        _errorMessage = error.message;
        rethrow;
      }
      throw const AppException('Could not mark notifications as read.');
    }
  }

  void _setNotificationRead(int index, bool read) {
    final updated = <AppNotification>[..._notifications];
    updated[index] = updated[index].copyWith(read: read);
    _notifications = updated;
    _notify();
  }

  void _applyNotificationReadState() {
    if (_readNotificationIds.isEmpty) {
      return;
    }
    _notifications = _notifications
        .map(
          (item) => _readNotificationIds.contains(item.id)
              ? item.copyWith(read: true)
              : item,
        )
        .toList();
  }

  Future<void> _persistReadIds() async {
    if (_storageLoaded) {
      await _storage.setReadNotificationIds(_readNotificationIds);
    }
  }

  Future<void> dismissAnnouncement(int id) async {
    if (!_dismissedAnnouncementIds.add('$id')) {
      return;
    }
    if (_storageLoaded) {
      await _storage.setDismissedAnnouncementIds(_dismissedAnnouncementIds);
    }
    _notify();
  }

  bool isSaved(Prediction prediction) =>
      _savedPredictionIds.contains(prediction.id);

  Future<void> toggleSaved(Prediction prediction) async {
    final wasSaved = isSaved(prediction);
    if (wasSaved) {
      _savedPredictionIds.remove(prediction.id);
    } else {
      _savedPredictionIds.add(prediction.id);
    }
    _notify();
    if (_storageLoaded) {
      await _storage.setSavedPredictionIds(_savedPredictionIds);
    }
    if (_token == null || _usesDemoRepository) {
      return;
    }
    try {
      if (wasSaved) {
        await _repository.removeSavedPrediction(prediction.id);
      } else {
        await _repository.savePrediction(prediction.id);
      }
    } catch (error) {
      if (wasSaved) {
        _savedPredictionIds.add(prediction.id);
      } else {
        _savedPredictionIds.remove(prediction.id);
      }
      if (_storageLoaded) {
        await _storage.setSavedPredictionIds(_savedPredictionIds);
      }
      _notify();
      if (error is AppException) {
        _errorMessage = error.message;
        rethrow;
      }
      throw const AppException('Could not save the prediction.');
    }
  }

  Future<void> setThemeMode(ThemeMode mode) async {
    if (_themeMode == mode) {
      return;
    }
    _themeMode = mode;
    _notify();
    if (_storageLoaded) {
      await _storage.setThemeMode(mode);
    }
  }

  Future<void> toggleDarkMode() => setThemeMode(
    _themeMode == ThemeMode.dark ? ThemeMode.light : ThemeMode.dark,
  );

  Future<void> setNotificationsEnabled(bool value) async {
    _notificationsEnabled = value;
    _notify();
    if (_storageLoaded) {
      await _storage.setNotificationsEnabled(value);
    }
    if (_token == null || _usesDemoRepository) {
      return;
    }
    try {
      await _repository.setPushNotifications(value);
      if (value) {
        await _syncPushToken();
      } else {
        await _unregisterPushToken();
      }
    } catch (_) {
      // Keep the local setting; the next authenticated load retries it.
    }
  }

  void clearError() {
    _errorMessage = null;
    _notify();
  }

  @override
  void dispose() {
    _disposed = true;
    unawaited(_pushTokens?.cancel());
    super.dispose();
  }

  void _notify() {
    if (!_disposed) {
      notifyListeners();
    }
  }

  SlipAnalysis analyzeSlip(Bookmaker bookmaker, String code) {
    final legs = SampleData.slipLegsFor(bookmaker);
    final views = _fixtures.isEmpty ? SampleData.fixtureViews : _fixtures;
    final suggestions = <LegSuggestion>[];
    final seenFixtures = <String>{};
    for (final leg in legs) {
      if (!seenFixtures.add(leg.fixtureId)) {
        continue;
      }
      FixtureView? view;
      for (final candidate in views) {
        if (candidate.fixture.id == leg.fixtureId) {
          view = candidate;
          break;
        }
      }
      if (view == null || view.predictions.isEmpty) {
        continue;
      }
      var best = view.predictions.first;
      for (final prediction in view.predictions) {
        if (prediction.probability > best.probability) {
          best = prediction;
        }
      }
      suggestions.add(
        LegSuggestion(
          fixture: view.fixture,
          prediction: best,
          fixtureLabel: leg.fixtureLabel,
          marketName: best.marketName,
          outcomeLabel: best.outcomeLabel,
          probability: best.probability,
          currentProbability: leg.probability,
          isCurrent:
              best.marketName == leg.marketName &&
              best.outcomeLabel == leg.outcomeLabel,
          canAdd:
              view.fixture.status == FixtureStatus.scheduled &&
              view.fixture.kickoff.isAfter(DateTime.now()),
        ),
      );
    }
    suggestions.sort((a, b) {
      if (a.isCurrent != b.isCurrent) {
        return a.isCurrent ? 1 : -1;
      }
      return b.probability.compareTo(a.probability);
    });
    final overall = legs.isEmpty
        ? 0.0
        : legs.fold<double>(
                1,
                (carry, leg) => carry * (leg.probability / 100),
              ) *
              100;
    final average = legs.isEmpty
        ? 0.0
        : legs.map((leg) => leg.probability).reduce((a, b) => a + b) /
              legs.length;
    final grade = switch (overall) {
      >= 60 => SlipGrade.strong,
      >= 35 => SlipGrade.moderate,
      >= 15 => SlipGrade.risky,
      _ => SlipGrade.longShot,
    };
    final flags = <String>[];
    if (legs.length >= 6) {
      flags.add(
        '${legs.length} legs. Long accumulators multiply risk quickly.',
      );
    }
    final belowEven = legs.where((leg) => leg.probability < 50).length;
    if (belowEven > 0) {
      flags.add(
        '$belowEven ${belowEven == 1 ? 'leg is' : 'legs are'} below a 50% chance.',
      );
    }
    SlipLeg? weakest;
    for (final leg in legs) {
      if (weakest == null || leg.probability < weakest.probability) {
        weakest = leg;
      }
    }
    if (weakest != null && weakest.probability < 40) {
      flags.add(
        'The weakest leg is ${weakest.fixtureLabel} '
        '(${weakest.outcomeLabel}, ${weakest.probability.toStringAsFixed(1)}%).',
      );
    }
    if (legs.length > 4) {
      final strongest = <SlipLeg>[...legs]
        ..sort((a, b) => b.probability.compareTo(a.probability));
      final trimmed =
          strongest
              .take(4)
              .fold<double>(
                1,
                (carry, leg) => carry * (leg.probability / 100),
              ) *
          100;
      flags.add(
        'Trim to the four strongest legs to lift the combined chance from '
        '${overall.toStringAsFixed(1)}% to ${trimmed.toStringAsFixed(1)}%.',
      );
    }
    return SlipAnalysis(
      bookmaker: bookmaker,
      code: code.trim().toUpperCase(),
      legs: legs,
      suggestions: suggestions,
      flags: flags,
      overallProbability: overall,
      averageLeg: average,
      grade: grade,
      sample: true,
    );
  }

  Future<void> loadPlans({bool force = false}) async {
    if (_plans.isNotEmpty && !force) {
      return;
    }
    _plansLoading = true;
    _notify();
    try {
      _plans = await _repository.fetchPlans();
    } catch (error) {
      if (error is AppException) {
        _errorMessage = error.message;
      }
    } finally {
      _plansLoading = false;
      _notify();
    }
  }

  Future<CheckoutSession> startCheckout(Plan plan) async {
    if (_usesDemoRepository) {
      throw const AppException(
        'Connect the Betly API to start a secure checkout.',
      );
    }
    if (!isSignedIn) {
      throw const AppException('Sign in before starting a payment.');
    }
    return _repository.startCheckout(plan.slug);
  }

  Future<CheckoutResult> verifyCheckout(String reference) async {
    final result = await _repository.verifyCheckout(reference);
    if (result.user != null) {
      _applyUser(result.user!);
      try {
        await _storage.setUserJson(jsonEncode(result.user!.toJson()));
      } catch (_) {
        // A verified plan still applies when local persistence is unavailable.
      }
    }
    if (result.successful) {
      await loadPlans(force: true);
    }
    _notify();
    return result;
  }

  Future<List<PaymentTransaction>> fetchTransactions() async {
    if (!isSignedIn || _usesDemoRepository) {
      return const <PaymentTransaction>[];
    }
    return _repository.fetchTransactions();
  }

  Future<void> cancelSubscription() async {
    if (!isSignedIn || _usesDemoRepository) {
      throw const AppException('Sign in to manage a subscription.');
    }
    final user = await _repository.cancelSubscription();
    if (user != null) {
      _applyUser(user);
      try {
        await _storage.setUserJson(jsonEncode(user.toJson()));
      } catch (_) {
        // The server remains the source of truth.
      }
    }
    _notify();
    await loadPlans(force: true);
  }

  Future<void> refreshProfile() async {
    if (!isSignedIn || _usesDemoRepository) {
      return;
    }
    try {
      final user = await _repository.currentUser();
      if (user != null) {
        _applyUser(user);
        await _storage.setUserJson(jsonEncode(user.toJson()));
        _notify();
      }
    } on AppException catch (error) {
      _errorMessage = error.message;
    }
  }

  Future<RemoteSlip> createSlip(Bookmaker bookmaker) async {
    if (_usesDemoRepository) {
      throw const AppException(
        'Connect the Betly API to create a live slip and request a code.',
      );
    }
    final ids = _selections
        .map((selection) => int.tryParse(selection.prediction.id))
        .whereType<int>()
        .toList();
    if (ids.isEmpty || ids.length != _selections.length) {
      throw const AppException(
        'This slip contains demo selections. Reload live predictions and try again.',
      );
    }
    final slip = await _repository.createSlip(
      bookmaker: bookmaker.slug,
      predictionIds: ids,
    );
    _rememberSlip(slip);
    _selections.clear();
    _persistSelections();
    _notify();
    return slip;
  }

  /// Create another slip for an explicit selection snapshot (used when the
  /// user changes bookmaker on the finished-slip screen).
  Future<RemoteSlip> createSlipForSelections(
    Bookmaker bookmaker,
    List<BuilderSelection> selections,
  ) async {
    if (_usesDemoRepository) {
      throw const AppException(
        'Connect the Betly API to create a live slip and request a code.',
      );
    }
    final ids = selections
        .map((selection) => int.tryParse(selection.prediction.id))
        .whereType<int>()
        .toList();
    if (ids.isEmpty || ids.length != selections.length) {
      throw const AppException(
        'This slip contains demo selections. Reload live predictions and try again.',
      );
    }
    final slip = await _repository.createSlip(
      bookmaker: bookmaker.slug,
      predictionIds: ids,
    );
    _rememberSlip(slip);
    _notify();
    return slip;
  }

  Future<RemoteSlip> retrySlipCode(RemoteSlip slip) async {
    if (_usesDemoRepository) {
      throw const AppException(
        'Connect the Betly API to request a bookmaker code.',
      );
    }
    final result = await _repository.retrySlipCode(slip.shareToken);
    _rememberSlip(result);
    _notify();
    return result;
  }

  Future<void> loadSlips({bool force = false}) async {
    if (_usesDemoRepository || !isSignedIn) {
      _slips = const <RemoteSlip>[];
      return;
    }
    if (_slipsLoading || (_slips.isNotEmpty && !force)) {
      return;
    }
    _slipsLoading = true;
    _notify();
    try {
      _slips = await _repository.fetchSlips();
    } on AppException catch (error) {
      _errorMessage = error.message;
    } finally {
      _slipsLoading = false;
      _notify();
    }
  }

  void _rememberSlip(RemoteSlip slip) {
    _slips = <RemoteSlip>[
      slip,
      ..._slips.where((item) => item.id != slip.id),
    ].take(50).toList();
  }

  RemoteSlip? get pendingCelebration {
    for (final slip in _slips) {
      if (slip.isWon && slip.needsCelebration) {
        return slip;
      }
    }
    return null;
  }

  Future<RemoteSlip> keepSlip(RemoteSlip slip) async {
    if (_usesDemoRepository) {
      throw const AppException('Connect the Betly API to keep a slip.');
    }
    final updated = await _repository.keepSlip(slip.shareToken);
    _rememberSlip(updated);
    _notify();
    return updated;
  }

  Future<void> deleteSlip(RemoteSlip slip) async {
    if (_usesDemoRepository) {
      throw const AppException('Connect the Betly API to delete a slip.');
    }
    await _repository.deleteSlip(slip.shareToken);
    _slips = _slips.where((item) => item.id != slip.id).toList();
    _notify();
  }

  Future<void> acknowledgeCelebration(RemoteSlip slip) async {
    if (!slip.needsCelebration) {
      return;
    }
    try {
      await _repository.celebrateSlip(slip.shareToken);
    } catch (_) {
      // Dismiss locally even if the acknowledgement request is offline.
    }
    _slips = _slips
        .map((item) => item.id == slip.id
            ? item.copyWith(needsCelebration: false)
            : item)
        .toList();
    _notify();
  }

  Future<SlipAnalysis> analyzeSlipForCurrentMode(
    Bookmaker bookmaker,
    String code,
  ) async {
    if (_usesDemoRepository) {
      await Future<void>.delayed(const Duration(milliseconds: 350));
      return analyzeSlip(bookmaker, code);
    }

    try {
      return await _repository.analyzeBookingCode(bookmaker, code);
    } on AppException {
      // Sample codes and offline use keep the transparent local demo.
      await Future<void>.delayed(const Duration(milliseconds: 250));
      return analyzeSlip(bookmaker, code);
    }
  }
}

class AppScope extends InheritedNotifier<AppState> {
  const AppScope({super.key, required AppState state, required super.child})
    : super(notifier: state);

  static AppState of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();
    assert(scope != null, 'No AppScope found in context');
    return scope!.notifier!;
  }

  static AppState read(BuildContext context) {
    final scope = context.getInheritedWidgetOfExactType<AppScope>();
    assert(scope != null, 'No AppScope found in context');
    return scope!.notifier!;
  }
}
