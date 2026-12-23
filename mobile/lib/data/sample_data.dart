import 'models.dart';

/// Transparent demo dataset used by the mobile client.
///
/// Every number here is modelled sample data — the app labels it as such and
/// never presents it as a live, guaranteed outcome.
class SampleData {
  SampleData._();

  static final DateTime _now = DateTime.now();

  static DateTime _todayAt(int hour, int minute) {
    final at = DateTime(_now.year, _now.month, _now.day, hour, minute);

    // Keep the demo desk open at any hour: a kick-off that has already passed,
    // or is inside the five-minute slip-building window, rolls to the same
    // time tomorrow instead of becoming an unaddable match.
    return at.isAfter(_now.add(Fixture.predictionCutoff))
        ? at
        : at.add(const Duration(days: 1));
  }

  static DateTime _tomorrowAt(int hour, int minute) {
    final tomorrow = _now.add(const Duration(days: 1));

    return DateTime(tomorrow.year, tomorrow.month, tomorrow.day, hour, minute);
  }

  static const _premierLeague = League(
    name: 'Premier League',
    shortName: 'EPL',
    country: 'England',
  );
  static const _laLiga = League(
    name: 'La Liga',
    shortName: 'LAL',
    country: 'Spain',
  );
  static const _serieA = League(
    name: 'Serie A',
    shortName: 'SER',
    country: 'Italy',
  );
  static const _bundesliga = League(
    name: 'Bundesliga',
    shortName: 'BUN',
    country: 'Germany',
  );
  static const _ligue1 = League(
    name: 'Ligue 1',
    shortName: 'LIG',
    country: 'France',
  );
  static const _eredivisie = League(
    name: 'Eredivisie',
    shortName: 'ERE',
    country: 'Netherlands',
  );

  static const _arsenal = Team(
    name: 'Arsenal',
    shortName: 'ARS',
    form: 'W W D W W',
  );
  static const _liverpool = Team(
    name: 'Liverpool',
    shortName: 'LIV',
    form: 'W D W W L',
  );
  static const _manCity = Team(
    name: 'Man City',
    shortName: 'MCI',
    form: 'W W W D W',
  );
  static const _brighton = Team(
    name: 'Brighton',
    shortName: 'BHA',
    form: 'D W L D W',
  );
  static const _chelsea = Team(
    name: 'Chelsea',
    shortName: 'CHE',
    form: 'W L D W D',
  );
  static const _newcastle = Team(
    name: 'Newcastle',
    shortName: 'NEW',
    form: 'L W W D L',
  );
  static const _realMadrid = Team(
    name: 'Real Madrid',
    shortName: 'RMA',
    form: 'W W W W D',
  );
  static const _valencia = Team(
    name: 'Valencia',
    shortName: 'VAL',
    form: 'L D L W L',
  );
  static const _barcelona = Team(
    name: 'Barcelona',
    shortName: 'BAR',
    form: 'W W D L W',
  );
  static const _sevilla = Team(
    name: 'Sevilla',
    shortName: 'SEV',
    form: 'D L W D L',
  );
  static const _inter = Team(
    name: 'Inter',
    shortName: 'INT',
    form: 'W D W W D',
  );
  static const _roma = Team(name: 'Roma', shortName: 'ROM', form: 'L W D L W');
  static const _milan = Team(
    name: 'AC Milan',
    shortName: 'MIL',
    form: 'W D D W L',
  );
  static const _napoli = Team(
    name: 'Napoli',
    shortName: 'NAP',
    form: 'W W L D W',
  );
  static const _bayern = Team(
    name: 'Bayern Munich',
    shortName: 'FCB',
    form: 'W W W D W',
  );
  static const _dortmund = Team(
    name: 'Dortmund',
    shortName: 'BVB',
    form: 'D W L W D',
  );
  static const _psg = Team(
    name: 'Paris SG',
    shortName: 'PSG',
    form: 'W W D W W',
  );
  static const _marseille = Team(
    name: 'Marseille',
    shortName: 'OM',
    form: 'L D W L D',
  );
  static const _ajax = Team(name: 'Ajax', shortName: 'AJA', form: 'W L W D L');
  static const _psv = Team(name: 'PSV', shortName: 'PSV', form: 'W W W W D');

  static final List<Fixture> fixtures = <Fixture>[
    Fixture(
      id: 'fx-101',
      league: _premierLeague,
      homeTeam: _arsenal,
      awayTeam: _liverpool,
      kickoff: _todayAt(17, 30),
      status: FixtureStatus.scheduled,
      venue: 'Emirates Stadium, London',
      round: 'Matchday 24',
    ),
    Fixture(
      id: 'fx-102',
      league: _premierLeague,
      homeTeam: _manCity,
      awayTeam: _brighton,
      kickoff: _todayAt(20, 0),
      status: FixtureStatus.scheduled,
      venue: 'Etihad Stadium, Manchester',
      round: 'Matchday 24',
    ),
    Fixture(
      id: 'fx-103',
      league: _laLiga,
      homeTeam: _realMadrid,
      awayTeam: _valencia,
      kickoff: _todayAt(21, 0),
      status: FixtureStatus.scheduled,
      venue: 'Santiago Bernabéu, Madrid',
      round: 'Matchday 23',
      previousHome: PreviousMatch(
        kickoff: _now.subtract(const Duration(days: 5)),
        homeTeam: 'Real Madrid',
        awayTeam: 'Sevilla',
        homeScore: 2,
        awayScore: 0,
        result: 'W',
      ),
      previousAway: PreviousMatch(
        kickoff: _now.subtract(const Duration(days: 6)),
        homeTeam: 'Getafe',
        awayTeam: 'Valencia',
        homeScore: 1,
        awayScore: 1,
        result: 'D',
      ),
    ),
    Fixture(
      id: 'fx-104',
      league: _laLiga,
      homeTeam: _barcelona,
      awayTeam: _sevilla,
      kickoff: _tomorrowAt(18, 30),
      status: FixtureStatus.scheduled,
      venue: 'Spotify Camp Nou, Barcelona',
      round: 'Matchday 23',
    ),
    Fixture(
      id: 'fx-105',
      league: _serieA,
      homeTeam: _inter,
      awayTeam: _roma,
      kickoff: _tomorrowAt(19, 45),
      status: FixtureStatus.scheduled,
      venue: 'San Siro, Milan',
      round: 'Matchday 24',
    ),
    Fixture(
      id: 'fx-106',
      league: _serieA,
      homeTeam: _milan,
      awayTeam: _napoli,
      kickoff: _tomorrowAt(21, 0),
      status: FixtureStatus.scheduled,
      venue: 'San Siro, Milan',
      round: 'Matchday 24',
    ),
    Fixture(
      id: 'fx-107',
      league: _bundesliga,
      homeTeam: _bayern,
      awayTeam: _dortmund,
      kickoff: _tomorrowAt(17, 30),
      status: FixtureStatus.scheduled,
      venue: 'Allianz Arena, Munich',
      round: 'Matchday 21',
    ),
    Fixture(
      id: 'fx-108',
      league: _ligue1,
      homeTeam: _psg,
      awayTeam: _marseille,
      kickoff: _tomorrowAt(20, 45),
      status: FixtureStatus.scheduled,
      venue: 'Parc des Princes, Paris',
      round: 'Matchday 22',
    ),
    Fixture(
      id: 'fx-109',
      league: _eredivisie,
      homeTeam: _ajax,
      awayTeam: _psv,
      kickoff: _tomorrowAt(14, 30),
      status: FixtureStatus.scheduled,
      venue: 'Johan Cruijff ArenA, Amsterdam',
      round: 'Matchday 23',
    ),
    Fixture(
      id: 'fx-110',
      league: _premierLeague,
      homeTeam: _chelsea,
      awayTeam: _newcastle,
      kickoff: _tomorrowAt(16, 0),
      status: FixtureStatus.scheduled,
      venue: 'Stamford Bridge, London',
      round: 'Matchday 24',
    ),
    ..._otherSportFixtures(),
  ];

  static final List<Prediction> predictions = <Prediction>[
    Prediction(
      id: 'p-101-1',
      fixtureId: 'fx-101',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'Yes',
      probability: 61,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 4.1,
      explanation:
          'Both attacks rank in the top five for shot volume and the model '
          'expects end-to-end transitions. Arsenal have scored in 11 straight '
          'home league games; Liverpool have scored in 14 of 15 away.',
    ),
    Prediction(
      id: 'p-101-2',
      fixtureId: 'fx-101',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Arsenal win',
      probability: 41.5,
      confidence: Confidence.medium,
      recommended: true,
      explanation:
          'Home advantage lifts Arsenal, but the edge is within noise.',
    ),
    Prediction(
      id: 'p-101-3',
      fixtureId: 'fx-101',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Draw',
      probability: 26,
      confidence: Confidence.low,
      recommended: false,
      explanation:
          'Draw priced close to the league base rate for top-six meetings.',
    ),
    Prediction(
      id: 'p-101-4',
      fixtureId: 'fx-101',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Liverpool win',
      probability: 32.5,
      confidence: Confidence.low,
      recommended: false,
      explanation:
          'Away win probability reduced by travel and midweek minutes.',
    ),
    Prediction(
      id: 'p-101-5',
      fixtureId: 'fx-101',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 58,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 2.6,
      explanation:
          'Projected goal expectancy is 3.08 across 20,000 simulations.',
    ),
    Prediction(
      id: 'p-101-6',
      fixtureId: 'fx-101',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Under 2.5',
      probability: 42,
      confidence: Confidence.medium,
      recommended: false,
      explanation: 'Alternative side of the goals distribution.',
    ),
    Prediction(
      id: 'p-101-7',
      fixtureId: 'fx-101',
      marketCode: 'double_chance',
      marketName: 'Double Chance',
      category: MarketCategory.doubleChance,
      outcomeLabel: 'Arsenal or draw',
      probability: 67.5,
      confidence: Confidence.high,
      recommended: true,
      explanation: 'Combined probability of the home win and the draw.',
    ),
    Prediction(
      id: 'p-101-8',
      fixtureId: 'fx-101',
      marketCode: 'ht_result',
      marketName: 'Half-time Result',
      category: MarketCategory.halfTime,
      outcomeLabel: 'Draw at HT',
      probability: 44,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'Both sides average under one first-half goal against top-six rivals.',
    ),

    // Man City vs Brighton
    Prediction(
      id: 'p-102-1',
      fixtureId: 'fx-102',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Man City win',
      probability: 64.5,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 3.4,
      explanation:
          'City project 2.14 expected goals at home and have won 9 of 10 '
          'against sides that press high. Brighton concede 1.6 per away game.',
    ),
    Prediction(
      id: 'p-102-2',
      fixtureId: 'fx-102',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 62,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 1.8,
      explanation:
          'Combined goal expectancy of 3.24 makes the over the model lean.',
    ),
    Prediction(
      id: 'p-102-3',
      fixtureId: 'fx-102',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'Yes',
      probability: 57,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'Brighton create enough to score, but the clean-sheet share is material.',
    ),
    Prediction(
      id: 'p-102-4',
      fixtureId: 'fx-102',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Draw',
      probability: 19.5,
      confidence: Confidence.low,
      recommended: false,
      explanation: 'Draw probability compressed by City’s scoring rate.',
    ),
    Prediction(
      id: 'p-102-5',
      fixtureId: 'fx-102',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Brighton win',
      probability: 16,
      confidence: Confidence.low,
      recommended: false,
      explanation: 'Away win remains a low-probability branch.',
    ),

    // Real Madrid vs Valencia
    Prediction(
      id: 'p-103-1',
      fixtureId: 'fx-103',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Real Madrid win',
      probability: 71,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 2.1,
      explanation:
          'Madrid’s home baseline absorbs Valencia’s counter-attack. The model '
          'finds a two-goal margin in 38% of simulations.',
    ),
    Prediction(
      id: 'p-103-2',
      fixtureId: 'fx-103',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 59,
      confidence: Confidence.high,
      recommended: true,
      explanation:
          'Goal expectancy of 3.02, driven by Madrid’s chance creation.',
    ),
    Prediction(
      id: 'p-103-3',
      fixtureId: 'fx-103',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'No',
      probability: 55,
      confidence: Confidence.medium,
      recommended: true,
      explanation:
          'Valencia have failed to score in six of eleven away fixtures.',
    ),
    Prediction(
      id: 'p-103-4',
      fixtureId: 'fx-103',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Draw',
      probability: 18,
      confidence: Confidence.low,
      recommended: false,
      explanation: 'Draw branch held at the league base rate.',
    ),

    // Barcelona vs Sevilla
    Prediction(
      id: 'p-104-1',
      fixtureId: 'fx-104',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'Yes',
      probability: 64,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 3.2,
      explanation:
          'Sevilla have scored in eight of ten and Barcelona’s high line '
          'concedes 1.1 expected goals per home match.',
    ),
    Prediction(
      id: 'p-104-2',
      fixtureId: 'fx-104',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 66,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 2.4,
      explanation: 'The second-highest goal projection on the card (3.31).',
    ),
    Prediction(
      id: 'p-104-3',
      fixtureId: 'fx-104',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Barcelona win',
      probability: 63,
      confidence: Confidence.high,
      recommended: true,
      explanation:
          'Home win priced below the market after chance-quality adjustment.',
    ),
    Prediction(
      id: 'p-104-4',
      fixtureId: 'fx-104',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Draw',
      probability: 21,
      confidence: Confidence.low,
      recommended: false,
      explanation:
          'Draw probability shaded down by Barcelona’s possession share.',
    ),

    // Inter vs Roma
    Prediction(
      id: 'p-105-1',
      fixtureId: 'fx-105',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Under 2.5',
      probability: 57,
      confidence: Confidence.medium,
      recommended: true,
      valueEdge: 2.9,
      explanation:
          'Two of the three slowest-paced top-six sides meet. Projected goals '
          'sit at 2.28, the lowest on the card.',
    ),
    Prediction(
      id: 'p-105-2',
      fixtureId: 'fx-105',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'No',
      probability: 56,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'Roma have kept four clean sheets in their last seven.',
    ),
    Prediction(
      id: 'p-105-3',
      fixtureId: 'fx-105',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Inter win',
      probability: 43,
      confidence: Confidence.medium,
      recommended: true,
      explanation:
          'Inter hold the larger share, but the market is efficient here.',
    ),
    Prediction(
      id: 'p-105-4',
      fixtureId: 'fx-105',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Draw',
      probability: 29,
      confidence: Confidence.low,
      recommended: false,
      explanation: 'Draw rate above average for low-tempo fixtures.',
    ),
    Prediction(
      id: 'p-105-5',
      fixtureId: 'fx-105',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Roma win',
      probability: 28,
      confidence: Confidence.low,
      recommended: false,
      explanation: 'Away win held below the draw branch.',
    ),

    // Milan vs Napoli
    Prediction(
      id: 'p-106-1',
      fixtureId: 'fx-106',
      marketCode: 'double_chance',
      marketName: 'Double Chance',
      category: MarketCategory.doubleChance,
      outcomeLabel: 'Milan or draw',
      probability: 62,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 1.9,
      explanation:
          'Milan are unbeaten in seven home meetings with Napoli. Covering the '
          'draw removes the tightest branch of the result distribution.',
    ),
    Prediction(
      id: 'p-106-2',
      fixtureId: 'fx-106',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'Yes',
      probability: 54,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'Goal expectancy of 2.61 keeps BTTS close to a coin flip.',
    ),
    Prediction(
      id: 'p-106-3',
      fixtureId: 'fx-106',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 51,
      confidence: Confidence.low,
      recommended: true,
      explanation: 'No actionable edge on the goals line.',
    ),
    Prediction(
      id: 'p-106-4',
      fixtureId: 'fx-106',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Milan win',
      probability: 39,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'Home price implies a modest edge before margin.',
    ),

    // Bayern vs Dortmund
    Prediction(
      id: 'p-107-1',
      fixtureId: 'fx-107',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'Yes',
      probability: 67,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 3.8,
      explanation:
          'Der Klassiker has produced both-teams-to-score in nine of the last '
          'eleven meetings. The projection is backed by 2.9 combined expected goals.',
    ),
    Prediction(
      id: 'p-107-2',
      fixtureId: 'fx-107',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 69,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 2.2,
      explanation: 'Highest goal expectancy on the card at 3.46.',
    ),
    Prediction(
      id: 'p-107-3',
      fixtureId: 'fx-107',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Bayern win',
      probability: 58,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'Bayern’s home baseline holds, but Dortmund carry a live counter threat.',
    ),
    Prediction(
      id: 'p-107-4',
      fixtureId: 'fx-107',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Under 2.5',
      probability: 31,
      confidence: Confidence.low,
      recommended: false,
      explanation: 'The low-scoring branch is well covered by the market.',
    ),

    // PSG vs Marseille
    Prediction(
      id: 'p-108-1',
      fixtureId: 'fx-108',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Paris SG win',
      probability: 66,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 2.7,
      explanation:
          'Paris have won 12 of 13 home league matches. Marseille travel '
          'without their first-choice centre-back pairing.',
    ),
    Prediction(
      id: 'p-108-2',
      fixtureId: 'fx-108',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 61,
      confidence: Confidence.high,
      recommended: true,
      explanation:
          'Projection of 3.06 goals with a 58% share of home expected goals.',
    ),
    Prediction(
      id: 'p-108-3',
      fixtureId: 'fx-108',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'Yes',
      probability: 56,
      confidence: Confidence.medium,
      recommended: true,
      explanation:
          'Marseille have scored in each of their last six away trips.',
    ),

    // Ajax vs PSV
    Prediction(
      id: 'p-109-1',
      fixtureId: 'fx-109',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'Yes',
      probability: 63,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 2.5,
      explanation:
          'The Eredivisie pair combine for the highest shots-on-target rate in '
          'the league. Both sides have scored in six straight head-to-heads.',
    ),
    Prediction(
      id: 'p-109-2',
      fixtureId: 'fx-109',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 64,
      confidence: Confidence.high,
      recommended: true,
      explanation: 'Projected goal expectancy of 3.18.',
    ),
    Prediction(
      id: 'p-109-3',
      fixtureId: 'fx-109',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'PSV win',
      probability: 44,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'PSV hold a narrow edge on away form, but the result market is tight.',
    ),

    // Chelsea vs Newcastle
    Prediction(
      id: 'p-110-1',
      fixtureId: 'fx-110',
      marketCode: 'btts',
      marketName: 'Both Teams To Score',
      category: MarketCategory.btts,
      outcomeLabel: 'Yes',
      probability: 59,
      confidence: Confidence.high,
      recommended: true,
      valueEdge: 1.7,
      explanation:
          'Both sides have conceded in over 60% of matches this season. Chelsea '
          'create 1.7 expected goals at home; Newcastle score in 71% of away games.',
    ),
    Prediction(
      id: 'p-110-2',
      fixtureId: 'fx-110',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Chelsea win',
      probability: 49,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'Chelsea shaded, with the draw holding a meaningful share.',
    ),
    Prediction(
      id: 'p-110-3',
      fixtureId: 'fx-110',
      marketCode: 'match_result',
      marketName: 'Match Result',
      category: MarketCategory.result,
      outcomeLabel: 'Draw',
      probability: 26,
      confidence: Confidence.low,
      recommended: false,
      explanation: 'Draw branch supported by the low combined shot volume.',
    ),
    Prediction(
      id: 'p-110-4',
      fixtureId: 'fx-110',
      marketCode: 'over_under_2_5',
      marketName: 'Total Goals 2.5',
      category: MarketCategory.goals,
      outcomeLabel: 'Over 2.5',
      probability: 55,
      confidence: Confidence.medium,
      recommended: true,
      explanation: 'Goal expectancy of 2.74 sits just above the line.',
    ),
    ..._otherSportPredictions(),
  ];

  static List<Fixture> _otherSportFixtures() {
    const specs = <Map<String, Object>>[
      <String, Object>{
        'sport': 'basketball',
        'league': 'NBA',
        'shortName': 'NBA',
        'country': 'USA',
        'teams': <String>[
          'Los Angeles Lakers',
          'Boston Celtics',
          'Golden State Warriors',
          'Milwaukee Bucks',
          'Denver Nuggets',
          'Miami Heat',
          'Phoenix Suns',
          'New York Knicks',
        ],
      },
      <String, Object>{
        'sport': 'tennis',
        'league': 'ATP Tour',
        'shortName': 'ATP',
        'country': 'International',
        'teams': <String>[
          'Jannik Sinner',
          'Carlos Alcaraz',
          'Novak Djokovic',
          'Daniil Medvedev',
          'Alexander Zverev',
          'Holger Rune',
          'Casper Ruud',
          'Taylor Fritz',
        ],
      },
      <String, Object>{
        'sport': 'rugby',
        'league': 'United Rugby Championship',
        'shortName': 'URC',
        'country': 'Europe',
        'teams': <String>[
          'Leinster',
          'Munster',
          'Glasgow Warriors',
          'Edinburgh',
          'Ulster',
          'Connacht',
          'Scarlets',
          'Ospreys',
        ],
      },
      <String, Object>{
        'sport': 'ice_hockey',
        'league': 'NHL',
        'shortName': 'NHL',
        'country': 'USA',
        'teams': <String>[
          'Boston Bruins',
          'Colorado Avalanche',
          'Edmonton Oilers',
          'New York Rangers',
          'Toronto Maple Leafs',
          'Vegas Golden Knights',
          'Tampa Bay Lightning',
          'Dallas Stars',
        ],
      },
      <String, Object>{
        'sport': 'cricket',
        'league': 'IPL',
        'shortName': 'IPL',
        'country': 'India',
        'teams': <String>[
          'Mumbai Indians',
          'Chennai Super Kings',
          'Royal Challengers Bengaluru',
          'Kolkata Knight Riders',
          'Rajasthan Royals',
          'Sunrisers Hyderabad',
          'Delhi Capitals',
          'Punjab Kings',
        ],
      },
    ];

    final fixtures = <Fixture>[];
    for (var index = 0; index < specs.length; index++) {
      final spec = specs[index];
      final sport = spec['sport']! as String;
      final league = League(
        name: spec['league']! as String,
        shortName: spec['shortName']! as String,
        country: spec['country']! as String,
        sport: sport,
      );
      final teams = (spec['teams']! as List<String>)
          .map(
            (name) => Team(
              name: name,
              shortName: _sportTeamShort(name),
              form: 'W W L W D',
            ),
          )
          .toList();

      fixtures.add(
        Fixture(
          id: 'fx-$sport-1',
          league: league,
          homeTeam: teams[0],
          awayTeam: teams[1],
          kickoff: _todayAt(18 + (index % 3), 0),
          status: FixtureStatus.scheduled,
          venue: '${teams[0].name} Arena',
          round: 'Demo round 1',
        ),
      );
      fixtures.add(
        Fixture(
          id: 'fx-$sport-2',
          league: league,
          homeTeam: teams[2],
          awayTeam: teams[3],
          kickoff: _tomorrowAt(16 + (index % 4), 30),
          status: FixtureStatus.scheduled,
          venue: '${teams[2].name} Arena',
          round: 'Demo round 2',
        ),
      );
    }

    return fixtures;
  }

  static List<Prediction> _otherSportPredictions() {
    final predictions = <Prediction>[];
    for (final fixture in _otherSportFixtures()) {
      final homeProbability = fixture.id.endsWith('-1') ? 58.0 : 46.5;
      final awayProbability = 100 - homeProbability;
      predictions.add(
        Prediction(
          id: 'p-${fixture.id}-home',
          fixtureId: fixture.id,
          marketCode: 'match_result',
          marketName: 'Match Result',
          category: MarketCategory.result,
          outcomeLabel: '${fixture.homeTeam.shortName} win',
          probability: homeProbability,
          confidence: homeProbability >= 50
              ? Confidence.high
              : Confidence.medium,
          recommended: homeProbability >= awayProbability,
          explanation:
              'Sample ${fixture.sport} preview call generated from the demo dataset.',
          odds: 1.72,
          valueEdge: 3.4,
        ),
      );
      predictions.add(
        Prediction(
          id: 'p-${fixture.id}-away',
          fixtureId: fixture.id,
          marketCode: 'match_result',
          marketName: 'Match Result',
          category: MarketCategory.result,
          outcomeLabel: '${fixture.awayTeam.shortName} win',
          probability: awayProbability,
          confidence: Confidence.medium,
          recommended: awayProbability > homeProbability,
          explanation:
              'Sample ${fixture.sport} preview call generated from the demo dataset.',
          odds: 2.1,
        ),
      );
    }
    return predictions;
  }

  static List<HistoryRecord> _otherSportHistory() {
    const rows = <Map<String, Object>>[
      <String, Object>{
        'sport': 'basketball',
        'fixture': 'Los Angeles Lakers vs Boston Celtics',
        'league': 'NBA',
        'pick': 'LAL win',
        'probability': 58.0,
        'home': 112,
        'away': 104,
      },
      <String, Object>{
        'sport': 'tennis',
        'fixture': 'Jannik Sinner vs Carlos Alcaraz',
        'league': 'ATP Tour',
        'pick': 'Sinner win',
        'probability': 56.0,
        'home': 2,
        'away': 1,
      },
      <String, Object>{
        'sport': 'rugby',
        'fixture': 'Leinster vs Munster',
        'league': 'United Rugby Championship',
        'pick': 'LEI win',
        'probability': 61.0,
        'home': 27,
        'away': 19,
      },
      <String, Object>{
        'sport': 'ice_hockey',
        'fixture': 'Boston Bruins vs Colorado Avalanche',
        'league': 'NHL',
        'pick': 'BOS win',
        'probability': 55.0,
        'home': 4,
        'away': 2,
      },
      <String, Object>{
        'sport': 'cricket',
        'fixture': 'Mumbai Indians vs Chennai Super Kings',
        'league': 'IPL',
        'pick': 'MI win',
        'probability': 54.0,
        'home': 186,
        'away': 172,
      },
    ];

    final history = <HistoryRecord>[];
    for (var index = 0; index < rows.length; index++) {
      final row = rows[index];
      final sport = row['sport']! as String;
      final kickoff = _todayAt(18, 0).subtract(Duration(days: 2 + index));
      history.add(
        HistoryRecord(
          id: 'h-$sport-1',
          sport: sport,
          fixtureLabel: row['fixture']! as String,
          leagueName: row['league']! as String,
          marketName: 'Match result',
          outcomeLabel: row['pick']! as String,
          probability: row['probability']! as double,
          confidence: Confidence.high,
          status: HistoryStatus.won,
          actualOutcome: row['pick']! as String,
          homeScore: row['home']! as int,
          awayScore: row['away']! as int,
          kickoff: kickoff,
          settledAt: kickoff.add(const Duration(hours: 2)),
        ),
      );
    }
    return history;
  }

  static String _sportTeamShort(String name) {
    final words = name.split(' ').where((word) => word.isNotEmpty).toList();
    if (words.isEmpty) {
      return 'TBD';
    }
    final word = words.last;
    return word.length <= 8 ? word : word.substring(0, 3).toUpperCase();
  }

  static List<League> get leagues {
    final byKey = <String, League>{};
    for (final fixture in fixtures) {
      byKey.putIfAbsent(fixture.league.key, () => fixture.league);
    }
    return byKey.values.toList();
  }

  static const List<MarketOption> markets = defaultPredictionMarkets;

  static const List<SportOption> sports = <SportOption>[
    SportOption(key: 'football', label: 'Football'),
    SportOption(key: 'basketball', label: 'Basketball'),
    SportOption(key: 'tennis', label: 'Tennis'),
    SportOption(key: 'rugby', label: 'Rugby'),
    SportOption(key: 'ice_hockey', label: 'Ice Hockey'),
    SportOption(key: 'cricket', label: 'Cricket'),
  ];

  static List<FixtureView> get fixtureViews => fixtures.map((fixture) {
    final fixturePredictions = predictions
        .where((prediction) => prediction.fixtureId == fixture.id)
        .toList();
    return FixtureView(
      fixture: fixture,
      predictions: fixturePredictions,
      hasAnalysis: fixturePredictions.isNotEmpty,
      analysis: fixturePredictions.isEmpty
          ? null
          : _demoAnalysis(fixture, fixturePredictions),
    );
  }).toList();

  static AiAnalysis _demoAnalysis(
    Fixture fixture,
    List<Prediction> fixturePredictions,
  ) {
    final best = fixturePredictions.reduce(
      (a, b) => a.probability >= b.probability ? a : b,
    );
    return AiAnalysis(
      fixtureId: fixture.id,
      status: 'completed',
      source: 'qwen',
      model: 'qwen3:4b',
      dataQuality: 'good',
      recommendedReview: false,
      summary:
          '${fixture.homeTeam.name} vs ${fixture.awayTeam.name}: sample review '
          'leans ${best.outcomeLabel.toLowerCase()} at '
          '${best.probability.toStringAsFixed(1)}%.',
      teamHome:
          '${fixture.homeTeam.name} carry the stronger recent sample scoring '
          'rate.',
      teamAway:
          '${fixture.awayTeam.name} show enough attacking output to keep the '
          'match open.',
      marketNotes: <AiMarketNote>[
        AiMarketNote(
          marketCode: best.marketCode,
          marketName: best.marketName,
          assessment: best.explanation,
        ),
      ],
      modelAgreement:
          'The statistical and machine-learning components are close on the '
          'match result.',
      modelDisagreement: const <String>[],
      riskItems: const <String>['Sample data only — not a live fixture.'],
      missingInformation: const <String>[
        'Confirmed line-ups are unavailable in the sample dataset.',
      ],
      explanation:
          'Demo review generated from the sample evidence pack. No live '
          'language model calls are made in demo mode.',
    );
  }

  static final List<HistoryRecord> history = <HistoryRecord>[
    HistoryRecord(
      id: 'h-1',
      fixtureLabel: 'Athletic Club vs Villarreal',
      leagueName: 'La Liga',
      marketName: 'Total goals',
      outcomeLabel: 'Under 2.5',
      probability: 58,
      confidence: Confidence.medium,
      status: HistoryStatus.won,
      kickoff: _todayAt(14, 0).subtract(const Duration(days: 1)),
      settledAt: _todayAt(16, 0).subtract(const Duration(days: 1)),
    ),
    HistoryRecord(
      id: 'h-2',
      fixtureLabel: 'Lazio vs Atalanta',
      leagueName: 'Serie A',
      marketName: 'Both teams to score',
      outcomeLabel: 'Yes',
      probability: 62,
      confidence: Confidence.high,
      status: HistoryStatus.won,
      kickoff: _todayAt(19, 45).subtract(const Duration(days: 1)),
      settledAt: _todayAt(21, 45).subtract(const Duration(days: 1)),
    ),
    HistoryRecord(
      id: 'h-3',
      fixtureLabel: 'Lens vs Lyon',
      leagueName: 'Ligue 1',
      marketName: 'Match result',
      outcomeLabel: 'Lens win',
      probability: 44,
      confidence: Confidence.medium,
      status: HistoryStatus.lost,
      kickoff: _todayAt(20, 0).subtract(const Duration(days: 2)),
      settledAt: _todayAt(22, 0).subtract(const Duration(days: 2)),
    ),
    HistoryRecord(
      id: 'h-4',
      fixtureLabel: 'Porto vs Braga',
      leagueName: 'Primeira Liga',
      marketName: 'Double chance',
      outcomeLabel: 'Porto or draw',
      probability: 71,
      confidence: Confidence.high,
      status: HistoryStatus.won,
      kickoff: _todayAt(18, 30).subtract(const Duration(days: 2)),
      settledAt: _todayAt(20, 30).subtract(const Duration(days: 2)),
    ),
    HistoryRecord(
      id: 'h-5',
      fixtureLabel: 'Everton vs Fulham',
      leagueName: 'Premier League',
      marketName: 'Under 2.5',
      outcomeLabel: 'Under 2.5',
      probability: 57,
      confidence: Confidence.medium,
      status: HistoryStatus.won,
      kickoff: _todayAt(15, 0).subtract(const Duration(days: 3)),
      settledAt: _todayAt(17, 0).subtract(const Duration(days: 3)),
    ),
    HistoryRecord(
      id: 'h-6',
      fixtureLabel: 'Feyenoord vs Twente',
      leagueName: 'Eredivisie',
      marketName: 'Both teams to score',
      outcomeLabel: 'Yes',
      probability: 64,
      confidence: Confidence.high,
      status: HistoryStatus.won,
      kickoff: _todayAt(16, 30).subtract(const Duration(days: 3)),
      settledAt: _todayAt(18, 30).subtract(const Duration(days: 3)),
    ),
    HistoryRecord(
      id: 'h-7',
      fixtureLabel: 'Betis vs Getafe',
      leagueName: 'La Liga',
      marketName: 'Match result',
      outcomeLabel: 'Betis win',
      probability: 51,
      confidence: Confidence.medium,
      status: HistoryStatus.lost,
      kickoff: _todayAt(20, 0).subtract(const Duration(days: 4)),
      settledAt: _todayAt(22, 0).subtract(const Duration(days: 4)),
    ),
    HistoryRecord(
      id: 'h-8',
      fixtureLabel: 'Leipzig vs Stuttgart',
      leagueName: 'Bundesliga',
      marketName: 'Over 2.5',
      outcomeLabel: 'Over 2.5',
      probability: 66,
      confidence: Confidence.high,
      status: HistoryStatus.won,
      kickoff: _todayAt(17, 30).subtract(const Duration(days: 4)),
      settledAt: _todayAt(19, 30).subtract(const Duration(days: 4)),
    ),
    HistoryRecord(
      id: 'h-9',
      fixtureLabel: 'Napoli vs Torino',
      leagueName: 'Serie A',
      marketName: 'Home win',
      outcomeLabel: 'Napoli win',
      probability: 63,
      confidence: Confidence.high,
      status: HistoryStatus.won,
      kickoff: _todayAt(18, 0).subtract(const Duration(days: 5)),
      settledAt: _todayAt(20, 0).subtract(const Duration(days: 5)),
    ),
    HistoryRecord(
      id: 'h-10',
      fixtureLabel: 'Man United vs Aston Villa',
      leagueName: 'Premier League',
      marketName: 'Both teams to score',
      outcomeLabel: 'Yes',
      probability: 60,
      confidence: Confidence.high,
      status: HistoryStatus.won,
      kickoff: _todayAt(19, 0).subtract(const Duration(days: 5)),
      settledAt: _todayAt(21, 0).subtract(const Duration(days: 5)),
    ),
    HistoryRecord(
      id: 'h-11',
      fixtureLabel: 'Marseille vs Nice',
      leagueName: 'Ligue 1',
      marketName: 'Over 2.5',
      outcomeLabel: 'Over 2.5',
      probability: 55,
      confidence: Confidence.medium,
      status: HistoryStatus.won,
      kickoff: _todayAt(20, 45).subtract(const Duration(days: 6)),
      settledAt: _todayAt(22, 45).subtract(const Duration(days: 6)),
    ),
    HistoryRecord(
      id: 'h-12',
      fixtureLabel: 'Arsenal vs Liverpool',
      leagueName: 'Premier League',
      marketName: 'Both teams to score',
      outcomeLabel: 'Yes',
      probability: 61,
      confidence: Confidence.high,
      status: HistoryStatus.pending,
      kickoff: _todayAt(17, 30),
      settledAt: null,
    ),
    HistoryRecord(
      id: 'h-13',
      fixtureLabel: 'Man City vs Brighton',
      leagueName: 'Premier League',
      marketName: 'Man City win',
      outcomeLabel: 'Man City win',
      probability: 64.5,
      confidence: Confidence.high,
      status: HistoryStatus.pending,
      kickoff: _todayAt(20, 0),
      settledAt: null,
    ),
    ..._otherSportHistory(),
  ];

  static const ModelStats stats = ModelStats(
    accuracy: 68.4,
    settled: 1248,
    pending: 12,
    averageProbability: 58.6,
    currentStreak: 4,
    weeklyAccuracy: <double>[61, 63, 59, 66, 64, 70, 68],
  );

  static const Map<Bookmaker, String> sampleCodes = <Bookmaker, String>{
    Bookmaker.bet9ja: 'B9-7712-04',
    Bookmaker.betKing: 'BK-3050-18',
    Bookmaker.sportyBet: 'SB-4821-90',
  };

  static const Map<Bookmaker, List<String>> _slipPredictionIds =
      <Bookmaker, List<String>>{
        Bookmaker.bet9ja: <String>[
          'p-101-1',
          'p-102-4',
          'p-103-1',
          'p-104-2',
          'p-105-1',
          'p-106-3',
          'p-108-1',
          'p-109-1',
        ],
        Bookmaker.betKing: <String>[
          'p-101-1',
          'p-103-1',
          'p-107-1',
          'p-108-1',
          'p-110-1',
        ],
        Bookmaker.sportyBet: <String>[
          'p-103-1',
          'p-104-1',
          'p-107-1',
          'p-109-1',
        ],
      };

  static List<SlipLeg> slipLegsFor(Bookmaker bookmaker) {
    final ids = _slipPredictionIds[bookmaker] ?? const <String>[];
    final legs = <SlipLeg>[];
    for (final id in ids) {
      for (final view in fixtureViews) {
        for (final prediction in view.predictions) {
          if (prediction.id != id) {
            continue;
          }
          legs.add(
            SlipLeg(
              fixtureId: view.fixture.id,
              fixtureLabel: view.fixture.label,
              league: view.fixture.league.shortName,
              marketName: prediction.marketName,
              outcomeLabel: prediction.outcomeLabel,
              probability: prediction.probability,
              confidence: prediction.confidence,
            ),
          );
        }
      }
    }
    return legs;
  }

  static List<AppNotification> get notifications => <AppNotification>[
    AppNotification(
      id: 'n-1',
      type: NotificationType.pick,
      title: 'New model pick · Arsenal vs Liverpool',
      body:
          'Both teams to score — Yes at 61%. High-confidence lean published '
          'for tonight’s 17:30 kick-off.',
      createdAt: _now.subtract(const Duration(minutes: 12)),
      fixtureId: 'fx-101',
    ),
    AppNotification(
      id: 'n-2',
      type: NotificationType.settlement,
      title: 'Lazio vs Atalanta settled · Won',
      body:
          'Both teams to score — Yes (62%) landed. The pick is now part of the '
          'public record.',
      createdAt: _now.subtract(const Duration(hours: 1, minutes: 8)),
    ),
    AppNotification(
      id: 'n-3',
      type: NotificationType.value,
      title: 'Value edge on Bayern Munich vs Dortmund',
      body:
          'BTTS Yes projects at 67% against a 1.55 market price. The model '
          'shows a +3.8% edge.',
      createdAt: _now.subtract(const Duration(hours: 3, minutes: 22)),
      fixtureId: 'fx-107',
    ),
    AppNotification(
      id: 'n-4',
      type: NotificationType.model,
      title: 'Model v2.4 is live',
      body:
          'Calibration refresh across goals and BTTS markets. Historical picks '
          'remain locked and unchanged.',
      createdAt: _now.subtract(const Duration(hours: 6)),
      read: true,
    ),
    AppNotification(
      id: 'n-5',
      type: NotificationType.pick,
      title: 'Inter vs Roma · Under 2.5 added',
      body:
          'The desk now favours Under 2.5 at 57% (medium confidence) for '
          'tomorrow’s Serie A fixture.',
      createdAt: _now.subtract(const Duration(hours: 20)),
      fixtureId: 'fx-105',
    ),
    AppNotification(
      id: 'n-6',
      type: NotificationType.settlement,
      title: 'Lens vs Lyon settled · Lost',
      body:
          'Lens win (44%) did not land. The settled outcome is visible on the '
          'track record.',
      createdAt: _now.subtract(const Duration(days: 1, hours: 3)),
      read: true,
    ),
    AppNotification(
      id: 'n-7',
      type: NotificationType.safety,
      title: 'Your weekly play summary',
      body:
          'Three slips prepared this week. Set a budget before the weekend and '
          'take a break whenever you need one.',
      createdAt: _now.subtract(const Duration(days: 2)),
      read: true,
    ),
  ];

  /// A representative Keystone board for the sample dataset.
  static KeystoneBoard get keystone => KeystoneBoard(
    hitRate: 94.8,
    settled: 309,
    wins: 293,
    tickets: <KeystoneTicket>[
      KeystoneTicket(
        key: 'keystone',
        label: 'Keystone',
        size: 1,
        available: true,
        locked: false,
        combinedProbability: 95.0,
        legs: _keystoneLegs.take(1).toList(),
      ),
      KeystoneTicket(
        key: 'keystone_3',
        label: 'Keystone 3',
        size: 3,
        available: true,
        locked: false,
        combinedProbability: 81.5,
        legs: _keystoneLegs.take(3).toList(),
      ),
      KeystoneTicket(
        key: 'keystone_5',
        label: 'Keystone 5',
        size: 5,
        available: true,
        locked: false,
        combinedProbability: 75.7,
        legs: _keystoneLegs,
      ),
    ],
  );

  static final List<KeystoneLeg> _keystoneLegs = <KeystoneLeg>[
    KeystoneLeg(
      predictionId: 'p-101-5',
      fixtureId: 'fx-101',
      fixtureLabel: 'Arsenal vs Liverpool',
      leagueName: 'Premier League',
      marketName: 'Total Goals 0.5',
      kickoff: DateTime.now().add(const Duration(hours: 3)),
      outcomeLabel: 'Over 0.5',
      probability: 95.0,
      canAdd: true,
      bookmakerListed: true,
    ),
    KeystoneLeg(
      predictionId: 'p-102-2',
      fixtureId: 'fx-102',
      fixtureLabel: 'Barcelona vs Sevilla',
      leagueName: 'La Liga',
      marketName: 'Total Goals 0.5',
      kickoff: DateTime.now().add(const Duration(hours: 5)),
      outcomeLabel: 'Over 0.5',
      probability: 94.6,
      canAdd: true,
      bookmakerListed: true,
    ),
    KeystoneLeg(
      predictionId: 'p-103-2',
      fixtureId: 'fx-103',
      fixtureLabel: 'Bayern Munich vs Dortmund',
      leagueName: 'Bundesliga',
      marketName: 'Total Goals 0.5',
      kickoff: DateTime.now().add(const Duration(hours: 7)),
      outcomeLabel: 'Over 0.5',
      probability: 93.9,
      canAdd: true,
      bookmakerListed: true,
    ),
    KeystoneLeg(
      predictionId: 'p-104-1',
      fixtureId: 'fx-104',
      fixtureLabel: 'PSG vs Marseille',
      leagueName: 'Ligue 1',
      marketName: 'Total Goals 0.5',
      kickoff: DateTime.now().add(const Duration(hours: 9)),
      outcomeLabel: 'Over 0.5',
      probability: 93.2,
      canAdd: true,
      bookmakerListed: true,
    ),
    KeystoneLeg(
      predictionId: 'p-105-1',
      fixtureId: 'fx-105',
      fixtureLabel: 'Inter vs Milan',
      leagueName: 'Serie A',
      marketName: 'Total Goals 0.5',
      kickoff: DateTime.now().add(const Duration(hours: 11)),
      outcomeLabel: 'Over 0.5',
      probability: 92.8,
      canAdd: true,
      bookmakerListed: false,
    ),
  ];
}
