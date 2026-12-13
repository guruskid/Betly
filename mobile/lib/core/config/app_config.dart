class AppConfig {
  const AppConfig._();

  /// Build-time fallback. Runtime config can replace this before the app starts.
  static const String defaultApiBaseUrl = String.fromEnvironment(
    'BETLY_API_URL',
    defaultValue: 'https://betly.ng/api/v1/mobile',
  );

  static String apiBaseUrl = defaultApiBaseUrl;

  /// Public website page for a path such as `/terms`, on the same host as the API.
  static Uri webUri(String path) {
    final base = Uri.parse(apiBaseUrl);

    return Uri(
      scheme: base.scheme,
      host: base.host,
      port: base.hasPort ? base.port : null,
      path: path,
    );
  }

  /// Stable JSON document that contains the current `api_base_url`.
  static const String configUrl = String.fromEnvironment(
    'BETLY_CONFIG_URL',
    defaultValue: 'https://api.github.com/repos/guruskid/Betly/contents/mobile-config.json?ref=master',
  );
}

