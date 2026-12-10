import 'package:material_ui/material_ui.dart';

/// The Betly palette. A warm, paper-like canvas with a forest-green brand
/// accent — closer to a considered sports journal than a neon dashboard.
@immutable
class AppColors extends ThemeExtension<AppColors> {
  const AppColors({
    required this.canvas,
    required this.surface,
    required this.surfaceMuted,
    required this.surfaceSunken,
    required this.ink,
    required this.inkSoft,
    required this.muted,
    required this.faint,
    required this.line,
    required this.lineStrong,
    required this.brand,
    required this.brandDeep,
    required this.brandSoft,
    required this.onBrand,
    required this.accent,
    required this.amber,
    required this.amberSoft,
    required this.rose,
    required this.roseSoft,
    required this.sky,
    required this.skySoft,
    required this.shadow,
  });

  final Color canvas;
  final Color surface;
  final Color surfaceMuted;
  final Color surfaceSunken;
  final Color ink;
  final Color inkSoft;
  final Color muted;
  final Color faint;
  final Color line;
  final Color lineStrong;
  final Color brand;
  final Color brandDeep;
  final Color brandSoft;
  final Color onBrand;
  final Color accent;
  final Color amber;
  final Color amberSoft;
  final Color rose;
  final Color roseSoft;
  final Color sky;
  final Color skySoft;
  final Color shadow;

  static const light = AppColors(
    canvas: Color(0xFFF5F7F4),
    surface: Color(0xFFFFFFFF),
    surfaceMuted: Color(0xFFFAFCF9),
    surfaceSunken: Color(0xFFEDF0EB),
    ink: Color(0xFF1C1E19),
    inkSoft: Color(0xFF464A40),
    muted: Color(0xFF6F7367),
    faint: Color(0xFF85897D),
    line: Color(0xFFE8ECE7),
    lineStrong: Color(0xFFD9DED7),
    brand: Color(0xFF1F7A4D),
    brandDeep: Color(0xFF0D3926),
    brandSoft: Color(0xFFEDF4EE),
    onBrand: Color(0xFFF7F5EE),
    accent: Color(0xFF2E8B5A),
    amber: Color(0xFFB18A3D),
    amberSoft: Color(0xFFFBF3E2),
    rose: Color(0xFFB45F5F),
    roseSoft: Color(0xFFFBECEC),
    sky: Color(0xFF4C8795),
    skySoft: Color(0xFFEAF2F4),
    shadow: Color(0xFF1C1E19),
  );

  static const dark = AppColors(
    canvas: Color(0xFF0D110E),
    surface: Color(0xFF151A16),
    surfaceMuted: Color(0xFF1A211B),
    surfaceSunken: Color(0xFF202821),
    ink: Color(0xFFF1F4EE),
    inkSoft: Color(0xFFCDD4C8),
    muted: Color(0xFF98A192),
    faint: Color(0xFF6F786C),
    line: Color(0xFF252E26),
    lineStrong: Color(0xFF334035),
    brand: Color(0xFF57B585),
    brandDeep: Color(0xFF0B2C1E),
    brandSoft: Color(0xFF173224),
    onBrand: Color(0xFFF3F1E9),
    accent: Color(0xFF63C893),
    amber: Color(0xFFD9B266),
    amberSoft: Color(0xFF2B2517),
    rose: Color(0xFFD98A86),
    roseSoft: Color(0xFF2E1D1C),
    sky: Color(0xFF83B6C6),
    skySoft: Color(0xFF17282D),
    shadow: Color(0xFF000000),
  );

  @override
  AppColors copyWith({
    Color? canvas,
    Color? surface,
    Color? surfaceMuted,
    Color? surfaceSunken,
    Color? ink,
    Color? inkSoft,
    Color? muted,
    Color? faint,
    Color? line,
    Color? lineStrong,
    Color? brand,
    Color? brandDeep,
    Color? brandSoft,
    Color? onBrand,
    Color? accent,
    Color? amber,
    Color? amberSoft,
    Color? rose,
    Color? roseSoft,
    Color? sky,
    Color? skySoft,
    Color? shadow,
  }) {
    return AppColors(
      canvas: canvas ?? this.canvas,
      surface: surface ?? this.surface,
      surfaceMuted: surfaceMuted ?? this.surfaceMuted,
      surfaceSunken: surfaceSunken ?? this.surfaceSunken,
      ink: ink ?? this.ink,
      inkSoft: inkSoft ?? this.inkSoft,
      muted: muted ?? this.muted,
      faint: faint ?? this.faint,
      line: line ?? this.line,
      lineStrong: lineStrong ?? this.lineStrong,
      brand: brand ?? this.brand,
      brandDeep: brandDeep ?? this.brandDeep,
      brandSoft: brandSoft ?? this.brandSoft,
      onBrand: onBrand ?? this.onBrand,
      accent: accent ?? this.accent,
      amber: amber ?? this.amber,
      amberSoft: amberSoft ?? this.amberSoft,
      rose: rose ?? this.rose,
      roseSoft: roseSoft ?? this.roseSoft,
      sky: sky ?? this.sky,
      skySoft: skySoft ?? this.skySoft,
      shadow: shadow ?? this.shadow,
    );
  }

  @override
  AppColors lerp(ThemeExtension<AppColors>? other, double t) {
    if (other is! AppColors) {
      return this;
    }
    Color mix(Color a, Color b) => Color.lerp(a, b, t)!;
    return AppColors(
      canvas: mix(canvas, other.canvas),
      surface: mix(surface, other.surface),
      surfaceMuted: mix(surfaceMuted, other.surfaceMuted),
      surfaceSunken: mix(surfaceSunken, other.surfaceSunken),
      ink: mix(ink, other.ink),
      inkSoft: mix(inkSoft, other.inkSoft),
      muted: mix(muted, other.muted),
      faint: mix(faint, other.faint),
      line: mix(line, other.line),
      lineStrong: mix(lineStrong, other.lineStrong),
      brand: mix(brand, other.brand),
      brandDeep: mix(brandDeep, other.brandDeep),
      brandSoft: mix(brandSoft, other.brandSoft),
      onBrand: mix(onBrand, other.onBrand),
      accent: mix(accent, other.accent),
      amber: mix(amber, other.amber),
      amberSoft: mix(amberSoft, other.amberSoft),
      rose: mix(rose, other.rose),
      roseSoft: mix(roseSoft, other.roseSoft),
      sky: mix(sky, other.sky),
      skySoft: mix(skySoft, other.skySoft),
      shadow: mix(shadow, other.shadow),
    );
  }
}

extension AppColorsContext on BuildContext {
  AppColors get colors => Theme.of(this).extension<AppColors>()!;
}
