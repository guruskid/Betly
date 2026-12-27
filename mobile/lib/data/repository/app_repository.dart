import '../models.dart';

class BootstrapData {
  const BootstrapData({
    required this.fixtures,
    required this.history,
    required this.stats,
    this.leagues = const <League>[],
    this.sports = const <SportOption>[
      SportOption(key: 'football', label: 'Football'),
    ],
    this.markets = const <MarketOption>[],
    this.notifications = const <AppNotification>[],
    this.announcements = const <AppAnnouncement>[],
    this.savedPredictionIds = const <String>{},
    this.keystone,
    this.dataMode = 'demo',
  });

  factory BootstrapData.fromJson(Map<String, dynamic> json) {
    final rawFixtures = _asList(json['fixtures']);
    final rawLeagues = _asList(json['leagues']);
    final rawSports = _asList(json['sports']);
    final rawMarkets = _asList(json['markets']);
    final rawHistory = _asList(json['history']);
    final rawNotifications = _asList(json['notifications']);
    final rawAnnouncements = _asList(json['announcements']);
    final rawSaved =
        json['saved_prediction_ids'] ??
        json['saved_predictions'] ??
        const <Object?>[];

    final model = _asMap(json['model']);

    return BootstrapData(
      dataMode: _asMap(model).isEmpty
          ? 'live'
          : '${model['data_mode'] ?? 'live'}',
      fixtures: rawFixtures
          .whereType<Object>()
          .map((value) => FixtureView.fromJson(_asMap(value)))
          .toList(),
      leagues: rawLeagues
          .whereType<Object>()
          .map((value) => League.fromJson(_asMap(value)))
          .toList(),
      sports: rawSports.isEmpty
          ? const <SportOption>[SportOption(key: 'football', label: 'Football')]
          : rawSports
                .whereType<Object>()
                .map((value) => SportOption.fromJson(_asMap(value)))
                .toList(),
      markets: rawMarkets
          .whereType<Object>()
          .map((value) => MarketOption.fromJson(_asMap(value)))
          .toList(),
      history: rawHistory
          .whereType<Object>()
          .map((value) => HistoryRecord.fromJson(_asMap(value)))
          .toList(),
      stats: ModelStats.fromJson(_asMap(json['stats'] ?? json['model_stats'])),
      keystone: _asMap(json['keystone']).isEmpty
          ? null
          : KeystoneBoard.fromJson(_asMap(json['keystone'])),
      notifications: rawNotifications
          .whereType<Object>()
          .map((value) => AppNotification.fromJson(_asMap(value)))
          .toList(),
      announcements: rawAnnouncements
          .whereType<Object>()
          .map((value) => AppAnnouncement.fromJson(_asMap(value)))
          .toList(),
      savedPredictionIds: _asList(rawSaved)
          .map((value) {
            if (value is Map) {
              return '${value['prediction_id'] ?? value['id'] ?? ''}';
            }
            return '$value';
          })
          .where((id) => id.isNotEmpty)
          .toSet(),
    );
  }

  final List<FixtureView> fixtures;
  final List<League> leagues;
  final List<SportOption> sports;
  final List<MarketOption> markets;
  final List<HistoryRecord> history;
  final ModelStats stats;
  final List<AppNotification> notifications;
  final List<AppAnnouncement> announcements;
  final Set<String> savedPredictionIds;
  final KeystoneBoard? keystone;
  final String dataMode;

  Map<String, dynamic> toJson() => <String, dynamic>{
    'fixtures': fixtures.map((item) => item.toJson()).toList(),
    'leagues': leagues.map((item) => item.toJson()).toList(),
    'sports': sports.map((item) => item.toJson()).toList(),
    'markets': markets.map((item) => item.toJson()).toList(),
    'history': history.map((item) => item.toJson()).toList(),
    'stats': stats.toJson(),
    'notifications': notifications.map((item) => item.toJson()).toList(),
    'announcements': announcements.map((item) => item.toJson()).toList(),
    'saved_prediction_ids': savedPredictionIds.toList()..sort(),
    'keystone': keystone?.toJson(),
    'model': <String, dynamic>{'data_mode': dataMode},
  };
}

class AuthResult {
  const AuthResult({
    this.token,
    this.user,
    this.twoFactorRequired = false,
    this.challengeId,
  });

  final String? token;
  final AppUser? user;
  final bool twoFactorRequired;
  final String? challengeId;
}

abstract interface class AppRepository {
  void setAccessToken(String? token);
  Future<BootstrapData> fetchBootstrap();
  Future<FixtureView> fetchFixture(String id);
  Future<AiAnalysis?> fetchFixtureAnalysis(String id);
  Future<List<FixtureView>> fetchLiveFixtures();
  Future<List<HistoryRecord>> fetchHistory();
  Future<AuthResult> login(String email, String password);
  Future<AuthResult> register({
    required String name,
    required String email,
    required String password,
    required String timezone,
  });
  Future<AuthResult> verifyTwoFactor(String challengeId, String code);
  Future<void> logout();
  Future<void> registerPushToken(String token, {String platform});
  Future<void> unregisterPushToken(String token);
  Future<AppUser?> currentUser();
  Future<AppUser> updateProfile({
    required String name,
    required String email,
    required String username,
    required String timezone,
  });
  Future<void> updatePassword({
    required String currentPassword,
    required String password,
  });
  Future<void> deleteAccount({
    required String currentPassword,
    required String confirmation,
  });
  Future<List<AppNotification>> fetchNotifications();
  Future<void> markNotificationRead(String id);
  Future<void> markAllNotificationsRead();
  Future<List<String>> fetchSavedPredictionIds();
  Future<void> savePrediction(String id);
  Future<void> removeSavedPrediction(String id);
  Future<AutoPickResult> fetchAutoPick({
    required double targetOdds,
    required String dateFilter,
    int maxSelections = 20,
  });
  Future<SlipAnalysis> analyzeBookingCode(Bookmaker bookmaker, String code);
  Future<RemoteSlip> createSlip({
    required String bookmaker,
    required List<int> predictionIds,
  });
  Future<RemoteSlip> retrySlipCode(String shareToken);
  Future<List<RemoteSlip>> fetchSlips();
  Future<RemoteSlip> keepSlip(String shareToken);
  Future<void> celebrateSlip(String shareToken);
  Future<void> deleteSlip(String shareToken);
  Future<List<Plan>> fetchPlans();
  Future<CheckoutSession> startCheckout(String planSlug);
  Future<CheckoutResult> verifyCheckout(String reference);
  Future<List<PaymentTransaction>> fetchTransactions();
  Future<AppUser?> cancelSubscription();
  Future<void> setPushNotifications(bool enabled);
}

Map<String, dynamic> _asMap(Object? value) {
  if (value is Map<String, dynamic>) {
    return value;
  }
  if (value is Map) {
    return value.map((key, item) => MapEntry('$key', item));
  }
  return const <String, dynamic>{};
}

List<Object?> _asList(Object? value) =>
    value is List ? value : const <Object?>[];
