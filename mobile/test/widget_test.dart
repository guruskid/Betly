import 'dart:convert';

import 'package:betly_mobile/app.dart';
import 'package:betly_mobile/core/storage/app_storage.dart';
import 'package:betly_mobile/data/models.dart';
import 'package:betly_mobile/data/repository/app_repository.dart';
import 'package:betly_mobile/data/repository/demo_repository.dart';
import 'package:betly_mobile/data/sample_data.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';

import 'helpers/load_test_fonts.dart';

void main() {
  setUpAll(loadTestFonts);

  testWidgets('renders the prediction desk and slip access', (tester) async {
    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));
    await tester.pump();

    expect(find.text('Prediction desk'), findsOneWidget);
    expect(find.text('Bet slip'), findsWidgets);
    expect(find.text('Predictions'), findsOneWidget);
    expect(find.byKey(const Key('slip-fab')), findsNothing);
  });

  testWidgets(
    'the desk header keeps live and notifications without a filter shortcut',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 1200));
      await tester.pump(const Duration(milliseconds: 450));

      expect(find.byIcon(Icons.tune_rounded), findsNothing);
      expect(find.byIcon(Icons.notifications_none_rounded), findsOneWidget);
      expect(find.byIcon(Icons.sensors_rounded), findsOneWidget);

      await tester.tap(find.text('Predictions'));
      await tester.pump(const Duration(milliseconds: 400));

      expect(find.byIcon(Icons.tune_rounded), findsNothing);
      expect(find.text('All leagues'), findsOneWidget);
      expect(find.text('All markets'), findsOneWidget);
      expect(find.text('Confidence'), findsOneWidget);
      expect(find.text('Min %'), findsOneWidget);
      expect(find.textContaining(' matches'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'the desk shows the Keystone board with an honest combined figure',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 1200));
      await tester.pump(const Duration(milliseconds: 450));

      expect(find.text('KEYSTONE'), findsOneWidget);
      expect(find.text('95.0%'), findsWidgets);

      await tester.tap(find.text('5 LEGS'));
      await tester.pump(const Duration(milliseconds: 300));

      expect(find.text('75.7%'), findsOneWidget);
      expect(
        find.textContaining('Probabilities, not guarantees'),
        findsOneWidget,
      );

      // Keystone legs can be added straight from the desk card.
      expect(find.text('Add'), findsWidgets);
      await tester.tap(find.text('Add').first);
      await tester.pump(const Duration(milliseconds: 300));

      expect(find.text('Added'), findsWidgets);
      expect(find.textContaining('in slip'), findsWidgets);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('navigates every primary tab without errors', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    tester.platformDispatcher.textScaleFactorTestValue = 1.3;
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

    for (final tab in <String>['Predictions', 'Analyzer', 'Results', 'You']) {
      await tester.tap(find.text(tab).last);
      await tester.pump(const Duration(milliseconds: 350));
      expect(tester.takeException(), isNull, reason: 'tab $tab');
    }

    expect(find.text('Account'), findsOneWidget);
  });

  testWidgets('slip shortcut hides while a list scrolls down', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('Predictions'));
    await tester.pump(const Duration(milliseconds: 400));

    final fab = find.byKey(const Key('slip-fab'));
    final list = find.byType(CustomScrollView).hitTestable().first;
    expect(fab, findsOneWidget);
    expect(_slipOpacity(tester, fab), 1);

    await tester.drag(list, const Offset(0, -260));
    await tester.pump(const Duration(milliseconds: 400));
    expect(_slipOpacity(tester, fab), 0);

    await tester.drag(list, const Offset(0, 120));
    await tester.pump(const Duration(milliseconds: 400));
    expect(_slipOpacity(tester, fab), 1);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'predictions filter inline by league market confidence and probability',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 1200));
      await tester.pump(const Duration(milliseconds: 450));

      await tester.tap(find.text('Predictions'));
      await tester.pump(const Duration(milliseconds: 400));
      expect(find.byIcon(Icons.tune_rounded), findsNothing);

      await tester.tap(find.text('All markets'));
      await tester.pump(const Duration(milliseconds: 400));
      expect(find.text('Market'), findsOneWidget);
      expect(find.text('Total Goals 2.5'), findsOneWidget);

      await tester.ensureVisible(find.text('Both Teams To Score').last);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Both Teams To Score').last);
      await tester.pumpAndSettle();
      expect(find.text('Both Teams To Score'), findsWidgets);

      await tester.tap(find.text('All leagues'));
      await tester.pumpAndSettle();
      expect(find.text('League'), findsOneWidget);
      await tester.tap(find.text('All leagues').last);
      await tester.pumpAndSettle();

      await tester.tap(find.text('Confidence'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('High confidence').last);
      await tester.pumpAndSettle();
      expect(find.text('High confidence'), findsWidgets);

      await tester.ensureVisible(find.text('Min %'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Min %'));
      await tester.pumpAndSettle();
      expect(find.text('Minimum model probability'), findsOneWidget);
      expect(find.text('90%+'), findsOneWidget);

      await tester.tap(find.text('90%+'));
      await tester.pumpAndSettle();

      expect(find.text('90%+'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('adds a pick to the slip directly from the desk', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('Add').first);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(find.text('Added'), findsOneWidget);
    expect(find.text('Bet slip · 1'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('opens the bet slip from the desk shortcut', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('Bet slip'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    expect(find.text('Bet slip'), findsWidgets);
    expect(find.text('Your slip is empty'), findsOneWidget);
    expect(find.text('Slip history'), findsOneWidget);
    expect(
      find.byKey(const ValueKey<String>('builder-tab-count-Bet slip')),
      findsNothing,
    );
    expect(
      find.byKey(const ValueKey<String>('builder-tab-count-Slip history')),
      findsNothing,
    );

    await tester.tap(find.text('Slip history'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(find.text('Slip history'), findsWidgets);
    expect(find.textContaining('No saved slips yet'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('builder tabs show selection and slip history counters', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    final storage = MemoryAppStorage();
    await storage.writeToken('token-1');
    await storage.setUserJson(
      jsonEncode(
        const AppUser(
          id: '1',
          name: 'Member',
          email: 'member@example.test',
          pro: true,
        ).toJson(),
      ),
    );

    await tester.pumpWidget(
      BetlyApp(repository: _SlipHistoryRepository(), storage: storage),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('Add').first);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    await tester.tap(find.text('Bet slip · 1'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    final slipBadge = find.byKey(
      const ValueKey<String>('builder-tab-count-Bet slip'),
    );
    final historyBadge = find.byKey(
      const ValueKey<String>('builder-tab-count-Slip history'),
    );
    expect(slipBadge, findsOneWidget);
    expect(
      find.descendant(of: slipBadge, matching: find.text('1')),
      findsOneWidget,
    );
    expect(historyBadge, findsOneWidget);
    expect(
      find.descendant(of: historyBadge, matching: find.text('2')),
      findsOneWidget,
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('auto-pick fills the bet slip for a chosen match day', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('Bet slip'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    expect(find.text('Auto-pick'), findsOneWidget);
    expect(find.text('Target total odds'), findsNothing);
    expect(find.text('TARGET TOTAL ODDS'), findsNothing);

    await tester.tap(find.text('Auto-pick'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(find.text('Auto-pick'), findsWidgets);
    expect(find.text('TARGET TOTAL ODDS'), findsOneWidget);
    expect(find.text('2.00'), findsOneWidget);
    expect(find.text('Weekend'), findsWidgets);

    await tester.tap(find.text('Tomorrow').last);
    await tester.pump();
    await tester.ensureVisible(find.text('Auto-pick my slip'));
    await tester.tap(find.text('Auto-pick my slip'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));

    expect(find.textContaining('Auto-picked'), findsWidgets);

    await tester.tap(find.text('Bet slip'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(find.text('Your slip is empty'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('chooses a bookmaker and requests a code without a stake', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('Add').first);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    await tester.tap(find.textContaining('Bet slip · 1'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    await tester.tap(find.text('Create slip'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(find.text('CHOOSE BOOKMAKER'), findsOneWidget);
    expect(find.text('STAKE AMOUNT'), findsNothing);

    await tester.tap(find.text('BetKing'));
    await tester.pump();

    await tester.tap(find.byKey(const Key('generate-code')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(find.text('Slip ready'), findsOneWidget);
    expect(find.text('CODE PENDING'), findsOneWidget);
    expect(find.text('REQUEST FAILED'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('club page adds markets and offers the slip shortcut', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('Real Madrid'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    expect(find.text('Add to slip'), findsOneWidget);

    await tester.tap(find.text('Add to slip'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.textContaining('added ·'), findsOneWidget);
    expect(find.text('View slip'), findsOneWidget);

    await tester.dragUntilVisible(
      find.text('Add'),
      find.byType(CustomScrollView).last,
      const Offset(0, -300),
    );
    expect(find.text('Add'), findsWidgets);

    await tester.dragUntilVisible(
      find.text('LAST MATCH PLAYED'),
      find.byType(CustomScrollView).last,
      const Offset(0, -300),
    );
    expect(find.text('LAST MATCH PLAYED'), findsOneWidget);
    expect(find.textContaining('Real Madrid vs Sevilla'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('analyzes a booking code and returns suggestions', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('Analyzer').last);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    await tester.enterText(
      find.byKey(const Key('analyzer-code')),
      'B9-7712-04',
    );
    await tester.tap(find.byKey(const Key('analyze-code')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 900));
    await tester.pump();

    expect(find.text('What the model suggests'), findsOneWidget);
    expect(find.text('LONG SHOT'), findsOneWidget);
    expect(find.text('Add'), findsWidgets);
    expect(tester.takeException(), isNull);

    final addButton = find.text('Add').first;
    await tester.ensureVisible(addButton);
    await tester.pumpAndSettle();
    await tester.tap(addButton);
    await tester.pump();
    expect(find.textContaining('added'), findsWidgets);
    expect(tester.takeException(), isNull);
  });

  testWidgets('opens the notifications inbox from the bell', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.byIcon(Icons.notifications_none_rounded));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    expect(find.text('Notifications'), findsOneWidget);
    expect(find.text('Mark all read'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('membership screen shows the available plans', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('You'));
    await tester.pump(const Duration(milliseconds: 350));

    await tester.dragUntilVisible(
      find.text('Manage'),
      find.byType(CustomScrollView),
      const Offset(0, -300),
    );
    await tester.tap(find.text('Manage'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 450));

    expect(find.text('Plans'), findsOneWidget);
    expect(find.text('Pro Monthly'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('account cog opens appearance and preferences settings', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('You'));
    await tester.pump(const Duration(milliseconds: 350));

    expect(find.text('Kick-off time zone'), findsNothing);
    expect(find.text('APPEARANCE'), findsNothing);

    await tester.tap(find.byTooltip('Settings'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 450));

    expect(find.text('Your app'), findsOneWidget);
    expect(find.text('APPEARANCE'), findsOneWidget);
    expect(find.text('PREFERENCES'), findsOneWidget);
    expect(find.text('Light'), findsOneWidget);
    expect(find.text('Dark'), findsOneWidget);
    expect(find.text('System'), findsOneWidget);
    expect(find.text('Notifications'), findsOneWidget);
    expect(find.text('Kick-off time zone'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('live shortcut sits in the header and opens the scoreboard', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    // Live is no longer a bottom tab.
    expect(find.text('Live'), findsNothing);

    await tester.tap(find.byIcon(Icons.sensors_rounded));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    expect(find.text('IN PLAY'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('terms of service opens a short in-app summary', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('You'));
    await tester.pump(const Duration(milliseconds: 350));

    await tester.ensureVisible(find.text('Terms of Service'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Terms of Service'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));

    expect(find.textContaining('By using Betly'), findsOneWidget);
    expect(find.text('Close'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('account settings expose profile password and deactivation', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(BetlyApp(repository: DemoAppRepository()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1200));
    await tester.pump(const Duration(milliseconds: 450));

    await tester.tap(find.text('You'));
    await tester.pump(const Duration(milliseconds: 350));

    expect(find.text('Edit profile'), findsWidgets);
    expect(find.text('Change password'), findsOneWidget);
    expect(find.text('Deactivate account'), findsNothing);

    await tester.dragUntilVisible(
      find.text('Deactivate account'),
      find.byType(CustomScrollView),
      const Offset(0, -300),
    );
    expect(find.text('Deactivate account'), findsOneWidget);

    expect(tester.takeException(), isNull);
  });
}

class _SlipHistoryRepository extends DemoAppRepository {
  @override
  Future<BootstrapData> fetchBootstrap() async => BootstrapData(
    fixtures: SampleData.fixtureViews,
    history: SampleData.history,
    stats: SampleData.stats,
    dataMode: 'live',
  );

  @override
  Future<AppUser?> currentUser() async => const AppUser(
    id: '1',
    name: 'Member',
    email: 'member@example.test',
    pro: true,
  );

  @override
  Future<List<AppNotification>> fetchNotifications() async =>
      const <AppNotification>[];

  @override
  Future<List<String>> fetchSavedPredictionIds() async => const <String>[];

  @override
  Future<List<RemoteSlip>> fetchSlips() async => <RemoteSlip>[
    _remoteSlip(1),
    _remoteSlip(2),
  ];
}

RemoteSlip _remoteSlip(int id) => RemoteSlip(
  id: id,
  shareToken: 'token-$id',
  shareUrl: 'https://betly.ng/s/token-$id',
  bookmaker: 'SportyBet',
  stake: 0,
  selectionsCount: 1,
  combinedProbability: 70,
  fairOdds: null,
  potentialReturn: null,
  code: null,
  codeStatus: 'unavailable',
  codeLabel: 'No code',
  codeMessage: null,
  manualInstructions: null,
  createdAt: DateTime(2026, 12, 20),
  selections: const <RemoteSlipSelection>[],
);

double _slipOpacity(WidgetTester tester, Finder fab) {
  final wrapper = tester.widget<AnimatedOpacity>(
    find.ancestor(of: fab, matching: find.byType(AnimatedOpacity)).first,
  );

  return wrapper.opacity;
}
