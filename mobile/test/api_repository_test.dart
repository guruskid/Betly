import 'dart:convert';

import 'package:betly_mobile/data/api/api_client.dart';
import 'package:betly_mobile/data/api/api_repository.dart';
import 'package:betly_mobile/data/app_exception.dart';
import 'package:betly_mobile/data/models.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

void main() {
  test(
    'repository decodes bootstrap responses with unknown enum values',
    () async {
      final client = MockClient((request) async {
        expect(request.url.toString(), endsWith('/bootstrap'));
        return http.Response(
          jsonEncode(<String, Object?>{
            'data': <String, Object?>{
              'fixtures': <Object?>[
                <String, Object?>{
                  'id': 42,
                  'league': <String, Object?>{
                    'name': 'Test League',
                    'short_name': 'TL',
                  },
                  'home_team': <String, Object?>{
                    'name': 'Home',
                    'short_name': 'HOM',
                  },
                  'away_team': <String, Object?>{
                    'name': 'Away',
                    'short_name': 'AWY',
                  },
                  'kickoff': '2026-12-10T20:00:00Z',
                  'status': 'new_backend_status',
                  'predictions': <Object?>[
                    <String, Object?>{
                      'id': 7,
                      'market_code': 'x',
                      'market_name': 'Mystery market',
                      'category': 'new_category',
                      'outcome_label': 'Home',
                      'probability': 0.7,
                      'confidence': 'very_high',
                    },
                  ],
                },
              ],
              'history': <Object?>[
                <String, Object?>{
                  'id': 9,
                  'fixture_label': 'Home vs Away',
                  'league_name': 'Test League',
                  'market_name': 'Match result',
                  'outcome_label': 'Home',
                  'probability': 70,
                  'confidence': 'high',
                  'status': 'won',
                  'kickoff': '2026-12-09T20:00:00Z',
                },
              ],
              'stats': <String, Object?>{
                'accuracy': 70,
                'settled': 2,
                'weekly_accuracy': 70,
              },
            },
          }),
          200,
          headers: <String, String>{'content-type': 'application/json'},
        );
      });

      final repository = ApiAppRepository(
        ApiClient(baseUrl: 'https://api.example.test/mobile', client: client),
      );
      final result = await repository.fetchBootstrap();

      expect(result.fixtures, hasLength(1));
      expect(result.fixtures.single.fixture.id, '42');
      expect(result.fixtures.single.fixture.status, FixtureStatus.scheduled);
      expect(
        result.fixtures.single.predictions.single.category,
        MarketCategory.specials,
      );
      expect(result.fixtures.single.predictions.single.probability, 70);
      expect(
        result.fixtures.single.predictions.single.confidence,
        Confidence.medium,
      );
      expect(result.stats.weeklyAccuracy, <double>[70]);
    },
  );

  test(
    'api client sends bearer token and decodes validation messages',
    () async {
      final requests = <http.BaseRequest>[];
      final client = MockClient((request) async {
        requests.add(request);
        if (request.url.path.endsWith('/notifications')) {
          return http.Response(
            jsonEncode(<String, Object?>{'data': <Object?>[]}),
            200,
          );
        }
        return http.Response(
          jsonEncode(<String, Object?>{
            'message': 'The given data was invalid.',
            'errors': <String, Object?>{
              'email': <String>['Enter a valid email.'],
            },
          }),
          422,
        );
      });
      final api = ApiClient(
        baseUrl: 'https://api.example.test/mobile',
        client: client,
      )..accessToken = 'secret';
      final repository = ApiAppRepository(api);

      expect(
        () => repository.login('bad', 'password'),
        throwsA(
          isA<AppException>().having(
            (error) => error.message,
            'message',
            'The given data was invalid.',
          ),
        ),
      );

      await repository.fetchNotifications();
      expect(requests.last.headers['Authorization'], 'Bearer secret');
    },
  );

  test('two-factor challenge is represented without a token', () async {
    final client = MockClient(
      (_) async => http.Response(
        jsonEncode(<String, Object?>{
          'two_factor_required': true,
          'challenge_id': 'challenge-1',
        }),
        202,
      ),
    );
    final repository = ApiAppRepository(
      ApiClient(baseUrl: 'https://api.example.test/mobile', client: client),
    );

    final result = await repository.login('member@example.com', 'password');
    expect(result.twoFactorRequired, isTrue);
    expect(result.challengeId, 'challenge-1');
    expect(result.token, isNull);
  });

  test(
    'repository parses live analyzer responses without sample claims',
    () async {
      final client = MockClient(
        (_) async => http.Response(
          jsonEncode(<String, Object?>{
            'data': <String, Object?>{
              'code': 'LIVE-CODE',
              'source': 'bookmaker',
              'combined_source': 'partial',
              'combined_probability': 52.25,
              'analysis_available': true,
              'legs': <Object?>[
                <String, Object?>{
                  'fixture_id': 4,
                  'fixture': 'Home vs Away',
                  'market': 'Match result',
                  'outcome': 'Home',
                  'model_probability': 55,
                  'confidence': 'high',
                },
              ],
            },
          }),
          200,
        ),
      );
      final repository = ApiAppRepository(
        ApiClient(baseUrl: 'https://api.example.test/mobile', client: client),
      );

      final analysis = await repository.analyzeBookingCode(
        Bookmaker.betKing,
        'live-code',
      );

      expect(analysis.sample, isFalse);
      expect(analysis.code, 'LIVE-CODE');
      expect(analysis.legs.single.probability, 55);
      expect(analysis.overallProbability, 52.25);
      expect(analysis.flags, isEmpty);
    },
  );

  test(
    'repository supports current backend member endpoint variants',
    () async {
      final paths = <String>[];
      final client = MockClient((request) async {
        paths.add('${request.method} ${request.url.path}');
        if (request.method == 'GET' &&
            request.url.path.endsWith('/saved-predictions') &&
            !request.url.path.endsWith('/me/saved-predictions')) {
          return http.Response(jsonEncode(<String, Object?>{}), 404);
        }
        if (request.method == 'GET' &&
            request.url.path.endsWith('/me/saved-predictions')) {
          return http.Response(
            jsonEncode(<String, Object?>{
              'data': <Object?>[
                <String, Object?>{
                  'id': 3,
                  'prediction': <String, Object?>{'id': 99},
                },
              ],
            }),
            200,
          );
        }
        if (request.method == 'DELETE') {
          return http.Response(
            jsonEncode(<String, Object?>{}),
            request.url.path.endsWith('/me/saved-predictions/99') ? 200 : 404,
          );
        }
        return http.Response(jsonEncode(<String, Object?>{}), 200);
      });
      final repository = ApiAppRepository(
        ApiClient(baseUrl: 'https://api.example.test/mobile', client: client),
      );

      expect(await repository.fetchSavedPredictionIds(), <String>['99']);
      await repository.removeSavedPrediction('99');
      expect(paths, contains('GET /mobile/saved-predictions'));
      expect(paths, contains('GET /mobile/me/saved-predictions'));
      expect(paths, contains('DELETE /mobile/saved-predictions/99'));
      expect(paths, contains('DELETE /mobile/me/saved-predictions/99'));
    },
  );

  test('auto pick posts target odds and date and parses selections', () async {
    late Map<String, dynamic> body;
    final client = MockClient((request) async {
      expect(request.method, 'POST');
      expect(request.url.path, endsWith('/auto-pick'));
      expect(request.headers['Authorization'], 'Bearer secret');
      body = jsonDecode(request.body) as Map<String, dynamic>;
      return http.Response(
        jsonEncode(<String, Object?>{
          'data': <String, Object?>{
            'date': 'tomorrow',
            'target_odds': 2,
            'combined_odds': 2,
            'combined_probability': 50,
            'reached': true,
            'max_selections': 20,
            'message': 'Auto-picked 1 selection for Sat 26 Dec.',
            'selections': <Object?>[
              <String, Object?>{
                'prediction_id': 7,
                'fixture_id': 42,
                'effective_odds': 2,
                'odds_source': 'model',
                'prediction': <String, Object?>{
                  'id': 7,
                  'fixture_id': 42,
                  'market_code': 'match_result',
                  'market_name': 'Match Result',
                  'category': 'result',
                  'outcome_label': 'Home Win',
                  'probability': 50,
                  'confidence': 'high',
                  'recommended': true,
                  'explanation': 'Model call.',
                },
                'fixture': <String, Object?>{
                  'id': 42,
                  'league': <String, Object?>{
                    'id': 1,
                    'name': 'Test League',
                    'short_name': 'TL',
                    'country': 'England',
                    'sport': 'football',
                  },
                  'home_team': <String, Object?>{
                    'name': 'Home',
                    'short_name': 'HOM',
                    'form': <String>['W', 'W'],
                  },
                  'away_team': <String, Object?>{
                    'name': 'Away',
                    'short_name': 'AWY',
                    'form': <String>['L'],
                  },
                  'kickoff_at': '2026-12-26T15:00:00+01:00',
                  'status': 'scheduled',
                  'venue': 'Test Ground',
                  'round': 'MD 1',
                },
              },
            ],
          },
        }),
        200,
      );
    });
    final repository = ApiAppRepository(
      ApiClient(baseUrl: 'https://api.example.test/mobile', client: client)
        ..accessToken = 'secret',
    );

    final result = await repository.fetchAutoPick(
      targetOdds: 2,
      dateFilter: 'tomorrow',
    );

    expect(body['target_odds'], 2);
    expect(body['date'], 'tomorrow');
    expect(result.date, 'tomorrow');
    expect(result.reached, isTrue);
    expect(result.combinedOdds, 2);
    expect(result.selections, hasLength(1));
    expect(result.selections.single.fixture.id, '42');
    expect(result.selections.single.prediction.outcomeLabel, 'Home Win');
    expect(result.selections.single.prediction.probability, 50);
  });
}
