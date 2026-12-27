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

  /// Optional remote override. Production builds talk directly to the live
  /// Betly API and never wait for GitHub or a cached tunnel URL at startup.
  static const String configUrl = String.fromEnvironment(
    'BETLY_CONFIG_URL',
    defaultValue: '',
  );
}

