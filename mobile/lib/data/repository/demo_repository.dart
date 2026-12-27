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
  Future<AutoPickResult> fetchAutoPick({
    required double targetOdds,
    required String dateFilter,
    int maxSelections = 20,
  }) async {
    final (from, to) = _demoDateRange(dateFilter);
    final candidates = <_DemoAutoPickCandidate>[];
    for (final view in SampleData.fixtureViews) {
      final fixture = view.fixture;
      final kickoff = fixture.kickoff;
      if (!fixture.isOpenForPredictions ||
          kickoff.isBefore(from) ||
          kickoff.isAfter(to)) {
        continue;
      }
      final prediction = view.topPick;
      if (prediction == null || prediction.probability <= 0) {
        continue;
      }
      final bookmakerOdds = prediction.odds != null && prediction.odds! > 1
          ? prediction.odds
          : null;
      final odds = bookmakerOdds ?? (100 / prediction.probability);
      if (odds <= 1) {
        continue;
      }
      candidates.add(
        _DemoAutoPickCandidate(
          fixture: fixture,
          prediction: prediction,
          odds: odds,
          probability: prediction.probability / 100,
        ),
      );
    }

    final label = switch (dateFilter) {
      'tomorrow' => 'tomorrow',
      'weekend' => 'this weekend',
      _ => 'today',
    };
    if (candidates.isEmpty) {
      return AutoPickResult(
        date: dateFilter,
        targetOdds: targetOdds,
        combinedOdds: null,
        combinedProbability: null,
        reached: false,
        maxSelections: maxSelections,
        selections: const <BuilderSelection>[],
        message:
            'No open recommended picks were found for $label. Try another date.',
      );
    }

    final targetCents = (targetOdds * 100).round();
    final states = <int, _DemoAutoPickState>{
      100: const _DemoAutoPickState(
        product: 1,
        cents: 100,
        probability: 1,
        count: 0,
        ids: <int>[],
      ),
    };
    _DemoAutoPickState? bestAbove;

    for (var index = 0; index < candidates.length; index++) {
      final candidate = candidates[index];
      final previous = Map<int, _DemoAutoPickState>.of(states);
      for (final state in previous.values) {
        if (state.count >= maxSelections) {
          continue;
        }
        final newProduct = state.product * candidate.odds;
        final newProbability = state.probability * candidate.probability;
        final count = state.count + 1;
        final cents = (newProduct * 100).round();
        final ids = <int>[...state.ids, index];
        if (cents >= targetCents) {
          var better = false;
          if (bestAbove == null) {
            better = true;
          } else {
            final score = _demoAboveScore(cents, count, targetCents);
            final bestScore = _demoAboveScore(
              bestAbove.cents,
              bestAbove.count,
              targetCents,
            );
            if ((score - bestScore).abs() > 0.0001) {
              better = score < bestScore;
            } else if (cents != bestAbove.cents) {
              better = cents < bestAbove.cents;
            } else if (count != bestAbove.count) {
              better = count < bestAbove.count;
            } else {
              better = newProbability > bestAbove.probability;
            }
          }
          if (better) {
            bestAbove = _DemoAutoPickState(
              product: newProduct,
              cents: cents,
              probability: newProbability,
              count: count,
              ids: ids,
            );
          }
          continue;
        }
        final existing = states[cents];
        if (existing == null ||
            count < existing.count ||
            (count == existing.count &&
                newProbability > existing.probability)) {
          states[cents] = _DemoAutoPickState(
            product: newProduct,
            cents: cents,
            probability: newProbability,
            count: count,
            ids: ids,
          );
        }
      }
    }

    _DemoAutoPickState? chosen = bestAbove;
    final reached = bestAbove != null;
    if (chosen == null) {
      for (final state in states.values) {
        if (state.count == 0) {
          continue;
        }
        if (chosen == null ||
            state.product > chosen.product ||
            (state.product == chosen.product && state.count < chosen.count)) {
          chosen = state;
        }
      }
    }

    if (chosen == null) {
      return AutoPickResult(
        date: dateFilter,
        targetOdds: targetOdds,
        combinedOdds: null,
        combinedProbability: null,
        reached: false,
        maxSelections: maxSelections,
        selections: const <BuilderSelection>[],
        message:
            'No open recommended picks were found for $label. Try another date.',
      );
    }

    final picked = chosen.ids.map((index) => candidates[index]).toList()
      ..sort((a, b) => a.fixture.kickoff.compareTo(b.fixture.kickoff));
    final combinedOdds = picked.fold<double>(
      1,
      (carry, candidate) => carry * candidate.odds,
    );
    final combinedProbability =
        picked.fold<double>(
          1,
          (carry, candidate) => carry * candidate.probability,
        ) *
        100;
    final count = picked.length;
    final targetLabel = targetOdds.toStringAsFixed(2);
    final oddsLabel = combinedOdds.toStringAsFixed(2);
    final message = reached
        ? 'Auto-picked $count ${count == 1 ? 'selection' : 'selections'} '
              'for $label — combined odds $oddsLabel to match your '
              '$targetLabel target. Review and remove any pick before creating a slip.'
        : 'Auto-picked $count ${count == 1 ? 'selection' : 'selections'} '
              'for $label, but combined odds only reach $oddsLabel against your '
              '$targetLabel target. Try another date or adjust the target.';

    return AutoPickResult(
      date: dateFilter,
      targetOdds: targetOdds,
      combinedOdds: (combinedOdds * 100).round() / 100,
      combinedProbability: (combinedProbability * 100).round() / 100,
      reached: reached,
      maxSelections: maxSelections,
      selections: picked
          .map(
            (candidate) => BuilderSelection(
              fixture: candidate.fixture,
              prediction: candidate.prediction,
            ),
          )
          .toList(),
      message: message,
    );
  }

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
  Future<RemoteSlip> keepSlip(String shareToken) {
    throw const AppException('Connect the Betly API to keep a slip.');
  }

  @override
  Future<void> celebrateSlip(String shareToken) async {}

  @override
  Future<void> deleteSlip(String shareToken) async {}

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

class _DemoAutoPickCandidate {
  const _DemoAutoPickCandidate({
    required this.fixture,
    required this.prediction,
    required this.odds,
    required this.probability,
  });

  final Fixture fixture;
  final Prediction prediction;
  final double odds;
  final double probability;
}

class _DemoAutoPickState {
  const _DemoAutoPickState({
    required this.product,
    required this.cents,
    required this.probability,
    required this.count,
    required this.ids,
  });

  final double product;
  final int cents;
  final double probability;
  final int count;
  final List<int> ids;
}

double _demoAboveScore(int cents, int count, int targetCents) {
  final overshootPercent =
      ((cents - targetCents) / (targetCents < 1 ? 1 : targetCents)) * 100;
  return overshootPercent + count * 4.0;
}

(DateTime, DateTime) _demoDateRange(String dateFilter) {
  final now = DateTime.now();
  final today = DateTime(now.year, now.month, now.day);
  switch (dateFilter) {
    case 'tomorrow':
      final tomorrow = today.add(const Duration(days: 1));
      return (
        tomorrow,
        DateTime(tomorrow.year, tomorrow.month, tomorrow.day, 23, 59, 59, 999),
      );
    case 'weekend':
      if (now.weekday == DateTime.sunday) {
        return (
          today,
          DateTime(today.year, today.month, today.day, 23, 59, 59, 999),
        );
      }
      final saturday = now.weekday == DateTime.saturday
          ? today
          : today.add(Duration(days: DateTime.saturday - today.weekday));
      final sunday = saturday.add(const Duration(days: 1));
      return (
        saturday,
        DateTime(sunday.year, sunday.month, sunday.day, 23, 59, 59, 999),
      );
    default:
      return (
        today,
        DateTime(today.year, today.month, today.day, 23, 59, 59, 999),
      );
  }
}
