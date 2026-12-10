import 'package:flutter_svg/flutter_svg.dart';
import 'package:material_ui/material_ui.dart';

import '../theme/app_theme.dart';
import '../utils/formatters.dart';

enum BadgeSize { xs, sm, md, lg, xl }

/// A crest placeholder built from the club's initials. Deterministic colour,
/// soft ring and a small inner highlight keep it composed on both themes.
class TeamBadge extends StatelessWidget {
  const TeamBadge({
    super.key,
    required this.teamName,
    this.logoUrl,
    this.assetSlug,
    this.size = BadgeSize.sm,
  });

  final String teamName;
  final String? logoUrl;
  final String? assetSlug;
  final BadgeSize size;

  double get _pixels => switch (size) {
    BadgeSize.xs => 24,
    BadgeSize.sm => 30,
    BadgeSize.md => 38,
    BadgeSize.lg => 52,
    BadgeSize.xl => 68,
  };

  double get _fontSize => switch (size) {
    BadgeSize.xs => 8,
    BadgeSize.sm => 9.5,
    BadgeSize.md => 12,
    BadgeSize.lg => 16,
    BadgeSize.xl => 21,
  };

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final seed = seedColor(teamName);
    final inkColor = isDark ? Color.lerp(seed, Colors.white, 0.42)! : seed;
    final logo = logoUrl;
    final localAsset = assetSlug;
    final hasRemote = logo != null && logo.isNotEmpty;
    final hasLocal = localAsset != null && localAsset.isNotEmpty;
    final showLogo = hasRemote || hasLocal;
    final isSvg = hasRemote && logo.toLowerCase().contains('.svg');

    return Container(
      height: _pixels,
      width: _pixels,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: showLogo ? Colors.white : null,
        gradient: showLogo
            ? null
            : LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: <Color>[
                  inkColor.withValues(alpha: isDark ? 0.24 : 0.14),
                  inkColor.withValues(alpha: isDark ? 0.1 : 0.05),
                ],
              ),
        border: Border.all(
          color: showLogo
              ? const Color(0xFFE2E7DE)
              : inkColor.withValues(alpha: 0.26),
        ),
      ),
      alignment: Alignment.center,
      clipBehavior: Clip.antiAlias,
      child: hasRemote
          ? (isSvg
                ? Padding(
                    padding: EdgeInsets.all(_pixels * 0.1),
                    child: SvgPicture.network(
                      logo,
                      fit: BoxFit.contain,
                      placeholderBuilder: (context) => _localOrInitial(inkColor),
                      errorBuilder: (context, error, stackTrace) =>
                          _localOrInitial(inkColor),
                    ),
                  )
                : Image.network(
                    logo,
                    width: _pixels,
                    height: _pixels,
                    fit: BoxFit.contain,
                    filterQuality: FilterQuality.medium,
                    errorBuilder: (context, error, stackTrace) =>
                        _localOrInitial(inkColor),
                    loadingBuilder: (context, child, progress) =>
                        progress == null ? child : _localOrInitial(inkColor),
                  ))
          : _localOrInitial(inkColor),
    );
  }

  Widget _localOrInitial(Color inkColor) {
    final slug = assetSlug;
    if (slug == null || slug.isEmpty) {
      return _fallback(inkColor);
    }

    return Padding(
      padding: EdgeInsets.all(_pixels * 0.1),
      child: Image.asset(
        'assets/teams/$slug.png',
        fit: BoxFit.contain,
        errorBuilder: (context, error, stackTrace) => SvgPicture.asset(
          'assets/teams/$slug.svg',
          fit: BoxFit.contain,
          placeholderBuilder: (context) => _fallback(inkColor),
          errorBuilder: (context, error, stackTrace) => _fallback(inkColor),
        ),
      ),
    );
  }

  Widget _fallback(Color inkColor) {
    return Center(
      child: Text(
        teamName.length <= 3 ? teamName.toUpperCase() : Fmt.initials(teamName),
        style: TextStyle(
          fontFamily: AppTheme.monoFamily,
          fontSize: _fontSize,
          fontWeight: FontWeight.w600,
          letterSpacing: 0.2,
          height: 1,
          color: inkColor,
        ),
      ),
    );
  }
}
