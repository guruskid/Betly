import 'package:material_ui/material_ui.dart';

import 'app_colors.dart';

/// Betly's type and component system.
///
/// Display: Sora — tight, editorial headlines.
/// Body: Instrument Sans — calm, readable interface copy.
/// Data: JetBrains Mono — fixture times, probabilities and labels.
class AppTheme {
  AppTheme._();

  static const displayFamily = 'Sora';
  static const bodyFamily = 'InstrumentSans';
  static const monoFamily = 'JetBrainsMono';

  static ThemeData light() => _build(AppColors.light, Brightness.light);

  static ThemeData dark() => _build(AppColors.dark, Brightness.dark);

  static ThemeData _build(AppColors colors, Brightness brightness) {
    final scheme =
        ColorScheme.fromSeed(
          seedColor: colors.brand,
          brightness: brightness,
        ).copyWith(
          primary: colors.brand,
          onPrimary: colors.onBrand,
          primaryContainer: colors.brandSoft,
          onPrimaryContainer: colors.brand,
          secondary: colors.accent,
          onSecondary: colors.brandDeep,
          secondaryContainer: colors.brandSoft,
          onSecondaryContainer: colors.brand,
          surface: colors.surface,
          onSurface: colors.ink,
          surfaceContainerHighest: colors.surfaceMuted,
          error: colors.rose,
          onError: Colors.white,
          outline: colors.lineStrong,
          outlineVariant: colors.line,
        );

    final textTheme = _textTheme(colors);

    return ThemeData(
      colorScheme: scheme,
      brightness: brightness,
      scaffoldBackgroundColor: colors.canvas,
      canvasColor: colors.canvas,
      fontFamily: bodyFamily,
      textTheme: textTheme,
      extensions: <ThemeExtension<dynamic>>[colors],
      splashFactory: InkRipple.splashFactory,
      appBarTheme: AppBarTheme(
        backgroundColor: Colors.transparent,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        iconTheme: IconThemeData(color: colors.ink, size: 20),
        titleTextStyle: textTheme.headlineSmall,
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: colors.surfaceMuted,
        isDense: true,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 14,
          vertical: 13,
        ),
        hintStyle: textTheme.bodyMedium?.copyWith(color: colors.faint),
        labelStyle: textTheme.bodyMedium?.copyWith(color: colors.muted),
        prefixIconColor: colors.muted,
        suffixIconColor: colors.muted,
        border: _inputBorder(colors.line),
        enabledBorder: _inputBorder(colors.line),
        focusedBorder: _inputBorder(
          colors.brand.withValues(alpha: 0.65),
          width: 1.4,
        ),
        errorBorder: _inputBorder(colors.rose),
        focusedErrorBorder: _inputBorder(colors.rose, width: 1.4),
        errorStyle: textTheme.bodySmall?.copyWith(color: colors.rose),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: colors.brand,
          foregroundColor: colors.onBrand,
          disabledBackgroundColor: colors.brand.withValues(alpha: 0.4),
          disabledForegroundColor: colors.onBrand.withValues(alpha: 0.7),
          minimumSize: const Size(64, 48),
          padding: const EdgeInsets.symmetric(horizontal: 18),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
          textStyle: textTheme.titleSmall?.copyWith(
            color: colors.onBrand,
            fontWeight: FontWeight.w600,
            letterSpacing: 0.1,
          ),
          elevation: 0,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: colors.ink,
          minimumSize: const Size(64, 46),
          padding: const EdgeInsets.symmetric(horizontal: 18),
          side: BorderSide(color: colors.lineStrong),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
          textStyle: textTheme.titleSmall?.copyWith(
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          foregroundColor: colors.brand,
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(10),
          ),
          textStyle: textTheme.titleSmall?.copyWith(
            color: colors.brand,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      iconButtonTheme: IconButtonThemeData(
        style: IconButton.styleFrom(
          foregroundColor: colors.ink,
          highlightColor: colors.brandSoft,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
        ),
      ),
      dividerTheme: DividerThemeData(
        color: colors.line,
        thickness: 1,
        space: 1,
      ),
      cardTheme: CardThemeData(
        color: colors.surface,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: BorderSide(color: colors.line),
        ),
      ),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: colors.surface,
        surfaceTintColor: Colors.transparent,
        modalBackgroundColor: colors.surface,
        modalBarrierColor: colors.shadow.withValues(alpha: 0.42),
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
        ),
        showDragHandle: true,
        dragHandleColor: colors.lineStrong,
        dragHandleSize: const Size(42, 4),
        elevation: 0,
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: colors.ink,
        contentTextStyle: textTheme.bodyMedium?.copyWith(color: colors.surface),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        insetPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        elevation: 0,
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: colors.surface,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
          side: BorderSide(color: colors.line),
        ),
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(
        color: colors.brand,
        linearTrackColor: colors.surfaceSunken,
        circularTrackColor: colors.surfaceSunken,
      ),
      splashColor: colors.brand.withValues(alpha: 0.06),
      highlightColor: colors.brand.withValues(alpha: 0.04),
      hoverColor: colors.brand.withValues(alpha: 0.04),
      visualDensity: VisualDensity.standard,
    );
  }

  static OutlineInputBorder _inputBorder(Color color, {double width = 1}) {
    return OutlineInputBorder(
      borderRadius: BorderRadius.circular(12),
      borderSide: BorderSide(color: color, width: width),
    );
  }

  static TextTheme _textTheme(AppColors c) {
    TextStyle display(double size, {FontWeight weight = FontWeight.w700}) {
      return TextStyle(
        fontFamily: displayFamily,
        fontSize: size,
        height: 1.12,
        fontWeight: weight,
        letterSpacing: size >= 28 ? -1.1 : -0.7,
        color: c.ink,
      );
    }

    TextStyle body(
      double size, {
      FontWeight weight = FontWeight.w400,
      double? height,
    }) {
      return TextStyle(
        fontFamily: bodyFamily,
        fontSize: size,
        height: height ?? 1.4,
        fontWeight: weight,
        letterSpacing: -0.1,
        color: c.ink,
      );
    }

    return TextTheme(
      displayLarge: display(34),
      displayMedium: display(28),
      displaySmall: display(25),
      headlineLarge: display(22, weight: FontWeight.w600),
      headlineMedium: display(19, weight: FontWeight.w600),
      headlineSmall: display(17, weight: FontWeight.w600),
      titleLarge: body(17, weight: FontWeight.w600),
      titleMedium: body(14.5, weight: FontWeight.w600),
      titleSmall: body(12.5, weight: FontWeight.w600),
      bodyLarge: body(14.5, height: 1.5).copyWith(color: c.inkSoft),
      bodyMedium: body(13, height: 1.5).copyWith(color: c.inkSoft),
      bodySmall: body(11.5, height: 1.45).copyWith(color: c.muted),
      labelLarge: body(12.5, weight: FontWeight.w600),
      labelMedium: body(
        11,
        weight: FontWeight.w600,
      ).copyWith(letterSpacing: 0.2),
      labelSmall: TextStyle(
        fontFamily: monoFamily,
        fontSize: 9.5,
        height: 1.2,
        fontWeight: FontWeight.w600,
        letterSpacing: 1.1,
        color: c.muted,
      ),
    );
  }
}
