import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import 'app_config.dart';

/// Resolves the API base URL at runtime.
///
/// The build-time URL is only a fallback. When `BETLY_CONFIG_URL` (or the
/// default GitHub config) is reachable, the latest URL is read from there and
/// cached. This means a changing ngrok/tunnel hostname can be updated without
/// rebuilding or reinstalling the app.
class ApiConfigService {
  ApiConfigService._();

  static const _cacheKey = 'betly.api.baseUrl';
  static const _remoteTimeout = Duration(seconds: 6);

  /// Production always points at the live Betly API. Old builds cached ngrok
  /// or local tunnel URLs in SharedPreferences, so clear that stale value
  /// immediately instead of letting it override the production endpoint.
  /// A remote override is only used when explicitly supplied at build time.
  static Future<String> resolve({http.Client? client}) async {
    final preferences = await SharedPreferences.getInstance();
    final cached = _normalise(preferences.getString(_cacheKey) ?? '');

    if (AppConfig.configUrl.isEmpty) {
      if (cached.isNotEmpty) {
        await preferences.remove(_cacheKey);
      }

      return AppConfig.defaultApiBaseUrl;
    }

    unawaited(_refresh(preferences, client: client));

    if (cached.isNotEmpty &&
        cached.startsWith(Uri.parse(AppConfig.defaultApiBaseUrl).origin)) {
      return cached;
    }

    return AppConfig.defaultApiBaseUrl;
  }

  static Future<void> _refresh(
    SharedPreferences preferences, {
    http.Client? client,
  }) async {
    final httpClient = client ?? http.Client();

    try {
      final response = await httpClient
          .get(
            Uri.parse(AppConfig.configUrl),
            headers: const <String, String>{
              'Accept': 'application/vnd.github+json',
            },
          )
          .timeout(_remoteTimeout);

      if (response.statusCode != 200) {
        return;
      }

      var body = response.body;
      final envelope = jsonDecode(body);

      // GitHub's contents API wraps the file in base64 `content`.
      if (envelope is Map && envelope['content'] is String) {
        body = utf8.decode(
          base64Decode((envelope['content'] as String).replaceAll('\n', '')),
        );
      }

      final decoded = jsonDecode(body);
      final data = decoded is Map ? decoded : const <String, dynamic>{};
      final rawCandidate =
          (data['api_base_url'] as Object?)?.toString().trim() ??
          (data['api_base_urls'] is List &&
                  (data['api_base_urls'] as List).isNotEmpty
              ? (data['api_base_urls'] as List).first.toString().trim()
              : '');
      final candidate = _normalise(rawCandidate);

      if (candidate.isEmpty) {
        return;
      }

      final cached = _normalise(preferences.getString(_cacheKey) ?? '');
      if (candidate == cached) {
        return;
      }

      if (candidate == AppConfig.defaultApiBaseUrl) {
        await preferences.remove(_cacheKey);
        return;
      }

      if (await _isReachable(candidate, httpClient)) {
        await preferences.setString(_cacheKey, candidate);
      }
    } catch (_) {
      // Keep the cached or build-time URL when the remote config is offline.
    } finally {
      if (client == null) {
        httpClient.close();
      }
    }
  }

  static String _normalise(String value) {
    final trimmed = value.replaceFirst(RegExp(r'/+$'), '');

    if (trimmed.isEmpty ||
        !(trimmed.startsWith('https://') || trimmed.startsWith('http://'))) {
      return '';
    }

    if (trimmed.endsWith('/api/v1/mobile')) {
      return trimmed;
    }

    return '$trimmed/api/v1/mobile';
  }

  static Future<bool> _isReachable(String baseUrl, http.Client client) async {
    try {
      final response = await client
          .get(
            Uri.parse('$baseUrl/plans'),
            headers: const <String, String>{'Accept': 'application/json'},
          )
          .timeout(_remoteTimeout);

      return response.statusCode >= 200 && response.statusCode < 400;
    } catch (_) {
      return false;
    }
  }
}
