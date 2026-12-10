import 'dart:convert';

import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:flutter_test/flutter_test.dart';

/// Loads the bundled Sora, Instrument Sans and JetBrains Mono files into the
/// test engine so layout tests use real glyph metrics instead of Ahem.
Future<void> loadTestFonts() async {
  SharedPreferences.setMockInitialValues(<String, Object>{});
  final manifest = await rootBundle.loadString('FontManifest.json');
  final families = json.decode(manifest) as List<dynamic>;
  for (final entry in families.cast<Map<String, dynamic>>()) {
    final loader = FontLoader(entry['family'] as String);
    for (final font
        in (entry['fonts'] as List<dynamic>).cast<Map<String, dynamic>>()) {
      loader.addFont(rootBundle.load(font['asset'] as String));
    }
    await loader.load();
  }
}
