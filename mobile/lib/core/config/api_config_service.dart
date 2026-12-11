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

  static Future<String> resolve() async {
    final preferences = await SharedPreferences.getInstance();
    final cached = preferences.getString(_cacheKey);

    if (AppConfig.configUrl.isEmpty) {
      return cached ?? AppConfig.defaultApiBaseUrl;
    }

    try {
      final response = await http
          .get(Uri.parse(AppConfig.configUrl))
          .timeout(const Duration(seconds: 5));

      if (response.statusCode == 200) {
        final decoded = jsonDecode(response.body);
        final data = decoded is Map ? decoded : const <String, dynamic>{};
        final candidate =
            (data['api_base_url'] as Object?)?.toString().trim() ??
            (data['api_base_urls'] is List &&
                    (data['api_base_urls'] as List).isNotEmpty
                ? (data['api_base_urls'] as List).first.toString().trim()
                : '');

        if (candidate.isNotEmpty &&
            (candidate.startsWith('https://') ||
                candidate.startsWith('http://')) &&
            await _isReachable(candidate)) {
          await preferences.setString(_cacheKey, candidate);
          return candidate;
        }
      }
    } catch (_) {
      // Keep the cached or build-time URL when the remote config is offline.
    }

    return cached ?? AppConfig.defaultApiBaseUrl;
  }

  static Future<bool> _isReachable(String baseUrl) async {
    try {
      final response = await http
          .get(
            Uri.parse('${baseUrl.replaceFirst(RegExp(r'/+$'), '')}/plans'),
            headers: const <String, String>{'Accept': 'application/json'},
          )
          .timeout(const Duration(seconds: 5));

      return response.statusCode >= 200 && response.statusCode < 400;
    } catch (_) {
      return false;
    }
  }
}
