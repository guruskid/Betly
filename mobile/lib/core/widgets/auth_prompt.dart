import 'package:material_ui/material_ui.dart';

import '../../features/account/login_screen.dart';
import '../../features/account/pricing_screen.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';

Future<void> showSignInPrompt(
  BuildContext context, {
  String title = 'Sign in to continue',
  String message =
      'Create a free account or sign in to save picks, receive alerts and create slips.',
}) async {
  final colors = context.colors;
  final go = await showModalBottomSheet<bool>(
    context: context,
    showDragHandle: true,
    builder: (context) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(22, 0, 22, 18),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(title, style: Theme.of(context).textTheme.headlineSmall),
            const SizedBox(height: 8),
            Text(
              message,
              style: TextStyle(
                fontFamily: AppTheme.bodyFamily,
                fontSize: 12.5,
                height: 1.55,
                color: colors.muted,
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: () => Navigator.of(context).pop(true),
                child: const Text('Sign in'),
              ),
            ),
            const SizedBox(height: 2),
            SizedBox(
              width: double.infinity,
              child: TextButton(
                onPressed: () => Navigator.of(context).pop(false),
                child: const Text('Not now'),
              ),
            ),
          ],
        ),
      ),
    ),
  );
  if (go == true && context.mounted) {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => const LoginScreen()),
    );
  }
}

Future<void> showPlanPrompt(BuildContext context, {required String message}) async {
  final colors = context.colors;
  final go = await showModalBottomSheet<bool>(
    context: context,
    showDragHandle: true,
    builder: (context) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(22, 0, 22, 18),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text('Plan limit reached', style: Theme.of(context).textTheme.headlineSmall),
            const SizedBox(height: 8),
            Text(
              message,
              style: TextStyle(
                fontFamily: AppTheme.bodyFamily,
                fontSize: 12.5,
                height: 1.55,
                color: colors.muted,
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: () => Navigator.of(context).pop(true),
                child: const Text('See plans'),
              ),
            ),
          ],
        ),
      ),
    ),
  );
  if (go == true && context.mounted) {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => const PricingScreen()),
    );
  }
}
