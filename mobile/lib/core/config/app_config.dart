class AppConfig {
  const AppConfig._();

  /// Build-time fallback. Runtime config can replace this before the app starts.
  static const String defaultApiBaseUrl = String.fromEnvironment(
    'BETLY_API_URL',
    defaultValue: 'http://127.0.0.1:8000/api/v1/mobile',
  );

  static String apiBaseUrl = defaultApiBaseUrl;

  /// Stable JSON document that contains the current `api_base_url`.
  static const String configUrl = String.fromEnvironment(
    'BETLY_CONFIG_URL',
    defaultValue: 'https://api.github.com/repos/guruskid/Betly/contents/mobile-config.json?ref=master',
  );
}

/// Demo convenience: the seeded member account is signed in automatically so
/// every inbox, saved-pick and slip endpoint can be exercised on the phone.
/// Disable for a real build with --dart-define=BETLY_DEMO_AUTO_LOGIN=false.
const bool kDemoAutoLogin = bool.fromEnvironment(
  'BETLY_DEMO_AUTO_LOGIN',
  defaultValue: false,
);
const String kDemoEmail = String.fromEnvironment(
  'BETLY_DEMO_EMAIL',
  defaultValue: 'demo@betly.test',
);
const String kDemoPassword = String.fromEnvironment(
  'BETLY_DEMO_PASSWORD',
  defaultValue: 'Demo@12345',
);
