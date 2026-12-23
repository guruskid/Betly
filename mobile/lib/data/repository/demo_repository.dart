import '../app_exception.dart';
import '../models.dart';
import '../sample_data.dart';
import 'app_repository.dart';

class DemoAppRepository implements AppRepository {
  @override
  void setAccessToken(String? token) {}

  @override
  Future<BootstrapData> fetchBootstrap() async => BootstrapData(
    fixtures: SampleData.fixtureViews,
    leagues: SampleData.leagues,
    sports: SampleData.sports,
    markets: SampleData.markets,
    history: SampleData.history,
    stats: SampleData.stats,
    notifications: SampleData.notifications,
    keystone: SampleData.keystone,
    dataMode: 'demo',
  );

  @override
  Future<FixtureView> fetchFixture(String id) async {
    return SampleData.fixtureViews.firstWhere((item) => item.fixture.id == id);
  }

  @override
  Future<AiAnalysis?> fetchFixtureAnalysis(String id) async {
    for (final view in SampleData.fixtureViews) {
      if (view.fixture.id == id) {
        return view.analysis;
      }
    }
    return null;
  }

  @override
  Future<List<FixtureView>> fetchLiveFixtures() async {
    return SampleData.fixtureViews
        .where((view) => view.fixture.isInPlay)
        .toList();
  }

  @override
  Future<List<HistoryRecord>> fetchHistory() async => SampleData.history;

  @override
  Future<AuthResult> login(String email, String password) async {
    return AuthResult(
      token: 'demo-token',
      user: AppUser(id: 'demo', name: 'Ada Okonkwo', email: email, pro: true),
    );
  }

  @override
  Future<AuthResult> register({
    required String name,
    required String email,
    required String password,
    required String timezone,
  }) async {
    return AuthResult(
      token: 'demo-token',
      user: AppUser(
        id: 'demo',
        name: name,
        email: email,
        timezone: timezone,
        planName: 'Free',
      ),
    );
  }

  @override
  Future<AuthResult> verifyTwoFactor(String challengeId, String code) async {
    return AuthResult(
      token: 'demo-token',
      user: const AppUser(
        id: 'demo',
        name: 'Ada Okonkwo',
        email: 'ada@betly.app',
        pro: true,
      ),
    );
  }

  @override
  Future<void> logout() async {}

  @override
  Future<void> registerPushToken(
    String token, {
    String platform = 'android',
  }) async {}

  @override
  Future<void> unregisterPushToken(String token) async {}

  @override
  Future<AppUser?> currentUser() async => const AppUser(
    id: 'demo',
    name: 'Ada Okonkwo',
    email: 'ada@betly.app',
    pro: true,
  );

  @override
  Future<AppUser> updateProfile({
    required String name,
    required String email,
    required String username,
    required String timezone,
  }) async => AppUser(
    id: 'demo',
    name: name,
    email: email,
    username: username,
    timezone: timezone,
    pro: true,
  );

  @override
  Future<void> updatePassword({
    required String currentPassword,
    required String password,
  }) async {}

  @override
  Future<void> deleteAccount({
    required String currentPassword,
    required String confirmation,
  }) async {}

  @override
  Future<List<AppNotification>> fetchNotifications() async =>
      SampleData.notifications;

  @override
  Future<void> markNotificationRead(String id) async {}

  @override
  Future<void> markAllNotificationsRead() async {}

  @override
  Future<List<String>> fetchSavedPredictionIds() async => const <String>[];

  @override
  Future<void> savePrediction(String id) async {}

  @override
  Future<void> removeSavedPrediction(String id) async {}

  @override
  Future<SlipAnalysis> analyzeBookingCode(Bookmaker bookmaker, String code) {
    throw const AppException(
      'The demo analyzer is handled locally without a network request.',
    );
  }

  @override
  Future<List<Plan>> fetchPlans() async => const <Plan>[
    Plan(
      name: 'Free',
      slug: 'free',
      description: 'Core markets and a short slip.',
      price: 0,
      currency: 'NGN',
      period: 'forever',
      features: <String, dynamic>{'max_builder_selections': 3},
      maxSelections: 3,
      isDefault: true,
    ),
    Plan(
      name: 'Pro Monthly',
      slug: 'pro-monthly',
      description: 'Every market, full record and a 20-selection slip.',
      price: 15000,
      currency: 'NGN',
      period: 'monthly',
      features: <String, dynamic>{'advanced_markets': true},
      maxSelections: 20,
      isDefault: false,
    ),
  ];

  @override
  Future<RemoteSlip> createSlip({
    required String bookmaker,
    required List<int> predictionIds,
  }) {
    throw const AppException(
      'Connect the Betly API to create a live slip and request a code.',
    );
  }

  @override
  Future<RemoteSlip> retrySlipCode(String shareToken) {
    throw const AppException(
      'Connect the Betly API to request a bookmaker code.',
    );
  }

  @override
  Future<List<RemoteSlip>> fetchSlips() async => const <RemoteSlip>[];

  @override
  Future<CheckoutSession> startCheckout(String planSlug) {
    throw const AppException(
      'Connect the Betly API to start a secure checkout.',
    );
  }

  @override
  Future<CheckoutResult> verifyCheckout(String reference) {
    throw const AppException('Connect the Betly API to verify a payment.');
  }

  @override
  Future<List<PaymentTransaction>> fetchTransactions() async =>
      const <PaymentTransaction>[];

  @override
  Future<AppUser?> cancelSubscription() async => null;

  @override
  Future<void> setPushNotifications(bool enabled) async {}
}
