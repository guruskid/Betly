import 'package:betly_mobile/data/models.dart';
import 'package:betly_mobile/data/sample_data.dart';
import 'package:betly_mobile/state/app_state.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test(
    'builder combines probabilities and enforces one market per fixture',
    () {
      final state = AppState();
      addTearDown(state.dispose);

      final first = SampleData.fixtureViews.first;
      final second = SampleData.fixtureViews[1];
      final firstPick = first.topPick!;
      final secondPick = second.topPick!;

      expect(state.addSelection(first.fixture, firstPick), isTrue);
      expect(state.selections.length, 1);
      expect(state.combinedProbability, closeTo(firstPick.probability, 0.001));

      expect(state.addSelection(first.fixture, firstPick), isFalse);
      expect(state.selections.length, 1);

      expect(state.addSelection(second.fixture, secondPick), isTrue);
      final expected =
          (firstPick.probability / 100) * (secondPick.probability / 100) * 100;
      expect(state.combinedProbability, closeTo(expected, 0.001));

      state.removeSelection(firstPick);
      expect(state.selections.length, 1);
      expect(state.isSelected(firstPick), isFalse);

      state.clearBuilder();
      expect(state.selections, isEmpty);
    },
  );

  test('bet-code analyzer grades a slip and suggests replacements', () {
    final state = AppState();
    addTearDown(state.dispose);

    final analysis = state.analyzeSlip(Bookmaker.bet9ja, ' b9-7712-04 ');

    expect(analysis.code, 'B9-7712-04');
    expect(analysis.bookmaker, Bookmaker.bet9ja);
    expect(analysis.legs, hasLength(8));
    expect(analysis.grade, SlipGrade.longShot);
    expect(analysis.overallProbability, lessThan(5));
    expect(analysis.suggestions, isNotEmpty);
    expect(analysis.flags, isNotEmpty);

    final expected =
        analysis.legs.fold<double>(
          1,
          (carry, leg) => carry * (leg.probability / 100),
        ) *
        100;
    expect(analysis.overallProbability, closeTo(expected, 0.0001));

    final weakLeg = analysis.legs.firstWhere(
      (leg) => leg.fixtureLabel.contains('Man City'),
    );
    expect(weakLeg.strength, LegStrength.drop);

    final citySuggestion = analysis.suggestions.firstWhere(
      (suggestion) => suggestion.fixtureLabel.contains('Man City'),
    );
    expect(citySuggestion.isCurrent, isFalse);
    expect(citySuggestion.probability, greaterThan(weakLeg.probability));
  });

  test('selecting another market swaps the fixture selection', () {
    final state = AppState();
    addTearDown(state.dispose);
    final view = SampleData.fixtureViews.first;
    final top = view.topPick!;
    final alternate = view.predictions.firstWhere((pick) => pick.id != top.id);

    state.addSelection(view.fixture, top);
    expect(state.isSelected(top), isTrue);

    expect(state.selectMarket(view.fixture, alternate), isTrue);
    expect(state.selections, hasLength(1));
    expect(state.isSelected(alternate), isTrue);
    expect(state.isSelected(top), isFalse);
  });

  test(
    'auto pick builds a slip for the chosen day and replaces selections',
    () async {
      final state = AppState();
      addTearDown(state.dispose);
      final date = DateTime.now().add(const Duration(days: 1));

      final result = await state.autoPick(
        targetOdds: 2,
        dateFilter: 'tomorrow',
      );

      expect(result.selections, isNotEmpty);
      expect(result.message, isNotEmpty);
      expect(result.combinedOdds, isNotNull);
      expect(state.selections.length, result.selections.length);
      expect(state.selections.length, lessThanOrEqualTo(state.maxSelections));
      expect(
        state.selections.every(
          (selection) =>
              selection.fixture.kickoff.year == date.year &&
              selection.fixture.kickoff.month == date.month &&
              selection.fixture.kickoff.day == date.day,
        ),
        isTrue,
      );
    },
  );

  test('each bookmaker resolves its own sample slip', () {
    final state = AppState();
    addTearDown(state.dispose);

    for (final bookmaker in Bookmaker.values) {
      final analysis = state.analyzeSlip(
        bookmaker,
        SampleData.sampleCodes[bookmaker]!,
      );
      expect(analysis.legs, isNotEmpty, reason: bookmaker.label);
      expect(analysis.suggestions, isNotEmpty, reason: bookmaker.label);
      expect(analysis.averageLeg, greaterThan(0), reason: bookmaker.label);
      expect(
        analysis.code,
        SampleData.sampleCodes[bookmaker],
        reason: bookmaker.label,
      );
    }
  });
}
