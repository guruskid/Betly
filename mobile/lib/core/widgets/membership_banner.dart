import 'package:material_ui/material_ui.dart';

import '../../features/account/login_screen.dart';
import '../../features/account/pricing_screen.dart';
import '../../state/app_state.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

/// A slim, tappable plan-status strip for the desk and analysis screens.
class MembershipBanner extends StatelessWidget {
  const MembershipBanner({super.key, this.detail = false});

  final bool detail;

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    if (state.isPro) {
      return const SizedBox.shrink();
    }

    final colors = context.colors;
    final guest = !state.isSignedIn;
    final accent = guest ? colors.amber : colors.brand;
    final background = guest ? colors.amberSoft : colors.brandSoft;

    return Padding(
      padding: EdgeInsets.fromLTRB(20, detail ? 0 : 10, 20, 0),
      child: Material(
        color: background,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: () {
            Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) =>
                    guest ? const LoginScreen() : const PricingScreen(),
              ),
            );
          },
          child: Container(
            padding: const EdgeInsets.fromLTRB(12, 9, 8, 9),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: accent.withValues(alpha: 0.22)),
            ),
            child: Row(
              children: <Widget>[
                Icon(
                  guest
                      ? Icons.person_outline_rounded
                      : Icons.workspace_premium_outlined,
                  size: 15,
                  color: accent,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    guest
                        ? 'Guest mode · sign in to save picks, slips and alerts.'
                        : 'Free plan · ${state.maxSelections} selections and core markets.',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 10,
                      color: colors.inkSoft,
                    ),
                  ),
                ),
                const SizedBox(width: 6),
                Text(
                  guest ? 'Sign in' : 'See plans',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9.5,
                    fontWeight: FontWeight.w700,
                    color: accent,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
