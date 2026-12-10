import 'package:flutter_svg/flutter_svg.dart';
import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// Bookmaker selector used by the analyzer and the slip checkout.
class BookmakerOption extends StatelessWidget {
  const BookmakerOption({
    super.key,
    required this.bookmaker,
    required this.selected,
    required this.onTap,
  });

  final Bookmaker bookmaker;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final accent = bookmakerAccent(bookmaker, colors);
    final surface = bookmakerSurface(bookmaker, colors);

    return Material(
      color: selected ? surface : colors.surface,
      borderRadius: BorderRadius.circular(11),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(11),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 10),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(11),
            border: Border.all(
              color: selected ? accent.withValues(alpha: 0.5) : colors.line,
              width: selected ? 1.2 : 1,
            ),
          ),
          child: Column(
            children: <Widget>[
              BookmakerLogo(bookmaker: bookmaker, size: 30),
              const SizedBox(height: 6),
              Text(
                bookmaker.label,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 10.5,
                  fontWeight: FontWeight.w600,
                  color: selected ? accent : colors.inkSoft,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

Color bookmakerAccent(Bookmaker bookmaker, AppColors colors) {
  return switch (bookmaker) {
    Bookmaker.bet9ja => colors.brand,
    Bookmaker.betKing => colors.amber,
    Bookmaker.sportyBet => colors.rose,
  };
}

Color bookmakerSurface(Bookmaker bookmaker, AppColors colors) {
  return switch (bookmaker) {
    Bookmaker.bet9ja => colors.brandSoft,
    Bookmaker.betKing => colors.amberSoft,
    Bookmaker.sportyBet => colors.roseSoft,
  };
}

class BookmakerLogo extends StatelessWidget {
  const BookmakerLogo({
    super.key,
    required this.bookmaker,
    this.size = 28,
  });

  final Bookmaker bookmaker;
  final double size;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final isSvg = bookmaker.logoAsset.toLowerCase().endsWith('.svg');

    return Container(
      height: size,
      width: size,
      padding: EdgeInsets.all(size * 0.12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(size * 0.25),
        border: Border.all(color: colors.line),
      ),
      child: isSvg
          ? SvgPicture.asset(
              bookmaker.logoAsset,
              fit: BoxFit.contain,
              placeholderBuilder: (context) => _fallback(colors),
            )
          : Image.asset(
              bookmaker.logoAsset,
              fit: BoxFit.contain,
              errorBuilder: (context, error, stackTrace) => _fallback(colors),
            ),
    );
  }

  Widget _fallback(AppColors colors) {
    return Center(
      child: Text(
        bookmaker.monogram,
        style: TextStyle(
          fontFamily: AppTheme.monoFamily,
          fontSize: size * 0.32,
          fontWeight: FontWeight.w700,
          color: colors.muted,
        ),
      ),
    );
  }
}
