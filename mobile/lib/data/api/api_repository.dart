import '../app_exception.dart';
import '../models.dart';
import '../repository/app_repository.dart';
import 'api_client.dart';

class ApiAppRepository implements AppRepository {
  ApiAppRepository(this._client);

  final ApiClient _client;

  @override
  void setAccessToken(String? token) => _client.accessToken = token;

  @override
  Future<BootstrapData> fetchBootstrap() async {
    final json = await _client.get('bootstrap');
    final body = _unwrap(json);
    var fixtures = _list(body, 'fixtures');
    var history = _list(body, 'history');
    if (fixtures.isEmpty) {
      final fixturesJson = await _client.get('fixtures');
      fixtures = _list(fixturesJson, 'fixtures');
    }
    if (history.isEmpty) {
      final historyJson = await _client.get('history');
      history = _list(historyJson, 'history');
    }
    return BootstrapData.fromJson(<String, dynamic>{
      ...body,
      'fixtures': fixtures,
      'history': history,
    });
  }

  @override
  Future<FixtureView> fetchFixture(String id) async {
    final json = await _client.get('fixtures/$id');
    return FixtureView.fromJson(_unwrap(json));
  }

  @override
  Future<AiAnalysis?> fetchFixtureAnalysis(String id) async {
    final json = await _client.get('fixtures/$id/analysis');
    final body = _unwrap(json);
    if (body.isEmpty) {
      return null;
    }
    if (body['analysis'] == null && body['status'] == null) {
      return null;
    }
    return AiAnalysis.fromJson(body);
  }

  @override
  Future<List<FixtureView>> fetchLiveFixtures() async {
    final json = await _client.get('fixtures/live');
    return _list(
      json,
      'fixtures',
    ).map((value) => FixtureView.fromJson(_map(value))).toList();
  }

  @override
  Future<List<HistoryRecord>> fetchHistory() async {
    final json = await _client.get('history');
    return _list(
      json,
      'history',
    ).map((value) => HistoryRecord.fromJson(_map(value))).toList();
  }

  @override
  Future<AuthResult> login(String email, String password) async {
    final json = await _client.post('auth/login', <String, dynamic>{
      'email': email,
      'password': password,
    });
    return _authResult(json);
  }

  @override
  Future<AuthResult> register({
    required String name,
    required String email,
    required String password,
    required String timezone,
  }) async {
    final json = await _client.post('auth/register', <String, dynamic>{
      'name': name,
      'email': email,
      'password': password,
      'password_confirmation': password,
      'timezone': timezone,
      'device_name': 'Betly Mobile',
    });
    return _authResult(json);
  }

  @override
  Future<AuthResult> verifyTwoFactor(String challengeId, String code) async {
    final json = await _client.post('auth/two-factor', <String, dynamic>{
      'challenge_id': challengeId,
      'code': code,
    });
    return _authResult(json);
  }

  @override
  Future<void> logout() =>
      _client.post('auth/logout', const <String, dynamic>{});

  @override
  Future<void> registerPushToken(
    String token, {
    String platform = 'android',
  }) async {
    await _client.post('devices', <String, dynamic>{
      'token': token,
      'platform': platform,
      'device_name': 'Betly Mobile',
    });
  }

  @override
  Future<void> unregisterPushToken(String token) async {
    await _client.post('devices/unregister', <String, dynamic>{'token': token});
  }

  @override
  Future<AppUser?> currentUser() async {
    final json = await _client.get('auth/me');
    final body = _unwrap(json);
    return body.isEmpty ? null : AppUser.fromJson(body);
  }

  @override
  Future<AppUser> updateProfile({
    required String name,
    required String email,
    required String username,
    required String timezone,
  }) async {
    final json = await _client.patch('auth/me', <String, dynamic>{
      'name': name,
      'email': email,
      'username': username.isEmpty ? null : username,
      'timezone': timezone,
    });
    return AppUser.fromJson(_unwrap(json));
  }

  @override
  Future<void> updatePassword({
    required String currentPassword,
    required String password,
  }) async {
    await _client.put('auth/password', <String, dynamic>{
      'current_password': currentPassword,
      'password': password,
      'password_confirmation': password,
    });
  }

  @override
  Future<void> deleteAccount({
    required String currentPassword,
    required String confirmation,
  }) async {
    await _client.delete(
      'auth/account',
      body: <String, dynamic>{
        'current_password': currentPassword,
        'confirmation': confirmation,
      },
    );
  }

  @override
  Future<List<AppNotification>> fetchNotifications() async {
    final json = await _tryPreferred(
      () => _client.get('notifications'),
      () => _client.get('me/notifications'),
    );
    return _list(
      json,
      'notifications',
    ).map((value) => AppNotification.fromJson(_map(value))).toList();
  }

  @override
  Future<void> markNotificationRead(String id) => _tryPreferred(
    () => _client.patch('notifications/$id/read'),
    () => _client.patch('me/notifications/$id'),
  );

  @override
  Future<void> markAllNotificationsRead() => _tryPreferred(
    () => _client.patch('notifications/read-all'),
    () => _client.patch('me/notifications/read-all'),
  );

  @override
  Future<List<String>> fetchSavedPredictionIds() async {
    final json = await _tryPreferred(
      () => _client.get('saved-predictions'),
      () => _client.get('me/saved-predictions'),
    );
    return _list(json, 'saved_predictions')
        .map((value) {
          final map = _map(value);
          final prediction = _map(map['prediction']);
          return map.isEmpty
              ? '$value'
              : '${map['prediction_id'] ?? prediction['id'] ?? map['id'] ?? ''}';
        })
        .where((id) => id.isNotEmpty)
        .toList();
  }

  @override
  Future<void> savePrediction(String id) => _tryPreferred(
    () =>
        _client.post('saved-predictions/$id/toggle', const <String, dynamic>{}),
    () => _client.post('me/saved-predictions/$id', const <String, dynamic>{}),
  );

  @override
  Future<void> removeSavedPrediction(String id) => _tryPreferred(
    () => _client.delete('saved-predictions/$id'),
    () => _client.delete('me/saved-predictions/$id'),
  );

  @override
  Future<List<Plan>> fetchPlans() async {
    final json = await _client.get('plans');
    return _list(
      json,
      'plans',
    ).map((value) => Plan.fromJson(_map(value))).toList();
  }

  @override
  Future<CheckoutSession> startCheckout(String planSlug) async {
    final json = await _client.post('billing/checkout', <String, dynamic>{
      'plan': planSlug,
    });
    return CheckoutSession.fromJson(_unwrap(json));
  }

  @override
  Future<CheckoutResult> verifyCheckout(String reference) async {
    final json = await _client.post(
      'billing/checkout/${Uri.encodeComponent(reference)}/verify',
      const <String, dynamic>{},
    );
    return CheckoutResult.fromJson(_unwrap(json));
  }

  @override
  Future<List<PaymentTransaction>> fetchTransactions() async {
    final json = await _client.get('billing/transactions');
    return _list(
      json,
      'data',
    ).map((value) => PaymentTransaction.fromJson(_map(value))).toList();
  }

  @override
  Future<void> setPushNotifications(bool enabled) async {
    await _client.patch('notifications/preferences', <String, dynamic>{
      'push_enabled': enabled,
    });
  }

  @override
  Future<AppUser?> cancelSubscription() async {
    final json = await _client.post(
      'billing/subscription/cancel',
      const <String, dynamic>{},
    );
    final user = _unwrap(json)['user'];
    return user is Map ? AppUser.fromJson(_map(user)) : null;
  }

  @override
  Future<RemoteSlip> createSlip({
    required String bookmaker,
    required List<int> predictionIds,
  }) async {
    final json = await _client.post('slips', <String, dynamic>{
      'bookmaker': bookmaker,
      'prediction_ids': predictionIds,
    }, requestTimeout: const Duration(seconds: 90));
    return RemoteSlip.fromJson(_unwrap(json));
  }

  @override
  Future<RemoteSlip> retrySlipCode(String shareToken) async {
    final json = await _client.post(
      'slips/${Uri.encodeComponent(shareToken)}/code',
      const <String, dynamic>{},
      requestTimeout: const Duration(seconds: 90),
    );
    return RemoteSlip.fromJson(_unwrap(json));
  }

  @override
  Future<List<RemoteSlip>> fetchSlips() async {
    final json = await _client.get('slips');
    return _list(
      json,
      'slips',
    ).map((value) => RemoteSlip.fromJson(_map(value))).toList();
  }

  @override
  Future<RemoteSlip> keepSlip(String shareToken) async {
    final json = await _client.post(
      'slips/${Uri.encodeComponent(shareToken)}/keep',
      const <String, dynamic>{},
    );
    return RemoteSlip.fromJson(_unwrap(json));
  }

  @override
  Future<void> celebrateSlip(String shareToken) async {
    await _client.post(
      'slips/${Uri.encodeComponent(shareToken)}/celebrate',
      const <String, dynamic>{},
    );
  }

  @override
  Future<void> deleteSlip(String shareToken) async {
    await _client.delete('slips/${Uri.encodeComponent(shareToken)}');
  }

  @override
  Future<AutoPickResult> fetchAutoPick({
    required double targetOdds,
    required String dateFilter,
    int maxSelections = 20,
  }) async {
    final json = await _client.post('auto-pick', <String, dynamic>{
      'target_odds': targetOdds,
      'date': dateFilter,
    });
    // The server derives the plan selection limit from the bearer token, so
    // the client-side value is only used by the demo repository.
    return AutoPickResult.fromJson(_unwrap(json));
  }

  @override
  Future<SlipAnalysis> analyzeBookingCode(
    Bookmaker bookmaker,
    String code,
  ) async {
    final json = await _client.post('analyzer', <String, dynamic>{
      'bookmaker': switch (bookmaker) {
        Bookmaker.bet9ja => 'bet9ja',
        Bookmaker.betKing => 'betking',
        Bookmaker.sportyBet => 'sportybet',
      },
      'code': code,
    });

    return SlipAnalysis.fromJson(
      _unwrap(json),
      bookmaker: bookmaker,
      requestedCode: code,
    );
  }

  AuthResult _authResult(Map<String, dynamic> json) {
    final body = _unwrap(json);
    final challenge =
        body['two_factor_required'] == true ||
        body['requires_two_factor'] == true;
    if (challenge) {
      final challengeId = '${body['challenge_id'] ?? ''}';
      if (challengeId.isEmpty) {
        throw const AppException(
          'A two-factor challenge could not be started.',
        );
      }
      return AuthResult(twoFactorRequired: true, challengeId: challengeId);
    }
    final token = '${body['token'] ?? body['access_token'] ?? ''}';
    if (token.isEmpty) {
      throw const AppException('The server did not return a sign-in token.');
    }
    return AuthResult(token: token, user: AppUser.fromJson(_map(body['user'])));
  }
}

Future<T> _tryPreferred<T>(
  Future<T> Function() preferred,
  Future<T> Function() compatible,
) async {
  try {
    return await preferred();
  } on AppException catch (error) {
    if (error.statusCode != 404) {
      rethrow;
    }
    return compatible();
  }
}

Map<String, dynamic> _map(Object? value) {
  if (value is Map<String, dynamic>) {
    return value;
  }
  if (value is Map) {
    return value.map((key, item) => MapEntry('$key', item));
  }
  return const <String, dynamic>{};
}

Map<String, dynamic> _unwrap(Map<String, dynamic> json) {
  final data = json['data'];
  return data is Map ? _map(data) : json;
}

List<Object?> _list(Map<String, dynamic> json, String key) {
  final body = _unwrap(json);
  final value = body[key] ?? json['data'];
  return value is List ? value : const <Object?>[];
}
