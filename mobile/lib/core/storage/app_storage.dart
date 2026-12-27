import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

abstract interface class AppStorage {
  Future<void> load();
  ThemeMode get themeMode;
  Future<void> setThemeMode(ThemeMode mode);
  String? get userJson;
  Future<void> setUserJson(String? value);
  bool get notificationsEnabled;
  Future<void> setNotificationsEnabled(bool value);
  List<String> get builderPredictionIds;
  Future<void> setBuilderPredictionIds(List<String> ids);
  Set<String> get savedPredictionIds;
  Future<void> setSavedPredictionIds(Set<String> ids);
  Set<String> get readNotificationIds;
  Future<void> setReadNotificationIds(Set<String> ids);
  Set<String> get dismissedAnnouncementIds;
  Future<void> setDismissedAnnouncementIds(Set<String> ids);
  Map<String, dynamic>? get cachedBootstrap;
  Future<void> setCachedBootstrap(Map<String, dynamic> value);
  String? get lastSyncedAt;
  Future<void> setLastSyncedAt(DateTime value);
  Future<String?> readToken();
  Future<void> writeToken(String? token);
  bool get onboardingComplete;
  Future<void> setOnboardingComplete(bool value);
}

class PersistentAppStorage implements AppStorage {
  PersistentAppStorage({FlutterSecureStorage? secureStorage})
    : _secureStorage = secureStorage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _secureStorage;
  SharedPreferences? _preferences;

  static const _tokenKey = 'betly.auth.token';
  static const _onboardingKey = 'betly.onboarding.complete';
  static const _bootstrapKey = 'cachedBootstrap.v2';

  SharedPreferences get _prefs {
    final preferences = _preferences;
    if (preferences == null) {
      throw StateError('Storage has not loaded');
    }
    return preferences;
  }

  @override
  Future<void> load() async {
    _preferences = await SharedPreferences.getInstance();
  }

  @override
  ThemeMode get themeMode => switch (_prefs.getString('themeMode')) {
    'light' => ThemeMode.light,
    'dark' => ThemeMode.dark,
    _ => ThemeMode.light,
  };

  @override
  Future<void> setThemeMode(ThemeMode mode) =>
      _prefs.setString('themeMode', mode.name).then((_) {});

  @override
  String? get userJson => _prefs.getString('userJson');

  @override
  Future<void> setUserJson(String? value) async {
    if (value == null) {
      await _prefs.remove('userJson');
    } else {
      await _prefs.setString('userJson', value);
    }
  }

  @override
  @override
  bool get notificationsEnabled =>
      _prefs.getBool('notificationsEnabled') ?? true;

  @override
  Future<void> setNotificationsEnabled(bool value) async {
    await _prefs.setBool('notificationsEnabled', value);
  }

  @override
  List<String> get builderPredictionIds =>
      _prefs.getStringList('builderPredictionIds') ?? const <String>[];

  @override
  Future<void> setBuilderPredictionIds(List<String> ids) async {
    await _prefs.setStringList('builderPredictionIds', ids);
  }

  @override
  Set<String> get savedPredictionIds =>
      (_prefs.getStringList('savedPredictionIds') ?? const <String>[]).toSet();

  @override
  Future<void> setSavedPredictionIds(Set<String> ids) async {
    await _prefs.setStringList('savedPredictionIds', ids.toList()..sort());
  }

  @override
  Set<String> get readNotificationIds =>
      (_prefs.getStringList('readNotificationIds') ?? const <String>[]).toSet();

  @override
  Future<void> setReadNotificationIds(Set<String> ids) async {
    await _prefs.setStringList('readNotificationIds', ids.toList()..sort());
  }

  @override
  Set<String> get dismissedAnnouncementIds =>
      (_prefs.getStringList('dismissedAnnouncementIds') ?? const <String>[])
          .toSet();

  @override
  Future<void> setDismissedAnnouncementIds(Set<String> ids) async {
    await _prefs.setStringList(
      'dismissedAnnouncementIds',
      ids.toList()..sort(),
    );
  }

  @override
  Map<String, dynamic>? get cachedBootstrap {
    final raw = _prefs.getString(_bootstrapKey);
    if (raw == null) {
      return null;
    }
    try {
      final decoded = jsonDecode(raw);
      return decoded is Map<String, dynamic>
          ? decoded
          : decoded is Map
          ? decoded.map((key, value) => MapEntry('$key', value))
          : null;
    } on FormatException {
      return null;
    }
  }

  @override
  Future<void> setCachedBootstrap(Map<String, dynamic> value) async {
    await _prefs.setString(_bootstrapKey, jsonEncode(value));
  }

  @override
  String? get lastSyncedAt => _prefs.getString('lastSyncedAt');

  @override
  Future<void> setLastSyncedAt(DateTime value) async {
    await _prefs.setString('lastSyncedAt', value.toUtc().toIso8601String());
  }

  @override
  bool get onboardingComplete => _prefs.getBool(_onboardingKey) ?? false;

  @override
  Future<void> setOnboardingComplete(bool value) async {
    await _prefs.setBool(_onboardingKey, value);
  }

  @override
  Future<String?> readToken() => _secureStorage.read(key: _tokenKey);

  @override
  Future<void> writeToken(String? token) async {
    if (token == null) {
      await _secureStorage.delete(key: _tokenKey);
    } else {
      await _secureStorage.write(key: _tokenKey, value: token);
    }
  }
}

/// In-memory storage for tests, previews and demo sessions.
class MemoryAppStorage implements AppStorage {
  ThemeMode _themeMode = ThemeMode.light;
  String? _userJson;
  bool _notificationsEnabled = true;
  List<String> _builder = const <String>[];
  Set<String> _saved = <String>{};
  Set<String> _read = <String>{};
  Set<String> _dismissedAnnouncements = <String>{};
  Map<String, dynamic>? _bootstrap;
  String? _lastSyncedAt;
  String? _token;
  bool _onboarding = true;

  @override
  Future<void> load() async {}

  @override
  ThemeMode get themeMode => _themeMode;
  @override
  Future<void> setThemeMode(ThemeMode mode) async => _themeMode = mode;

  @override
  String? get userJson => _userJson;
  @override
  Future<void> setUserJson(String? value) async => _userJson = value;

  @override
  bool get notificationsEnabled => _notificationsEnabled;
  @override
  Future<void> setNotificationsEnabled(bool value) async =>
      _notificationsEnabled = value;

  @override
  List<String> get builderPredictionIds => _builder;
  @override
  Future<void> setBuilderPredictionIds(List<String> ids) async =>
      _builder = ids;

  @override
  Set<String> get savedPredictionIds => _saved;
  @override
  Future<void> setSavedPredictionIds(Set<String> ids) async => _saved = ids;

  @override
  Set<String> get readNotificationIds => _read;
  @override
  Future<void> setReadNotificationIds(Set<String> ids) async => _read = ids;

  @override
  Set<String> get dismissedAnnouncementIds => _dismissedAnnouncements;
  @override
  Future<void> setDismissedAnnouncementIds(Set<String> ids) async =>
      _dismissedAnnouncements = ids;

  @override
  Map<String, dynamic>? get cachedBootstrap => _bootstrap;
  @override
  Future<void> setCachedBootstrap(Map<String, dynamic> value) async =>
      _bootstrap = value;

  @override
  String? get lastSyncedAt => _lastSyncedAt;
  @override
  Future<void> setLastSyncedAt(DateTime value) async =>
      _lastSyncedAt = value.toUtc().toIso8601String();

  @override
  Future<String?> readToken() async => _token;
  @override
  Future<void> writeToken(String? token) async => _token = token;

  @override
  bool get onboardingComplete => _onboarding;
  @override
  Future<void> setOnboardingComplete(bool value) async => _onboarding = value;
}
